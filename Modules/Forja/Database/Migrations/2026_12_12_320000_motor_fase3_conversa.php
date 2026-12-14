<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — fase 3: conversa do dono com o motor. ADR 0496 item 3.
 *
 * `forja_motor_conversas` guarda cada pergunta do dono e a resposta que o motor deu,
 * com as fontes citadas (ids de tarefa, tipos de sinal) e quem redigiu (regra | ia).
 * Por empresa desde o nascimento (`business_id` indexado + escopo global no model).
 * A conversa só responde: nunca muda configuração nem decide tarefa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_conversas')) {
            return;
        }

        Schema::create('forja_motor_conversas', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->text('pergunta');                 // texto do dono, tratado como dado (nunca como instrução)
            $t->text('resposta');
            $t->json('fontes');                   // [{tipo: tarefa|sinal|resultados|politica, id}]
            $t->string('redigido_por', 10)->default('regra'); // regra | ia
            $t->timestamps();

            $t->index(['business_id', 'id'], 'fmcv_biz_id_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_conversas');
    }
};
