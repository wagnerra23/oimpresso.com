<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Grupos de lojas (UC-VLOJ-478 a 480). O sortimento não se guarda aqui: é o `product_locations` de sempre. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_grupos')) {
            Schema::create('loja_grupos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('nome', 60);
                $t->timestamps();
                $t->unique(['business_id', 'nome'], 'loja_grupos_nome_uq');
            });
        }
        if (! Schema::hasTable('loja_grupo_lojas')) {
            Schema::create('loja_grupo_lojas', function (Blueprint $t) {
                $t->unsignedInteger('location_id')->primary(); // uma loja, um grupo
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('grupo_id');
                $t->foreign('grupo_id')->references('id')->on('loja_grupos')->cascadeOnDelete();
                $t->foreign('location_id')->references('id')->on('business_locations')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_grupo_lojas');
        Schema::dropIfExists('loja_grupos');
    }
};
