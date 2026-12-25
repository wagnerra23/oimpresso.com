<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lista da vez e atendimentos do balcão (UC-VLOJ-231 a 234). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_lista_da_vez')) {
            Schema::create('loja_lista_da_vez', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id');
                $t->unsignedInteger('user_id');
                $t->date('dia');
                $t->unsignedInteger('ordem');
                $t->string('situacao', 12); // fila | atendendo | pausa | saiu
                $t->timestamps();
                $t->unique(['business_id', 'location_id', 'dia', 'user_id'], 'loja_vez_dia_uq');
            });
        }
        if (! Schema::hasTable('loja_atendimentos')) {
            Schema::create('loja_atendimentos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id');
                $t->unsignedInteger('user_id');
                $t->boolean('preferencia')->default(false); // a cliente pediu esta vendedora: ela não perde a vez
                $t->dateTime('inicio');
                $t->dateTime('fim')->nullable();
                $t->boolean('vendeu')->nullable();
                $t->string('motivo', 12)->nullable(); // tamanho | preco | cor | olhando | outro
                $t->string('observacao', 160)->nullable();
                $t->unsignedInteger('transaction_id')->nullable()->unique('loja_atendimentos_venda_uq');
                $t->unsignedInteger('product_id')->nullable(); // a peça que faltou, quando a pessoa diz
                $t->string('tamanho', 40)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'location_id', 'inicio'], 'loja_atendimentos_periodo_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_atendimentos');
        Schema::dropIfExists('loja_lista_da_vez');
    }
};
