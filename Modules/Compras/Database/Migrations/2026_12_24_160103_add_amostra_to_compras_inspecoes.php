<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quantas peças foram olhadas e quantas tinham defeito, quando a inspeção é por amostra (UC-VLOJ-335). Nulo: conferida inteira. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('compras_inspecoes') && ! Schema::hasColumn('compras_inspecoes', 'amostra')) {
            Schema::table('compras_inspecoes', function (Blueprint $t) {
                $t->decimal('amostra', 22, 4)->nullable()->after('quantidade_reprovada');
                $t->decimal('defeitos_na_amostra', 22, 4)->nullable()->after('amostra');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('compras_inspecoes', 'amostra')) {
            Schema::table('compras_inspecoes', fn (Blueprint $t) => $t->dropColumn(['amostra', 'defeitos_na_amostra']));
        }
    }
};
