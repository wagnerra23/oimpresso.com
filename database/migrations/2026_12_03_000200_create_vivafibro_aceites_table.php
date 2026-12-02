<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Aceite versionado dos documentos da adesão VivaFibro (C1-08 · ADR 0471 D4): termos de uso,
 * política de privacidade e contrato de operador de dados. Append-only: um aceite nunca é
 * alterado nem apagado; versão nova = aceite novo. `sha256` prova QUAL texto foi aceito.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vivafibro_aceites')) {
            return;
        }
        Schema::create('vivafibro_aceites', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->string('documento', 20)->comment('termos|privacidade|operador');
            $t->string('versao', 20);
            $t->char('sha256', 64)->comment('hash do texto aceito');
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('aceito_em');
            $t->index(['business_id', 'documento'], 'vf_aceites_biz_doc_idx');
            $t->unique(['business_id', 'documento', 'versao'], 'vf_aceites_biz_doc_versao_unique');
            $t->foreign('business_id')->references('id')->on('business');
            $t->foreign('user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vivafibro_aceites');
    }
};
