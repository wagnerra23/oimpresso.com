<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Business;
use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Exceptions\AdvanceBalanceNotAvailable;
use App\Exceptions\PurchaseSellMismatch;
use App\Transaction;
use App\Utils\BusinessUtil;
use App\Utils\CashRegisterUtil;
use App\Utils\ContactUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A venda do que o revendedor vendeu, no acerto da consignação (onda 8). Decisão do Luiz (2026-12-14):
 * o vendido vira uma venda NORMAL, finalizada, em nome do revendedor — conta a receber, comissão e
 * relatórios de venda —, e a NF-e de venda (5.102), quando pedida, sai dessa venda pelo caminho de
 * sempre.
 *
 * É o caminho da venda direta (o mesmo do RegistrarVendaRapida e do SellPosController::store):
 * createSellTransaction → createOrUpdateSellLines → pagamentos → baixa de estoque → situação do
 * pagamento → casamento com os lotes. O preço é o da remessa (decisão do Luiz), com imposto.
 *
 * Forma de pagamento (protótipo Devolução V3.2, `FORMAS_AC`):
 *   - dinheiro / pix: recebido agora; o título nasce e é baixado. Entra no caixa aberto do usuário;
 *   - prazo: sem pagamento; o título fica a receber com o vencimento escolhido;
 *   - cartao: como dinheiro e pix, na forma cartão (reserva da loja); a condicional diz se é crédito ou débito;
 *   - credito: paga com o crédito do revendedor (o crédito do cliente da onda 3, o saldo do contato);
 *     se não cobrir, a diferença fica a receber com o vencimento.
 *
 * Deve ser chamado dentro da transação de quem chama. Tier 0: tudo filtrado pela empresa.
 */
final class VendaDoAcerto
{
    public const FORMAS = ['dinheiro', 'pix', 'cartao', 'cartao_credito', 'cartao_debito', 'prazo', 'credito'];

    /** forma → método do ERP. PIX = custom_pay_1, a convenção da web (RegistrarVendaRapida::METODOS). */
    private const METODO = ['dinheiro' => 'cash', 'pix' => 'custom_pay_1', 'cartao' => 'card', 'cartao_credito' => 'card', 'cartao_debito' => 'card'];

    /** O tipo do cartão, como a tela de venda grava (`card_type`). */
    private const TIPO_DO_CARTAO = ['cartao_credito' => 'credit', 'cartao_debito' => 'debit'];

    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly ProductUtil $productUtil,
        private readonly ContactUtil $contactUtil,
        private readonly BusinessUtil $businessUtil,
        private readonly CashRegisterUtil $cashRegisterUtil,
    ) {
    }

    /**
     * Saldo de crédito do revendedor (contacts.balance): o que o pagamento "crédito" pode usar.
     */
    public function creditoDisponivel(int $businessId, int $contatoId): float
    {
        return round(max(0.0, (float) DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->value('balance')), 2);
    }

    /**
     * @param  list<array{product_id:int, variation_id:int, quantidade:float, preco:float}>  $linhas  preço com imposto
     * @param  int|null  $vendedoraId  quem atendeu a condicional: é a comissionada, se a empresa usa comissão
     * @param  array{abater?:float, frete?:float, endereco?:?string, envio?:?string, sem_caixa?:bool}  $mais  da reserva: o sinal já pago (está no
     *                                                                                      saldo do cliente), o frete e a entrega; `sem_caixa` =
     *                                                                                      venda paga no terminal, sem ninguém no caixa
     * @return array{venda: Transaction, pagamentos: list<int>, recebido: float, a_receber: float, no_caixa: bool}
     */
    public function criar(int $businessId, int $localId, int $contatoId, array $linhas, string $forma, ?string $vencimento, string $nota, int $userId, string $quem = 'revendedor', ?int $vendedoraId = null, array $mais = []): array
    {
        if (! in_array($forma, self::FORMAS, true)) {
            throw new ConsignacaoRecusada('Escolha a forma de pagamento do acerto.');
        }
        $business = Business::findOrFail($businessId);
        [$produtos, $total] = $this->produtos($businessId, $linhas);
        $frete = round(max(0.0, (float) ($mais['frete'] ?? 0)), 2);
        $total = round($total + $frete, 2);

        $vence = $this->vencimento($forma, $vencimento);
        $cg = (object) $this->contactUtil->getCustomerGroup($businessId, $contatoId);
        $input = [
            'location_id' => $localId,
            'status' => 'final',
            'contact_id' => $contatoId,
            'transaction_date' => Carbon::now(),
            'final_total' => $total,
            'discount_type' => null,
            'discount_amount' => 0,
            'tax_rate_id' => null,
            'is_direct_sale' => 1,
            'sale_note' => $nota,
            'customer_group_id' => ! empty($cg->id) ? (int) $cg->id : null,
            'commission_agent' => $vendedoraId !== null && ! empty($business->sales_cmsn_agnt) ? $vendedoraId
                : ($business->sales_cmsn_agnt === 'logged_in_user' && empty($mais['sem_caixa']) ? $userId : null),
        ];
        if ($frete > 0 || ! empty($mais['envio'])) {
            $input += ['shipping_charges' => $frete, 'shipping_address' => $mais['endereco'] ?? null, 'shipping_status' => $mais['envio'] ?? null];
        }
        if ($vence !== null) {
            // O Financeiro calcula o vencimento do título pelo prazo (TituloAutoService::vencimento).
            $input['pay_term_number'] = max(0, (int) Carbon::today()->diffInDays($vence, false));
            $input['pay_term_type'] = 'days';
        }

        $invoiceTotal = $this->productUtil->calculateInvoiceTotal($produtos, 0, null, false);
        $venda = $this->transactionUtil->createSellTransaction($businessId, $input, $invoiceTotal, $userId, false);
        $venda->saidaJaFeita = $quem === 'revendedor'; // a mercadoria já está com ele
        try {
            $this->transactionUtil->createOrUpdateSellLines($venda, $produtos, $localId, false, null, [], false); // @phpstan-ignore argument.type (o id do local é o que o SellPosController passa)
        } catch (PurchaseSellMismatch $e) {
            throw new ConsignacaoRecusada($e->getMessage());
        }

        $pagamentos = $this->pagamentos($businessId, $contatoId, $forma, $total, round((float) ($mais['abater'] ?? 0), 2));
        if ($pagamentos !== []) {
            // Pago só em parte (o crédito não cobre): a venda nasce "a receber" ANTES do pagamento.
            // Assim o título do Financeiro já existe quando o pagamento é gravado e recebe a baixa
            // dele. Sem isso a venda ainda não tem situação, o Financeiro a trata como quitada no
            // caixa e não baixa nada; depois ela vira parcial e o título nasce com o valor cheio.
            if (round(array_sum(array_column($pagamentos, 'amount')), 2) < round($total, 2)) {
                $venda->payment_status = 'due';
                $venda->save();
            }
            try {
                $this->transactionUtil->createOrUpdatePaymentLines($venda, $pagamentos, $businessId, $userId, false);
            } catch (AdvanceBalanceNotAvailable $e) {
                throw new ConsignacaoRecusada('O crédito do '.$quem.' mudou enquanto o acerto era feito. Confira o saldo e tente de novo.');
            }
        }

        foreach ($produtos as $p) {
            if ((int) $p['enable_stock'] === 1) {
                $this->productUtil->decreaseProductQuantity($p['product_id'], $p['variation_id'], $localId, $p['quantity']);
            }
        }
        $venda->payment_status = $this->transactionUtil->updatePaymentStatus($venda->id, $venda->final_total);

        $pos = empty($business->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode((string) $business->pos_settings, true);
        try {
            $this->transactionUtil->mapPurchaseSell([
                'id' => $businessId,
                'accounting_method' => $business->accounting_method,
                'location_id' => $localId,
                'pos_settings' => $pos,
            ], $venda->sell_lines, 'purchase', false);
        } catch (PurchaseSellMismatch $e) {
            throw new ConsignacaoRecusada('A mercadoria vendida não tem entrada suficiente no local da remessa: '.$e->getMessage());
        }

        $noCaixa = false;
        // O sinal abatido não passa pela gaveta de hoje: só o que entrou agora.
        $agora = array_values(array_filter($pagamentos, fn (array $p) => $p['method'] !== 'advance'));
        if ($agora !== [] && empty($mais['sem_caixa']) && app(\App\Services\Sells\TurnoDoCaixa::class)->daLoja($businessId, $userId, $localId) !== null) {
            $this->cashRegisterUtil->addSellPayments($venda, $agora);
            $noCaixa = true;
        }

        $this->transactionUtil->activityLog($venda, 'added', null, ['consignacao' => $nota], true, $businessId);

        $ids = DB::table('transaction_payments')->where('business_id', $businessId)->where('transaction_id', $venda->id)
            ->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $recebido = round(array_sum(array_map(fn ($p) => (float) $p['amount'], $pagamentos)), 2);

        return [
            'venda' => $venda,
            'pagamentos' => array_values($ids),
            'recebido' => $recebido,
            'a_receber' => round($total - $recebido, 2),
            'no_caixa' => $noCaixa,
        ];
    }

    /**
     * Por que esta venda não pode ser desfeita (null = pode). Regra do Luiz (2026-12-14): "se registrou
     * no caixa e ele fechou final do dia, não se altera mais"; banco, a prazo e crédito podem.
     *
     * @param  list<int>  $pagamentosDoAcerto
     */
    public function bloqueio(int $businessId, int $vendaId, array $pagamentosDoAcerto): ?string
    {
        $venda = Transaction::where('business_id', $businessId)->where('type', 'sell')->find($vendaId);
        if ($venda === null) {
            return null;
        }
        $caixaFechado = DB::table('cash_register_transactions as crt')
            ->join('cash_registers as cr', 'cr.id', '=', 'crt.cash_register_id')
            ->where('cr.business_id', $businessId)
            ->where('crt.transaction_id', $vendaId)
            ->where('cr.status', 'close')
            ->exists();
        if ($caixaFechado) {
            return 'O recebimento deste acerto entrou num caixa que já foi fechado. Caixa fechado não se altera.';
        }
        if (DB::getSchemaBuilder()->hasTable('nfe_emissoes') && DB::table('nfe_emissoes')
            ->where('business_id', $businessId)
            ->where('transaction_id', $vendaId)
            ->whereIn('status', ['autorizada', 'contingencia', 'pendente', 'enviando'])
            ->whereNull('deleted_at')
            ->exists()) {
            return 'A venda do acerto tem NF-e autorizada ou em transmissão. Cancele a nota antes.';
        }
        $outros = DB::table('transaction_payments')->where('business_id', $businessId)->where('transaction_id', $vendaId)
            ->whereNotIn('id', $pagamentosDoAcerto === [] ? [0] : $pagamentosDoAcerto)
            ->exists();
        if ($outros) {
            return 'A venda do acerto já recebeu outro pagamento depois do acerto. Estorne o pagamento antes.';
        }
        if (DB::getSchemaBuilder()->hasTable('fin_titulos')) {
            $titulos = DB::table('fin_titulos')->where('business_id', $businessId)->where('origem', 'venda')->where('origem_id', $vendaId)->pluck('id');
            if ($titulos->isNotEmpty() && DB::table('fin_titulo_baixas')->where('business_id', $businessId)
                ->whereIn('titulo_id', $titulos)
                ->whereNull('transaction_payment_id')
                ->whereNull('estorno_de_id')
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'fin_titulo_baixas.id'))
                ->exists()) {
                return 'A conta a receber do acerto já teve baixa no Financeiro. Estorne a baixa antes.';
            }
        }

        return null;
    }

    /** Desfaz a venda (cancelar o acerto): estoque, lotes, pagamentos, caixa e título voltam. */
    public function excluir(int $businessId, int $vendaId): void
    {
        $r = $this->transactionUtil->deleteSale($businessId, $vendaId, true);
        if (empty($r['success'])) {
            throw new ConsignacaoRecusada((string) ($r['msg'] ?? 'A venda do acerto não pôde ser desfeita.'));
        }
    }

    private function vencimento(string $forma, ?string $vencimento): ?Carbon
    {
        if (! in_array($forma, ['prazo', 'credito'], true)) {
            return null;
        }
        if ($vencimento === null || $vencimento === '') {
            if ($forma === 'prazo') {
                throw new ConsignacaoRecusada('Informe o vencimento da conta a receber.');
            }

            return Carbon::today();
        }
        try {
            $data = Carbon::createFromFormat('Y-m-d', $vencimento);
        } catch (\Throwable) {
            $data = null;
        }
        if (! $data instanceof Carbon || $data->startOfDay()->lt(Carbon::today())) {
            throw new ConsignacaoRecusada('O vencimento não pode ser antes de hoje.');
        }

        return $data->startOfDay();
    }

    /** @return list<array<string, mixed>> */
    private function pagamentos(int $businessId, int $contatoId, string $forma, float $total, float $abater = 0.0): array
    {
        if ($total <= 0) {
            return [];
        }
        if ($abater > 0 && $forma !== 'credito') {
            $usar = round(min($abater, $total), 2);
            $resto = $this->pagamentos($businessId, $contatoId, $forma, round($total - $usar, 2));

            return [['amount' => $usar, 'method' => 'advance', 'paid_on' => now()->toDateTimeString()], ...$resto];
        }
        if ($forma === 'prazo') {
            return [];
        }
        if ($forma === 'credito') {
            app(CreditoDoCliente::class)->vencerDoCliente($businessId, $contatoId); // UC-VLOJ-644
            $usar = round(min($this->creditoDisponivel($businessId, $contatoId), $total), 2);

            return $usar > 0 ? [['amount' => $usar, 'method' => 'advance', 'paid_on' => now()->toDateTimeString()]] : [];
        }

        return [[
            'amount' => $total,
            'method' => self::METODO[$forma],
            'card_type' => self::TIPO_DO_CARTAO[$forma] ?? null,
            'paid_on' => now()->toDateTimeString(),
            // createOrUpdatePaymentLines lê transaction_no_<N> sem isset para custom_pay_N.
            'transaction_no_1' => null,
        ]];
    }

    /**
     * Linhas no formato do createOrUpdateSellLines (uf_data=false) e o total (soma de quantidade ×
     * preço, arredondada a centavos).
     *
     * @param  list<array{product_id:int, variation_id:int, quantidade:float, preco:float}>  $linhas
     * @return array{0: list<array<string, mixed>>, 1: float}
     */
    private function produtos(int $businessId, array $linhas): array
    {
        $produtos = [];
        $total = 0.0;
        foreach ($linhas as $l) {
            $p = DB::table('products as p')
                ->leftJoin('tax_rates as tr', fn ($j) => $j->on('tr.id', '=', 'p.tax')->where('tr.business_id', '=', $businessId))
                ->where('p.business_id', $businessId)
                ->where('p.id', $l['product_id'])
                ->first(['p.type', 'p.enable_stock', 'p.tax as tax_id', 'tr.amount as tax_amount']);
            if ($p === null) {
                throw new ConsignacaoRecusada('Produto da remessa não encontrado.');
            }
            $inc = round($l['preco'], 4);
            $taxa = $p->tax_amount !== null ? (float) $p->tax_amount : null;
            $exc = $taxa !== null ? ($inc * 100) / (100 + $taxa) : $inc;
            $total += $l['quantidade'] * $inc;
            $produtos[] = [
                'product_id' => $l['product_id'],
                'variation_id' => $l['variation_id'],
                'quantity' => $l['quantidade'],
                'unit_price' => $exc,
                'unit_price_inc_tax' => $inc,
                'item_tax' => $inc - $exc,
                'tax_id' => $taxa !== null ? (int) $p->tax_id : null,
                'line_discount_type' => null,
                'line_discount_amount' => 0,
                'enable_stock' => (int) $p->enable_stock,
                'product_type' => (string) $p->type,
            ];
        }

        return [$produtos, round($total, 2)];
    }
}
