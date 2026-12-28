<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fechamento do dia de cada loja da rede (UC-VLOJ-420 a 422). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_fechamentos')) {
            return;
        }
        Schema::create('loja_fechamentos', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('location_id');
            $t->date('dia');
            $t->unsignedInteger('vendas');
            $t->decimal('total', 22, 4);
            $t->unsignedInteger('pendencias');
            $t->string('observacao', 300)->nullable();
            $t->unsignedInteger('fechado_por');
            $t->timestamps();
            $t->unique(['business_id', 'location_id', 'dia'], 'loja_fechamentos_dia_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_fechamentos');
    }
};
