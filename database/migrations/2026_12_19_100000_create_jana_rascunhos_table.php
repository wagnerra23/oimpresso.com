<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rascunho da Jana na tela ao lado (RUNBOOK-tela-unica §8 etapa 2 · UC-JUNICA-34/35).
 *
 * A Jana preenche a mudança e a pessoa salva na tela do módulo. Aqui fica só a PROPOSTA: quem pediu,
 * qual registro, e cada campo com o valor de antes e o novo. Nada do registro muda por esta tabela;
 * quem grava é a tela, pelo caminho de sempre do módulo.
 *
 * `estado`: aberto · salvo · descartado · substituido (outra proposta para o mesmo registro).
 * Tier 0: `business_id` indexado; toda leitura filtra por empresa e por pessoa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jana_rascunhos')) {
            return;
        }
        Schema::create('jana_rascunhos', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->string('tipo', 40);
            $t->unsignedBigInteger('registro_id');
            $t->json('campos');
            $t->string('motivo', 280)->nullable();
            $t->string('estado', 12)->default('aberto');
            $t->timestamps();

            $t->index(['business_id', 'user_id', 'tipo', 'registro_id', 'estado'], 'jana_rasc_biz_user_reg_idx');
            $t->foreign('business_id', 'jana_rasc_business_fk')->references('id')->on('business')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jana_rascunhos');
    }
};
