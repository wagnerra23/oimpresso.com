<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Campanha "leve N, pague M" (UC-VLOJ-200 a 208). Só acrescenta; sem campanha cadastrada nada muda na venda. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leve_pague_campanhas')) {
            Schema::create('leve_pague_campanhas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('nome', 120);
                $t->unsignedSmallInteger('leva');
                $t->unsignedSmallInteger('paga');
                $t->unsignedInteger('location_id')->nullable(); // nulo = todas as lojas da empresa
                $t->dateTime('inicio');
                $t->dateTime('fim');
                $t->boolean('ativa')->default(true);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'ativa', 'inicio', 'fim'], 'leve_pague_vigencia_ix');
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('leve_pague_alvos')) {
            Schema::create('leve_pague_alvos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('campanha_id');
                $t->string('tipo', 12); // categoria | marca | peca (produto, com todos os tamanhos)
                $t->unsignedInteger('alvo_id');
                $t->unique(['campanha_id', 'tipo', 'alvo_id'], 'leve_pague_alvo_uq');
                $t->foreign('campanha_id')->references('id')->on('leve_pague_campanhas')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('leve_pague_vendas')) {
            // O que cada venda levou de graça. O valor pago por peça fica na própria linha da venda.
            Schema::create('leve_pague_vendas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('campanha_id');
                $t->unsignedInteger('transaction_id');
                $t->unsignedInteger('pecas');
                $t->unsignedInteger('gratis');
                $t->decimal('desconto', 22, 4);
                $t->timestamps();
                $t->index(['business_id', 'campanha_id'], 'leve_pague_vendas_ix');
                $t->foreign('transaction_id')->references('id')->on('transactions')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leve_pague_vendas');
        Schema::dropIfExists('leve_pague_alvos');
        Schema::dropIfExists('leve_pague_campanhas');
    }
};
