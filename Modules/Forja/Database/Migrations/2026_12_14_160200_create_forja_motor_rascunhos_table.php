<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — onda D: os RASCUNHOS internos que o dono aprova no cartão (US-FORJA-014,
 * UC-MOTOR-320 a 339).
 *
 * `forja_motor_rascunhos`: uma linha por cartão aprovado de revisão interna, com o texto exato que o
 * cartão mostrou e os números em `dados`:
 * - `revisar_margem_orcamento` → proposta de preço novo do orçamento (`alvo_tipo` = orcamento);
 * - `revisar_preco_produto`    → proposta de preço novo da variação (`alvo_tipo` = variacao);
 * - `revisar_vendas_mes`       → lista de clientes para o vendedor ligar (`alvo_tipo` = vendas_mes).
 * REGRA MESTRE: é PROPOSTA. Nada aqui muda preço, quantidade, título ou estoque gravado; quem aplica é
 * o usuário, na tela dona (orçamento, cadastro do produto), que pode ler pelo contrato
 * `App\Contracts\Motor\RascunhosDoGerente`. `status`: aberto | aplicado | descartado.
 *
 * Tabela POR EMPRESA: `business_id` em toda linha e toda consulta (ADR 0093). Uma linha por tarefa
 * (único `business_id` + `tarefa_id`): executar duas vezes não duplica. Sem FK física para tabelas de
 * outros módulos nem para `business`, como as outras do motor (lane sqlite do CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_rascunhos')) {
            return;
        }
        Schema::create('forja_motor_rascunhos', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('tarefa_id');
            $t->string('acao', 60);                      // acao_tipo da tarefa
            $t->string('alvo_tipo', 32);                 // orcamento | variacao | vendas_mes
            $t->unsignedBigInteger('alvo_id')->nullable(); // id na tela dona (sem FK: é de outro módulo)
            $t->text('texto');                           // o rascunho exato que o cartão mostrou
            $t->json('dados')->nullable();               // os números do rascunho
            $t->string('status', 16)->default('aberto');  // aberto | aplicado | descartado
            $t->unsignedInteger('criado_por')->nullable(); // quem aprovou o cartão
            $t->timestamps();

            $t->unique(['business_id', 'tarefa_id'], 'fmr_biz_tarefa_uniq');
            $t->index(['business_id', 'alvo_tipo', 'alvo_id', 'status'], 'fmr_biz_alvo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_rascunhos');
    }
};
