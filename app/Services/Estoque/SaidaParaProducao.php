<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\PurchaseLine;
use App\Services\Relatorios\CustoDoMaterialDaOs;
use App\Transaction;
use App\TransactionSellLine;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Tira do estoque o material usado na produção, pelo custo do lote que saiu. É a conta que morava no
 * `Producao\Services\ConsumoMaterialService` (US-PCP-021), agora também usada pela OS da gráfica (US-COMVIS-083):
 * uma só, nos dois caminhos.
 *
 * Uma transação `production_sell` por saída, com uma linha: o `mapPurchaseSell` amarra a linha ao lote pelo método da
 * empresa e o `decreaseProductQuantity` tira do saldo do local. Uma por saída porque `transaction_sell_lines` tem
 * `uk_tsl_dup_prevent (transaction_id, product_id, variation_id)`.
 *
 * Custo = Σ (quantidade de cada lote × `purchase_price_inc_tax`), 4 casas, DECIMAL do MySQL. O que saiu sem lote não tem
 * custo e volta em `sem_lote`. Quem chama abre a transação e confere empresa, produto e local. Tier 0: `$businessId`
 * em toda escrita.
 */
final class SaidaParaProducao
{
    public function __construct(private readonly ProductUtil $productUtil, private readonly TransactionUtil $transactionUtil) {}

    /**
     * @param  string  $quantidade  decimal com ponto, até 4 casas
     * @param  bool|null  $vendeSemEstoque  null = a regra da empresa; true = tira mesmo sem saldo (o material já foi gasto)
     * @return array{transaction_id: int, sell_line_id: int, custo: string, sem_lote: string}
     *
     * @throws \App\Exceptions\PurchaseSellMismatch a empresa não deixa sair sem saldo
     */
    public function tirar(int $businessId, int $localId, int $productId, int $variationId, string $quantidade, string $ref, int $userId, CarbonInterface $momento, ?int $loteId = null, ?bool $vendeSemEstoque = null): array
    {
        $saida = Transaction::create([
            'business_id' => $businessId, 'location_id' => $localId, 'type' => 'production_sell', 'sub_type' => CustoDoMaterialDaOs::SUB_TIPO, 'status' => 'final',
            'payment_status' => 'due', 'transaction_date' => $momento, 'ref_no' => $ref,
            'created_by' => $userId, 'final_total' => 0, 'total_before_tax' => 0, 'essentials_duration' => 0,
        ]);
        $linha = TransactionSellLine::create([
            'transaction_id' => $saida->id, 'product_id' => $productId, 'variation_id' => $variationId,
            'quantity' => $quantidade, 'unit_price_before_discount' => 0, 'unit_price' => 0, 'unit_price_inc_tax' => 0,
            'item_tax' => 0, 'line_discount_amount' => 0, 'lot_no_line_id' => $loteId,
        ]);

        $empresa = DB::table('business')->where('id', $businessId)->first(['accounting_method', 'pos_settings']);
        $pos = $empresa?->pos_settings;
        if ($vendeSemEstoque !== null) {
            $pos = json_encode(['allow_overselling' => $vendeSemEstoque ? 1 : 0] + (json_decode((string) $pos, true) ?: []));
        }
        $this->transactionUtil->mapPurchaseSell([
            'id' => $businessId, 'location_id' => $localId,
            'accounting_method' => $empresa?->accounting_method ?? 'fifo', 'pos_settings' => $pos,
        ], [$linha], 'production_purchase', false);
        $this->productUtil->decreaseProductQuantity($productId, $variationId, $localId, $quantidade);

        $lote = DB::table('transaction_sell_lines_purchase_lines as m')
            ->leftJoin('purchase_lines as pl', 'pl.id', '=', 'm.purchase_line_id')
            ->where('m.sell_line_id', $linha->id)
            ->selectRaw('ROUND(COALESCE(SUM(CASE WHEN m.purchase_line_id > 0 THEN m.quantity * pl.purchase_price_inc_tax ELSE 0 END), 0), 4) as custo')
            ->selectRaw('COALESCE(SUM(CASE WHEN m.purchase_line_id = 0 THEN m.quantity ELSE 0 END), 0) as sem_lote')
            ->first();
        $custo = self::quatroCasas((string) $lote->custo);

        // Preço unitário da linha = custo do lote ÷ quantidade, para o histórico de estoque mostrar o valor real.
        $unitario = self::quatroCasas((string) DB::selectOne('SELECT ROUND(? / ?, 4) AS u', [$custo, $quantidade])->u);
        DB::table('transaction_sell_lines')->where('id', $linha->id)
            ->update(['unit_price_before_discount' => $unitario, 'unit_price' => $unitario, 'unit_price_inc_tax' => $unitario]);
        DB::table('transactions')->where('business_id', $businessId)->where('id', $saida->id)
            ->update(['final_total' => $custo, 'total_before_tax' => $custo]);

        return ['transaction_id' => (int) $saida->id, 'sell_line_id' => (int) $linha->id, 'custo' => $custo, 'sem_lote' => self::quatroCasas((string) $lote->sem_lote)];
    }

    /**
     * Desfaz uma saída, uma vez só: a quantidade volta ao lote de onde saiu e ao saldo do local, e a saída vira rascunho.
     * Quem chama abre a transação. A segunda chamada não acha a saída final e é recusada.
     *
     * @throws \DomainException
     */
    public function devolver(int $businessId, int $transactionId): void
    {
        $saida = Transaction::query()->where('business_id', $businessId)->where('type', 'production_sell')->where('status', 'final')->whereKey($transactionId)->lockForUpdate()->first()
            ?? throw new \DomainException('A saída de estoque desta baixa não foi encontrada.');
        foreach (DB::table('transaction_sell_lines')->where('transaction_id', $saida->id)->get(['product_id', 'variation_id', 'quantity']) as $l) {
            $this->productUtil->updateProductQuantity((int) $saida->location_id, (int) $l->product_id, (int) $l->variation_id, (float) $l->quantity, 0, null, false);
        }
        $lotes = DB::table('transaction_sell_lines_purchase_lines as x')->join('transaction_sell_lines as l', 'l.id', '=', 'x.sell_line_id')->where('l.transaction_id', $saida->id)->lockForUpdate()->get(['x.id', 'x.purchase_line_id', 'x.quantity']);
        foreach ($lotes as $x) {
            PurchaseLine::query()->whereKey($x->purchase_line_id)->decrement('mfg_quantity_used', (float) $x->quantity);
        }
        DB::table('transaction_sell_lines_purchase_lines')->whereIn('id', $lotes->pluck('id'))->delete();
        $saida->forceFill(['status' => 'draft'])->save();
    }

    /** Decimal do MySQL com 4 casas, sem passar por float (regra mestre de valor). */
    public static function quatroCasas(string $valor): string
    {
        [$inteiro, $fracao] = array_pad(explode('.', trim($valor) === '' ? '0' : trim($valor), 2), 2, '');

        return ($inteiro === '' ? '0' : $inteiro).'.'.substr(str_pad($fracao, 4, '0'), 0, 4);
    }
}
