<?php

declare(strict_types=1);

namespace App\Observers;

use App\Domain\Fsm\Models\StockReservation;
use App\Domain\Fsm\SideEffects\LiberarReserva;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;

/**
 * Encerra a reserva da venda quando a saída é efetivada (decisão [W] 2026-11-26).
 *
 * Regra do [W]: estoque reservado não é baixado de novo. Quando a saída é efetivada, a
 * quantidade sai do saldo reservado e baixa uma vez só do estoque total.
 *
 * - A baixa do estoque total é a do núcleo: a venda que vira `final` já baixa o saldo
 *   (`decreaseProductQuantity`). Este observer não mexe em `qty_available`.
 * - O que ele faz é tirar a quantidade do saldo reservado: as reservas ativas da venda deixam
 *   de ser ativas. Sem isso, a quantidade seguiria como "comprometido" (Necessidade de compra,
 *   lista de Produtos) até a reserva vencer, contada duas vezes.
 * - Usa `released`, não `consumed`: `consumed` significa "a baixa foi feita pela reserva", e o
 *   cancelamento da venda devolve ao saldo a reserva consumida (CancelamentoDaVenda). Marcar
 *   `consumed` aqui faria o cancelamento devolver duas vezes (a linha da venda e a reserva).
 * - Venda cancelada ou excluída antes de finalizar também libera a reserva.
 * - Reserva de insumo de OS (`pcp_ordem_id`) fica de fora: é baixada pelo apontamento da OS.
 *
 * - Venda final de uma OS de assistência (`repair_job_sheet_id`) encerra a reserva da OS: a ativa é
 *   solta e a já baixada volta ao saldo, porque a baixa da venda é a única (UC-JSP-12).
 *
 * O encerramento da reserva da venda nunca propaga erro: falha aqui não pode travar a venda. A
 * reserva que sobrar vence pelo ExpireStaleReservationsJob. O da OS propaga: engolir o erro deixaria
 * a peça baixada duas vezes.
 */
final class ReservaDaVendaObserver
{
    public function created(Transaction $tx): void
    {
        $this->encerrarDaOs($tx);
    }

    public function updated(Transaction $tx): void
    {
        // O PDV grava a venda e só depois o vínculo com a OS (Repair DataController::after_sale_saved).
        if ($tx->wasChanged(['status', 'repair_job_sheet_id'])) {
            $this->encerrarDaOs($tx);
        }
        if ($tx->type !== 'sell' || ! $tx->wasChanged('status')) {
            return;
        }
        if (in_array((string) $tx->getAttribute('status'), ['final', 'cancelled'], true)) {
            $this->encerrar($tx);
        }
        if ((string) $tx->getAttribute('status') === 'cancelled') {
            app(\App\Services\Loja\SeparacaoDaLoja::class)->vendaDesfeita($tx); // UC-VLOJ-411
            \App\Services\Loja\PixNoCaixa::soltar((int) $tx->business_id, (int) $tx->id, true); // UC-VLOJ-541
        }
    }

    public function deleted(Transaction $tx): void
    {
        if ($tx->type === 'sell') {
            $this->encerrar($tx);
            app(\App\Services\Loja\SeparacaoDaLoja::class)->vendaDesfeita($tx); // UC-VLOJ-411
            \App\Services\Loja\PixNoCaixa::soltar((int) $tx->business_id, (int) $tx->id, true); // UC-VLOJ-541
        }
    }

    private function encerrarDaOs(Transaction $tx): void
    {
        $osId = (int) $tx->getAttribute('repair_job_sheet_id');
        if ($osId === 0 || $tx->type !== 'sell' || (string) $tx->getAttribute('status') !== 'final' || ! Schema::hasTable('stock_reservations')) {
            return;
        }
        $os = JobSheet::where('business_id', (int) $tx->business_id)->find($osId);
        if ($os !== null) {
            DB::transaction(fn () => app(LiberarReserva::class)->execute($os));
        }
    }

    private function encerrar(Transaction $tx): void
    {
        try {
            if (! Schema::hasTable('stock_reservations')) {
                return;
            }
            $q = DB::table('stock_reservations')
                ->where('business_id', (int) $tx->business_id)
                ->where('transaction_id', (int) $tx->id)
                ->where('status', StockReservation::STATUS_ACTIVE);
            if (Schema::hasColumn('stock_reservations', 'pcp_ordem_id')) {
                $q->whereNull('pcp_ordem_id');
            }
            if (StockReservation::temTipoDoSujeito()) {
                $q->whereNull('subject_type'); // só reserva de venda: OS e ordem de produção com o mesmo id ficam (lote 3.1 Repair)
            }
            $q->update(['status' => StockReservation::STATUS_RELEASED, 'updated_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
