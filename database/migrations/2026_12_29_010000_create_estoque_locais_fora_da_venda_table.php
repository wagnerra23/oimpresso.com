<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-ESTOQUE-020: locais da empresa marcados como "não vende e não repõe" (o depósito de defeito). Um registro = marcado. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('estoque_locais_fora_da_venda')) {
            return;
        }
        Schema::create('estoque_locais_fora_da_venda', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('location_id');
            $t->unsignedInteger('created_by');
            $t->timestamps();
            // A empresa vem primeiro: o índice único serve também às consultas por empresa.
            $t->unique(['business_id', 'location_id'], 'estoque_locais_fora_venda_uniq');
            $t->foreign('business_id', 'estoque_locais_fora_venda_biz_fk')->references('id')->on('business')->cascadeOnDelete();
            $t->foreign('location_id', 'estoque_locais_fora_venda_loc_fk')->references('id')->on('business_locations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estoque_locais_fora_da_venda');
    }
};
