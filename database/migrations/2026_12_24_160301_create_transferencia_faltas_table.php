<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** O que faltou numa transferência conferida e o destino que a gerente deu (UC-VLOJ-400 a 403). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transferencia_faltas')) {
            return;
        }
        Schema::create('transferencia_faltas', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('transferencia_id'); // a transferência conferida (sell_transfer)
            $t->string('transferencia_ref', 60);
            $t->unsignedInteger('falta_transferencia_id')->nullable(); // a parte que não chegou, em trânsito até a decisão
            $t->unsignedInteger('origem_id');
            $t->unsignedInteger('destino_id');
            $t->unsignedInteger('product_id');
            $t->unsignedInteger('variation_id');
            $t->decimal('enviada', 22, 4);
            $t->decimal('recebida', 22, 4);
            $t->decimal('falta', 22, 4);
            $t->string('decisao', 10)->nullable(); // origem | perda | chegou
            $t->string('motivo', 12)->nullable(); // o mesmo do ajuste de estoque
            $t->string('observacao', 160)->nullable();
            $t->unsignedInteger('ajuste_id')->nullable(); // o ajuste de estoque da perda
            $t->unsignedInteger('conferida_por');
            $t->unsignedInteger('decidida_por')->nullable();
            $t->dateTime('decidida_em')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'decisao'], 'transf_faltas_abertas_ix');
            $t->index('falta_transferencia_id', 'transf_faltas_transf_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transferencia_faltas');
    }
};
