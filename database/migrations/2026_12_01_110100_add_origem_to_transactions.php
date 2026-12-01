<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-SELL-080 — a venda guarda de onde foi aberta.
 *
 * A tela de venda aceita `?origem=<modulo>:<id>` (ex.: `fisio_pacote:12`, o "Renovar pacote"
 * do Fisio) e grava aqui, para o módulo de origem achar e ligar a venda depois. Só vale o
 * formato `App\Services\Sells\VendaPreenchida::ORIGEM_REGEX`; não entra em valor nem estoque.
 * NULL = venda aberta sem origem (toda venda de antes desta migration).
 *
 * Sem FK (a origem pode ser de qualquer módulo). O índice começa por `business_id` porque
 * toda leitura é escopada pela empresa (ADR 0093): "qual venda desta empresa veio do pacote 12?".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transactions') || Schema::hasColumn('transactions', 'origem')) {
            return;
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->string('origem', 60)->nullable();
            $table->index(['business_id', 'origem'], 'transactions_biz_origem_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('transactions', 'origem')) {
            return;
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_biz_origem_idx');
            $table->dropColumn('origem');
        });
    }
};
