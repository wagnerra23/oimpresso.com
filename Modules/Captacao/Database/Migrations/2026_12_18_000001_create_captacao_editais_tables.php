<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0504 onda 2 — robô de editais.
 *
 * As duas tabelas NÃO têm business_id, por decisão da ADR 0504 (exceção da ADR 0093, contrato em
 * governance/multi-tenant-global-model-contract.json): guardam editais públicos e as páginas
 * oficiais que os anunciam, iguais para toda empresa. Nenhum dado de empresa nem dado pessoal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('captacao_editais_paginas')) {
            Schema::create('captacao_editais_paginas', function (Blueprint $t) {
                $t->id();
                $t->string('nome', 191);
                $t->string('url', 500);
                $t->char('url_hash', 64)->unique('capt_edpag_url_hash_unique')->comment('sha256 da url: a url passa do limite de índice');
                $t->boolean('ativa')->default(true);
                $t->char('ultimo_hash', 64)->nullable()->comment('sha256 do texto lido: igual ao anterior = não chama a IA');
                $t->timestamp('lida_em')->nullable();
                $t->text('ultimo_erro')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('captacao_editais_catalogo')) {
            Schema::create('captacao_editais_catalogo', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('pagina_id')->nullable();
                $t->string('origem', 30)->comment('robo | manual');
                $t->char('origem_id', 64)->comment('sha256 do link (ou página + título) para não duplicar');
                $t->string('situacao', 20)->default('pendente')->comment('pendente | publicado | recusado');
                $t->string('titulo', 255);
                $t->string('orgao', 191)->nullable();
                $t->string('tipo', 30)->default('edital');
                $t->string('numero_edital', 60)->nullable();
                $t->date('inscricao_de')->nullable();
                $t->date('inscricao_ate')->nullable();
                $t->string('link', 500)->nullable();
                $t->json('areas')->nullable();
                $t->string('abrangencia', 120)->nullable()->comment('nacional, UF ou município, como escrito');
                $t->decimal('valor_maximo', 15, 2)->nullable();
                $t->text('resumo')->nullable();
                $t->unsignedInteger('revisado_por')->nullable();
                $t->timestamp('revisado_em')->nullable();
                $t->timestamps();
                $t->unique(['origem', 'origem_id'], 'capt_edcat_origem_unique');
                $t->index(['situacao', 'inscricao_ate'], 'capt_edcat_situacao_prazo_idx');
                $t->foreign('pagina_id', 'capt_edcat_pagina_fk')->references('id')->on('captacao_editais_paginas')->nullOnDelete();
                $t->foreign('revisado_por', 'capt_edcat_revisor_fk')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('captacao_editais_catalogo');
        Schema::dropIfExists('captacao_editais_paginas');
    }
};
