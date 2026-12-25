<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mínimo e máximo de cada variação (tamanho e cor) em cada loja (chave de loja `minimo_maximo`). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_minimo_maximo')) {
            return;
        }
        Schema::create('loja_minimo_maximo', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('location_id');
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('variation_id');
            $table->decimal('minimo', 22, 4);
            $table->decimal('maximo', 22, 4);
            $table->unsignedInteger('alterado_por')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'location_id', 'variation_id'], 'loja_minmax_unico');
            $table->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            $table->foreign('location_id')->references('id')->on('business_locations')->cascadeOnDelete();
            $table->foreign('variation_id')->references('id')->on('variations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_minimo_maximo');
    }
};
