<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-SELL-087 (UC-V444) — a composição do preço da linha da gráfica: preço por m², área cobrada,
 * acabamentos e emenda, como o servidor calculou no dia. Retrato, não cálculo: o valor da venda
 * continua em `transaction_sell_lines`. Nula em toda linha que não usa o cadastro de materiais.
 *
 * Idempotente. Tier 0 (ADR 0093): a tabela já tem `business_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sell_line_producao') && ! Schema::hasColumn('sell_line_producao', 'composicao')) {
            Schema::table('sell_line_producao', fn (Blueprint $t) => $t->json('composicao')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sell_line_producao') && Schema::hasColumn('sell_line_producao', 'composicao')) {
            Schema::table('sell_line_producao', fn (Blueprint $t) => $t->dropColumn('composicao'));
        }
    }
};
