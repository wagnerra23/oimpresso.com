<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Franqueados, contrato, pedido de mercadoria e fechamento de royalties do mês (UC-VLOJ-688 a 697). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_franqueados')) {
            Schema::create('loja_franqueados', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->boolean('de_fora')->default(false); // tem loja que não vende por este sistema: a venda vem do relatório
                $t->decimal('royalties_pct', 5, 2)->default(0);
                $t->decimal('fundo_pct', 5, 2)->default(0);
                $t->decimal('minimo', 22, 2)->default(0); // de royalties, por mês
                $t->unsignedTinyInteger('dia_vencimento')->default(10);
                $t->unsignedInteger('selling_price_group_id')->nullable(); // preço da mercadoria para ele
                $t->date('inicio');
                $t->date('fim')->nullable();
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->unique(['business_id', 'contact_id'], 'loja_franq_uq');
            });
        }
        if (! Schema::hasTable('loja_franqueado_lojas')) {
            Schema::create('loja_franqueado_lojas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('franqueado_id')->index('loja_franq_loja_ix');
                $t->unsignedInteger('location_id')->unique('loja_franq_loja_uq'); // uma loja é de um franqueado só
            });
        }
        if (! Schema::hasTable('loja_franquia_relatorios')) {
            Schema::create('loja_franquia_relatorios', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('franqueado_id');
                $t->char('mes', 7);
                $t->decimal('vendas', 22, 2);
                $t->decimal('devolucoes', 22, 2)->default(0);
                $t->string('origem', 10)->default('digitado'); // digitado, arquivo
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->unique(['franqueado_id', 'mes'], 'loja_franq_rel_uq');
                $t->index('business_id', 'loja_franq_rel_biz_ix');
            });
        }
        if (! Schema::hasTable('loja_franquia_fechamentos')) {
            Schema::create('loja_franquia_fechamentos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('franqueado_id');
                $t->char('mes', 7);
                $t->boolean('vigente')->nullable()->default(true); // desfeito fica nulo: o índice deixa fechar de novo
                $t->decimal('vendas', 22, 2);
                $t->decimal('devolucoes', 22, 2);
                $t->decimal('base', 22, 2);
                $t->decimal('royalties_pct', 5, 2);
                $t->decimal('fundo_pct', 5, 2);
                $t->decimal('minimo', 22, 2);
                $t->boolean('pelo_minimo')->default(false);
                $t->decimal('royalties', 22, 2);
                $t->decimal('fundo', 22, 2);
                $t->decimal('total', 22, 2);
                $t->json('partes'); // de onde veio a venda: por loja e do relatório
                $t->date('vencimento');
                $t->unsignedInteger('fechado_por');
                $t->unsignedInteger('desfeito_por')->nullable();
                $t->dateTime('desfeito_em')->nullable();
                $t->string('motivo', 200)->nullable();
                $t->timestamps();
                $t->unique(['franqueado_id', 'mes', 'vigente'], 'loja_franq_fech_uq');
                $t->index(['business_id', 'mes'], 'loja_franq_fech_biz_ix');
            });
        }
        if (! Schema::hasTable('loja_franquia_pedidos')) {
            Schema::create('loja_franquia_pedidos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('franqueado_id');
                $t->unsignedInteger('destino_id')->nullable(); // loja dele aqui dentro; nulo = de fora, vira venda
                $t->unsignedInteger('origem_id')->nullable();
                $t->string('situacao', 12)->default('enviado'); // enviado, aprovado, separado, concluido, recusado, cancelado
                $t->decimal('total', 22, 2)->default(0);
                $t->string('observacao', 500)->nullable();
                $t->string('motivo', 200)->nullable();
                $t->unsignedInteger('transferencia_id')->nullable();
                $t->unsignedInteger('venda_id')->nullable();
                $t->string('chave', 64);
                $t->unsignedInteger('created_by');
                $t->unsignedInteger('aprovado_por')->nullable();
                $t->unsignedInteger('separado_por')->nullable();
                $t->unsignedInteger('concluido_por')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'chave'], 'loja_franq_ped_uq');
                $t->index(['business_id', 'situacao'], 'loja_franq_ped_ix');
            });
        }
        if (! Schema::hasTable('loja_franquia_pedido_itens')) {
            Schema::create('loja_franquia_pedido_itens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('pedido_id');
                $t->unsignedInteger('variation_id');
                $t->decimal('pedida', 22, 4);
                $t->decimal('aprovada', 22, 4)->nullable();
                $t->decimal('separada', 22, 4)->nullable();
                $t->decimal('preco', 22, 4);
                $t->unique(['pedido_id', 'variation_id'], 'loja_franq_item_uq');
            });
        }
    }

    public function down(): void
    {
        foreach (['loja_franquia_pedido_itens', 'loja_franquia_pedidos', 'loja_franquia_fechamentos', 'loja_franquia_relatorios', 'loja_franqueado_lojas', 'loja_franqueados'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
