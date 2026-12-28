<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-COM-036: o frete que cada fornecedor cobra entra na comparação e no pedido. Nulo = não respondeu. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('compras_cotacao_fornecedores') && ! Schema::hasColumn('compras_cotacao_fornecedores', 'frete')) {
            Schema::table('compras_cotacao_fornecedores', fn (Blueprint $t) => $t->decimal('frete', 22, 4)->nullable()->after('contact_id'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('compras_cotacao_fornecedores', 'frete')) {
            Schema::table('compras_cotacao_fornecedores', fn (Blueprint $t) => $t->dropColumn('frete'));
        }
    }
};
