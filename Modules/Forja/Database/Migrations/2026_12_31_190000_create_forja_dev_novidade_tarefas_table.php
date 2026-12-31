<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * De quais tarefas saiu cada novidade (US-FORJA-030): a mesma correção não entra em dois rascunhos da
 * semana, e quem pediu acha a novidade a partir do chamado. É da plataforma, sem empresa, como `mcp_tasks`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_dev_novidade_tarefas')) {
            return;
        }
        Schema::create('forja_dev_novidade_tarefas', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('novidade_id');
            $t->string('task_id', 40)->index('fdev_nov_task_idx');
            $t->unique(['novidade_id', 'task_id'], 'fdev_nov_task_uq');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_dev_novidade_tarefas');
    }
};
