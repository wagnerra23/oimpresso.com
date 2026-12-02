<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0465 — itens de cada ocorrência de devolução. Onda 1, passo 1 (só a estrutura).
 *
 * Cada item aponta para EXATAMENTE UMA linha de origem: `transaction_sell_line_id` (venda) ou
 * `purchase_line_id` (compra, onda 5). A regra "exatamente um dos dois" fica no model
 * (DevolucaoOcorrenciaItem::linhaDeOrigemValida) e no serviço da onda 1.
 *
 * `quantidade` está na UNIDADE BASE (a mesma de `transaction_sell_lines.quantity_returned`) e é
 * sempre maior que zero; `sub_unit_id` só guarda a unidade digitada, para exibir. O preço é o da
 * linha da venda (regra da onda 0), também por unidade base.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` obrigatório + HasBusinessScope no model.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencia_itens')) {
            return;
        }

        Schema::create('devolucao_ocorrencia_itens', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('ocorrencia_id');

            // exatamente um dos dois
            $t->unsignedInteger('transaction_sell_line_id')->nullable();
            $t->unsignedInteger('purchase_line_id')->nullable();

            $t->decimal('quantidade', 22, 4);
            $t->unsignedInteger('sub_unit_id')->nullable();
            $t->decimal('preco_unitario', 22, 4)->default(0);
            $t->decimal('total', 22, 4)->default(0);

            $t->string('motivo', 100)->nullable();
            $t->unsignedInteger('destino_location_id')->nullable();
            // estoque | perda
            $t->string('destino_tipo', 10)->default('estoque');
            // devolver (padrão) | refazer | abater | nao_entra (onda 4)
            $t->string('resolucao', 20)->default('devolver');
            $t->decimal('percentual_abatimento', 5, 2)->nullable();
            $t->timestamps();

            $t->foreign('ocorrencia_id', 'devoci_ocorrencia_fk')
                ->references('id')->on('devolucao_ocorrencias')
                ->cascadeOnDelete();

            $t->index(['business_id', 'ocorrencia_id'], 'devoci_biz_ocorrencia_idx');
            $t->index(['business_id', 'transaction_sell_line_id'], 'devoci_biz_sell_line_idx');
            $t->index(['business_id', 'purchase_line_id'], 'devoci_biz_purchase_line_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devolucao_ocorrencia_itens');
    }
};
