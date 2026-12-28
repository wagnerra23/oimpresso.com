<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ordem de confecção com a grade inteira, tecido na facção e retornos (UC-VLOJ-572 a 576). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_faccao_ordens')) {
            Schema::create('loja_faccao_ordens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id');
                $t->unsignedInteger('contact_id'); // a facção
                $t->unsignedInteger('product_id');
                $t->string('situacao', 12)->default('rascunho'); // rascunho, na_faccao, encerrada, cancelada
                $t->unsignedInteger('consumo_id')->nullable(); // o documento que tirou o tecido do saldo
                $t->date('prazo')->nullable();
                $t->string('observacao', 500)->nullable();
                $t->dateTime('enviada_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'situacao'], 'loja_fac_ord_ix');
            });
        }
        if (! Schema::hasTable('loja_faccao_itens')) {
            Schema::create('loja_faccao_itens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('ordem_id')->index('loja_fac_item_ord_ix');
                $t->unsignedInteger('variation_id');
                $t->decimal('quantidade', 22, 4);
                $t->decimal('mao_de_obra', 22, 4)->default(0); // por peça boa
                $t->decimal('voltou', 22, 4)->default(0);
                $t->decimal('perdida', 22, 4)->default(0);
                $t->decimal('perda_a_ratear', 22, 4)->default(0); // perdida cujo tecido ainda não entrou no custo de peça boa
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('loja_faccao_materiais')) {
            Schema::create('loja_faccao_materiais', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('ordem_id')->index('loja_fac_mat_ord_ix');
                $t->unsignedBigInteger('item_id');
                $t->unsignedInteger('variation_id');
                $t->decimal('quantidade', 22, 4); // deste material para este tamanho
                $t->decimal('custo', 22, 4)->default(0); // pelo lote de onde saiu
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('loja_faccao_retornos')) {
            Schema::create('loja_faccao_retornos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('ordem_id')->index('loja_fac_ret_ord_ix');
                $t->string('chave', 64); // o mesmo envio de novo não dá entrada nem cobra outra vez
                $t->json('pecas'); // [{item_id, boas, perdidas, producao_id, custo}]
                $t->decimal('valor', 22, 2)->default(0);
                $t->unsignedInteger('conta_id')->nullable(); // a conta a pagar da mão de obra
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'chave'], 'loja_fac_ret_uq');
            });
        }
    }

    public function down(): void
    {
        foreach (['retornos', 'materiais', 'itens', 'ordens'] as $t) {
            Schema::dropIfExists("loja_faccao_{$t}");
        }
    }
};
