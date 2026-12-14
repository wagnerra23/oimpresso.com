<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC-V425 · Casas decimais do preço unitário por empresa (2 a 10).
 *
 * Nula de propósito: empresa que nunca mexeu no ajuste fica como antes (a tela segue
 * `currency_precision` e a nota sai com até 10 casas). Não muda nenhum valor gravado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('business', 'unit_price_precision')) {
            return;
        }
        Schema::table('business', function (Blueprint $table) {
            $table->unsignedTinyInteger('unit_price_precision')->nullable()->after('quantity_precision');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('business', 'unit_price_precision')) {
            return;
        }
        Schema::table('business', function (Blueprint $table) {
            $table->dropColumn('unit_price_precision');
        });
    }
};
