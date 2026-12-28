<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O código do fornecedor pode ser da peça inteira ("vestido, 12 un."), e não de um tamanho. Aí a memória guarda a peça
 * e a próxima nota pede os tamanhos de novo, em vez de mandar tudo para um tamanho só (UC-VLOJ-304).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('compras_produto_fornecedor') && ! Schema::hasColumn('compras_produto_fornecedor', 'abre_grade')) {
            Schema::table('compras_produto_fornecedor', function (Blueprint $t) {
                $t->boolean('abre_grade')->default(false)->after('variation_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('compras_produto_fornecedor', 'abre_grade')) {
            Schema::table('compras_produto_fornecedor', fn (Blueprint $t) => $t->dropColumn('abre_grade'));
        }
    }
};
