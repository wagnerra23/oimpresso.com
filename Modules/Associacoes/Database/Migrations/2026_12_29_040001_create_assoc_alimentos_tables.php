<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alimentos doados e cestas (US-ASSOC-061). O saldo e o lote continuam no estoque do núcleo (`purchase_lines`,
 * `variation_location_details`); aqui ficam só o doador, a cesta, a família e a entrega. Nome e telefone da
 * família são cifrados: receber cesta é dado sensível.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('assoc_alimentos', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->unsignedInteger('product_id');
            $t->unsignedInteger('variation_id');
            $t->unsignedInteger('location_id');
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['business_id', 'nome'], 'assoc_alimento_nome_uq');
            $t->foreign('product_id', 'assoc_alimento_prod_fk')->references('id')->on('products');
            $t->foreign('variation_id', 'assoc_alimento_var_fk')->references('id')->on('variations');
            $t->foreign('location_id', 'assoc_alimento_loc_fk')->references('id')->on('business_locations');
        });
        $this->criar('assoc_alimento_entradas', function (Blueprint $t) {
            $t->unsignedBigInteger('alimento_id');
            $t->unsignedInteger('contact_id')->nullable()->comment('doador que já está nos contatos');
            $t->string('doador', 160);
            $t->unsignedInteger('purchase_line_id')->comment('o lote no estoque do núcleo');
            $t->decimal('quantidade', 22, 4);
            $t->date('validade')->nullable();
            $t->date('recebida_em');
            $t->timestamp('cancelada_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique('purchase_line_id', 'assoc_alim_ent_lote_uq');
            $t->index(['business_id', 'validade'], 'assoc_alim_ent_val_idx');
            $t->foreign('alimento_id', 'assoc_alim_ent_alim_fk')->references('id')->on('assoc_alimentos');
            $t->foreign('contact_id', 'assoc_alim_ent_cont_fk')->references('id')->on('contacts');
        });
        $this->criar('assoc_alimento_perdas', function (Blueprint $t) {
            $t->unsignedBigInteger('entrada_id');
            $t->decimal('quantidade', 22, 4);
            $t->string('motivo', 20)->comment('vencido ou estragado');
            $t->unsignedInteger('transaction_id')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('entrada_id', 'assoc_alim_perda_ent_fk')->references('id')->on('assoc_alimento_entradas');
        });
        $this->criar('assoc_cestas', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['business_id', 'nome'], 'assoc_cesta_nome_uq');
        });
        $this->criar('assoc_cesta_itens', function (Blueprint $t) {
            $t->unsignedBigInteger('cesta_id');
            $t->unsignedBigInteger('alimento_id');
            $t->unsignedInteger('quantidade');
            $t->timestamps();
            $t->unique(['cesta_id', 'alimento_id'], 'assoc_cesta_item_uq');
            $t->foreign('cesta_id', 'assoc_cesta_item_cesta_fk')->references('id')->on('assoc_cestas');
            $t->foreign('alimento_id', 'assoc_cesta_item_alim_fk')->references('id')->on('assoc_alimentos');
        });
        $this->criar('assoc_familias', function (Blueprint $t) {
            $t->text('nome')->comment('cifrado');
            $t->text('telefone')->nullable()->comment('cifrado');
            $t->char('chave', 64)->comment('resumo com chave do nome e do telefone, para não cadastrar duas vezes');
            $t->unsignedSmallInteger('pessoas')->nullable();
            $t->timestamp('encerrada_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['business_id', 'chave'], 'assoc_familia_uq');
        });
        $this->criar('assoc_cesta_entregas', function (Blueprint $t) {
            $t->unsignedBigInteger('familia_id');
            $t->unsignedBigInteger('cesta_id');
            $t->unsignedInteger('transaction_id')->nullable()->comment('a saída no estoque; vazio depois de cancelar');
            $t->char('competencia', 7)->comment('AAAA-MM');
            $t->date('entregue_em');
            $t->unsignedInteger('autorizada_por')->nullable();
            $t->text('motivo')->nullable()->comment('cifrado: por que a segunda no mês');
            $t->timestamp('confirmada_em')->nullable();
            $t->text('quem_recebeu')->nullable()->comment('cifrado');
            $t->timestamp('cancelada_em')->nullable();
            $t->unsignedInteger('cancelada_por')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->index(['familia_id', 'competencia'], 'assoc_entrega_mes_idx');
            $t->index('transaction_id', 'assoc_entrega_tx_idx');
            $t->foreign('familia_id', 'assoc_entrega_fam_fk')->references('id')->on('assoc_familias');
            $t->foreign('cesta_id', 'assoc_entrega_cesta_fk')->references('id')->on('assoc_cestas');
        });
    }

    public function down(): void
    {
        foreach (['assoc_cesta_entregas', 'assoc_familias', 'assoc_cesta_itens', 'assoc_cestas', 'assoc_alimento_perdas', 'assoc_alimento_entradas', 'assoc_alimentos'] as $t) {
            Schema::dropIfExists($t);
        }
    }

    private function criar(string $tabela, Closure $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->index('business_id');
            $t->foreign('business_id')->references('id')->on('business');
            $colunas($t);
        });
    }
};
