<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2 · onda 5 (2026-12-09, decisão do Luiz "rma OK"): RMA — envio ao fabricante.
 *
 * Um RMA por fornecedor (RMA-0001, RMA-0002... por empresa), com os itens devolvidos pelo cliente
 * que vão ao fabricante. Cada item do RMA aponta para o item da ocorrência de onde veio.
 *
 *   devolucao_rmas ......... estado: aberto → enviado → substituido | creditado | recusado;
 *                            aberto ou enviado → cancelado. `ajuste_transaction_id` = o ajuste de
 *                            saída ("abnormal") que o envio gerou; `titulo_id` = o título a receber
 *                            do fornecedor no Financeiro (creditado).
 *   devolucao_rma_itens .... `location_id` = o local onde o item estava (nulo = o item estava em
 *                            Perdas, não há estoque a mexer); quantidade na unidade base; custo de
 *                            compra da variação.
 *
 * "O mesmo item da ocorrência não passa do que ele tem entre os RMAs não cancelados" fica no
 * serviço (RmaDaDevolucao, com lockForUpdate): o MySQL não tem índice único parcial.
 *
 * Só tabelas novas e vazias: nada do que já existe muda (empresa 4 intocada, sem backfill).
 * Multi-tenant Tier 0 (ADR 0093): `business_id` obrigatório e indexado nas duas tabelas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('devolucao_rmas')) {
            Schema::create('devolucao_rmas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('sequencial');
                $t->string('numero', 20);
                // fornecedor (contacts.type supplier | both)
                $t->unsignedInteger('contact_id');
                // aberto | enviado | substituido | creditado | recusado | cancelado
                $t->string('estado', 20)->default('aberto');
                $t->timestamp('enviado_em')->nullable();
                $t->timestamp('resolvido_em')->nullable();
                $t->decimal('valor_credito', 22, 4)->nullable();
                $t->unsignedBigInteger('titulo_id')->nullable();
                $t->unsignedInteger('ajuste_transaction_id')->nullable();
                $t->text('observacao')->nullable();
                $t->string('motivo_cancelamento', 255)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();

                $t->unique(['business_id', 'sequencial'], 'devrma_biz_seq_uq');
                $t->index(['business_id', 'estado'], 'devrma_biz_estado_idx');
                $t->index(['business_id', 'contact_id'], 'devrma_biz_contato_idx');
            });
        }

        if (! Schema::hasTable('devolucao_rma_itens')) {
            Schema::create('devolucao_rma_itens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('rma_id');
                $t->unsignedBigInteger('ocorrencia_item_id');
                $t->unsignedInteger('product_id');
                $t->unsignedInteger('variation_id');
                // nulo = o item estava em Perdas
                $t->unsignedInteger('location_id')->nullable();
                $t->decimal('quantidade', 22, 4);
                $t->decimal('custo', 22, 4)->default(0);
                $t->timestamps();

                $t->foreign('rma_id', 'devrmai_rma_fk')
                    ->references('id')->on('devolucao_rmas')
                    ->cascadeOnDelete();

                $t->index(['business_id', 'rma_id'], 'devrmai_biz_rma_idx');
                $t->index(['business_id', 'ocorrencia_item_id'], 'devrmai_biz_item_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('devolucao_rma_itens');
        Schema::dropIfExists('devolucao_rmas');
    }
};
