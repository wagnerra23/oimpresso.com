<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Emendas parlamentares até o pagamento (US-CAPT-006 · ADR 0452, decisão [W] do lote C2 no SPEC).
 *
 * Regras fixadas no banco:
 *  - Toda tabela tem `business_id` NOT NULL, indexado e com FK (ADR 0093).
 *  - Beneficiária (município ou entidade) é texto, nome + CNPJ, como o proponente (D3).
 *  - Valores em decimal(22,4), o padrão do núcleo; a tela formata em runtime.
 *  - Situação em lista fechada no Model (Emenda::SITUACOES), com a data da última mudança.
 *  - Pendência do SIGEF/SC Transferências não se apaga: é marcada como resolvida.
 *  - Envio ao SIGEF continua no sistema do Estado (fora da ADR 0452).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('captacao_emendas')) {
            Schema::create('captacao_emendas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('numero', 30)->comment('número da emenda');
                $t->unsignedSmallInteger('ano');
                $t->string('deputado_nome', 191);
                $t->string('deputado_partido', 20)->nullable();
                $t->date('indicada_em')->nullable();
                $t->text('objeto')->nullable();
                $t->string('beneficiaria_tipo', 20)->comment('municipio|entidade');
                $t->string('beneficiaria_nome', 191);
                $t->string('beneficiaria_cnpj', 18)->nullable();
                $t->decimal('valor_indicado', 22, 4);
                $t->decimal('valor_pago', 22, 4)->nullable();
                $t->string('situacao', 20)->default('indicada')->comment('lista em Emenda::SITUACOES');
                $t->date('situacao_desde')->nullable();
                $t->string('sigef_numero', 60)->nullable()->comment('nº do cadastro no SIGEF/SC Transferências');
                $t->date('sigef_cadastrada_em')->nullable();
                $t->date('prestacao_contas_ate')->nullable();
                $t->unsignedBigInteger('projeto_id')->nullable();
                $t->unsignedBigInteger('fonte_id')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'ano', 'numero'], 'capt_emenda_biz_ano_num_unique');
                $t->index(['business_id', 'situacao'], 'capt_emenda_biz_sit_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('projeto_id')->references('id')->on('captacao_projetos');
                $t->foreign('fonte_id')->references('id')->on('captacao_fontes');
            });
        }

        if (! Schema::hasTable('captacao_emenda_pendencias')) {
            Schema::create('captacao_emenda_pendencias', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('emenda_id');
                $t->string('descricao', 255);
                $t->date('prazo')->nullable();
                $t->date('resolvida_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'emenda_id'], 'capt_pend_biz_emenda_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('emenda_id')->references('id')->on('captacao_emendas');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('captacao_emenda_pendencias');
        Schema::dropIfExists('captacao_emendas');
    }
};