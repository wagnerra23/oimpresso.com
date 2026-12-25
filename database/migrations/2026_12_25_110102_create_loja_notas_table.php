<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A nota de cada condicional e de cada transferência, com o que falta e a conferência na chegada (UC-VLOJ-650 a 669). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_notas')) {
            return;
        }
        Schema::create('loja_notas', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('origem', 30);
            $t->unsignedBigInteger('origem_id');
            $t->string('situacao', 12); // preparada, falta, fora, descartada
            $t->string('motivo', 500)->nullable();
            $t->json('conferencia')->nullable(); // só na transferência: o que a nota diz contra o que chegou
            $t->dateTime('conferida_em')->nullable();
            $t->unsignedInteger('conferida_por')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'origem', 'origem_id'], 'loja_notas_origem_un');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_notas');
    }
};
