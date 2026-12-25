<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-FIN-105: o mês fechado guarda as linhas do resultado de quando fechou. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fin_meses_fechados') && ! Schema::hasColumn('fin_meses_fechados', 'numeros')) {
            Schema::table('fin_meses_fechados', fn (Blueprint $t) => $t->json('numeros')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('fin_meses_fechados', 'numeros')) {
            Schema::table('fin_meses_fechados', fn (Blueprint $t) => $t->dropColumn('numeros'));
        }
    }
};
