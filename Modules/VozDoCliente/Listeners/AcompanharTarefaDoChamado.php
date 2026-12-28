<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Listeners;

use App\User;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\VozDoCliente\Services\TriarChamado;
use Throwable;

/**
 * O chamado acompanha a tarefa dele: recusada volta para a Entrada, concluída fecha (ADR 0507).
 *
 * Ouve `eloquent.updated` da tarefa, o ponto por onde passam a mesa, o quadro e o MCP. Roda depois
 * do commit: uma falha aqui é registrada e não desfaz a decisão tomada na Forja.
 */
final class AcompanharTarefaDoChamado implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly TriarChamado $triagem) {}

    public function handle(McpTask $tarefa): void
    {
        if (! $tarefa->wasChanged('status')) {
            return;
        }

        if (! str_starts_with((string) $tarefa->task_id, TriarChamado::PROJETO . '-')) {
            return;
        }

        try {
            $campos = is_array($tarefa->custom_fields) ? $tarefa->custom_fields : [];
            $quem = auth()->user();
            $motivo = trim((string) ($campos[McpTask::REFUSAL_REASON_KEY] ?? ''));
            // Concluir pela tela passa por várias situações de uma vez; o que vale é onde ela parou.
            $situacao = (string) (McpTask::where('task_id', $tarefa->task_id)->value('status') ?? $tarefa->status);
            $this->triagem->acompanhar(
                $tarefa->task_id, $situacao, $motivo ?: null, $quem instanceof User ? $quem : null
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
