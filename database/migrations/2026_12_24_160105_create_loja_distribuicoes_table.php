<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** De qual compra saiu cada transferência da distribuição, para a mesma compra não ser dividida duas vezes (chave `distribuir_compra`). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_distribuicoes')) {
            return;
        }
        Schema::create('loja_distribuicoes', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('compra_id');
            $table->unsignedInteger('transferencia_id')->comment('transactions.type = sell_transfer');
            $table->timestamps();

            $table->unique('transferencia_id', 'loja_distribuicoes_transf_uq');
            $table->index(['business_id', 'compra_id'], 'loja_distribuicoes_biz_compra_idx');
            $table->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            $table->foreign('compra_id')->references('id')->on('transactions')->cascadeOnDelete();
            $table->foreign('transferencia_id')->references('id')->on('transactions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_distribuicoes');
    }
};
