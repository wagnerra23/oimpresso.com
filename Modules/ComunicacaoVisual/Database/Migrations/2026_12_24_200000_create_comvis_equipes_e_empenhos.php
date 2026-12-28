<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gráfica grande (US-COMVIS-051..054): equipe de venda com supervisor e meta, empenho do governo com saldo por item, OS
 * produzida em outra unidade e origem do pedido feito pela internet. Só acrescenta; funções desligadas em `comvis_recursos`.
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice em toda tabela.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('comvis_os', 'producao_location_id')) {
            Schema::table('comvis_os', fn (Blueprint $t) => $t->unsignedInteger('producao_location_id')->nullable()->comment('unidade que produz, se não for a que vendeu'));
        }
        if (! Schema::hasColumn('comvis_orcamentos', 'empenho_id')) {
            Schema::table('comvis_orcamentos', function (Blueprint $t) {
                $t->unsignedBigInteger('empenho_id')->nullable();
                $t->boolean('pela_internet')->default(false);
            });
        }
        if (! Schema::hasTable('comvis_equipes_venda')) {
            Schema::create('comvis_equipes_venda', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('nome', 80);
                $t->unsignedInteger('supervisor_id');
                $t->json('vendedores_json')->comment('ids dos usuários da equipe');
                $t->decimal('meta_mes', 15, 2);
                $t->decimal('pct_supervisor', 6, 3)->comment('sobre o vendido pela equipe');
                $t->decimal('pct_com_meta', 6, 3)->nullable()->comment('no lugar do outro, quando a equipe bate a meta');
                $t->boolean('ativo')->default(true);
                $t->timestamps();
                $t->index(['business_id', 'ativo'], 'idx_cv_equipes_biz');
                $t->foreign('business_id', 'fk_cv_equipes_business')->references('id')->on('business')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('comvis_empenhos')) {
            Schema::create('comvis_empenhos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contato_id');
                $t->string('numero', 60);
                $t->date('vale_ate');
                $t->boolean('ativo')->default(true);
                $t->timestamps();
                $t->unique(['business_id', 'contato_id', 'numero'], 'uq_cv_empenho_numero');
                $t->foreign('business_id', 'fk_cv_empenhos_business')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('contato_id', 'fk_cv_empenhos_contato')->references('id')->on('contacts')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('comvis_empenho_itens')) {
            Schema::create('comvis_empenho_itens', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('empenho_id');
                $t->unsignedBigInteger('material_id');
                $t->decimal('m2', 12, 3)->comment('quantidade empenhada');
                $t->decimal('preco_m2', 12, 2);
                $t->timestamps();
                $t->unique(['empenho_id', 'material_id'], 'uq_cv_empenho_material');
                $t->index('business_id', 'idx_cv_emp_itens_biz');
                $t->foreign('business_id', 'fk_cv_emp_itens_business')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('empenho_id', 'fk_cv_emp_itens_empenho')->references('id')->on('comvis_empenhos')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('comvis_empenho_itens');
        Schema::dropIfExists('comvis_empenhos');
        Schema::dropIfExists('comvis_equipes_venda');
        if (Schema::hasColumn('comvis_orcamentos', 'empenho_id')) {
            Schema::table('comvis_orcamentos', fn (Blueprint $t) => $t->dropColumn(['empenho_id', 'pela_internet']));
        }
        if (Schema::hasColumn('comvis_os', 'producao_location_id')) {
            Schema::table('comvis_os', fn (Blueprint $t) => $t->dropColumn('producao_location_id'));
        }
    }
};
