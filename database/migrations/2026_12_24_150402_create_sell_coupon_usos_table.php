<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Qual venda gastou qual cupom (UC-VLOJ-209 a 214): é por aqui que o uso volta quando a venda é cancelada. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sell_coupon_usos')) {
            return;
        }
        Schema::create('sell_coupon_usos', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('sell_coupon_id');
            // Sem chave estrangeira: a venda excluída some, e a prova de que o uso voltou fica.
            $t->unsignedInteger('transaction_id')->unique('sell_coupon_usos_venda_uq');
            $t->decimal('desconto', 22, 4);
            $t->dateTime('devolvido_em')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'sell_coupon_id'], 'sell_coupon_usos_cupom_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sell_coupon_usos');
    }
};
