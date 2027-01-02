<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-SELL-090: o carrinho que o caixa guardou para atender outro cliente. Não é venda: não mexe em estoque, caixa nem nota. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_vendas_suspensas')) {
            Schema::create('loja_vendas_suspensas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id');
                $t->unsignedInteger('contact_id')->nullable();
                $t->string('nome', 60)->nullable()->comment('como o caixa reconhece a venda');
                $t->json('carrinho');
                $t->decimal('total', 22, 4)->comment('o que a tela mostrava, só para a lista; ao retomar o preço é lido de novo');
                $t->unsignedSmallInteger('pecas');
                $t->unsignedInteger('created_by');
                $t->dateTime('retomada_em')->nullable();
                $t->unsignedInteger('retomada_por')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'location_id', 'retomada_em'], 'loja_suspensas_biz_loc_idx');
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
                $t->foreign('location_id')->references('id')->on('business_locations')->cascadeOnDelete();
                $t->foreign('contact_id')->references('id')->on('contacts')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_vendas_suspensas');
    }
};
