<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Foto arrumada da peça e a original dela, para poder voltar (UC-VLOJ-579 a 581). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_fotos_da_peca')) {
            return;
        }
        Schema::create('loja_fotos_da_peca', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('product_id');
            $t->string('original', 191); // arquivos em uploads/img: nenhum é apagado
            $t->string('nova', 191);
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'product_id'], 'loja_fotos_peca_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_fotos_da_peca');
    }
};
