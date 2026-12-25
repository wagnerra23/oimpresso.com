<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quantas pessoas entraram em cada loja, por hora (UC-VLOJ-569 a 571). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_entradas')) {
            return;
        }
        Schema::create('loja_entradas', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('location_id');
            $t->date('dia');
            $t->unsignedTinyInteger('hora');
            $t->unsignedInteger('entradas');
            $t->string('origem', 10); // mao, arquivo ou contador
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['location_id', 'dia', 'hora'], 'loja_entradas_uq');
            $t->index(['business_id', 'dia'], 'loja_entradas_dia_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_entradas');
    }
};
