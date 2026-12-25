<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conversão lembrada junto com a ligação do item do fornecedor (US-COM-003): quantas unidades do estoque cabem em
 * uma unidade da nota (1 rolo = 160 m² → 160). Padrão 1: a unidade da nota é a do estoque.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('compras_produto_fornecedor') && ! Schema::hasColumn('compras_produto_fornecedor', 'fator')) {
            Schema::table('compras_produto_fornecedor', function (Blueprint $t) {
                $t->decimal('fator', 22, 6)->default(1)->after('variation_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('compras_produto_fornecedor', 'fator')) {
            Schema::table('compras_produto_fornecedor', fn (Blueprint $t) => $t->dropColumn('fator'));
        }
    }
};
