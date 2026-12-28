<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Domain\Fsm\Models\SaleStageHistory;
use App\Domain\Fsm\Support\FsmAuthorizationFlag;
use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/** Move a OS para uma etapa sem ação no processo (reabrir, encerrar), com a mesma trilha da execução normal. */
final class EtapaDaOs
{
    public function chave(ServiceOrder $os): ?string
    {
        return $os->current_stage_id === null ? null
            : DB::table('sale_process_stages')->where('id', $os->current_stage_id)->value('key');
    }

    public function mover(ServiceOrder $os, string $chave, string $motivo): void
    {
        $de = $os->current_stage_id;
        if ($de === null) {
            return; // OS fora do processo: só a situação muda
        }
        $destino = DB::table('sale_process_stages as s')
            ->join('sale_process_stages as a', 'a.process_id', '=', 's.process_id')
            ->join('sale_processes as p', 'p.id', '=', 's.process_id')
            ->where('p.business_id', $os->business_id)->where('a.id', $de)->where('s.key', $chave)->value('s.id');
        if ($destino === null) {
            throw new RegraDaOficina("O processo desta OS não tem a etapa \"{$chave}\".");
        }
        FsmAuthorizationFlag::mark($os::class, $os->getKey());
        $os->current_stage_id = (int) $destino;
        $os->save();
        SaleStageHistory::withoutGlobalScope(ScopeByBusiness::class)->create([
            'business_id' => (int) $os->business_id, 'transaction_id' => (int) $os->id, 'action_id' => null,
            'from_stage_id' => $de, 'to_stage_id' => (int) $destino, 'user_id' => auth()->id(),
            'payload_snapshot' => ['ator' => 'oficina', 'subject_type' => ServiceOrder::class, 'service_order_id' => (int) $os->id, 'motivo' => $motivo],
            'executed_at' => now(),
        ]);
    }
}
