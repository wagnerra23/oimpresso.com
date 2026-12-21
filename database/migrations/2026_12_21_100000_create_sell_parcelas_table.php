<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plano de parcelas da Venda V3 (UC-V436) — as parcelas A RECEBER que o operador montou no
 * fechamento: número, valor, vencimento, forma de pagamento e conta de destino.
 *
 * Até aqui o plano era recusado ao gravar (UC-V381) e a venda virava um título só no Financeiro.
 * Quem grava é `App\Services\Sells\PlanoDeParcelasDaVenda`, só pelo ramo `origem_tela` do
 * `SellPosController@store`, dentro da transação da venda. Quem lê é o `TituloAutoService` do
 * Financeiro, que abre um título por parcela enquanto a soma do plano fechar com a venda.
 *
 * `total_da_venda` guarda o total que o plano fechou, para separar "o total mudou" de "chegou
 * pagamento".
 *
 * Valor em reais com 2 casas (o plano é dividido em centavos inteiros na tela). `conta_bancaria_id`
 * é `fin_contas_bancarias.id`, da mesma empresa, ou nulo.
 *
 * Tier 0 (ADR 0093): `business_id` em toda linha e em toda consulta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sell_parcelas')) {
            return;
        }

        Schema::create('sell_parcelas', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id')->index();
            $t->unsignedInteger('transaction_id');
            $t->unsignedTinyInteger('numero');
            $t->decimal('valor', 22, 2);
            $t->date('vencimento');
            $t->string('forma_pagamento', 20);
            $t->unsignedInteger('conta_bancaria_id')->nullable();
            // Total da venda quando o plano foi montado. Se o total mudar depois, o plano deixa de
            // valer; um pagamento novo, não (ele abate as parcelas).
            $t->decimal('total_da_venda', 22, 2);
            $t->timestamps();

            $t->unique(['business_id', 'transaction_id', 'numero'], 'sell_parcelas_biz_venda_num_uq');
            $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            $t->foreign('transaction_id')->references('id')->on('transactions')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sell_parcelas');
    }
};
