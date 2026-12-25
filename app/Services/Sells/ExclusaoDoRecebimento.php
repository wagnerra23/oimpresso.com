<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Services\Loja\CompraDaFuncionaria;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\DesfazerBaixa;
use Modules\PaymentGateway\Listeners\LancarPagamentoDaCobrancaNaVenda;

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
        $juntos = DB::table('transaction_payments')->where('id', $pagamento->id)->orWhere('parent_id', $pagamento->id)->get(['id', 'method', 'transaction_no', 'paid_through_link', 'gateway']);
        foreach ($juntos as $p) {
            // Cartão pago no link do documento: excluído, a venda voltaria a dever e o mesmo link cobraria de novo.
            if (! empty($p->paid_through_link) || ! empty($p->gateway)
                || str_starts_with((string) $p->transaction_no, LancarPagamentoDaCobrancaNaVenda::PREFIXO) || str_starts_with((string) $p->transaction_no, LancarPagamentoDaCobrancaNaVenda::PREFIXO_TITULO)) {
                return DesfazerBaixa::DO_BANCO;
            }
            if ($p->method === CompraDaFuncionaria::METODO && str_starts_with((string) $p->transaction_no, 'FOLHA-')) {
                return self::FOLHA;
            }
        }

        return PagamentoDaVendaPeloFinanceiro::temTitulos() ? app(DesfazerBaixa::class)->recusaDosPagamentos($businessId, $juntos->pluck('id')->all()) : null;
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
