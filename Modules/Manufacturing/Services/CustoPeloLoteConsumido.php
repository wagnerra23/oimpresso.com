<?php

declare(strict_types=1);

namespace Modules\Manufacturing\Services;

use App\PurchaseLine;
use App\Transaction;
use App\TransactionSellLine;
use Illuminate\Support\Facades\DB;

/**
 * Custo da ordem de fabricação pelo que foi pago nos lotes que ela consumiu (US-ESTOQUE-007, UC-EST-46).
 *
 * Conta, com os insumos já casados com os lotes (`mapPurchaseSell`):
 *   insumo   = Σ (quantidade do lote × custo com imposto do lote), e o que saiu sem lote fica no custo da linha
 *   extra    = o custo extra da ordem: fixo, por unidade produzida ou porcentagem dos insumos
 *   unitário = (Σ insumos + extra) ÷ quantidade boa
 * Como o semiacabado também é um lote, o custo do nível de baixo sobe sozinho.
 *
 * `apurar` só lê (serve de prévia); `aplicar` grava na ordem, no consumo e no lote do produto pronto.
 */
final class CustoPeloLoteConsumido
{
    /**
     * @return array{linhas: array<int, float>, total: float, unitario: float, quantidade: float}
     *                                                                                             linhas: id da linha de consumo → custo unitário
     */
    public function apurar(int $businessId, Transaction $ordem): array
    {
        $consumo = TransactionSellLine::whereIn('transaction_id', Transaction::where('business_id', $businessId)
            ->where('type', 'production_sell')->where('mfg_parent_production_purchase_id', $ordem->id)->select('id'))->get();
        $lotes = DB::table('transaction_sell_lines_purchase_lines as m')->join('purchase_lines as l', 'l.id', '=', 'm.purchase_line_id')
            ->whereIn('m.sell_line_id', $consumo->pluck('id'))
            ->groupBy('m.sell_line_id')
            ->selectRaw('m.sell_line_id, SUM(m.quantity) as qtd, SUM(m.quantity * l.purchase_price_inc_tax) as valor')
            ->get()->keyBy('sell_line_id');

        $linhas = [];
        $insumos = 0.0;
        foreach ($consumo as $linha) {
            $qtd = (float) $linha->quantity;
            $lote = $lotes[$linha->id] ?? null;
            $valor = (float) ($lote->valor ?? 0) + max(0.0, $qtd - (float) ($lote->qtd ?? 0)) * (float) $linha->unit_price_inc_tax;
            $linhas[(int) $linha->id] = $qtd > 0 ? $valor / $qtd : (float) $linha->unit_price_inc_tax;
            $insumos += $valor;
        }

        $boas = (float) PurchaseLine::where('transaction_id', $ordem->id)->sum('quantity');
        $total = $insumos + self::extra($ordem, $insumos, $boas);

        return ['linhas' => $linhas, 'total' => $total, 'unitario' => $boas > 0 ? $total / $boas : 0.0, 'quantidade' => $boas];
    }

    /** O custo extra da ordem: porcentagem dos insumos, valor por unidade produzida (com as perdidas) ou valor fixo. */
    public static function extra(Transaction $ordem, float $insumos, float $boas): float
    {
        $custo = (float) $ordem->getAttribute('mfg_production_cost');

        return match ($ordem->getAttribute('mfg_production_cost_type')) {
            'percentage' => $insumos * $custo / 100,
            'per_unit' => $custo * ($boas + (float) $ordem->getAttribute('mfg_wasted_units')),
            default => $custo,
        };
    }

    /** Dentro da transação de banco da ordem, depois de casar os insumos com os lotes. */
    public function aplicar(int $businessId, Transaction $ordem): void
    {
        $custo = $this->apurar($businessId, $ordem);
        if ($custo['quantidade'] <= 0 || $custo['linhas'] === []) {
            return;
        }
        foreach ($custo['linhas'] as $linhaId => $unitario) {
            TransactionSellLine::whereKey($linhaId)->update(['unit_price' => $unitario, 'unit_price_before_discount' => $unitario, 'unit_price_inc_tax' => $unitario]);
        }
        PurchaseLine::where('transaction_id', $ordem->id)->update([
            'pp_without_discount' => $custo['unitario'], 'purchase_price' => $custo['unitario'], 'purchase_price_inc_tax' => $custo['unitario'],
        ]);
        $ordem->update(['final_total' => $custo['total']]);
        Transaction::where('business_id', $businessId)->where('type', 'production_sell')
            ->where('mfg_parent_production_purchase_id', $ordem->id)->update(['final_total' => $custo['total']]);
    }
}
