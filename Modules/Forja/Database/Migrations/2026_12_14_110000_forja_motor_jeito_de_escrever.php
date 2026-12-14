<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — onda C: o gerente escreve do jeito do dono (US-FORJA-016, UC-MOTOR-250 a 259).
 *
 * - `forja_motor_edicoes`: uma linha por mensagem aprovada pelo dono (cobrança, lembrete, recado a
 *   fornecedor, funcionário ou parceiro). Guarda quanto ele mudou do texto (`proporcao`, 0 a 1) para
 *   medir se cai com o tempo; o par "rascunho do motor" e "texto aprovado" só quando são diferentes.
 *   `tipo` = acao_tipo da tarefa (no recado, `mensagem_a_pessoa:<tipo da pessoa>`). `nome` é o
 *   primeiro nome do destinatário, para trocar por {nome} ao comparar edições de pessoas diferentes.
 *   `ajustado` = o rascunho já veio com o jeito do dono. Só inserção.
 * - `forja_motor_jeito_tracos`: os traços de estilo aprendidos por regra (saudação, despedida,
 *   tratamento, tamanho, emoji, exclamação, frase que ele corta, frase que ele acrescenta), por empresa e
 *   tipo, com quantas edições concordaram (`edicoes`), quantas foram olhadas (`observadas`) e a
 *   confiança. A linha vale de `vigente_de` até `vigente_ate`: um cartão já aprovado é refeito no envio
 *   com os traços que valiam na hora da aprovação, e o hash do texto visto não muda sozinho. `fim` diz
 *   por que deixou de valer (mudou, perdeu, esquecido, recomecou) e `corte_id` é a última edição antes
 *   do "esquecer" ou do "recomeçar": o aprendizado só olha edições depois dele.
 *
 * Tabelas POR EMPRESA: `business_id` em toda linha, toda consulta filtra a empresa (ADR 0093).
 * Sem FK física para `business`, como as outras do motor (lane sqlite do CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forja_motor_edicoes')) {
            Schema::create('forja_motor_edicoes', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('tarefa_id');
                $t->string('tipo', 60);                          // acao_tipo (recado: mensagem_a_pessoa:fornecedor)
                $t->boolean('editou')->default(false);
                $t->decimal('proporcao', 5, 4)->default(0);       // caracteres mudados ÷ tamanho maior (0 a 1)
                $t->boolean('ajustado')->default(false);          // o rascunho já veio do jeito do dono
                $t->text('rascunho')->nullable();                // só quando o dono editou
                $t->text('aprovado')->nullable();                // só quando o dono editou
                $t->string('nome', 80)->nullable();              // primeiro nome do destinatário
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamps();

                $t->index(['business_id', 'tipo', 'id'], 'fme_biz_tipo_idx');
            });
        }

        if (! Schema::hasTable('forja_motor_jeito_tracos')) {
            Schema::create('forja_motor_jeito_tracos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('tipo', 60);                          // '*' na marca do "recomeçar"
                $t->string('traco', 16);                         // saudacao | despedida | tratamento | tamanho | emoji | exclamacao | corta | acrescenta
                $t->string('chave', 64);                         // o traço; na frase, o hash da frase
                $t->text('valor');
                $t->unsignedSmallInteger('edicoes')->default(0);   // edições que concordam
                $t->unsignedSmallInteger('observadas')->default(0); // edições olhadas para este traço
                $t->decimal('confianca', 4, 3)->default(0);
                $t->timestamp('vigente_de')->nullable();
                $t->timestamp('vigente_ate')->nullable();
                $t->string('fim', 12)->nullable();                // mudou | perdeu | esquecido | recomecou
                $t->unsignedBigInteger('corte_id')->nullable();  // última edição antes do esquecer/recomeçar
                $t->unsignedInteger('mudado_por')->nullable();
                $t->timestamps();

                $t->index(['business_id', 'tipo', 'vigente_ate'], 'fmjt_biz_tipo_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_jeito_tracos');
        Schema::dropIfExists('forja_motor_edicoes');
    }
};
