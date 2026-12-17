<?php

declare(strict_types=1);

namespace Modules\Forja\Jobs\Motor;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\Receitas\MudarArtefatoReceita;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;

/**
 * "Pedir uma mudança" num artefato em segundo plano (UC-JUNICA-61): anda a tarefa
 * {@see MudarArtefatoReceita} logo depois do pedido, sem esperar a rodada do gerente.
 *
 * Multi-tenant Tier 0 (ADR 0093): `businessId` no construtor, nunca `session()`; só acha a tarefa
 * com o mesmo `business_id` e roda com a empresa no contexto. Uma tentativa só: se morrer, a rodada
 * do gerente (15 em 15 minutos) anda a tarefa.
 */
class MudarArtefatoJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly int $businessId,
        public readonly int $trabalhoId,
    ) {}

    public function handle(TrabalhosDoGerente $trabalhos, ContextoEmpresa $contexto): void
    {
        if ($this->businessId <= 0) {
            return;
        }
        $contexto->comEmpresa($this->businessId, function () use ($trabalhos): void {
            $t = Trabalho::query()->where('business_id', $this->businessId)->whereKey($this->trabalhoId)
                ->where('tipo', MudarArtefatoReceita::TIPO)->first();
            if ($t !== null) {
                $trabalhos->avancar($t, CarbonImmutable::now());
            }
        });
    }
}
