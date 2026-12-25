<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quantas peças de cada linha consignada já entraram num acerto com o fornecedor (chave `consignado_do_fornecedor`).
 * O acerto é uma compra sem itens (só dinheiro); excluí-lo apaga estas linhas, e as peças voltam a "a acertar".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_consignado_acertos')) {
            return;
        }
        Schema::create('loja_consignado_acertos', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('compra_id')->comment('A entrada consignada (transactions.sub_type = consignado)');
            $table->unsignedInteger('acerto_id')->comment('A compra do acerto (transactions.sub_type = acerto_consignado)');
            $table->unsignedInteger('purchase_line_id');
            $table->decimal('quantidade', 22, 4)->comment('Negativa quando a cliente devolveu peça já acertada');
            $table->decimal('custo', 22, 4);
            $table->timestamps();

            $table->unique(['acerto_id', 'purchase_line_id'], 'loja_consig_acerto_linha_uq');
            $table->index(['business_id', 'compra_id'], 'loja_consig_biz_compra_idx');
            $table->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            $table->foreign('compra_id')->references('id')->on('transactions')->cascadeOnDelete();
            $table->foreign('acerto_id')->references('id')->on('transactions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_consignado_acertos');
    }
};
