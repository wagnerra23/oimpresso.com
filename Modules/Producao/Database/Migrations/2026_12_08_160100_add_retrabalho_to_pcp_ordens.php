<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2, onda 4 (decisão 3 do roteiro, Luiz 2026-12-08): a OS de RETRABALHO nasce na
 * Produção quando um item da devolução é "Refazer".
 *
 * Ela é uma terceira `origem` (`venda`, `estoque`, `retrabalho`). Fica ligada à venda original
 * (`transaction_id`), mas sem `transaction_sell_line_id`: a OS do item já ocupa a linha no índice
 * único `pcp_ordens_biz_linha_uq`, e a refação não pode colidir com ela. A linha refeita vai em
 * `retrabalho_de_linha_id`.
 *
 * - `retrabalho_tipo`: garantia (o custo é perda de qualidade) | cobravel (vira venda nova).
 * - `retrabalho_motivo`: o motivo da refação escolhido na devolução.
 * - `devolucao_item_id`: o item da ocorrência que pediu a refação; único por empresa (idempotência:
 *   pedir duas vezes não cria duas OS). O índice único do MySQL não compara nulos, então as OS de
 *   venda e de estoque (sem item) não colidem.
 *
 * Nenhuma OS existente muda (todas seguem com as colunas nulas). Tier 0: `business_id` já existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pcp_ordens') || Schema::hasColumn('pcp_ordens', 'devolucao_item_id')) {
            return;
        }

        Schema::table('pcp_ordens', function (Blueprint $t) {
            $t->string('retrabalho_tipo', 10)->nullable();
            $t->string('retrabalho_motivo', 120)->nullable();
            $t->unsignedInteger('retrabalho_de_linha_id')->nullable();
            $t->unsignedBigInteger('devolucao_item_id')->nullable();
            $t->unique(['business_id', 'devolucao_item_id'], 'pcp_ordens_biz_dev_item_uq');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pcp_ordens') || ! Schema::hasColumn('pcp_ordens', 'devolucao_item_id')) {
            return;
        }

        Schema::table('pcp_ordens', function (Blueprint $t) {
            $t->dropUnique('pcp_ordens_biz_dev_item_uq');
            $t->dropColumn(['retrabalho_tipo', 'retrabalho_motivo', 'retrabalho_de_linha_id', 'devolucao_item_id']);
        });
    }
};
