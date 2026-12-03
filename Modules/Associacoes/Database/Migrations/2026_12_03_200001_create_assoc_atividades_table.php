<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Atividades realizadas pela associação (US-ASSOC-035 · canvas AssocAtividades): oficina, encontro,
 * palestra, feira, ação de rua. Base do relatório de atividades em PDF (canvas
 * AssocRelatorioAtividades), da prestação de contas dos projetos e da tela de Relatórios.
 *
 *  - `business_id` NOT NULL, indexado e com FK (ADR 0093).
 *  - Só números e nomes de atividade: nada de saúde, nem lista nominal de associadas.
 *  - A lista de presença assinada é um documento da associação (`assoc_documentos`, tipo
 *    `lista_presenca`); a atividade só aponta para ela.
 *  - `captacao_projeto_id` liga ao projeto da Captação quando ele existe. Sem FK de propósito: o
 *    Captação é outro pacote e pode não estar instalado; o controller confere a empresa do projeto.
 *  Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_atividades')) {
            return;
        }
        Schema::create('assoc_atividades', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->unsignedBigInteger('associacao_id');
            $t->date('data');
            $t->string('titulo', 191);
            $t->string('tipo', 20)->comment('oficina|encontro|palestra|feira|rua|outro');
            $t->string('local', 191)->nullable();
            $t->unsignedSmallInteger('duracao_min')->nullable()->comment('duração em minutos');
            $t->string('responsavel', 120)->nullable();
            $t->unsignedInteger('presentes')->default(0);
            $t->unsignedInteger('associadas_presentes')->nullable();
            $t->unsignedBigInteger('captacao_projeto_id')->nullable()->comment('projeto da Captação (sem FK: outro pacote)');
            $t->unsignedBigInteger('lista_documento_id')->nullable()->comment('lista de presença em assoc_documentos');
            $t->text('observacao')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'associacao_id', 'data'], 'assoc_ativ_biz_assoc_data_idx');
            $t->foreign('business_id')->references('id')->on('business');
            $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
            $t->foreign('lista_documento_id')->references('id')->on('assoc_documentos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_atividades');
    }
};
