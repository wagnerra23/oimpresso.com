<?php

declare(strict_types=1);

namespace Modules\Forja\Jobs\Motor;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhadorLongo;

/**
 * Trabalho longo do gerente em segundo plano (US-FORJA-017): roda os passos do trabalho pelo
 * {@see TrabalhadorLongo} até parar no dono, num limite ou no fim.
 *
 * Multi-tenant Tier 0 (ADR 0093): `businessId` no construtor, nunca `session()`; o trabalhador só
 * acha o trabalho com o mesmo `business_id`, e roda com a empresa no contexto (`ContextoEmpresa::comEmpresa`). Uma tentativa só: se morrer no meio, a rodada do
 * gerente (15 em 15 minutos) põe na fila de novo até o limite de tempo, e aí para com o motivo.
 * Fila própria (`projectmgmt.motor.trabalho_longo_fila`, padrão `forja-motor`), com worker no Kernel.
 */
class TrabalhoLongoJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(
        public readonly int $businessId,
        public readonly int $trabalhoId,
    ) {
        $this->timeout = TrabalhadorLongo::maxMinutos() * 60 + 60;
    }

    public function handle(TrabalhadorLongo $trabalhador, ContextoEmpresa $contexto): void
    {
        if ($this->businessId <= 0) {
            return;
        }
        // Fila não tem sessão: a empresa vai no contexto (ADR 0453), além do filtro explícito.
        $contexto->comEmpresa($this->businessId, fn () => $trabalhador->executar($this->businessId, $this->trabalhoId));
    }
}
