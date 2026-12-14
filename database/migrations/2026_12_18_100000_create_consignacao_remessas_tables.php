<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2 · onda 8 (Vendas › consignação): remessa ao revendedor e acerto.
 *
 * Decisões do Luiz (2026-12-14):
 *   - a remessa sai SEM nota por padrão; ela guarda se é "com nota" (NF-e 5.917), mas a emissão da
 *     5.917 e do retorno 1.918/1.919 fica para depois do contador (`com_nota`);
 *   - o estoque da loja BAIXA na remessa e esta lista mostra o que está em poder de cada revendedor
 *     (sem locais novos). A baixa é um ajuste de estoque (`stock_adjustment`, valor 0: não é perda)
 *     guardado em `stock_adjustment_id`; o que volta ou é vendido sai desse ajuste no acerto;
 *   - vale o preço da remessa (`preco_unitario`).
 *
 * Por item: `quantidade` (saiu), `quantidade_vendida` e `quantidade_devolvida` (somas dos acertos que
 * valem). Em poder = quantidade − vendida − devolvida.
 *
 * O acerto é uma ocorrência (ADR 0465) com `area = consignacao` (AC-0001…): `consignacao_remessa_id`
 * aponta a remessa e cada item guarda o que vendeu (`quantidade_vendida`) e o que voltou
 * (`quantidade`). `consignacao_transferencia_id` é a transferência do que voltou para outro depósito.
 *
 * Só estrutura: nenhuma linha existente muda (dados da empresa 4 ficam como estão). Tier 0: toda
 * tabela nova tem `business_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('consignacao_remessas')) {
            Schema::create('consignacao_remessas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('sequencial');
                $t->string('numero', 20);
                $t->unsignedInteger('contact_id');
                $t->unsignedInteger('location_id');
                $t->string('rota', 120)->nullable();
                $t->boolean('com_nota')->default(false);
                $t->string('estado', 15)->default('aberta');
                $t->date('saida_em');
                $t->text('observacao')->nullable();
                $t->unsignedInteger('stock_adjustment_id')->nullable();
                $t->dateTime('encerrada_em')->nullable();
                $t->dateTime('cancelada_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();

                $t->unique(['business_id', 'sequencial'], 'csrem_biz_seq_uq');
                $t->index(['business_id', 'estado'], 'csrem_biz_estado_idx');
                $t->index(['business_id', 'contact_id'], 'csrem_biz_contato_idx');
            });
        }

        if (! Schema::hasTable('consignacao_remessa_itens')) {
            Schema::create('consignacao_remessa_itens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('remessa_id');
                $t->unsignedInteger('product_id');
                $t->unsignedInteger('variation_id');
                $t->decimal('quantidade', 22, 4);
                $t->decimal('quantidade_vendida', 22, 4)->default(0);
                $t->decimal('quantidade_devolvida', 22, 4)->default(0);
                $t->decimal('preco_unitario', 22, 4)->default(0);
                $t->unsignedInteger('stock_adjustment_line_id')->nullable();
                $t->timestamps();

                $t->foreign('remessa_id', 'csrit_remessa_fk')
                    ->references('id')->on('consignacao_remessas')
                    ->cascadeOnDelete();
                $t->index(['business_id', 'remessa_id'], 'csrit_biz_remessa_idx');
                $t->index(['business_id', 'variation_id'], 'csrit_biz_variacao_idx');
            });
        }

        if (Schema::hasTable('devolucao_ocorrencias') && ! Schema::hasColumn('devolucao_ocorrencias', 'consignacao_remessa_id')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->unsignedBigInteger('consignacao_remessa_id')->nullable()->after('acumulador_transaction_id');
                $t->unsignedInteger('consignacao_transferencia_id')->nullable()->after('consignacao_remessa_id');
                $t->index(['business_id', 'consignacao_remessa_id'], 'devoc_biz_remessa_idx');
            });
        }

        if (Schema::hasTable('devolucao_ocorrencia_itens') && ! Schema::hasColumn('devolucao_ocorrencia_itens', 'consignacao_item_id')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                $t->unsignedBigInteger('consignacao_item_id')->nullable()->after('purchase_line_id');
                $t->decimal('quantidade_vendida', 22, 4)->default(0)->after('quantidade');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devolucao_ocorrencia_itens', 'consignacao_item_id')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                $t->dropColumn(['consignacao_item_id', 'quantidade_vendida']);
            });
        }
        if (Schema::hasColumn('devolucao_ocorrencias', 'consignacao_remessa_id')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropIndex('devoc_biz_remessa_idx');
                $t->dropColumn(['consignacao_remessa_id', 'consignacao_transferencia_id']);
            });
        }
        Schema::dropIfExists('consignacao_remessa_itens');
        Schema::dropIfExists('consignacao_remessas');
    }
};
