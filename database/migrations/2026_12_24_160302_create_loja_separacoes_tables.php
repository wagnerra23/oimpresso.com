<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Peça que sai de outra loja da rede: venda, reserva ou pedido do site (UC-VLOJ-408 a 419). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_separacoes')) {
            Schema::create('loja_separacoes', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('origem', 10); // venda | reserva | site
                $t->unsignedInteger('transaction_id')->nullable(); // a venda; a reserva ganha quando vira venda
                $t->unsignedInteger('loja_sai'); // onde a peça está e é entregue
                $t->unsignedInteger('loja_vendeu'); // onde a venda foi feita
                $t->unsignedInteger('contact_id')->nullable();
                $t->string('modo', 10); // retirada | entrega
                $t->string('endereco', 300)->nullable();
                $t->string('situacao', 10); // separar | pronta | entregue | cancelada
                $t->date('prazo')->nullable(); // reserva: até quando a loja guarda
                $t->string('problema', 160)->nullable();
                $t->string('recebido_por', 120)->nullable();
                $t->unsignedInteger('separada_por')->nullable();
                $t->dateTime('separada_em')->nullable();
                $t->unsignedInteger('entregue_por')->nullable();
                $t->dateTime('entregue_em')->nullable();
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->index(['business_id', 'situacao', 'loja_sai'], 'loja_separacoes_fila_ix');
                $t->index('transaction_id', 'loja_separacoes_venda_ix');
            });
        }
        if (! Schema::hasTable('loja_separacao_itens')) {
            Schema::create('loja_separacao_itens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('separacao_id')->index('loja_separacao_itens_sep_ix');
                $t->unsignedInteger('product_id');
                $t->unsignedInteger('variation_id');
                $t->decimal('quantidade', 22, 4);
                $t->unsignedBigInteger('reserva_id')->nullable(); // stock_reservations, enquanto o saldo só está guardado
                $t->unsignedInteger('transferencia_id')->nullable(); // a transferência que levou a baixa para a loja que vendeu
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_separacao_itens');
        Schema::dropIfExists('loja_separacoes');
    }
};
