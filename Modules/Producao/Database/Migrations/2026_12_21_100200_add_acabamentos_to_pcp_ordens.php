<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-SELL-087 (UC-PCROT-15) — acabamentos do item na OS, em texto ("Ilhós 8 un · Emenda (solda) 4 m"),
 * copiados do item da venda quando a OS nasce, como as medidas. Sem preço: a produção não vê valor.
 *
 * Idempotente. Tier 0 (ADR 0093): a tabela já tem `business_id` com chave estrangeira.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pcp_ordens') && ! Schema::hasColumn('pcp_ordens', 'acabamentos')) {
            Schema::table('pcp_ordens', fn (Blueprint $t) => $t->string('acabamentos', 500)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pcp_ordens') && Schema::hasColumn('pcp_ordens', 'acabamentos')) {
            Schema::table('pcp_ordens', fn (Blueprint $t) => $t->dropColumn('acabamentos'));
        }
    }
};
