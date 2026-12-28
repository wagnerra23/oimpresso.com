<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Mcp\McpTaskEvent;

/** Grava uma linha do histórico da tarefa, com a hora do sistema e sem perder texto longo. */
final class EventoDaTarefa
{
    public static function log(
        string $taskId,
        string $eventType,
        ?string $from = null,
        ?string $to = null,
        ?string $author = 'system',
        ?string $note = null,
        ?string $textoAntes = null,
    ): McpTaskEvent {
        $evento = (new McpTaskEvent)->forceFill(self::inteiro($textoAntes) + [
            'task_id' => $taskId,
            'event_type' => $eventType,
            'from_value' => $from,
            'to_value' => $to,
            'author' => $author,
            'note' => $note,
            // Sem isto o banco põe a hora dele, que pode estar em outro fuso.
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
        $evento->save();

        return $evento;
    }

    /**
     * O texto trocado que não cabe em `from_value` vai inteiro para a coluna dele: ninguém perde o que escreveu.
     *
     * @return array{texto_antes?: string}
     */
    private static function inteiro(?string $texto): array
    {
        return $texto !== null && mb_strlen($texto) > 250 && Schema::hasColumn('mcp_task_events', 'texto_antes') ? ['texto_antes' => $texto] : [];
    }
}
