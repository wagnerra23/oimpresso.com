<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Preço por quantidade do pedido digitado pela grade (UC-VLOJ-500 a 505): a partir de N peças do modelo, X% a menos. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_faixas_de_preco')) {
            return;
        }
        Schema::create('loja_faixas_de_preco', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('minimo'); // peças do mesmo modelo, somando cores e tamanhos
            $t->decimal('desconto_pct', 5, 2);
            $t->unsignedInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'minimo'], 'loja_faixas_de_preco_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_faixas_de_preco');
    }
};
