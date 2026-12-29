<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Domain\Fsm\Models\StockReservation;
use App\VariationLocationDetails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Devolve ao saldo o que a produção baixou pela reserva da venda (ação "Concluir produção",
 * `ConsumirEstoque`). A reserva passa de `consumed` a `released`, então chamar de novo não repete.
 *
 * Regra do [W] de 2026-11-26: estoque reservado não é baixado de novo. Quem usa:
 *  - a venda que vira final: a baixa do núcleo é a única (UC-EST-25);
 *  - o cancelamento da venda ({@see CancelamentoDaVenda});
 *  - a OS de assistência, com o tipo dela em `$tipo` ({@see \App\Domain\Fsm\SideEffects\LiberarReserva});
 *  - a venda da OS, que deixa baixado o que ficou fora dela ({@see ReservaDaOsNaVenda}).
 *
 * Roda na transação de quem chama. Tier 0 (ADR 0093): sempre pela empresa informada.
 */
final class ReservaConsumidaDaVenda
{
    /**
     * @param  string|null  $tipo  `subject_type` do dono da reserva; nulo = venda
     * @param  array<int, float>  $manter  variação => quantidade que continua baixada; vazio devolve tudo
     * @return int quantas reservas voltaram ao saldo
     */
    public function devolver(int $businessId, int $transactionId, ?string $tipo = null, array $manter = []): int
    {
        if (! Schema::hasTable('stock_reservations')) {
            return 0;
        }
        $q = DB::table('stock_reservations')
            ->where('business_id', $businessId)->where('transaction_id', $transactionId)->where('status', 'consumed');
        if (Schema::hasColumn('stock_reservations', 'pcp_ordem_id')) {
            $q->whereNull('pcp_ordem_id'); // insumo da OS é baixado pelo apontamento, não pela reserva
        }
        if (StockReservation::temTipoDoSujeito()) {
            // só reserva do mesmo dono: venda, OS e ordem de produção com o mesmo id não se misturam (lote 3.1 Repair)
            $tipo === null ? $q->whereNull('subject_type') : $q->where('subject_type', $tipo);
        } elseif ($tipo !== null) {
            return 0; // sem a coluna não dá para saber de quem é a reserva
        }
        $n = 0;
        foreach ($q->orderBy('id')->lockForUpdate()->get() as $r) {
            $fica = min((float) $r->qty_reserved, $manter[(int) $r->variation_id] ?? 0.0);
            $volta = round((float) $r->qty_reserved - $fica, 4);
            if ($fica > 0) {
                $manter[(int) $r->variation_id] -= $fica;
            }
            if ($volta <= 0) {
                continue;
            }
            $enable = DB::table('products')->where('id', $r->product_id)->value('enable_stock');
            if ($enable !== null && (int) $enable === 1) {
                $vld = VariationLocationDetails::where('variation_id', $r->variation_id)->where('location_id', $r->location_id)->lockForUpdate()->first();
                if ($vld !== null) {
                    $vld->qty_available = (float) $vld->qty_available + $volta;
                    $vld->save(); // trilha inventory.stock (INV-1)
                }
            }
            if ($fica > 0) {
                // Volta parcial: a reserva se divide, e a soma das duas linhas continua a que saiu.
                DB::table('stock_reservations')->insert(['qty_reserved' => $volta, 'status' => 'released', 'updated_at' => now()] + array_diff_key((array) $r, ['id' => 1]));
                DB::table('stock_reservations')->where('id', $r->id)->update(['qty_reserved' => $fica, 'updated_at' => now()]);
            } else {
                DB::table('stock_reservations')->where('id', $r->id)->update(['status' => 'released', 'updated_at' => now()]);
            }
            $n++;
        }

        return $n;
    }
}
