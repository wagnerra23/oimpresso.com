<?php

declare(strict_types=1);

namespace Modules\Forja\Listeners;

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Modules\Forja\Services\Desenvolvimento\RegrasProntas;
use Modules\Jana\Entities\Mcp\McpTask;
use Throwable;

/**
 * Ouve `eloquent.updated` da tarefa, o ponto por onde passam a tela, o quadro, o Claude e o GitHub.
 * Roda depois do commit: uma regra que falha é registrada e não desfaz a mudança da pessoa.
 */
final class AplicarRegrasDaEquipe implements ShouldHandleEventsAfterCommit
{
    public function handle(McpTask $tarefa): void
    {
        if (! $tarefa->wasChanged('status') || ! Recursos::ligado('regras_prontas')) {
            return;
        }
        try {
            app(RegrasProntas::class)->aplicar($tarefa);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
