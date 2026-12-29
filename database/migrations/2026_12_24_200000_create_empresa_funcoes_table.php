<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Função nova que cada empresa liga quando quiser. Sem linha = desligada. `ajustes` guarda os números
 * e escolhas daquela função (ex.: percentual, dias). Nenhuma função nasce ligada para ninguém.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('empresa_funcoes')) {
            return;
        }
        Schema::create('empresa_funcoes', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->string('area', 30);
            $t->string('funcao', 40);
            $t->boolean('ligada')->default(false);
            $t->json('ajustes')->nullable();
            $t->unsignedInteger('alterada_por')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'area', 'funcao'], 'empresa_funcoes_uq');
            $t->foreign('business_id')->references('id')->on('business');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresa_funcoes');
    }
};
