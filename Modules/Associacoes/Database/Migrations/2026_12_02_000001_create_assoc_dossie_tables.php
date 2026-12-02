<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Dossiê privado da rede ([W] 2026-12-02: "gerente de associações na parte admin, privado,
 * com as consultas de leis e os dados vinculados a cada associação").
 *
 * - assoc_leis: biblioteca de leis da rede. Cadastra uma vez; aparece no dossiê de toda
 *   associação da mesma cidade/UF e, com publicar_site = 1, na página pública /direitos/leis.
 * - assoc_mapa: mapeamento nacional de associações e grupos (vinha do artifact "Gerente de
 *   Associações"). `publico` = dados que podem ir ao site; `interno` = só a diretoria vê.
 * - assoc_tarefas: tarefas da rede (também vinham do Gerente).
 * - assoc_associacoes.uf e .notas_internas: UF para casar leis estaduais; notas só da diretoria.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assoc_leis')) {
            Schema::create('assoc_leis', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('chave', 80)->nullable()->comment('id de origem (Gerente/site), para importar sem duplicar');
                $t->string('nivel', 20)->comment('federal|estadual|municipal|outro');
                $t->char('uf', 2)->nullable();
                $t->string('cidade', 120)->nullable();
                $t->string('numero', 191)->comment('ex.: Lei 15.176');
                $t->string('data', 40)->nullable();
                $t->string('titulo', 191);
                $t->text('resumo')->nullable()->comment('o que diz');
                $t->text('como_usar')->nullable();
                $t->string('situacao', 20)->default('vigor')->comment('vigor|verificacao|proposta');
                $t->string('confianca', 10)->nullable()->comment('alta|media|baixa');
                $t->string('oficial', 500)->nullable()->comment('link do texto oficial ou da fonte');
                $t->string('guia', 60)->nullable()->comment('página de Direitos que explica a lei');
                $t->string('nota', 255)->nullable();
                $t->boolean('publicar_site')->default(false);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'chave'], 'assoc_leis_biz_chave_unique');
                $t->index(['business_id', 'nivel'], 'assoc_leis_biz_nivel_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (! Schema::hasTable('assoc_mapa')) {
            Schema::create('assoc_mapa', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('chave', 80);
                $t->string('nome', 191);
                $t->string('sigla', 40)->nullable();
                $t->char('uf', 2)->nullable();
                $t->string('cidade', 120)->nullable();
                $t->string('regiao', 40)->nullable();
                $t->string('cnpj', 18)->nullable();
                $t->string('abertura', 10)->nullable()->comment('AAAA-MM ou AAAA-MM-DD');
                $t->string('status', 40)->nullable();
                $t->string('tipo', 60)->nullable();
                $t->string('verificacao', 191)->nullable();
                $t->json('publico')->nullable();
                $t->json('interno')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'chave'], 'assoc_mapa_biz_chave_unique');
                $t->index(['business_id', 'uf'], 'assoc_mapa_biz_uf_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (! Schema::hasTable('assoc_tarefas')) {
            Schema::create('assoc_tarefas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('chave', 80);
                $t->string('destino', 40)->nullable();
                $t->string('titulo', 255);
                $t->text('detalhe')->nullable();
                $t->boolean('feito')->default(false);
                $t->unsignedInteger('ordem')->default(0);
                $t->timestamps();
                $t->unique(['business_id', 'chave'], 'assoc_tarefas_biz_chave_unique');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        Schema::table('assoc_associacoes', function (Blueprint $t) {
            if (! Schema::hasColumn('assoc_associacoes', 'uf')) {
                $t->char('uf', 2)->nullable()->after('cidade');
            }
            if (! Schema::hasColumn('assoc_associacoes', 'notas_internas')) {
                $t->text('notas_internas')->nullable();
            }
            if (! Schema::hasColumn('assoc_associacoes', 'plano')) {
                $t->string('plano', 20)->nullable()->comment('null|associacao|premium — Premium abre o dossiê para a própria associação');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_tarefas');
        Schema::dropIfExists('assoc_mapa');
        Schema::dropIfExists('assoc_leis');
        Schema::table('assoc_associacoes', function (Blueprint $t) {
            foreach (['uf', 'notas_internas', 'plano'] as $c) {
                if (Schema::hasColumn('assoc_associacoes', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
