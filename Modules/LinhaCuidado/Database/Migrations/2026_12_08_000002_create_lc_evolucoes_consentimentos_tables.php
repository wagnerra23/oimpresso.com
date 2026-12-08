<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Evolução publicada e consentimento LGPD (US-LC-006 · ADR 0461 D2/D4).
 *
 *  - lc_consentimentos → o paciente autoriza compartilhar com a equipe do plano; revogar grava
 *    `revogado_em` (a linha é a prova do aceite e não se apaga);
 *  - lc_evolucoes      → só o resumo que o profissional decidiu publicar, com o módulo de origem.
 *    O LinhaCuidado não lê prontuário de nenhum módulo (D4/D5): recebe o texto pronto.
 *
 * business_id com FK (ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lc_consentimentos')) {
            Schema::create('lc_consentimentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->string('versao', 20);
                $t->string('canal', 12)->comment('presencial|app');
                $t->timestamp('concedido_em');
                $t->timestamp('revogado_em')->nullable();
                $t->unsignedInteger('registrado_por')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'plano_id'], 'lc_consent_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('plano_id')->references('id')->on('lc_planos');
            });
        }

        if (! Schema::hasTable('lc_evolucoes')) {
            Schema::create('lc_evolucoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('membro_id')->comment('lc_membros.id do profissional que publicou');
                $t->string('origem', 30)->comment('módulo de profissão que publicou, ou "linhacuidado"');
                $t->string('titulo', 160);
                $t->text('resumo');
                $t->json('escores')->nullable()->comment('números que o profissional decidiu mostrar à equipe');
                $t->timestamp('publicado_em');
                $t->timestamps();
                $t->index(['business_id', 'plano_id', 'publicado_em'], 'lc_evol_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('plano_id')->references('id')->on('lc_planos');
                $t->foreign('membro_id')->references('id')->on('lc_membros');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lc_evolucoes');
        Schema::dropIfExists('lc_consentimentos');
    }
};
