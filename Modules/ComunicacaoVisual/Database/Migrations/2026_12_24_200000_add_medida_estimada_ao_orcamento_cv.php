<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Medida tirada de uma foto (US-COMVIS-078): estimativa, até alguém medir no local. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('comvis_orcamento_itens') && ! Schema::hasColumn('comvis_orcamento_itens', 'medida_estimada')) {
            Schema::table('comvis_orcamento_itens', fn (Blueprint $t) => $t->boolean('medida_estimada')->default(false));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('comvis_orcamento_itens', 'medida_estimada')) {
            Schema::table('comvis_orcamento_itens', fn (Blueprint $t) => $t->dropColumn('medida_estimada'));
        }
    }
};
