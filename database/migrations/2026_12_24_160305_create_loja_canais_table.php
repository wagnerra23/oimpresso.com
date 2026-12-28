<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quanto do estoque vai para cada canal de venda na internet (UC-VLOJ-435 a 439). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_canais')) {
            return;
        }
        Schema::create('loja_canais', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('canal', 20); // woocommerce | mercado_livre
            $t->unsignedInteger('guardar')->default(0); // peças de cada tamanho que o canal não vê
            $t->boolean('todas_as_lojas')->default(false); // soma as lojas em vez de só o local do canal
            $t->unsignedInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'canal'], 'loja_canais_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_canais');
    }
};
