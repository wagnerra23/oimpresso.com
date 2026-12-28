<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regras de preço da gráfica (US-COMVIS-032..034): faixa por quantidade ou m², preço de contrato por cliente, urgência,
 * dificuldade, tinta, preparo, pedido mínimo, margem mínima, instalação por componente, chapa inteira, material do
 * cliente e modelo de produto composto.
 *
 * Só acrescenta: sem regra cadastrada e com a função "regras_preco" desligada, a calculadora dá o mesmo número de hoje.
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice.
 */
return new class extends Migration {
    private const COLUNAS = [
        'comvis_materiais' => ['chapa_largura_m', 'chapa_altura_m', 'preco_aplicacao_m2', 'garantia_meses'],
        'comvis_orcamentos' => ['regra_urgencia_id', 'instalacao_json'],
        'comvis_orcamento_itens' => ['preco_origem', 'material_do_cliente', 'chapas'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('comvis_regras_preco')) {
            Schema::create('comvis_regras_preco', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('tipo', 30)->comment('ver RegraDePreco::TIPOS');
                $t->string('nome', 80);
                $t->unsignedBigInteger('material_id')->nullable()->comment('nulo = todos os materiais');
                $t->unsignedInteger('contato_id')->nullable()->comment('contrato: o cliente');
                $t->decimal('a_partir_de', 12, 3)->default(0)->comment('m², unidades, metros de altura ou número de alterações');
                $t->string('modo', 20)->default('fixo')->comment('preco, percentual, m2, unidade ou fixo');
                $t->decimal('valor', 12, 2)->default(0);
                $t->date('vale_de')->nullable();
                $t->date('vale_ate')->nullable();
                $t->boolean('ativo')->default(true);
                $t->timestamps();
                $t->index(['business_id', 'tipo', 'ativo'], 'idx_cv_regras_biz_tipo');
                $t->foreign('business_id', 'fk_cv_regras_business')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('material_id', 'fk_cv_regras_material')->references('id')->on('comvis_materiais')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('comvis_modelos')) {
            Schema::create('comvis_modelos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('nome', 80);
                $t->json('pecas_json')->comment('peças que nascem da largura × altura: ver ModeloDeProduto');
                $t->boolean('ativo')->default(true);
                $t->timestamps();
                $t->unique(['business_id', 'nome'], 'uq_cv_modelos_biz_nome');
                $t->foreign('business_id', 'fk_cv_modelos_business')->references('id')->on('business')->onDelete('cascade');
            });
        }
        if (! Schema::hasColumn('comvis_materiais', 'chapa_largura_m')) {
            Schema::table('comvis_materiais', function (Blueprint $t) {
                $t->decimal('chapa_largura_m', 8, 3)->nullable()->comment('vendido em chapa inteira: cobra as chapas usadas');
                $t->decimal('chapa_altura_m', 8, 3)->nullable();
                $t->decimal('preco_aplicacao_m2', 12, 2)->nullable()->comment('quando o cliente traz o material');
                $t->unsignedSmallInteger('garantia_meses')->nullable();
            });
        }
        if (! Schema::hasColumn('comvis_orcamentos', 'instalacao_json')) {
            Schema::table('comvis_orcamentos', function (Blueprint $t) {
                $t->unsignedBigInteger('regra_urgencia_id')->nullable();
                $t->json('instalacao_json')->nullable()->comment('deslocamento, pessoas, altura e equipamentos que formaram o valor');
            });
        }
        if (! Schema::hasColumn('comvis_orcamento_itens', 'preco_origem')) {
            Schema::table('comvis_orcamento_itens', function (Blueprint $t) {
                $t->string('preco_origem', 20)->nullable()->comment('manual, tabela, faixa ou contrato (nulo = antes das regras)');
                $t->boolean('material_do_cliente')->default(false);
                $t->unsignedInteger('chapas')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('comvis_modelos');
        Schema::dropIfExists('comvis_regras_preco');
        foreach (self::COLUNAS as $tabela => $colunas) {
            if (Schema::hasColumn($tabela, $colunas[0])) {
                Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn($colunas));
            }
        }
    }
};
