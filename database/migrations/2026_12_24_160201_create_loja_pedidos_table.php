<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reserva com sinal e pedido de WhatsApp/Instagram (UC-VLOJ-350 a 357). As peças ficam na remessa de tipo `reserva`
 * (consignacao_remessas); aqui fica o que é do pedido: origem, sinal, entrega e a etapa em que está.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_pedidos')) {
            return;
        }
        Schema::create('loja_pedidos', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('remessa_id')->unique();
            $t->string('origem', 15)->default('balcao');
            $t->string('etapa', 15)->default('reservado');
            $t->string('entrega', 10)->default('retirada');
            $t->string('endereco', 300)->nullable();
            $t->decimal('frete', 22, 4)->default(0);
            $t->string('forma_combinada', 15)->nullable();
            $t->decimal('sinal', 22, 4)->default(0);
            $t->string('sinal_forma', 30)->nullable();
            $t->unsignedInteger('sinal_pagamento_id')->nullable();
            $t->string('sinal_destino', 15)->nullable()->comment('venda, credito, devolvido, retido');
            $t->unsignedInteger('venda_id')->nullable();
            $t->unsignedBigInteger('acerto_id')->nullable();
            $t->dateTime('entregue_em')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'etapa']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_pedidos');
    }
};
