<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gerente de gabinete — onda B, parte 2 (US-FORJA-014).
 *
 * - `forja_motor_trabalhos`: as TAREFAS DO GERENTE. Trabalho de vários passos que o gerente toca
 *   para o dono: nasce de um pedido na conversa ("cobra todos os vencidos acima de 30 dias"), de
 *   um cartão aprovado que vira trabalho (a compra do estoque: rascunho, conferir, mandar ao
 *   fornecedor, estoque de volta) ou de um aviso pedido pelo dono (lembrete, rotina, vigia).
 *   Estado: trabalhando | precisa_de_voce | parado (com `motivo`) | feito (com `resultado`).
 *   `passos` guarda cada passo com o estado e os cartões que ele gerou; o que sai da empresa
 *   continua sendo um cartão de `forja_motor_tarefas`, aprovado pelo dono do jeito de sempre.
 *   `chave` é única por empresa: o mesmo pedido, o mesmo cartão ou o mesmo disparo nunca viram
 *   dois trabalhos, mesmo com duas rodadas ao mesmo tempo.
 *
 *   Por que tabela nova e não colunas em `forja_motor_tarefas`: o cartão é UMA decisão de um
 *   ciclo, com nota, grupo de controle e medição que alimenta o aprendizado (pesos, relatório,
 *   comparação com o controle). O trabalho não tem nota nem controle, dura vários dias, tem
 *   passos e pode juntar vários cartões. Misturar os dois faria cada leitura do aprendizado ter
 *   de excluir os trabalhos, e um erro aí sujaria a medição honesta do motor.
 *
 * - `forja_motor_rotinas`: lembretes (uma vez), rotinas (recorrentes) e vigias (condição sobre
 *   uma fonte do motor) que o dono criou pela conversa. `proximo_em` (UTC) é quando o lembrete ou
 *   a rotina dispara; o vigia guarda o último estado da condição (`vigia_ativo`) para só avisar
 *   quando ela muda. `candidatos` guarda as opções quando o nome do produto ou do cliente bateu
 *   com mais de um: o dono escolhe no cartão e só então o vigia liga.
 *
 * Tabelas POR EMPRESA: `business_id` em toda linha e HasBusinessScope nos models (ADR 0093).
 * Sem FK física, como as outras do motor (lane sqlite do CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forja_motor_trabalhos')) {
            Schema::create('forja_motor_trabalhos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id')->nullable();      // o dono que pediu (null: nasceu de cartão)
                $t->string('chave', 120);                        // conversa:ID | cartao:ID | rotina:ID:quando
                $t->string('origem', 12);                        // conversa | cartao | rotina
                $t->unsignedBigInteger('origem_id')->nullable();
                $t->string('tipo', 30);                          // cobrar_vencidos | repor_estoque | aviso
                $t->string('titulo', 200);
                $t->text('pedido')->nullable();                  // a frase do dono, como dado
                $t->string('estado', 20)->default('trabalhando');
                $t->string('motivo', 300)->nullable();           // quando parado
                $t->text('resultado')->nullable();               // quando feito
                $t->string('proxima_acao', 300)->default('');
                $t->json('passos');
                $t->json('dados')->nullable();
                $t->timestamp('concluido_em')->nullable();
                $t->timestamps();

                $t->unique(['business_id', 'chave'], 'fmtb_biz_chave_uq');
                $t->index(['business_id', 'estado'], 'fmtb_biz_estado_idx');
            });
        }

        if (! Schema::hasTable('forja_motor_rotinas')) {
            Schema::create('forja_motor_rotinas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');                  // o dono que criou
                $t->string('tipo', 10);                          // lembrete | rotina | vigia
                $t->string('estado', 12)->default('ativa');      // ativa | pausada | confirmar | concluida
                $t->string('descricao', 200);                    // "toda segunda às 8h", "quando a lona ficar abaixo de 10"
                $t->string('texto', 300);                        // o que lembrar ou mostrar
                $t->text('pedido')->nullable();                  // a frase do dono, como dado
                $t->string('pergunta', 300)->nullable();         // rotina que mostra uma resposta do motor
                $t->json('agenda')->nullable();                  // lembrete e rotina
                $t->json('condicao')->nullable();                // vigia
                $t->json('candidatos')->nullable();              // nome ambíguo: o dono escolhe no cartão
                $t->timestamp('proximo_em')->nullable();         // UTC
                $t->timestamp('ultimo_disparo_em')->nullable();
                $t->boolean('vigia_ativo')->nullable();          // último estado da condição do vigia
                $t->decimal('vigia_valor', 16, 4)->nullable();
                $t->timestamps();

                $t->index(['business_id', 'estado', 'proximo_em'], 'fmro_biz_estado_prox_idx');
                $t->index(['business_id', 'tipo'], 'fmro_biz_tipo_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_rotinas');
        Schema::dropIfExists('forja_motor_trabalhos');
    }
};
