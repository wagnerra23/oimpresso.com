<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Contracts\Financeiro\RecebimentoDeFora;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\FinanceiroDaDevolucao;
use App\Services\Loja\CompraDaFuncionaria;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O que não se exclui da venda ou da compra pela lixeira do recebimento (UC-VLOJ-797), e a trava de quem exclui junto.
 *
 * Recebimento que o banco confirmou, que veio do extrato ou que saiu no salário não some daqui: a venda voltaria a cobrar quem
 * já pagou. O troco é parte do recebimento, não um recebimento. Tier 0: a empresa é sempre explícita.
 */
final class ExclusaoDoRecebimento
{
    public const JA_SAIU = 'Este recebimento já tinha sido excluído.';

    private const TROCO = 'O troco faz parte do recebimento: exclua o recebimento, e o troco sai junto.';

    private const FOLHA = 'Este valor foi descontado na folha da funcionária: corrija o desconto na folha.';

    private const DEVOLVIDA = 'O dinheiro desta venda já voltou à cliente numa devolução. Sem este recebimento, ela ficaria devendo a peça que devolveu.';

    /** @return list<int> dos pagamentos pedidos, os que a tela pode oferecer para excluir */
    public function liberados(int $businessId, Transaction $venda): array
    {
        // Pela venda, que já é da empresa: recebimento antigo pode não ter a empresa gravada nele.
        $pagamentos = TransactionPayment::where('transaction_id', $venda->id)->orderBy('id')->get();

        return array_values($pagamentos->filter(fn (TransactionPayment $p) => $this->recusa($businessId, $p, true) === null)->map(fn (TransactionPayment $p) => (int) $p->id)->all());
    }

    /** A frase da recusa, ou nulo. O recebimento da ficha leva junto as partes dele: basta uma não poder. */
    public function recusa(int $businessId, TransactionPayment $pagamento, bool $deVenda): ?string
    {
        if ($deVenda && ! empty($pagamento->is_return)) {
            return self::TROCO;
        }
        $juntos = DB::table('transaction_payments')->where('id', $pagamento->id)->orWhere('parent_id', $pagamento->id)->get(['id', 'method', 'transaction_no', 'paid_through_link', 'gateway', 'transaction_id', 'amount', 'is_return']);

        return $this->deFora($businessId, $juntos) ?? ($this->jaVoltou($businessId, $juntos) ? self::DEVOLVIDA : null);
    }

    /**
     * UC-VLOJ-811: mudar o valor ou a forma do que o banco confirmou, do extrato ou da folha tem o mesmo efeito de excluir.
     * A nota, a data e a conta continuam podendo mudar.
     */
    public function recusaAoEditar(int $businessId, TransactionPayment $pagamento, float $valor, string $forma): ?string
    {
        $igual = abs((float) $pagamento->amount - $valor) < 0.005 && $pagamento->getRawOriginal('method') === $forma;

        return $igual ? null : $this->deFora($businessId, collect([$pagamento]));
    }

    /** O que a devolução já devolveu, em dinheiro ou crédito, não cabe no que sobraria recebido na venda (UC-VLOJ-811). */
    private function jaVoltou(int $businessId, Collection $saem): bool
    {
        $soAbate = array_map(fn (string $opcao) => FinanceiroDaDevolucao::PREFIXOS[$opcao].'%', [DevolucaoOcorrencia::FIN_PARCELA, DevolucaoOcorrencia::FIN_COBRAR]);
        foreach ($saem->pluck('transaction_id')->filter()->unique() as $venda) {
            $voltou = (float) DB::table('transactions as d')->join('transaction_payments as p', 'p.transaction_id', '=', 'd.id')->where('d.business_id', $businessId)
                ->where('d.type', 'sell_return')->where('d.return_parent_id', $venda)->where('d.status', '<>', 'cancelled')
                ->whereRaw("NOT (p.method = 'other' AND (COALESCE(p.transaction_no, '') LIKE ? OR COALESCE(p.transaction_no, '') LIKE ?))", $soAbate)
                ->sum(DB::raw('IF(p.is_return = 1, -1 * p.amount, p.amount)'));
            $sobra = $voltou <= 0.0 ? 0.0 : (float) DB::table('transaction_payments')->where('transaction_id', $venda)->whereNotIn('id', $saem->pluck('id')->all())
                ->sum(DB::raw('IF(is_return = 1, -1 * amount, amount)'));
            if ($voltou > max(0.0, $sobra) + 0.005) {
                return true;
            }
        }

        return false;
    }

    /** O que não nasceu na venda: banco, link de pagamento, folha, extrato e cheque. */
    private function deFora(int $businessId, Collection $juntos): ?string
    {
        foreach ($juntos as $p) {
            // Cartão pago no link do documento: excluído, a venda voltaria a dever e o mesmo link cobraria de novo.
            if (! empty($p->paid_through_link) || ! empty($p->gateway)
                || str_starts_with((string) $p->transaction_no, RecebimentoDeFora::MARCA_DA_COBRANCA) || str_starts_with((string) $p->transaction_no, RecebimentoDeFora::MARCA_DA_PARCELA)) {
                return RecebimentoDeFora::DO_BANCO;
            }
            if ($p->method === CompraDaFuncionaria::METODO && str_starts_with((string) $p->transaction_no, 'FOLHA-')) {
                return self::FOLHA;
            }
        }

        return PagamentoDaVendaPeloFinanceiro::temTitulos() && app()->bound(RecebimentoDeFora::class)
            ? app(RecebimentoDeFora::class)->recusaDosPagamentos($businessId, $juntos->pluck('id')->all())
            : null;
    }

    /**
     * Relê com trava, na ordem de quem recebe (a conta, os títulos dela, o recebimento da ficha, a parte): o segundo a excluir
     * espera o primeiro e descobre que já saiu, em vez de devolver o saldo de novo. Chamar dentro da transação, antes de qualquer
     * leitura comum, e `PagamentoDaVendaPeloFinanceiro::temTitulos()` antes dela.
     *
     * @param  list<int>  $contas
     */
    public function travar(int $businessId, TransactionPayment $visto, array $contas): ?TransactionPayment
    {
        sort($contas);
        $trava = app(PagamentoDaVendaPeloFinanceiro::class);
        foreach (array_unique($contas) as $conta) {
            $trava->travar($businessId, $conta);
        }
        if (! empty($visto->parent_id)) {
            TransactionPayment::whereKey($visto->parent_id)->lockForUpdate()->value('id');
        }

        return TransactionPayment::whereKey($visto->id)->lockForUpdate()->first();
    }

    /** Excluído o recebimento, o troco dele não fica sozinho na venda, como dinheiro que a loja deu. */
    public function trocoSemRecebimento(int $vendaId, string $forma): void
    {
        $linhas = TransactionPayment::where('transaction_id', $vendaId)->orderBy('id')->get();
        $daForma = $linhas->filter(fn (TransactionPayment $p) => $p->getRawOriginal('method') === $forma);
        $centavos = fn (Collection $de, bool $troco): int => (int) round($de->filter(fn (TransactionPayment $p) => ! empty($p->is_return) === $troco)->sum(fn (TransactionPayment $p) => (float) $p->amount) * 100);
        // Primeiro o troco da mesma forma (60 em Pix + 40 em dinheiro com 20 de troco: sai o dinheiro, sai o troco); depois, o que não cabe no que restou.
        foreach ([$daForma, $linhas] as $de) {
            if ($centavos($de, true) > $centavos($de, false)) {
                $de->filter(fn (TransactionPayment $p) => ! empty($p->is_return))->each(fn (TransactionPayment $p) => TransactionPayment::deletePayment($p));

                return;
            }
        }
    }
}
