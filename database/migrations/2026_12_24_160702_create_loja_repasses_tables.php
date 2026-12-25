<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Extrato de repasse do marketplace, para conferir com as vendas do canal (UC-VLOJ-562 a 565). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_repasse_modelos')) {
            Schema::create('loja_repasse_modelos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('canal', 50);
                $t->json('colunas')->nullable(); // campo => título da coluna no extrato
                $t->decimal('comissao_pct', 6, 2)->nullable(); // o combinado com o canal; nulo = não confere comissão
                $t->decimal('comissao_fixa', 15, 2)->default(0);
                $t->unsignedInteger('prazo_dias')->default(30); // depois disso, sem repasse = não pago
                $t->timestamps();
                $t->unique(['business_id', 'canal'], 'loja_rep_mod_uq');
            });
        }
        if (! Schema::hasTable('loja_repasse_importacoes')) {
            Schema::create('loja_repasse_importacoes', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('canal', 50);
                $t->string('arquivo', 150);
                $t->unsignedInteger('linhas')->default(0);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'canal'], 'loja_rep_imp_ix');
            });
        }
        if (! Schema::hasTable('loja_repasses')) {
            Schema::create('loja_repasses', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('importacao_id')->index('loja_rep_imp_id_ix');
                $t->string('canal', 50);
                $t->string('pedido', 191);
                $t->date('data')->nullable();
                $t->decimal('bruto', 15, 2);
                $t->decimal('comissao', 15, 2)->default(0); // custo é positivo; estorno, negativo
                $t->decimal('frete', 15, 2)->default(0);
                $t->decimal('liquido', 15, 2);
                $t->char('impressao', 40); // a mesma linha do extrato não entra duas vezes
                $t->timestamps();
                $t->unique(['business_id', 'impressao'], 'loja_rep_uq');
                $t->index(['business_id', 'canal', 'pedido'], 'loja_rep_ped_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_repasses');
        Schema::dropIfExists('loja_repasse_importacoes');
        Schema::dropIfExists('loja_repasse_modelos');
    }
};
