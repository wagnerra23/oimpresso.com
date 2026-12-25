<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Terminal de autoatendimento da loja, a sacola que o cliente monta nele e o pedido que sai dela (UC-VLOJ-680 a 687). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_terminais')) {
            Schema::create('loja_terminais', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id');
                $t->string('nome', 60);
                $t->char('ativacao_hash', 64)->nullable()->unique('loja_term_ativ_uq'); // o código só aparece uma vez, na tela da gerente
                $t->dateTime('ativacao_ate')->nullable();
                $t->char('token_hash', 64)->nullable();
                $t->dateTime('ligado_em')->nullable();
                $t->dateTime('visto_em')->nullable();
                $t->dateTime('revogado_em')->nullable();
                $t->dateTime('chamou_em')->nullable(); // o cliente apertou "Chamar a atendente"
                $t->unsignedInteger('sacola_variation_id')->nullable();
                $t->unsignedSmallInteger('conferir_a_cada')->default(0); // 0 = nenhum
                $t->unsignedSmallInteger('no_bloco')->default(0);
                $t->unsignedSmallInteger('sorteado')->default(0);
                $t->unsignedSmallInteger('minutos')->default(20);
                $t->unsignedBigInteger('pedido_id')->nullable(); // o que está na tela agora
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->index(['business_id', 'location_id'], 'loja_term_biz_ix');
            });
        }
        if (! Schema::hasTable('loja_auto_pedidos')) {
            Schema::create('loja_auto_pedidos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id');
                $t->unsignedBigInteger('terminal_id');
                $t->string('codigo', 8)->nullable();
                $t->string('situacao', 12)->default('montando'); // montando, aguardando, pago, cancelado, expirado, abandonado
                $t->decimal('total', 22, 2)->default(0);
                $t->string('cpf', 11)->nullable(); // vai para a venda e sai daqui
                $t->unsignedBigInteger('remessa_id')->nullable();
                $t->unsignedInteger('venda_id')->nullable();
                $t->unsignedBigInteger('pix_id')->nullable();
                $t->dateTime('expira_em')->nullable();
                $t->boolean('conferir')->default(false);
                $t->unsignedInteger('conferido_por')->nullable();
                $t->dateTime('conferido_em')->nullable();
                $t->string('conferencia', 12)->nullable(); // certo, diferente
                $t->string('motivo', 200)->nullable();
                $t->json('retiradas')->nullable(); // peça que a atendente deixou tirar: [{nome, por, quando}]
                $t->unsignedInteger('fechado_por')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'situacao', 'location_id'], 'loja_auto_ped_ix');
                $t->index(['business_id', 'codigo'], 'loja_auto_cod_ix');
            });
        }
        if (! Schema::hasTable('loja_auto_itens')) {
            Schema::create('loja_auto_itens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('pedido_id');
                $t->unsignedInteger('variation_id');
                $t->unsignedSmallInteger('quantidade')->default(1);
                $t->boolean('tirar')->default(false); // esperando a atendente
                $t->timestamps();
                $t->unique(['pedido_id', 'variation_id'], 'loja_auto_item_uq');
            });
        }
    }

    public function down(): void
    {
        foreach (['loja_auto_itens', 'loja_auto_pedidos', 'loja_terminais'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
