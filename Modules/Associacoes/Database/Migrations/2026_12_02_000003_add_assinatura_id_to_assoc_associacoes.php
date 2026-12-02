<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Assinatura VivaFibro da associação (US-ASSOC-018): id em rb_subscriptions da empresa que vende.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('assoc_associacoes', 'assinatura_id')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->unsignedBigInteger('assinatura_id')->nullable()->comment('rb_subscriptions.id do plano VivaFibro');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('assoc_associacoes', 'assinatura_id')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->dropColumn('assinatura_id');
            });
        }
    }
};
