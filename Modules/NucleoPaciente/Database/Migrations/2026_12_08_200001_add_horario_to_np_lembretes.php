<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horário que a pessoa escolhe para o lembrete (UC-AACONTA-04, falta da US-ASSOC-047). Nulo = o horário
 * da config (`nucleopaciente.lembretes.horario`), que era o único até aqui. Só HH:00 ou HH:30, de 07:00 a
 * 21:30: a varredura roda de meia em meia hora.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('np_lembretes') && ! Schema::hasColumn('np_lembretes', 'horario')) {
            Schema::table('np_lembretes', function (Blueprint $t) {
                $t->string('horario', 5)->nullable()->after('ligado')->comment('HH:MM escolhido pela pessoa; nulo = horário da config');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('np_lembretes', 'horario')) {
            Schema::table('np_lembretes', function (Blueprint $t) {
                $t->dropColumn('horario');
            });
        }
    }
};
