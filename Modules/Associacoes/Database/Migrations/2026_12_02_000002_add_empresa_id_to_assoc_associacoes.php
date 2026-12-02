<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Vínculo da ficha da associação na rede com a empresa própria dela ([W] 2026-12-02 · ADR 0463 D1).
 * `empresa_id` = business da associação; a rede não lê dados de associada por aqui (D5).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('assoc_associacoes', 'empresa_id')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->unsignedInteger('empresa_id')->nullable()->index()->comment('business próprio da associação (ADR 0463 D1)');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('assoc_associacoes', 'empresa_id')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->dropColumn('empresa_id');
            });
        }
    }
};
