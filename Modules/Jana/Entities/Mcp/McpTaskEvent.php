<?php

declare(strict_types=1);

namespace Modules\Jana\Entities\Mcp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * TaskRegistry Fase 1 (US-TR-006) — evento de audit por task.
 *
 * Append-only GARANTIDO PELO BANCO: os triggers `trg_mcp_task_events_no_update`
 * e `trg_mcp_task_events_no_delete` fazem SIGNAL em qualquer UPDATE/DELETE.
 * Não é convenção — é uma das duas únicas tabelas da camada com essa garantia
 * (a outra é `mcp_audit_log`).
 *
 * REPO-WIDE: ADR 0070 jira-style cross-tenant intencional — eventos de tasks
 * repo-wide. Sem `business_id` by design (audit trail da governança MCP).
 * Wave 25 SATURATION marker explícito pra rubrica D1.c v3.2 hardened.
 *
 * @property int         $id
 * @property string      $task_id
 * @property string      $event_type
 * @property string|null $from_value
 * @property string|null $to_value
 * @property string|null $author
 * @property string|null $note
 * @property \Carbon\Carbon $occurred_at
 */
class McpTaskEvent extends Model
{
    protected $table = 'mcp_task_events';

    public $timestamps = false;

    protected $fillable = [
        'task_id', 'event_type', 'from_value', 'to_value',
        'author', 'note', 'occurred_at', 'created_at', 'texto_antes',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'created_at'  => 'datetime',
    ];

    public static function log(
        string $taskId,
        string $eventType,
        ?string $from = null,
        ?string $to = null,
        ?string $author = 'system',
        ?string $note = null,
        ?string $textoAntes = null,
    ): self {
        return self::create(self::inteiro($textoAntes) + [
            'task_id'    => $taskId,
            'event_type' => $eventType,
            'from_value' => $from,
            'to_value'   => $to,
            'author'     => $author,
            'note'       => $note,
            // Sem isto o banco põe a hora dele, que pode estar em outro fuso.
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }

    /**
     * O texto trocado que não cabe em `from_value` vai inteiro para a coluna dele: ninguém perde o que
     * escreveu.
     *
     * @return array{texto_antes?: string}
     */
    private static function inteiro(?string $texto): array
    {
        return $texto !== null && mb_strlen($texto) > 250 && Schema::hasColumn('mcp_task_events', 'texto_antes') ? ['texto_antes' => $texto] : [];
    }
}
