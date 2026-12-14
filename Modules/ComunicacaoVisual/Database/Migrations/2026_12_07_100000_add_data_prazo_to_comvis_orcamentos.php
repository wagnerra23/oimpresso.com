<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prazo de entrega prometido ao cliente no orçamento da Comunicação Visual (CR-EXT-08, US-COMVIS-003).
 *
 * A Extreme promete prazo em 91% das vendas ("Dt. Prometido" no legado, perfil 03-extreme-grafica).
 * O orçamento não tinha onde guardar a data e a OS nascia com `comvis_os.data_prazo` nula. Agora a
 * data vai no orçamento e passa para a OS quando ele é aceito (OrcamentoViraOs).
 *
 * Coluna nula e aditiva: orçamento antigo fica sem prazo. O índice começa pelo `business_id`
 * (Tier 0, ADR 0093), porque toda consulta do prazo é por empresa. Idempotente: só cria o que faltar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('comvis_orcamentos')) {
            return;
        }
        if (! Schema::hasColumn('comvis_orcamentos', 'data_prazo')) {
            Schema::table('comvis_orcamentos', function (Blueprint $t) {
                $t->date('data_prazo')->nullable()->after('data_validade');
            });
        }
        if (! Schema::hasIndex('comvis_orcamentos', 'idx_comvis_orc_biz_prazo')) {
            Schema::table('comvis_orcamentos', function (Blueprint $t) {
                $t->index(['business_id', 'data_prazo'], 'idx_comvis_orc_biz_prazo');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('comvis_orcamentos')) {
            return;
        }
        if (Schema::hasIndex('comvis_orcamentos', 'idx_comvis_orc_biz_prazo')) {
            Schema::table('comvis_orcamentos', fn (Blueprint $t) => $t->dropIndex('idx_comvis_orc_biz_prazo'));
        }
        if (Schema::hasColumn('comvis_orcamentos', 'data_prazo')) {
            Schema::table('comvis_orcamentos', fn (Blueprint $t) => $t->dropColumn('data_prazo'));
        }
    }
};
