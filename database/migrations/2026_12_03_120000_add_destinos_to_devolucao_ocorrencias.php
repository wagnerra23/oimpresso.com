<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0465 decisão 6 — destino da mercadoria devolvida. Onda 1, passo 2b.
 *
 * 1. `devolucao_ocorrencia_itens.movimento_transaction_id`: o movimento de estoque que a
 *    ocorrência gerou para levar o item ao destino, quando o destino não é o estoque do local da
 *    venda. É a `sell_transfer` (destino em outro local) ou o `stock_adjustment` de perda
 *    (destino "perda"). O cancelamento da ocorrência desfaz exatamente esse movimento.
 *
 * 2. `devolucao_motivo_destinos`: a relação "motivo → depósito" de cada empresa. Sem linha para o
 *    motivo, vale o padrão do protótipo (DevolucaoOcorrenciaItem::MOTIVOS): "personalizado" vai
 *    para perdas; os outros voltam ao estoque do local da venda.
 *
 * Só estrutura: nenhuma linha existente muda. Multi-tenant Tier 0 (ADR 0093): `business_id`
 * obrigatório + HasBusinessScope no model.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('devolucao_ocorrencia_itens', 'movimento_transaction_id')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                $t->unsignedInteger('movimento_transaction_id')->nullable()->after('destino_tipo');
                $t->index(['business_id', 'movimento_transaction_id'], 'devoci_biz_movimento_idx');
            });
        }

        if (! Schema::hasTable('devolucao_motivo_destinos')) {
            Schema::create('devolucao_motivo_destinos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('motivo', 30);
                // estoque | perda
                $t->string('destino_tipo', 10)->default('estoque');
                // null = o local da venda
                $t->unsignedInteger('destino_location_id')->nullable();
                $t->timestamps();

                $t->unique(['business_id', 'motivo'], 'devmd_biz_motivo_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('devolucao_motivo_destinos');

        if (Schema::hasColumn('devolucao_ocorrencia_itens', 'movimento_transaction_id')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                $t->dropIndex('devoci_biz_movimento_idx');
                $t->dropColumn('movimento_transaction_id');
            });
        }
    }
};
