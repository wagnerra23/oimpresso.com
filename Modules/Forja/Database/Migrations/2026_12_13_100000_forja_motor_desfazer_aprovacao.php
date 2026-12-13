<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — onda B: desfazer nos primeiros minutos (UC-MOTOR-180 a 184).
 *
 * - `forja_motor_tarefas.desfazer_ate`: até quando o dono ainda desfaz a aprovação de uma ação que
 *   sai da empresa (padrão 5 minutos, `projectmgmt.motor.desfazer_minutos`). Enquanto o horário
 *   não passa, o executor não roda a tarefa. Vazio = sem janela (ação interna, aprovação pelo
 *   degrau "faz e me avisa" ou janela desligada no config).
 * - `forja_motor_tarefas.lote_id`: o mesmo identificador em todas as tarefas aprovadas num lote,
 *   para desfazer o lote inteiro de uma vez.
 *
 * Sem tabela nova: `forja_motor_tarefas` já nasce com `business_id` e escopo global. O índice
 * novo começa por `business_id` (Tier 0): desfazer um lote procura só na empresa da sessão.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forja_motor_tarefas')) {
            return;
        }
        if (! Schema::hasColumn('forja_motor_tarefas', 'desfazer_ate')) {
            Schema::table('forja_motor_tarefas', function (Blueprint $t) {
                $t->timestamp('desfazer_ate')->nullable();
                $t->string('lote_id', 36)->nullable();
            });
            Schema::table('forja_motor_tarefas', function (Blueprint $t) {
                $t->index(['business_id', 'lote_id'], 'fmt_biz_lote_idx');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('forja_motor_tarefas') || ! Schema::hasColumn('forja_motor_tarefas', 'desfazer_ate')) {
            return;
        }
        Schema::table('forja_motor_tarefas', function (Blueprint $t) {
            $t->dropIndex('fmt_biz_lote_idx');
        });
        Schema::table('forja_motor_tarefas', function (Blueprint $t) {
            $t->dropColumn(['desfazer_ate', 'lote_id']);
        });
    }
};
