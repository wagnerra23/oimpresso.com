<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Verba de compra de cada coleção (UC-VLOJ-474). O que já foi gasto não se guarda: sai das compras. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_orcamentos')) {
            return;
        }
        Schema::create('loja_orcamentos', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('colecao', 60);
            $t->decimal('valor', 22, 4);
            $t->unsignedInteger('alterado_por')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'colecao'], 'loja_orcamentos_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_orcamentos');
    }
};
