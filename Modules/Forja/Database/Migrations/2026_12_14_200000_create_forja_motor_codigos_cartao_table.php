<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — código curto do cartão no WhatsApp do dono (US-FORJA-014, UC-MOTOR-378 a 389).
 *
 * `forja_motor_codigos_cartao`: uma linha por código mostrado ao dono (no aviso do WhatsApp ou no
 * cartão da tela). O dono responde o código, do celular dele, para aprovar aquele cartão, ou
 * "desfaz <código>" para desfazer dentro da janela de desfazer.
 * - `codigo`: 4 letras e números sem 0, O, 1 e I, com ao menos uma letra e um número; único entre os
 *   códigos ativos da empresa (a regra fica no serviço, porque "ativo" depende da hora).
 * - `texto_hash`: o hash do texto do cartão quando o código foi mostrado. Texto mudou = código recusado.
 * - `expira_em`: validade curta (`projectmgmt.motor.codigo_whatsapp_minutos`, padrão 30).
 * - `usado_em` + `usado_para`: o código vale uma vez (`aprovar`, `desfazer`, `texto_mudou`, `recusado`).
 *
 * Nunca guarda o número de telefone. Tabela POR EMPRESA: `business_id` em toda linha e toda consulta
 * (ADR 0093), índices começando por ele. Sem FK física para `business` nem para a tarefa, como as
 * outras do motor (lane sqlite do CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_codigos_cartao')) {
            return;
        }
        Schema::create('forja_motor_codigos_cartao', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('tarefa_id');          // forja_motor_tarefas.id, mesma empresa
            $t->unsignedInteger('user_id')->nullable();   // o dono para quem o código foi mostrado
            $t->string('codigo', 8);
            $t->char('texto_hash', 64);
            $t->timestamp('expira_em')->nullable();
            $t->timestamp('usado_em')->nullable();
            $t->string('usado_para', 16)->nullable();     // aprovar | desfazer | texto_mudou | recusado
            $t->timestamps();

            $t->index(['business_id', 'codigo'], 'fmcc_biz_codigo_idx');
            $t->index(['business_id', 'tarefa_id'], 'fmcc_biz_tarefa_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_codigos_cartao');
    }
};
