<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contact;
use App\Contracts\Financeiro\RecebeParcelaDoAcordo;
use App\Services\Pessoas\LojasDaPessoa;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Services\Sells\TurnoDoCaixa;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;

/**
 * "Receber a dívida do cliente": reparte um recebimento pelas vendas em aberto (UC-VLOJ-10..12).
 *
 * O que mudou em relação ao núcleo antigo (`payAtOnce`):
 *  - a falta de cada venda desconta o que o Financeiro já recebeu (DividaDoCliente);
 *  - a ordem é a do vencimento, parcela a parcela, e não a da data da venda;
 *  - cada parte é gravada com `create()`, como o pagamento comum da venda. O `insert()` em massa de antes não
 *    disparava o observer do Financeiro, e o título seguia cobrando o que já tinha entrado.
 *
 * O dinheiro entra uma vez: a conta do núcleo (AccountTransaction) é do pagamento pai, e o caixa do
 * Financeiro é das partes (o pai não tem venda, e o observer o ignora). As partes ficam sem `account_id`,
 * como sempre: com ele, editar a parte lançaria a conta de novo.
 *
 * A parcela de um acordo entra na mesma ordem e é baixada no título dela; as vendas ficam pagas quando o acordo inteiro é
 * recebido (UC-VLOJ-631).
 *
 * Só com `crediario` ou `juros_no_crediario` ligada (UC-VLOJ-615): sem elas o recebimento segue pelo núcleo antigo, sem
 * mudar ordem, valor nem título.
 *
 * Com `juros_no_crediario` ligada, a parcela vencida leva multa e juros (CobrancaDoAtraso); com `crediario`, o que entrou
 * vai para o turno do caixa aberto de quem recebeu, na loja dele, e não na da venda (UC-VLOJ-590 a 596).
 */
final class RecebimentoDaDivida
{
    public function __construct(
        private readonly TransactionUtil $util,
        private readonly ModuleUtil $modulos,
        private readonly CobrancaDoAtraso $atraso,
        private readonly TurnoDoCaixa $turno,
        private readonly RegrasDaLoja $regras,
        private readonly PagamentoDaVendaPeloFinanceiro $financeiro,
        private readonly RecebeParcelaDoAcordo $acordos,
    ) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'crediario') || $this->atraso->ligada($businessId);
    }

    /**
     * Como o recebimento se divide, antes de gravar: saldo de abertura, depois as parcelas pelo vencimento. Em centavos.
     *
     * @return array{partes: list<array{parcela: array{venda: Transaction|null, acordo?: string, valor: int, vencimento: string, titulo: int|null, dias: int, multa: int, juros: int}, principal: int, multa: int, juros: int, dispensado: int}>, sobra: int, nota: string|null}
     *         `nota`: o que a data anterior a hoje tirou da multa e dos juros
     *
     * @throws LojaException o valor não cobre a multa e os juros de uma parcela
     */
    public function plano(int $businessId, int $contactId, float $recebido, string $em, bool $dispensar): array
    {
        if ($this->atraso->ligada($businessId)) {
            // Dois recebimentos da mesma cliente ao mesmo tempo entram em fila: o segundo não cobra a multa de novo.
            Contact::query()->where('business_id', $businessId)->whereKey($contactId)->lockForUpdate()->first(['id']);
        }

        $plano = CobrancaDoAtraso::repartir([...$this->saldosIniciais($businessId, $contactId), ...$this->parcelas($businessId, $contactId, $em)],
            (int) round($recebido * 100), $dispensar);

        return $plano + ['nota' => $this->atraso->pelaData($businessId, $contactId, $plano['partes'], $em)];
    }

    /** O que a cliente deve em `$em`, com multa e juros, na ordem de receber. @return array<string, mixed> valores em reais */
    public function resumo(int $businessId, int $contactId, string $em): array
    {
        return CobrancaDoAtraso::resumo($this->ligada($businessId)
            ? [...$this->saldosIniciais($businessId, $contactId), ...$this->parcelas($businessId, $contactId, $em)]
            : $this->semParcelas($businessId, $contactId, ['opening_balance', 'sell']));
    }

    /**
     * As parcelas que a pessoa pode receber: com "contas só da própria loja", as das lojas dela (US-FIN-107). A parcela de
     * acordo não tem loja, então fica para quem vê todas, como no Financeiro.
     *
     * @return list<array{venda: Transaction|null, acordo?: string, valor: int, vencimento: string, titulo: int|null, dias: int, multa: int, juros: int}>
     */
    private function parcelas(int $businessId, int $contactId, string $em): array
    {
        return array_values(array_filter($this->atraso->parcelas($businessId, $contactId, $em), fn (array $p) => $p['venda'] === null ? ! LojasDaPessoa::limitada() : ! LojasDaPessoa::foraDaDivida($p['venda'])));
    }

    /**
     * Reparte e devolve, em reais, o que sobrou (vira saldo da cliente).
     *
     * @param  array{partes: list<array<string, mixed>>, sobra: int}|null  $plano  de `plano`; nulo = calcula agora
     */
    public function distribuir(TransactionPayment $pai, ?array $plano = null): float
    {
        $em = Carbon::parse($pai->paid_on)->toDateString();
        $plano ??= $this->plano((int) $pai->business_id, (int) $pai->payment_for, (float) $pai->amount, $em, false);

        $porVenda = []; // um pagamento por venda, somando as parcelas dela
        foreach ($plano['partes'] as $parte) {
            if ($parte['parcela']['venda'] === null) {
                $this->pagarAcordo($pai, $parte, $em);

                continue;
            }
            $porVenda[(int) $parte['parcela']['venda']->id][] = $parte;
        }
        foreach ($porVenda as $partes) {
            $this->pagar($pai, $partes[0]['parcela']['venda'], $partes, $em);
        }
        $sobra = $plano['sobra'] / 100;
        if ($sobra > 0) {
            $this->turno->registrarSobra($pai, $sobra);
        }

        return $sobra;
    }

    /**
     * Parcela de acordo (UC-VLOJ-631): a parte fica sem venda, com o nome do acordo na observação, e a baixa vai no título
     * dela. O turno do caixa conta o dinheiro sem lançar receita de novo, como a sobra.
     *
     * @param  array<string, mixed>  $parte
     */
    private function pagarAcordo(TransactionPayment $pai, array $parte, string $em): void
    {
        $pago = $this->gravarParte($pai, null, [$parte], $em, (string) $parte['parcela']['acordo']);
        CobrancaDoAtraso::marcar($pago);
        $this->acordos->receber($pago, (int) $parte['parcela']['titulo']);
        $this->turno->registrarSobra($pago, $pago->valorRecebido());
    }

    /** @param  list<array<string, mixed>>  $partes */
    private function gravarParte(TransactionPayment $pai, ?int $venda, array $partes, string $em, ?string $nota): TransactionPayment
    {
        $numero = $this->util->setAndGetReferenceCount('sell_payment', $pai->business_id);
        $valores = CobrancaDoAtraso::campos($partes, $em, $nota) ?? ['amount' => array_sum(array_column($partes, 'principal')) / 100, 'note' => $nota];

        return TransactionPayment::create($valores + [
            'transaction_id' => $venda,
            'transaction_no' => $pai->method,
            'payment_ref_no' => $this->util->generateReferenceNumber('sell_payment', $numero, $pai->business_id),
            'parent_id' => $pai->id,
        ] + $pai->only([
            'business_id', 'method', 'card_transaction_number', 'card_number', 'card_type', 'card_holder_name', 'card_month',
            'card_year', 'card_security', 'cheque_number', 'bank_account_number', 'paid_on', 'created_by', 'payment_for',
        ]));
    }

    /** @param  list<array<string, mixed>>  $partes */
    private function pagar(TransactionPayment $pai, Transaction $venda, array $partes, string $em): void
    {
        $antes = $venda->replicate();
        $parte = $this->gravarParte($pai, (int) $venda->id, $partes, $em, null);
        CobrancaDoAtraso::marcar($parte);
        $this->turno->registrarRecebimento($parte, $venda);

        // Mesma conta do pagamento comum: a situação considera o que o Financeiro recebeu.
        $situacao = $this->util->updatePaymentStatus($venda->id);
        $venda->refresh();
        if ($situacao === 'paid' && $venda->type === 'sell') {
            $this->modulos->getModuleData('after_sale_saved', ['transaction' => $venda, 'input' => []]);
        }
        $this->util->activityLog($venda, 'payment_edited', $antes);
    }

    /**
     * Saldo de abertura do cadastro: dívida anterior ao sistema, sem título nem parcela. Vem antes das vendas.
     *
     * @return list<array{venda: Transaction, valor: int, vencimento: string, titulo: null, dias: int, multa: int, juros: int}>
     */
    private function saldosIniciais(int $businessId, int $contactId): array
    {
        return $this->semParcelas($businessId, $contactId, ['opening_balance']);
    }

    /**
     * Cada lançamento em aberto inteiro, menos o que já entrou nele: a conta do núcleo (`payAtOnce`).
     *
     * @param  list<string>  $tipos
     * @return list<array{venda: Transaction, valor: int, vencimento: string, titulo: null, dias: int, multa: int, juros: int}>
     */
    private function semParcelas(int $businessId, int $contactId, array $tipos): array
    {
        return Transaction::query()->where('business_id', $businessId)->where('contact_id', $contactId)
            ->whereRaw(LojasDaPessoa::sql())->whereIn('type', $tipos)->where('payment_status', '!=', 'paid')->where(fn ($q) => $q->where('type', '!=', 'sell')->orWhere('status', 'final'))
            ->orderBy('transaction_date')->get()
            ->map(fn (Transaction $t) => ['venda' => $t, 'vencimento' => substr((string) $t->transaction_date, 0, 10),
                'titulo' => null, 'dias' => 0, 'multa' => 0, 'juros' => 0,
                'valor' => $this->financeiro->falta($businessId, (int) $t->id, $t->final_total)])
            ->filter(fn (array $p) => $p['valor'] > 0)->values()->all();
    }
}
