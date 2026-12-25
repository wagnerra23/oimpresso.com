<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quanto a promoção cadastrada já tinha baixado nas peças da campanha: é da loja, e não desconto da vendedora (UC-VLOJ-741). Nulo = venda de antes. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leve_pague_vendas') && ! Schema::hasColumn('leve_pague_vendas', 'promocao')) {
            Schema::table('leve_pague_vendas', fn (Blueprint $t) => $t->decimal('promocao', 22, 4)->nullable()->after('desconto'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leve_pague_vendas', 'promocao')) {
            Schema::table('leve_pague_vendas', fn (Blueprint $t) => $t->dropColumn('promocao'));
        }
    }
};
