<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Business;
use App\Events\StockAdjustmentCreatedOrModified;
use App\Events\StockTransferCreatedOrModified;
use App\Exceptions\PurchaseSellMismatch;
use App\PurchaseLine;
use App\Transaction;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;

/**
 * Transferência e perda feitas pelo próprio sistema, com os mesmos documentos das telas de Transferência e de Ajuste:
 * saldo, lote e histórico andam juntos. Quem usa: a falta da transferência, a peça vendida em outra loja e o pedido do
 * site que sai de uma loja.
 *
 * Tier 0: a empresa é sempre explícita. Roda dentro da transação de banco de quem chama.
 */
final class MovimentoEntreLojas
{
    public function __construct(private readonly ProductUtil $produtos, private readonly TransactionUtil $transacoes, private readonly LojaDoUsuario $lojas) {}

    /**
     * Leva as peças de uma loja para a outra agora (transferência concluída).
     *
     * @param  list<array{variation_id: int, quantidade: float}>  $itens
     */
    public function levar(int $biz, int $origem, int $destino, array $itens, string $nota, int $userId): Transaction
    {
        if ($origem === $destino || $itens === [] || ! $this->lojas->daEmpresa($biz, [$origem, $destino])) {
            throw new LojaException('Escolha duas lojas diferentes desta empresa e ao menos uma peça.');
        }
        $pecas = $this->conferirSaldo($biz, $origem, $itens, [$origem, $destino]);
        $total = 0.0;
        $saem = $entram = [];
        foreach ($itens as $i) {
            $p = $pecas[$i['variation_id']];
            $comum = ['product_id' => (int) $p->product_id, 'variation_id' => $i['variation_id'], 'quantity' => $i['quantidade'], 'item_tax' => 0];
            $saem[] = $comum + ['unit_price' => $p->custo, 'unit_price_before_discount' => $p->custo, 'unit_price_inc_tax' => $p->custo];
            $entram[] = $comum + ['purchase_price' => $p->custo, 'purchase_price_inc_tax' => $p->custo, 'pp_without_discount' => $p->custo];
            $total += round((float) $p->custo * $i['quantidade'], 4);
        }
        $cabeca = ['business_id' => $biz, 'transaction_date' => now()->format('Y-m-d H:i:s'), 'payment_status' => 'paid', 'total_before_tax' => $total,
            'final_total' => $total, 'shipping_charges' => 0, 'additional_notes' => $nota, 'created_by' => $userId,
            'ref_no' => $this->transacoes->generateReferenceNumber('stock_transfer', $this->transacoes->setAndGetReferenceCount('stock_transfer', $biz), $biz)];
        $saida = Transaction::create(['type' => 'sell_transfer', 'status' => 'final', 'location_id' => $origem] + $cabeca);
        $entrada = Transaction::create(['type' => 'purchase_transfer', 'status' => 'received', 'location_id' => $destino, 'transfer_parent_id' => $saida->id] + $cabeca);
        $saida->sell_lines()->createMany($saem);
        $entrada->purchase_lines()->createMany($entram);
        foreach ($itens as $i) {
            $this->produtos->decreaseProductQuantity($pecas[$i['variation_id']]->product_id, $i['variation_id'], $origem, $i['quantidade']);
            $this->produtos->updateProductQuantity($destino, $pecas[$i['variation_id']]->product_id, $i['variation_id'], $i['quantidade'], 0, null, false);
        }
        $this->produtos->adjustStockOverSelling($entrada); // @phpstan-ignore argument.type
        $this->casarLotes($biz, $origem, $saida->sell_lines()->get(), 'purchase');
        $this->transacoes->activityLog($saida, 'added');
        event(new StockTransferCreatedOrModified($saida, 'added'));

        return $saida;
    }

    /** Tira a peça do saldo como perda, com motivo: o mesmo ajuste da tela de Ajuste de estoque. */
    public function perder(int $biz, int $loja, int $variacao, float $quantidade, ?string $motivo, string $nota, int $userId): Transaction
    {
        $peca = $this->conferirSaldo($biz, $loja, [['variation_id' => $variacao, 'quantidade' => $quantidade]], [$loja])[$variacao];
        $ajuste = Transaction::create(['business_id' => $biz, 'location_id' => $loja, 'type' => 'stock_adjustment', 'adjustment_type' => 'abnormal',
            'transaction_date' => now()->format('Y-m-d H:i:s'), 'final_total' => round((float) $peca->custo * $quantidade, 4), 'total_amount_recovered' => 0,
            'motivo_do_ajuste' => $motivo, 'additional_notes' => $nota, 'created_by' => $userId,
            'ref_no' => $this->transacoes->generateReferenceNumber('stock_adjustment', $this->transacoes->setAndGetReferenceCount('stock_adjustment', $biz), $biz)]);
        $ajuste->stock_adjustment_lines()->create(['product_id' => $peca->product_id, 'variation_id' => $variacao, 'quantity' => $quantidade, 'unit_price' => $peca->custo]);
        $this->produtos->decreaseProductQuantity($peca->product_id, $variacao, $loja, $quantidade);
        $this->casarLotes($biz, $loja, $ajuste->stock_adjustment_lines()->get(), 'stock_adjustment');
        event(new StockAdjustmentCreatedOrModified($ajuste, 'added'));
        $this->transacoes->activityLog($ajuste, 'added', null, [], false);

        return $ajuste;
    }

    /**
     * Tira material do saldo para produzir (o tecido que vai para a facção): o mesmo documento de consumo da Fabricação.
     *
     * @param  list<array{variation_id: int, quantidade: float}>  $itens
     */
    public function consumir(int $biz, int $loja, array $itens, string $nota, int $userId): Transaction
    {
        $pecas = $this->conferirSaldo($biz, $loja, $itens, [$loja]);
        $total = round(array_sum(array_map(fn (array $i) => (float) $pecas[$i['variation_id']]->custo * $i['quantidade'], $itens)), 4);
        $consumo = Transaction::create(['business_id' => $biz, 'location_id' => $loja, 'type' => 'production_sell', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now()->format('Y-m-d H:i:s'),
            'total_before_tax' => $total, 'final_total' => $total, 'additional_notes' => $nota, 'created_by' => $userId]);
        $consumo->sell_lines()->createMany(array_map(fn (array $i) => ['product_id' => (int) $pecas[$i['variation_id']]->product_id, 'variation_id' => $i['variation_id'], 'quantity' => $i['quantidade'], 'item_tax' => 0,
            'unit_price' => $pecas[$i['variation_id']]->custo, 'unit_price_before_discount' => $pecas[$i['variation_id']]->custo, 'unit_price_inc_tax' => $pecas[$i['variation_id']]->custo], $itens));
        foreach ($itens as $i) {
            $this->produtos->decreaseProductQuantity($pecas[$i['variation_id']]->product_id, $i['variation_id'], $loja, $i['quantidade']);
        }
        $this->casarLotes($biz, $loja, $consumo->sell_lines()->get(), 'production_purchase');
        $this->transacoes->activityLog($consumo, 'added');

        return $consumo;
    }

    /** O que o material consumido custou, pelo lote de onde saiu. @return array<int, float> variação => valor */
    public function custoDosLotes(int $consumoId): array
    {
        return DB::table('transaction_sell_lines as l')->join('transaction_sell_lines_purchase_lines as m', 'm.sell_line_id', '=', 'l.id')->join('purchase_lines as c', 'c.id', '=', 'm.purchase_line_id')
            ->where('l.transaction_id', $consumoId)->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(m.quantity * c.purchase_price_inc_tax) as valor')->pluck('valor', 'l.variation_id')->map(fn ($v) => (float) $v)->all();
    }

    /** O material volta para o saldo e para o mesmo lote, e o documento do consumo sai. */
    public function desfazerConsumo(int $biz, int $consumoId): void
    {
        $consumo = Transaction::query()->where('business_id', $biz)->where('type', 'production_sell')->lockForUpdate()->findOrFail($consumoId);
        foreach ($consumo->sell_lines()->get() as $l) {
            foreach (DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $l->id)->get(['purchase_line_id', 'quantity']) as $m) {
                DB::table('purchase_lines')->where('id', $m->purchase_line_id)->update(['mfg_quantity_used' => DB::raw('mfg_quantity_used - '.(float) $m->quantity)]);
            }
            DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $l->id)->delete();
            $this->produtos->updateProductQuantity($consumo->location_id, $l->product_id, $l->variation_id, $l->quantity, 0, null, false);
        }
        $this->transacoes->activityLog($consumo, 'deleted');
        $consumo->delete();
    }

    public function metodoContabil(int $biz): string
    {
        return (string) (Business::query()->whereKey($biz)->value('accounting_method') ?: 'fifo');
    }

    /**
     * Trava os saldos e recusa o que a loja não tem: peça que não está na prateleira não sai, mesmo na empresa que vende
     * sem estoque.
     *
     * @param  list<array{variation_id: int, quantidade: float}>  $itens
     * @param  list<int>  $travar
     * @return array<int, object{variation_id: int, product_id: int, name: string, custo: float|string}>
     */
    private function conferirSaldo(int $biz, int $loja, array $itens, array $travar): array
    {
        $pedidas = [];
        foreach ($itens as $i) {
            if ($i['quantidade'] <= 0) {
                throw new LojaException('A quantidade tem de ser maior que zero.');
            }
            $pedidas[$i['variation_id']] = round(($pedidas[$i['variation_id']] ?? 0.0) + $i['quantidade'], 4);
        }
        ksort($pedidas);
        $this->produtos->travarSaldos(array_keys($pedidas), $travar);
        $pecas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->where('p.enable_stock', 1)
            ->where('p.type', '<>', 'combo')->whereIn('v.id', array_keys($pedidas))->get(['v.id as variation_id', 'p.id as product_id', 'p.name', 'v.dpp_inc_tax as custo'])->keyBy('variation_id')->all();
        $saldos = DB::table('variation_location_details')->where('location_id', $loja)->whereIn('variation_id', array_keys($pedidas))
            ->groupBy('variation_id')->selectRaw('variation_id, SUM(qty_available) as q')->pluck('q', 'variation_id');
        foreach ($pedidas as $variacao => $q) {
            if (! isset($pecas[$variacao])) {
                throw new LojaException('Esta peça não controla estoque ou não é desta empresa.');
            }
            if ((float) ($saldos[$variacao] ?? 0) + 0.00001 < $q) {
                throw new LojaException(sprintf('%s: a loja tem %s e o pedido é de %s.', $pecas[$variacao]->name, self::qtd((float) ($saldos[$variacao] ?? 0)), self::qtd($q)));
            }
        }

        return $pecas; // @phpstan-ignore return.type (stdClass do Query Builder)
    }

    private function casarLotes(int $biz, int $loja, mixed $linhas, string $tipo): void
    {
        try {
            $this->transacoes->mapPurchaseSell(['id' => $biz, 'accounting_method' => $this->metodoContabil($biz), 'location_id' => $loja,
                'pos_settings' => DB::table('business')->where('id', $biz)->value('pos_settings')], $linhas, $tipo);
        } catch (PurchaseSellMismatch) {
            throw new LojaException('O saldo desta peça não fecha com as compras dela nesta loja. Confira a peça na conferência de estoque antes de tentar de novo.');
        }
    }

    public static function qtd(float $q): string
    {
        return rtrim(rtrim(number_format($q, 4, ',', '.'), '0'), ',');
    }
}
