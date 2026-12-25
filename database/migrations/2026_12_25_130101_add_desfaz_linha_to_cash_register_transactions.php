<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recebimento sem venda (adiantamento, parcela de acordo) desfeito: a linha de saída diz qual entrada ela desfez (UC-VLOJ-774).
 * Quando as duas são de caixas de lojas diferentes, a loja que ficou com o dinheiro deve à que devolveu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cash_register_transactions', 'desfaz_linha_id')) {
            Schema::table('cash_register_transactions', fn (Blueprint $t) => $t->unsignedInteger('desfaz_linha_id')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('cash_register_transactions', fn (Blueprint $t) => $t->dropColumn('desfaz_linha_id'));
    }
};
