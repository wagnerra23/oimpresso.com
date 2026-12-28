<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Por que o estoque foi ajustado (UC-VLOJ-237). Opcional; os ajustes antigos ficam sem motivo. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'motivo_do_ajuste')) {
            Schema::table('transactions', fn (Blueprint $t) => $t->string('motivo_do_ajuste', 16)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('transactions', 'motivo_do_ajuste')) {
            Schema::table('transactions', fn (Blueprint $t) => $t->dropColumn('motivo_do_ajuste'));
        }
    }
};
