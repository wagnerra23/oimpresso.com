<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\PurchaseLine;
use App\Transaction;
use App\TransactionSellLine;
use App\TransactionSellLinesPurchaseLines;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;

/**
 * Mercadoria no caminhão: com a chave `transito_fora_do_saldo`, a transferência "em trânsito" já baixa a loja de
 * origem (saldo e lote) e o destino só soma ao receber. Origem + trânsito + destino não muda.
 *
 * A própria transferência guarda que a origem já baixou (`sub_status` do `sell_transfer`, sem uso até aqui nesse
 * tipo). É a marca, e não a chave, que diz o que fazer ao concluir ou desfazer: a transferência aberta antes de ligar
 * a chave conclui pelo caminho de sempre, e a que já baixou não baixa de novo se a chave for desligada no meio.
 *
 * As operações rodam dentro da transação de banco de quem chama.
 */
final class EstoqueEmTransito
{
    public const MARCA = 'origem_baixada';

    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly ProductUtil $productUtil,
        private readonly TransactionUtil $transactionUtil,
    ) {}

    /** A mercadoria saiu da origem e ainda não chegou. */
    public function saiu(Transaction $saida): bool
    {
        return $saida->getAttribute('sub_status') === self::MARCA && $saida->status !== 'final';
    }

    /** Pôr esta transferência na situação `$status` tem de baixar a origem agora? */
    public function deveSair(Transaction $saida, ?string $status): bool
    {
        return $status === 'in_transit' && ! $this->saiu($saida)
            && $this->regras->ligada((int) $saida->business_id, 'transito_fora_do_saldo');
    }

    /** Tira da origem: saldo e lote. Sem mercadoria na origem, o casamento de lotes recusa e nada fica gravado. */
    public function sair(Transaction $saida, ?string $metodoContabil): void
    {
        // Só um pedido consegue pôr a marca: dois cliques ao mesmo tempo não baixam duas vezes.
        if (! $this->marcar($saida, null, self::MARCA)) {
            return;
        }
        $linhas = $this->linhas($saida);
        $this->productUtil->travarSaldos($linhas->pluck('variation_id')->all(), [$saida->location_id]);
        foreach ($linhas as $linha) {
            $this->productUtil->decreaseProductQuantity($linha->product_id, $linha->variation_id, $saida->location_id, (float) $linha->quantity);
        }
        $this->transactionUtil->mapPurchaseSell(
            ['id' => $saida->business_id, 'accounting_method' => $metodoContabil, 'location_id' => $saida->location_id], $linhas->all(), 'purchase'
        );
    }

    /** Desfaz a saída: a origem recebe de volta o saldo e cada lote a sua parte. */
    public function voltar(Transaction $saida): void
    {
        if (! $this->marcar($saida, self::MARCA, null)) {
            return;
        }
        $linhas = $this->linhas($saida);
        $this->productUtil->travarSaldos($linhas->pluck('variation_id')->all(), [$saida->location_id]);
        foreach ($linhas as $linha) {
            $this->productUtil->updateProductQuantity($saida->location_id, $linha->product_id, $linha->variation_id, (float) $linha->quantity, 0, null, false);
            foreach (TransactionSellLinesPurchaseLines::where('sell_line_id', $linha->id)->get() as $lote) {
                PurchaseLine::whereKey($lote->purchase_line_id)->decrement('quantity_sold', $lote->quantity);
                $lote->delete();
            }
        }
    }

    /**
     * Estoque final do relatório: com a chave ligada, a entrada ainda não recebida só conta quando já saiu da origem
     * (é a mercadoria no caminhão, contada uma vez, na loja de destino). `$compra` é o apelido de `transactions`.
     */
    public function semEntradaQueNaoSaiu(int $businessId, mixed $consulta, string $compra): void
    {
        if (! $this->regras->ligada($businessId, 'transito_fora_do_saldo')) {
            return;
        }
        $consulta->where(fn ($q) => $q->where("{$compra}.type", '<>', 'purchase_transfer')->orWhere("{$compra}.status", 'received')
            ->orWhereExists(fn ($s) => $s->select(DB::raw(1))->from('transactions as origem_da_entrada')
                ->whereColumn('origem_da_entrada.id', "{$compra}.transfer_parent_id")->where('origem_da_entrada.sub_status', self::MARCA)));
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, TransactionSellLine> linhas gravadas, na ordem fixa das variações */
    private function linhas(Transaction $saida)
    {
        return TransactionSellLine::where('transaction_id', $saida->id)->orderBy('variation_id')->orderBy('id')->get();
    }

    private function marcar(Transaction $saida, ?string $de, ?string $para): bool
    {
        $mudou = DB::table('transactions')->where('id', $saida->id)->where('business_id', $saida->business_id)->where('type', 'sell_transfer')
            ->where(fn ($q) => $de === null ? $q->whereNull('sub_status')->orWhere('sub_status', '<>', $para) : $q->where('sub_status', $de))
            ->update(['sub_status' => $para]) === 1;
        $saida->setAttribute('sub_status', $para)->syncOriginalAttribute('sub_status');

        return $mudou;
    }
}
