<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-ESTOQUE-090: quem espera uma peça ou tamanho em falta, na ordem em que pediu. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_espera_tamanho')) {
            Schema::create('loja_espera_tamanho', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id');
                $t->unsignedInteger('contact_id');
                $t->unsignedInteger('variation_id');
                $t->decimal('quantidade', 22, 4);
                $t->unsignedBigInteger('remessa_id')->nullable()->comment('a reserva que guardou a peça');
                $t->dateTime('avisado_em')->nullable();
                $t->unsignedInteger('avisado_por')->nullable();
                $t->dateTime('encerrado_em')->nullable()->comment('a pessoa saiu da fila sem reserva');
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->index(['business_id', 'location_id', 'variation_id'], 'loja_espera_biz_loc_var_idx');
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
                $t->foreign('location_id')->references('id')->on('business_locations')->cascadeOnDelete();
                $t->foreign('contact_id')->references('id')->on('contacts')->cascadeOnDelete();
                $t->foreign('variation_id')->references('id')->on('variations')->cascadeOnDelete();
                $t->foreign('remessa_id')->references('id')->on('consignacao_remessas')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_espera_tamanho');
    }
};
