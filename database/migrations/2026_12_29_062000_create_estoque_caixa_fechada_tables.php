<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-ESTOQUE-093: de quantas em quantas unidades o produto é vendido, e a venda quebrada que a gerente liberou. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('estoque_caixa_fechada')) {
            Schema::create('estoque_caixa_fechada', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('product_id');
                $t->decimal('multiplo', 22, 4);
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->unique(['business_id', 'product_id'], 'estoque_caixa_biz_prod_uq');
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
                $t->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('estoque_caixa_liberacoes')) {
            Schema::create('estoque_caixa_liberacoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('product_id');
                $t->unsignedInteger('contact_id');
                $t->decimal('quantidade', 22, 4);
                $t->date('vale_ate');
                $t->unsignedInteger('transaction_id')->nullable()->comment('a venda que usou');
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->index(['business_id', 'product_id', 'contact_id'], 'estoque_caixa_lib_biz_idx');
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
                $t->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
                $t->foreign('contact_id')->references('id')->on('contacts')->cascadeOnDelete();
                $t->foreign('transaction_id')->references('id')->on('transactions')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estoque_caixa_liberacoes');
        Schema::dropIfExists('estoque_caixa_fechada');
    }
};
