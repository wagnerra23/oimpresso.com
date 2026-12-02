<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0465 — Devolução de venda: várias ocorrências parciais por venda, com o acumulado único.
 * Onda 1, passo 1 (só a estrutura; nenhum comportamento muda).
 *
 * Cada devolução vira uma OCORRÊNCIA. O acumulado continua onde está: o
 * `transaction_sell_lines.quantity_returned` e o `sell_return` da venda passam a ser a soma das
 * ocorrências efetivadas e não canceladas (R2 e R3 da ADR). Os itens ficam em
 * `devolucao_ocorrencia_itens`.
 *
 * Colunas de vocabulário (`area`, `modo`, `estado`, `canal`) são VARCHAR, não enum: os valores
 * crescem por onda (consignação na 8, `expedida` na 7) e ficam nas constantes do model
 * App\Domain\Devolucao\Models\DevolucaoOcorrencia.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` obrigatório + HasBusinessScope no model.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias')) {
            return;
        }

        Schema::create('devolucao_ocorrencias', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');

            // venda agora; compra na onda 5 (DC-0001)
            $t->string('area', 10)->default('venda');
            // número próprio por empresa e área: `sequencial` 1 → `numero` DV-0001
            $t->unsignedInteger('sequencial');
            $t->string('numero', 20);

            // a venda (ou compra) devolvida
            $t->unsignedInteger('origem_transaction_id');
            // o sell_return (ou purchase_return) que guarda o acumulado; vazio enquanto rascunho
            $t->unsignedInteger('acumulador_transaction_id')->nullable();

            // com_nfe | sem_nota | consignacao (onda 8)
            $t->string('modo', 20)->nullable();
            // rascunho | aguardando_recebimento | nota_autorizada | financeiro_pendente |
            // em_producao | concluida | cancelada (+ expedida na compra, onda 7)
            $t->string('estado', 30)->default('rascunho');
            $t->text('motivo_geral')->nullable();
            // tela | api | legado
            $t->string('canal', 10)->default('tela');

            // totais da ocorrência, pelo servidor
            $t->decimal('total_antes_imposto', 22, 4)->default(0);
            $t->decimal('imposto', 22, 4)->default(0);
            $t->decimal('desconto_valor', 22, 4)->default(0);
            $t->decimal('total', 22, 4)->default(0);

            $t->dateTime('efetivada_em')->nullable();
            $t->dateTime('cancelada_em')->nullable();
            $t->text('motivo_cancelamento')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();

            $t->unique(['business_id', 'area', 'sequencial'], 'devoc_biz_area_seq_uq');
            $t->index(['business_id', 'area', 'estado'], 'devoc_biz_area_estado_idx');
            $t->index(['business_id', 'origem_transaction_id'], 'devoc_biz_origem_idx');
            $t->index(['business_id', 'acumulador_transaction_id'], 'devoc_biz_acum_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devolucao_ocorrencias');
    }
};
