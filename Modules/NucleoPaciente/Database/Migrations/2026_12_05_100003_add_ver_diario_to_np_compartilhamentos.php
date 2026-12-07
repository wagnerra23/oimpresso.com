<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 5ª permissão do paciente para o profissional: "Diário e remédios" (US-ASSOC-047 · UC-AAEQ-01). Nasce
 * DESLIGADA em todo compartilhamento, inclusive nos que já existem: só a pessoa liga.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('np_compartilhamentos') && ! Schema::hasColumn('np_compartilhamentos', 'ver_diario')) {
            Schema::table('np_compartilhamentos', function (Blueprint $t) {
                $t->boolean('ver_diario')->default(false)->after('ver_evolucao');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('np_compartilhamentos') && Schema::hasColumn('np_compartilhamentos', 'ver_diario')) {
            Schema::table('np_compartilhamentos', function (Blueprint $t) {
                $t->dropColumn('ver_diario');
            });
        }
    }
};
