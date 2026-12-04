<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resultado do caso encerrado (US-JURIDICO-008): deferido, negado ou sem resultado. Só é gravado quando o advogado
 * encerra o caso; aberto, fica nulo. É o que o relatório agregado para a associação conta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jr_casos') && ! Schema::hasColumn('jr_casos', 'resultado')) {
            Schema::table('jr_casos', function (Blueprint $t) {
                $t->string('resultado', 20)->nullable()->after('situacao')->comment('deferido|negado|sem_resultado · só no caso encerrado');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('jr_casos', 'resultado')) {
            Schema::table('jr_casos', function (Blueprint $t) {
                $t->dropColumn('resultado');
            });
        }
    }
};
