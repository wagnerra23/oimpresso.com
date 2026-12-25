<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pix cobrado no caixa antes de gravar a venda (UC-VLOJ-372 a 375): liga a cobrança do banco à venda que a usou, uma vez só. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_pix_no_caixa')) {
            return;
        }
        Schema::create('loja_pix_no_caixa', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('location_id');
            $t->unsignedInteger('user_id');
            $t->unsignedBigInteger('cobranca_id')->unique();
            $t->unsignedInteger('valor_centavos');
            $t->unsignedInteger('transaction_id')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'transaction_id', 'created_at'], 'loja_pix_biz_venda_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_pix_no_caixa');
    }
};
