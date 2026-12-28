<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Etiqueta de RFID de cada peça e o que já foi lido em cada contagem (UC-VLOJ-566 a 568). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_etiquetas_rfid')) {
            Schema::create('loja_etiquetas_rfid', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('epc', 64);
                $t->unsignedInteger('variation_id');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'epc'], 'loja_rfid_epc_uq');
                $t->index('variation_id', 'loja_rfid_var_ix');
            });
        }
        if (! Schema::hasTable('loja_rfid_lidas')) {
            Schema::create('loja_rfid_lidas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('contagem_id');
                $t->string('epc', 64);
                $t->unsignedBigInteger('item_id'); // o item contado; se a peça for recontada, o item é outro e a etiqueta vale de novo
                $t->timestamps();
                $t->unique(['contagem_id', 'epc'], 'loja_rfid_lida_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_rfid_lidas');
        Schema::dropIfExists('loja_etiquetas_rfid');
    }
};
