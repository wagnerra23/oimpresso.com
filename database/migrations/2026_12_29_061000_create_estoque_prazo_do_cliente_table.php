<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-ESTOQUE-091: validade mínima que cada cliente aceita; sem produto, vale para todos. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('estoque_prazo_do_cliente')) {
            Schema::create('estoque_prazo_do_cliente', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->unsignedInteger('product_id')->nullable();
                $t->unsignedSmallInteger('dias');
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->index(['business_id', 'contact_id', 'product_id'], 'estoque_prazo_cli_biz_idx');
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
                $t->foreign('contact_id')->references('id')->on('contacts')->cascadeOnDelete();
                $t->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estoque_prazo_do_cliente');
    }
};
