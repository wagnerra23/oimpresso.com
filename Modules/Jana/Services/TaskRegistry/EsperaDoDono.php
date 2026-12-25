<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Jana\Entities\Mcp\McpTask;

/** Tarefa que espera a decisão do dono, e tarefa que nasceu de um chamado de cliente (ADR 0507 e 0509). */
final class EsperaDoDono
{
    /** Projeto das tarefas que nasceram de um chamado de cliente. */
    public const PROJETO_CHAMADO = 'CHAM';

    public const AVISO = 'Esta tarefa espera a decisão do dono da plataforma.';

    /** Terminar esta tarefa responde a um cliente. */
    public static function ehDeChamado(McpTask $task): bool
    {
        return str_starts_with((string) $task->task_id, self::PROJETO_CHAMADO . '-');
    }

    /**
     * Quem pode tirar a tarefa da espera do dono: com a regra ligada, só ele (ADR 0509, item 4). As
     * outras situações seguem a permissão da tela.
     */
    public static function podeDecidir(string $de, ?Authorizable $quem): bool
    {
        return $de !== McpTask::AWAITING_HUMAN
            || ! RecursosDoDesenvolvimento::ligado('so_dono_decide')
            || ($quem?->can('superadmin') ?? false);
    }
}
