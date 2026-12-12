<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — fase 1 (ciclo do caixa). ADR 0496.
 *
 * Tabelas POR EMPRESA desde o nascimento: toda linha tem `business_id` e o model
 * usa HasBusinessScope (ADR 0093). Elas NÃO se misturam com as tabelas do time
 * (`mcp_*`, repo-wide por desenho — ADR 0070): o teste de arquitetura
 * MotorArquiteturaTest reprova código do motor que leia `mcp_*` e código do time
 * que leia `forja_motor_*`.
 *
 * Sem FK física para `business` de propósito: o lane sqlite do CI monta estas
 * tabelas sem a tabela `business`. O isolamento é garantido pelo escopo global +
 * pelo `business_id` explícito em toda consulta de CLI (MotorIsolamentoTest).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forja_motor_politicas')) {
            Schema::create('forja_motor_politicas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->unique();
                $t->boolean('ligado')->default(true);
                // null = regra padrão: o maior entre o piso fixo (config forja.motor) e 3% do faturamento do mês.
                $t->decimal('limiar_aviso', 14, 2)->nullable();
                $t->unsignedTinyInteger('max_imediatos_dia')->default(2);
                // Canais que falam com gente de fora: desligados até o dono ligar.
                $t->boolean('resumo_whatsapp')->default(false);
                $t->boolean('envio_cliente')->default(false);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('forja_motor_sinais')) {
            Schema::create('forja_motor_sinais', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->date('ciclo_data');
                $t->string('objetivo', 20);           // caixa | vendas | entrega | margem | fiscal
                $t->string('tipo', 40);               // titulo_vencido_cliente | inadimplencia_total | faturamento_30d
                $t->string('chave', 80);              // ex.: cliente:123 | total
                $t->decimal('valor', 14, 2)->default(0);
                $t->json('dados')->nullable();
                $t->timestamps();

                $t->unique(['business_id', 'ciclo_data', 'tipo', 'chave'], 'fms_biz_dia_tipo_chave_uq');
                $t->index(['business_id', 'tipo', 'ciclo_data'], 'fms_biz_tipo_dia_idx');
            });
        }

        if (! Schema::hasTable('forja_motor_tarefas')) {
            Schema::create('forja_motor_tarefas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->date('ciclo_data');
                $t->string('objetivo', 20);
                $t->string('acao_tipo', 40);          // cobrar_cliente
                $t->string('acao_chave', 60);         // cobrar_cliente:31-60 (o que aprende)
                $t->string('chave', 80);              // cliente:123
                $t->string('titulo', 255);
                $t->json('explicacao');               // os números que levaram à nota
                $t->decimal('rs_em_jogo', 14, 2);
                $t->decimal('chance', 6, 4);
                $t->decimal('urgencia', 6, 3);
                $t->unsignedSmallInteger('minutos_dono');
                $t->decimal('risco', 5, 4);
                $t->decimal('pontuacao', 16, 4);
                $t->string('grupo', 10);              // tratado | controle
                $t->string('aviso', 10)->nullable();  // imediato | resumo | lista (controle: null)
                $t->string('status', 12)->default('proposta'); // proposta | aprovada | parqueada | recusada | expirada | controle
                $t->timestamp('decidida_em')->nullable();
                $t->unsignedInteger('decidida_por')->nullable();
                $t->string('motivo', 500)->nullable();
                $t->unsignedBigInteger('aprovacao_id')->nullable(); // recibo em jana_acao_aprovacoes
                $t->timestamps();

                $t->unique(['business_id', 'ciclo_data', 'acao_tipo', 'chave'], 'fmt_biz_dia_acao_chave_uq');
                $t->index(['business_id', 'status', 'ciclo_data'], 'fmt_biz_status_dia_idx');
            });
        }

        if (! Schema::hasTable('forja_motor_resultados')) {
            Schema::create('forja_motor_resultados', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('tarefa_id')->unique();
                $t->string('acao_chave', 60);
                $t->string('grupo', 10);
                $t->boolean('contou_para_peso')->default(false);
                $t->boolean('sucesso');
                $t->decimal('rs_em_jogo', 14, 2);
                $t->decimal('rs_recuperado', 14, 2);
                $t->date('medido_em');
                $t->json('dados')->nullable();
                $t->timestamps();

                $t->index(['business_id', 'acao_chave', 'grupo'], 'fmr_biz_acao_grupo_idx');
            });
        }

        if (! Schema::hasTable('forja_motor_pesos')) {
            Schema::create('forja_motor_pesos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('acao_chave', 60);
                $t->unsignedInteger('sucessos')->default(0);
                $t->unsignedInteger('tentativas')->default(0);
                $t->timestamps();

                $t->unique(['business_id', 'acao_chave'], 'fmp_biz_acao_uq');
            });
        }

        // Resultado é o recibo do que aconteceu: não se reescreve. No MySQL a trava
        // fica no banco (mesmo padrão de mcp_task_events); no sqlite o model trava.
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS forja_motor_resultados_no_update');
            DB::unprepared(
                "CREATE TRIGGER forja_motor_resultados_no_update BEFORE UPDATE ON forja_motor_resultados
                 FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forja_motor_resultados e imutavel'"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS forja_motor_resultados_no_update');
        }
        Schema::dropIfExists('forja_motor_pesos');
        Schema::dropIfExists('forja_motor_resultados');
        Schema::dropIfExists('forja_motor_tarefas');
        Schema::dropIfExists('forja_motor_sinais');
        Schema::dropIfExists('forja_motor_politicas');
    }
};
