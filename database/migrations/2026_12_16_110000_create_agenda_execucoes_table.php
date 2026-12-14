<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uma linha por rotina agendada e horário devido (só as que rodam poucas vezes ao dia).
 * Sem business_id: é infraestrutura do agendador, não dado de empresa.
 *
 * Por que não `mcp_automation_runs` (ADR 0234): lá a linha exige um cadastro em
 * `mcp_automations`, lido do texto do Kernel, sem as rotinas dos módulos e sem o horário
 * devido, que é o que permite saber o que NÃO começou.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agenda_execucoes')) {
            return;
        }

        Schema::create('agenda_execucoes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('chave', 40);
            $table->string('comando', 500);
            $table->dateTime('devido_em');
            $table->dateTime('iniciado_em')->nullable();
            $table->dateTime('terminado_em')->nullable();
            $table->string('situacao', 20);
            $table->boolean('recuperada')->default(false);

            $table->unique(['chave', 'devido_em'], 'uq_agenda_chave_devido');
            $table->index(['chave', 'iniciado_em'], 'ix_agenda_chave_inicio');
        });

        // Marco zero: o que era devido antes daqui não tem registro e não pode ser
        // confundido com "não rodou" (seria repetir envio ou cobrança).
        DB::table('agenda_execucoes')->insert([
            'chave' => 'marco-zero',
            'comando' => 'marco-zero',
            'devido_em' => now()->toDateTimeString(),
            'situacao' => 'marco',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_execucoes');
    }
};
