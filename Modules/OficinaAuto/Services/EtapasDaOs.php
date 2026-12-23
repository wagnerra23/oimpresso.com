<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Domain\Fsm\Models\SaleProcessStage;
use App\Scopes\ScopeByBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Entities\ServiceOrder;

/**
 * Onde a OS está no fluxo, para os passos do detalhe. Só leitura: quem muda etapa é o
 * ExecuteStageActionService.
 */
class EtapasDaOs
{
    /**
     * OS que ainda não entrou no fluxo aparece na etapa inicial, como no Pátio.
     *
     * @return array{
     *   atual: array{key:string, name:string, final:bool}|null,
     *   etapas: list<array{key:string, name:string, situacao:'feita'|'atual'|'pendente'}>
     * }
     */
    public function de(ServiceOrder $order): array
    {
        if (! Schema::hasColumn('service_orders', 'current_stage_id')) {
            return ['atual' => null, 'etapas' => []];
        }

        $daEmpresa = fn (?string $processo = null): Builder => SaleProcessStage::query()
            ->whereHas('process', function ($p) use ($order, $processo) {
                $p->withoutGlobalScope(ScopeByBusiness::class) // SUPERADMIN: troca o escopo pelo business_id explícito
                    ->where('business_id', $order->business_id)
                    ->when($processo !== null, fn ($q) => $q->where('key', $processo));
            });

        $stageId = $order->getAttribute('current_stage_id');
        $atual = ($stageId !== null ? $daEmpresa()->whereKey($stageId)->first() : null)
            ?? $daEmpresa('oficina_mecanica_os')->where('is_initial', true)->first();
        if ($atual === null) {
            return ['atual' => null, 'etapas' => []];
        }

        // O caminho vai até a primeira etapa final; o que vem depois é desvio (cancelada, garantia).
        $todas = SaleProcessStage::query()->where('process_id', $atual->process_id)->orderBy('sort_order')->get();
        $caminho = $todas->takeUntil(fn (SaleProcessStage $s) => (bool) $s->is_terminal)->values();
        $chegada = $todas->first(fn (SaleProcessStage $s) => (bool) $s->is_terminal);
        $posicao = $chegada !== null && $chegada->id === $atual->id
            ? $caminho->count()
            : $caminho->search(fn (SaleProcessStage $s) => $s->id === $atual->id);

        return [
            'atual'  => ['key' => (string) $atual->key, 'name' => (string) $atual->name, 'final' => (bool) $atual->is_terminal],
            'etapas' => array_values($caminho->map(fn (SaleProcessStage $s, int $i) => [
                'key'      => (string) $s->key,
                'name'     => (string) $s->name,
                'situacao' => match (true) {
                    $posicao === false, $i > $posicao => 'pendente',
                    $i === $posicao                   => 'atual',
                    default                           => 'feita',
                },
            ])->all()),
        ];
    }
}
