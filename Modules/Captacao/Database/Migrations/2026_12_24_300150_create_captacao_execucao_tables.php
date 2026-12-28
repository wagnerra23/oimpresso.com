<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Execução do projeto: remanejamento com aprovação, despesa rateada, frequência por meta e conta própria. Só cria. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('captacao_projetos', 'conta_id')) {
            Schema::table('captacao_projetos', fn (Blueprint $t) => $t->unsignedInteger('conta_id')->nullable()->comment('conta bancária só deste projeto (fin_contas_bancarias)'));
        }
        if (! Schema::hasColumn('captacao_projetos', 'assinado_em')) {
            Schema::table('captacao_projetos', function (Blueprint $t) {
                $t->date('assinado_em')->nullable()->comment('assinatura do termo (Lei 13.019/2014, art. 11)');
                $t->date('prestacao_analise_ate')->nullable();
                $t->string('prestacao_resultado', 12)->nullable()->comment('regular|ressalvas|irregular');
                $t->date('prestacao_analisada_em')->nullable();
                $t->json('equipe_publica')->nullable()->comment('{total, funcoes: [{funcao, valor}]}, sem nome de pessoa');
            });
        }
        if (! Schema::hasColumn('captacao_comprovantes', 'rateio_id')) {
            Schema::table('captacao_comprovantes', fn (Blueprint $t) => $t->unsignedBigInteger('rateio_id')->nullable()->index());
        }
        $this->criar('captacao_remanejamentos', function (Blueprint $t) {
            $t->unsignedBigInteger('projeto_id');
            $t->unsignedBigInteger('de_item_id');
            $t->unsignedBigInteger('para_item_id');
            $t->decimal('valor', 14, 2);
            $t->string('motivo', 500);
            $t->string('situacao', 10)->default('pedido')->comment('pedido|aprovado|recusado');
            $t->string('aprovado_por_orgao', 191)->nullable()->comment('quem do órgão autorizou e quando, quando o termo pede');
            $t->unsignedInteger('decidido_por')->nullable();
            $t->timestamp('decidido_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('projeto_id')->references('id')->on('captacao_projetos');
            $t->foreign('de_item_id')->references('id')->on('captacao_plano_itens');
            $t->foreign('para_item_id')->references('id')->on('captacao_plano_itens');
        });
        $this->criar('captacao_rateios', function (Blueprint $t) {
            $t->string('descricao', 191);
            $t->string('numero_nota', 60);
            $t->string('fornecedor', 191);
            $t->decimal('total', 14, 2);
            $t->date('pago_em');
            $t->json('partes')->comment('[{projeto_id, plano_item_id, percentual, valor}]');
            $t->unsignedInteger('created_by');
            $t->timestamps();
        });
        $this->criar('captacao_frequencias', function (Blueprint $t) {
            $t->unsignedBigInteger('projeto_id');
            $t->unsignedBigInteger('plano_item_id')->comment('a meta que a oficina cumpre');
            $t->date('dia');
            $t->string('oficina', 120);
            $t->unsignedInteger('contact_id');
            $t->boolean('presente');
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['projeto_id', 'dia', 'oficina', 'contact_id'], 'capt_freq_uq');
            $t->index(['business_id', 'plano_item_id'], 'capt_freq_item_idx');
            $t->foreign('projeto_id')->references('id')->on('captacao_projetos');
            $t->foreign('plano_item_id')->references('id')->on('captacao_plano_itens');
            $t->foreign('contact_id')->references('id')->on('contacts');
        });
    }

    public function down(): void
    {
        foreach (['captacao_frequencias', 'captacao_rateios', 'captacao_remanejamentos'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('captacao_comprovantes', fn (Blueprint $t) => $t->dropColumn('rateio_id'));
        Schema::table('captacao_projetos', fn (Blueprint $t) => $t->dropColumn(['conta_id', 'assinado_em', 'prestacao_analise_ate', 'prestacao_resultado', 'prestacao_analisada_em', 'equipe_publica']));
    }

    private function criar(string $tabela, Closure $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->index('business_id');
            $t->foreign('business_id')->references('id')->on('business');
            $colunas($t);
        });
    }
};
