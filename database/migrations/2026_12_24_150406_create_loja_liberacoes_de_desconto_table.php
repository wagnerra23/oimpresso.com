<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quem liberou o desconto de qual venda (UC-VLOJ-235 e 236). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_liberacoes_de_desconto')) {
            Schema::create('loja_liberacoes_de_desconto', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');    // quem vende
                $t->unsignedInteger('gerente_id'); // quem liberou
                $t->char('marca', 64);             // a venda liberada: cliente, loja, peças, preços e descontos
                $t->decimal('limite', 5, 2);       // o teto de quem vende, na hora
                $t->unsignedInteger('transaction_id')->nullable()->unique('loja_liberacoes_venda_uq');
                $t->timestamps();
                $t->index(['business_id', 'user_id', 'marca'], 'loja_liberacoes_marca_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_liberacoes_de_desconto');
    }
};
