<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — fase 4 (envio ao cliente e regras do dono). ADR 0497 + ADR 0498.
 *
 * - `forja_motor_regras_cliente`: regra do dono por cliente. `nao_cobrar` tira o cliente das
 *   ações de cobrança; `tom` (formal | amigavel) muda o jeito de escrever a mensagem. Uma por
 *   tipo e cliente.
 * - `forja_motor_regras_envio`: regra do dono que deixa o motor mandar a cobrança sem perguntar,
 *   só dentro dos limites que ele põe (ADR 0498). Desligada por padrão: sem linha, nada muda.
 *
 * Tabelas POR EMPRESA: `business_id` em toda linha e HasBusinessScope nos models (ADR 0093).
 * Sem FK física para `business`, como as outras do motor (lane sqlite do CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forja_motor_regras_cliente')) {
            Schema::create('forja_motor_regras_cliente', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contato_id');
                $t->enum('tipo', ['nao_cobrar', 'tom']);
                $t->string('valor', 20)->nullable(); // tom: formal | amigavel
                $t->unsignedInteger('criado_por')->nullable();
                $t->timestamps();

                $t->unique(['business_id', 'contato_id', 'tipo'], 'fmrc_biz_contato_tipo_uq');
                $t->index(['business_id', 'tipo'], 'fmrc_biz_tipo_idx');
            });
        }

        if (! Schema::hasTable('forja_motor_regras_envio')) {
            Schema::create('forja_motor_regras_envio', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('acao', 40);                       // cobrar_cliente | lembrar_antes_vencimento
                $t->decimal('limite_valor', 14, 2);           // valor máximo por título
                $t->unsignedSmallInteger('min_titulos_pagos')->default(3);
                $t->boolean('ativo')->default(false);
                $t->unsignedInteger('criado_por');
                $t->timestamps();

                $t->unique(['business_id', 'acao'], 'fmre_biz_acao_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_regras_envio');
        Schema::dropIfExists('forja_motor_regras_cliente');
    }
};
