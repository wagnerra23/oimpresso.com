<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Projeto CHAM: a casa das tarefas que nascem de um chamado de cliente (ADR 0495).
 *
 * `insertOrIgnore` e não `updateOrInsert`: rodar de novo zeraria `next_task_number` e repetiria código.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mcp_jira_projects')) {
            return;
        }

        DB::table('mcp_jira_projects')->insertOrIgnore([
            'key'                 => 'CHAM',
            'name'                => 'Chamados',
            'description'         => 'Tarefas criadas a partir de um chamado de cliente (/voz-do-cliente).',
            'color'               => 'sky',
            'icon'                => 'message-circle',
            'status'              => 'active',
            'settings'            => json_encode([]),
            'default_workflow_id' => DB::table('mcp_workflows')->whereNull('project_id')->where('is_default', true)->value('id'),
            'custom_field_schema' => json_encode([]),
            'next_task_number'    => 1,
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('mcp_jira_projects')->where('key', 'CHAM')->value('id');
        if (! $id) {
            return;
        }
        if (DB::table('mcp_tasks')->where('project_id', $id)->exists()) {
            throw new RuntimeException("Não posso reverter o projeto 'CHAM': já tem tarefas.");
        }

        DB::table('mcp_jira_projects')->where('id', $id)->delete();
    }
};
