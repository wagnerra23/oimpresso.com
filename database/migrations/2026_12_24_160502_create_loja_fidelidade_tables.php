<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fidelidade por nível (UC-VLOJ-510 a 514). Os pontos seguem em `contacts.total_rp` e `transactions.rp_earned`. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_niveis')) {
            Schema::create('loja_niveis', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('nome', 40);
                $t->decimal('minimo', 22, 4); // comprado no período para chegar aqui
                $t->decimal('multiplicador', 5, 2);
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'minimo'], 'loja_niveis_uq');
            });
        }
        // O nível de cada venda fica guardado: editar ou devolver depois refaz os pontos com o mesmo multiplicador.
        if (! Schema::hasTable('loja_nivel_da_venda')) {
            Schema::create('loja_nivel_da_venda', function (Blueprint $t) {
                $t->unsignedInteger('transaction_id')->primary();
                $t->unsignedInteger('business_id')->index('loja_nivel_da_venda_biz_ix');
                $t->unsignedInteger('contact_id');
                $t->string('nome', 40)->nullable();
                $t->decimal('multiplicador', 5, 2);
                $t->timestamp('created_at')->nullable();
                $t->foreign('transaction_id')->references('id')->on('transactions')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_nivel_da_venda');
        Schema::dropIfExists('loja_niveis');
    }
};
