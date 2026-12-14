<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2, onda 4 (Refazer e Abater): cada item da ocorrência escolhe a resolução
 * (`resolucao` e `percentual_abatimento` já existem desde a ADR 0465).
 *
 * - `devolucao_ocorrencias.abatimento_total`: a soma do que os itens "abater" tiram da venda. Já
 *   está somado em `total` (o "Valor que sai da venda" = devolução + abatimento), guardado à parte
 *   para a tela e a prova da conta.
 * - `refacao_tipo` (garantia | cobravel), `refacao_motivo`: a refação vale para a ocorrência toda,
 *   como no protótipo. `refacao_venda_id`: a venda nova em rascunho da refação cobrável.
 * - `devolucao_ocorrencia_itens.base_abatimento`: sobre quanto o percentual foi aplicado (o que o
 *   item ainda valia); `ordem_id`: a OS de retrabalho (pcp_ordens) do item "refazer".
 *
 * Sem backfill: as ocorrências antigas ficam com abatimento 0 e sem refação (empresa 4 intocada).
 * Multi-tenant Tier 0 (ADR 0093): as duas tabelas já têm `business_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias') && ! Schema::hasColumn('devolucao_ocorrencias', 'abatimento_total')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->decimal('abatimento_total', 22, 4)->default(0);
                $t->string('refacao_tipo', 10)->nullable();
                $t->string('refacao_motivo', 120)->nullable();
                $t->unsignedInteger('refacao_venda_id')->nullable();
            });
        }

        if (Schema::hasTable('devolucao_ocorrencia_itens') && ! Schema::hasColumn('devolucao_ocorrencia_itens', 'base_abatimento')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                $t->decimal('base_abatimento', 22, 4)->nullable();
                $t->unsignedBigInteger('ordem_id')->nullable();
                $t->index(['business_id', 'transaction_sell_line_id', 'resolucao'], 'devoci_biz_linha_resolucao_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('devolucao_ocorrencia_itens') && Schema::hasColumn('devolucao_ocorrencia_itens', 'base_abatimento')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                $t->dropIndex('devoci_biz_linha_resolucao_idx');
                $t->dropColumn(['base_abatimento', 'ordem_id']);
            });
        }
        if (Schema::hasTable('devolucao_ocorrencias') && Schema::hasColumn('devolucao_ocorrencias', 'abatimento_total')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropColumn(['abatimento_total', 'refacao_tipo', 'refacao_motivo', 'refacao_venda_id']);
            });
        }
    }
};
