<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — o dono pega para si uma tarefa que estava com quem responde pela área
 * (ADR 0506, UC-JUNICA-86 · "Decidir eu mesmo").
 *
 * `com_o_dono_em` preenchido = a tarefa saiu da pessoa da área: ela não vê, não decide e não é
 * avisada dela; o dono decide. Vazio = segue a regra de sempre (a área decide quem responde).
 * Coluna na própria tarefa, que já é por empresa (`business_id` + HasBusinessScope, ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forja_motor_tarefas') || Schema::hasColumn('forja_motor_tarefas', 'com_o_dono_em')) {
            return;
        }
        Schema::table('forja_motor_tarefas', function (Blueprint $t) {
            $t->timestamp('com_o_dono_em')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('forja_motor_tarefas') && Schema::hasColumn('forja_motor_tarefas', 'com_o_dono_em')) {
            Schema::table('forja_motor_tarefas', function (Blueprint $t) {
                $t->dropColumn('com_o_dono_em');
            });
        }
    }
};
