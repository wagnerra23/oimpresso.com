<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-SELL-087 — o material da gráfica aponta para o produto que a venda usa.
 *
 * A Venda V3 lança produto; mínimo por peça, perda, bobina e emenda moram no material. Com o
 * `product_id` a linha da venda acha o material. Nulo = material sem ligação, como todos até aqui:
 * nada muda para quem não ligar. Um material por produto na empresa (conferido no CatalogoController;
 * o índice não é único porque o material apagado, `deleted_at`, continua na tabela).
 *
 * Idempotente: só cria o que faltar. Tier 0 (ADR 0093): índice com `business_id` na frente.
 */
return new class extends Migration
{
    private const INDICE = 'comvis_materiais_biz_produto_idx';

    public function up(): void
    {
        if (! Schema::hasTable('comvis_materiais') || Schema::hasColumn('comvis_materiais', 'product_id')) {
            return;
        }
        Schema::table('comvis_materiais', function (Blueprint $t) {
            $t->unsignedInteger('product_id')->nullable();
            $t->index(['business_id', 'product_id'], self::INDICE);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('comvis_materiais') || ! Schema::hasColumn('comvis_materiais', 'product_id')) {
            return;
        }
        Schema::table('comvis_materiais', function (Blueprint $t) {
            $t->dropIndex(self::INDICE);
            $t->dropColumn('product_id');
        });
    }
};
