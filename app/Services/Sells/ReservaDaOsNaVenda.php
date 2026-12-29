<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Contracts\Assistencia\OrdemDeAssistencia;
use App\Domain\Fsm\Models\StockReservation;
use App\Domain\Fsm\SideEffects\LiberarReserva;
use App\Domain\Fsm\SideEffects\ReservarEstoque;
use App\Services\Suprimentos\SeriesDaOs;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A venda final de uma OS de assistência acerta a reserva da OS (UC-JSP-12): a ativa é solta, e o que
 * "Concluir execução" já baixou volta ao saldo só na parte que a venda baixou. A peça que ficou fora da
 * venda está no aparelho e continua baixada.
 *
 * Chamar com as linhas da venda já gravadas. Repetir não devolve de novo: a conta é "o que a OS usa menos
 * o que as vendas ativas dela baixaram", e não "o que esta chamada baixou".
 *
 * TRAVA: quem mexe no estoque da OS trava primeiro a linha da OS e só depois o saldo. É a ordem do
 * `ExecuteStageActionService` (concluir, cancelar) e a da venda ({@see travar}, logo ao abrir a transação).
 * Com a mesma primeira trava, o segundo espera sem segurar nada que o primeiro precise. Se a venda baixasse
 * o saldo antes de travar a OS, um esperaria o saldo e o outro a OS.
 *
 * Tier 0 (ADR 0093): sempre pela empresa da venda.
 */
final class ReservaDaOsNaVenda
{
    /** Primeira linha da transação da venda, antes de qualquer leitura ou baixa. Venda sem OS não trava nada. */
    public function travar(int $businessId, mixed ...$osIds): void
    {
        $ids = array_unique(array_filter(array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $osIds)));
        sort($ids);
        foreach ($ids as $id) {
            DB::table('repair_job_sheets')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->value('id');
        }
    }

    /**
     * As OS que a edição da venda precisa travar. Venda já final, com a mesma OS e sem reserva em aberto, não
     * trava: não há o que acertar, e quem reabre a OS segura a OS e espera a vez da venda, que a edição já tem.
     *
     * @return list<mixed>
     */
    public function osDaEdicao(Transaction $antes, mixed $osNova): array
    {
        $osAtual = (int) $antes->getAttribute('repair_job_sheet_id');
        $mesma = empty($osNova) || (is_numeric($osNova) && (int) $osNova === $osAtual);
        if ($mesma && (string) $antes->getAttribute('status') === 'final' && ! $this->temReservaAberta((int) $antes->business_id, $osAtual)) {
            return [];
        }

        return [$osAtual, $osNova];
    }

    private function temReservaAberta(int $businessId, int $osId): bool
    {
        return $osId > 0 && app()->bound(OrdemDeAssistencia::class) && Schema::hasTable('stock_reservations') && StockReservation::temTipoDoSujeito()
            && DB::table('stock_reservations')->where('business_id', $businessId)->where('transaction_id', $osId)
                ->where('subject_type', StockReservation::tipoDoSujeito(app(OrdemDeAssistencia::class)))
                ->whereIn('status', [StockReservation::STATUS_ACTIVE, StockReservation::STATUS_CONSUMED])->exists();
    }

    public function encerrar(Transaction $venda): void
    {
        $osId = (int) $venda->getAttribute('repair_job_sheet_id');
        if ($osId === 0 || $venda->type !== 'sell' || (string) $venda->getAttribute('status') !== 'final') {
            return;
        }
        app(SeriesDaOs::class)->vender($venda); // UC-SUPRI-180: a peça com número sai vendida, com ou sem reserva
        if (! $this->temReservaAberta((int) $venda->business_id, $osId)) {
            return;
        }

        DB::transaction(function () use ($venda, $osId): void {
            $empresa = (int) $venda->business_id;
            $this->travar($empresa, $osId);
            $os = app(OrdemDeAssistencia::class)->newQuery()->where('business_id', $empresa)->find($osId);
            if (! $os instanceof OrdemDeAssistencia) {
                return;
            }
            app(LiberarReserva::class)->soltarAtivas($os);
            app(ReservaConsumidaDaVenda::class)->devolver(
                $empresa, $osId, StockReservation::tipoDoSujeito($os), app(ReservarEstoque::class)->foraDaVenda($os),
            );
        });
    }
}
