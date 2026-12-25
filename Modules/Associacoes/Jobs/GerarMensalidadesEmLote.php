<?php

declare(strict_types=1);

namespace Modules\Associacoes\Jobs;

use DomainException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\MensalidadesDaAssociada;

/** Um lote da geração do mês. Repetir não duplica: {@see MensalidadesDaAssociada::gerar()} é uma por mês e trava por pessoa. */
class GerarMensalidadesEmLote implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** @param  list<int>  $ids */
    public function __construct(public int $businessId, public array $ids) {}

    /** @return array{geradas: int, ja_tinham: int, suspensas: int, recusas: array<string, int>} */
    public function handle(MensalidadesDaAssociada $m): array
    {
        $r = ['geradas' => 0, 'ja_tinham' => 0, 'suspensas' => 0, 'recusas' => []];
        // SUPERADMIN: na fila não há sessão; a empresa vai no pedido e filtra a consulta.
        foreach (Associada::withoutGlobalScopes()->where('business_id', $this->businessId)->whereIn('id', $this->ids)->where('situacao', 'ativa')->orderBy('id')->get() as $a) {
            try {
                $g = $m->gerar($a);
                $r['geradas'] += $g['novos'] > 0 ? 1 : 0;
                $r['ja_tinham'] += $g['novos'] === 0 && $g['titulos'] > 0 ? 1 : 0;
            } catch (DomainException $e) {
                if (in_array($e->getMessage(), [MensalidadesDaAssociada::AVISO_SUSPENSA, MensalidadesDaAssociada::AVISO_ISENTA], true)) {
                    $r['suspensas'] += $e->getMessage() === MensalidadesDaAssociada::AVISO_SUSPENSA ? 1 : 0;

                    continue;
                }
                $r['recusas'][$e->getMessage()] = ($r['recusas'][$e->getMessage()] ?? 0) + 1;
            }
        }
        if ($r['recusas'] !== []) {
            Log::warning('associacoes.mensalidade.lote', ['business_id' => $this->businessId, 'recusas' => array_sum($r['recusas'])]);
        }

        return $r;
    }
}
