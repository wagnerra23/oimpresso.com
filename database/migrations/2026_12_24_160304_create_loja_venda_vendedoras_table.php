<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Venda dividida entre vendedoras: quanto da comissão é de cada uma (UC-VLOJ-425 a 428). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_venda_vendedoras')) {
            return;
        }
        Schema::create('loja_venda_vendedoras', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('transaction_id');
            $t->unsignedInteger('user_id');
            $t->decimal('pct', 5, 2);
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['transaction_id', 'user_id'], 'loja_venda_vendedoras_uq');
            $t->index(['business_id', 'user_id'], 'loja_venda_vendedoras_quem_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_venda_vendedoras');
    }
};
