<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico do chamado: uma linha por ação (virou tarefa, tarefa recusada, fechado, reaberto).
 *
 * Append-only: guarda quem fez, quando e o motivo, sem tocar no texto do cliente. É tabela e não
 * coluna em `voz_sinais` porque um chamado pode fechar, reabrir e fechar de novo.
 *
 * Idempotente (hasTable) + reversível.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('voz_sinal_movimentos') || ! Schema::hasTable('voz_sinais')) {
            return;
        }

        Schema::create('voz_sinal_movimentos', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id')->comment('Tier 0 ADR 0093 — a empresa do chamado, nao a de quem agiu');
            $t->unsignedBigInteger('sinal_id');
            $t->string('acao', 24)->comment('aceito|recusado|concluido|retomado|fechado|reaberto');
            $t->string('motivo', 500)->nullable();
            $t->string('tarefa', 40)->nullable()->comment('task_id da tarefa ligada no momento');
            $t->unsignedInteger('user_id')->nullable()->comment('Nulo quando a acao veio de fora da sessao');
            $t->string('autor_nome', 120)->nullable();
            $t->timestamp('created_at')->useCurrent();

            $t->index(['business_id', 'sinal_id'], 'voz_mov_biz_sinal_idx');
            $t->foreign('business_id', 'voz_mov_business_fk')->references('id')->on('business')->onDelete('cascade');
            $t->foreign('sinal_id', 'voz_mov_sinal_fk')->references('id')->on('voz_sinais')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voz_sinal_movimentos');
    }
};
