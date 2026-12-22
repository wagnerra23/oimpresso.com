<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Listeners;

use App\User;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\VozDoCliente\Services\TriarChamado;
use Throwable;

/**
 * Recusar ou cancelar na Forja uma tarefa nascida de chamado devolve o chamado para a fila.
 *
 * Ouve `eloquent.updated` da tarefa, o ponto por onde passam a mesa, o quadro e o MCP. Roda depois
 * do commit: uma falha aqui é registrada e não desfaz a decisão tomada na Forja.
 */
final class DevolverChamadoDaTarefaCancelada implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly TriarChamado $triagem) {}

    public function handle(McpTask $tarefa): void
    {
        if ($tarefa->status !== 'cancelled' || ! $tarefa->wasChanged('status')) {
            return;
        }

        if (! str_starts_with((string) $tarefa->task_id, TriarChamado::PROJETO . '-')) {
            return;
        }

        try {
            $campos = is_array($tarefa->custom_fields) ? $tarefa->custom_fields : [];
            $quem = auth()->user();
            $motivo = trim((string) ($campos[McpTask::REFUSAL_REASON_KEY] ?? ''));
            $this->triagem->devolver($tarefa->task_id, $motivo ?: null, $quem instanceof User ? $quem : null);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
