<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fotos separadas pela compradora e o que a IA leu das roupas nelas (UC-VLOJ-698 a 706). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_tendencias')) {
            Schema::create('loja_tendencias', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index('loja_tend_biz_ix');
                $t->string('nome', 80);
                $t->unsignedInteger('created_by');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('loja_tendencia_fotos')) {
            Schema::create('loja_tendencia_fotos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('tendencia_id')->index('loja_tend_foto_ix');
                $t->string('caminho', 191)->nullable(); // no disco privado; nulo = já apagada
                $t->json('pecas')->nullable(); // só palavras da lista de VocabularioDeModa; nulo = a IA ainda não leu
                $t->dateTime('lida_em')->nullable();
                $t->timestamps();
                $t->index(['created_at', 'caminho'], 'loja_tend_foto_velha_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_tendencia_fotos');
        Schema::dropIfExists('loja_tendencias');
    }
};
