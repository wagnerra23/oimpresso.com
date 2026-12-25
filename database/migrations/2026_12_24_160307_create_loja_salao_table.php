<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quantas peças de cada tamanho estão no salão da loja; o resto do saldo está no depósito dela (UC-VLOJ-445 a 447). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_salao')) {
            return;
        }
        Schema::create('loja_salao', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('location_id');
            $t->unsignedInteger('variation_id');
            $t->decimal('no_salao', 22, 4)->default(0); // na última vez que alguém levou ou contou
            $t->unsignedInteger('ideal')->nullable(); // nulo = o padrão da loja
            $t->unsignedInteger('ultima_venda_id')->default(0); // até que venda o número acima já considera
            $t->unsignedInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['location_id', 'variation_id'], 'loja_salao_uq');
            $t->index(['business_id', 'location_id'], 'loja_salao_loja_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_salao');
    }
};
