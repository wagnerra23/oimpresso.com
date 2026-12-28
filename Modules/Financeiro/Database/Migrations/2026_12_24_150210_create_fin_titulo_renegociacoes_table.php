<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Renegociação de parcelas (chave `crediario`): o acordo é um agrupamento (`fin_titulo_agrupamentos`, que guarda de
 * onde cada valor veio) e esta linha diz os termos dele. Agrupamento sem linha aqui é o de sempre.
 * Só tabela nova; nada antigo muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fin_titulo_renegociacoes')) {
            return;
        }
        Schema::create('fin_titulo_renegociacoes', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('agrupamento_id');
            $t->decimal('saldo_antigo', 15, 4)->comment('Σ do aberto das parcelas trocadas');
            $t->decimal('acrescimo', 15, 4)->default(0);
            $t->decimal('desconto', 15, 4)->default(0);
            $t->decimal('entrada', 15, 4)->default(0);
            $t->unsignedSmallInteger('parcelas');
            $t->timestamps();
            $t->unique(['business_id', 'agrupamento_id'], 'fin_renegociacoes_biz_agrup_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fin_titulo_renegociacoes');
    }
};
