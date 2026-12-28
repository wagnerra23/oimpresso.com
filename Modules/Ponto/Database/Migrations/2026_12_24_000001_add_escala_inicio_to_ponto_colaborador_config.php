<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Primeiro dia de trabalho na escala 12x36 (CLT art. 59-A). Sem ele não dá para saber qual dia é
 * de trabalho e qual é de folga. Só a 12x36 usa; nas outras escalas o dia da semana já diz.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ponto_colaborador_config') && ! Schema::hasColumn('ponto_colaborador_config', 'escala_inicio')) {
            Schema::table('ponto_colaborador_config', function (Blueprint $table) {
                $table->date('escala_inicio')->nullable()->after('escala_atual_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ponto_colaborador_config', 'escala_inicio')) {
            Schema::table('ponto_colaborador_config', fn (Blueprint $table) => $table->dropColumn('escala_inicio'));
        }
    }
};
