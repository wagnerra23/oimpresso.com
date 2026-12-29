<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-ESTOQUE-012: de que endereço bloqueado a perda saiu, para excluir o ajuste devolver ao mesmo lugar (UC-SUPRI-71). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('estoque_baixas_por_endereco')) {
            return;
        }
        Schema::create('estoque_baixas_por_endereco', function (Blueprint $t): void {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('transaction_id');
            $t->unsignedBigInteger('endereco_id');
            $t->unsignedInteger('variation_id');
            $t->decimal('quantidade', 22, 4);
            $t->timestamps();
            $t->index(['business_id', 'transaction_id'], 'estoque_baixas_end_biz_tx_idx');
            $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estoque_baixas_por_endereco');
    }
};
