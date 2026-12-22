<?php

declare(strict_types=1);

namespace App\Domain\Fsm\SideEffects;

use App\Domain\Fsm\Contracts\SideEffectInterface;
use App\Domain\Fsm\Models\StockReservation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Marca reservas ACTIVE da transação como `released` (cancelamento OS).
 *
 * NÃO mexe em qty_available (reserva nunca foi consumida).
 * Idempotente: reservas terminais (consumed/released/expired) ignoradas.
 *
 * V2 BOM (US-INV-004): cascateamento automático via update WHERE — qualquer
 * reserva active da transaction (seja produto simples ou componente de kit
 * expandido por BomResolver em ReservarEstoque) é liberada. Sem mudança de
 * algoritmo necessária — single source of truth = stock_reservations.
 */
class LiberarReserva implements SideEffectInterface
{
    public function execute(Model $subject, array $payload = []): void
    {
        // Lote 3.1 Repair: id + tipo do sujeito — cancelar a OS N não solta a reserva da venda N.
        StockReservation::filtrarPorSujeito(StockReservation::query(), $subject)
            ->where('status', StockReservation::STATUS_ACTIVE)
            // US-PCP-031: a reserva de insumo de OS acaba com a OS (ReservaDeInsumoDaOs::liberar) ou com a
            // venda cancelada (ProducaoServiceProvider) — reabrir a venda para revisão não a solta.
            ->when(Schema::hasColumn('stock_reservations', 'pcp_ordem_id'), fn ($q) => $q->whereNull('pcp_ordem_id'))
            ->update(['status' => StockReservation::STATUS_RELEASED]);
    }
}
