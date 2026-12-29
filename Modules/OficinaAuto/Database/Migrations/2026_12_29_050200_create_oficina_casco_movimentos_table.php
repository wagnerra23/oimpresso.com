<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-OFICINA-052: o casco que voltou ao fornecedor, o que ele recusou e o crédito que ele pagou. Só acrescenta.
 * O valor do casco continua em `oficina_os_item_fichas.casco_valor`, por unidade.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('oficina_casco_movimentos')) {
            return;
        }
        Schema::create('oficina_casco_movimentos', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('service_order_id');
            $t->unsignedBigInteger('item_id');
            $t->string('tipo', 12); // voltou | recusado | credito
            $t->decimal('quantidade', 22, 4)->default(0);
            $t->decimal('valor', 22, 2);
            $t->string('motivo')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'item_id'], 'of_casco_mov_item_idx');
            $t->index(['business_id', 'service_order_id'], 'of_casco_mov_os_idx');
            $t->foreign('business_id', 'of_casco_mov_biz_fk')->references('id')->on('business')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oficina_casco_movimentos');
    }
};
