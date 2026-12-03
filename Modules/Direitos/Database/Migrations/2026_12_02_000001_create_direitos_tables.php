<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Camada de dados do Direitos — pacote premium (ADR 0461 · US-DIREITOS-003/004/006).
 *
 *  - dr_pedidos    → cada pedido de direito do paciente (carteira FCEE, BPC, aposentadoria PcD...), com a
 *                    situação, o protocolo, a perícia, a decisão e o prazo de recurso. Muda de situação; nunca
 *                    se apaga (o histórico fica em dr_eventos).
 *  - dr_eventos    → histórico do pedido: cada mudança de situação e cada aviso por WhatsApp (enviado ou o
 *                    motivo de não ter saído). Só inclusão.
 *  - dr_documentos → documento gerado (requerimento, declaração, procuração, roteiro da perícia) com os campos
 *                    preenchidos e o texto final. Só inclusão: corrigir é gerar de novo.
 *
 * O guia e o checklist gratuitos não têm tabela: nenhum dado pessoal é guardado ali.
 * Toda tabela tem business_id com FK (ADR 0093). Plano (`lc_planos.id`) e paciente são lidos só pelos Models
 * do módulo dono, sem FK para tabela de outro módulo (ADR 0461 D5).
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['dr_eventos', 'dr_documentos'];

    public function up(): void
    {
        if (! Schema::hasTable('dr_pedidos')) {
            Schema::create('dr_pedidos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                // Plano e paciente do LinhaCuidado; sem FK: lidos pelo Model do dono (ADR 0461 D5).
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('tipo', 30)->comment('config direitos.tipos_pedido');
                $t->string('orgao', 60)->nullable();
                $t->string('situacao', 20)->default('preparando')->comment('preparando|protocolado|pericia_marcada|decidido|recurso');
                $t->string('resultado', 12)->nullable()->comment('deferido|indeferido, quando decidido');
                $t->string('protocolo', 60)->nullable();
                $t->date('protocolado_em')->nullable();
                $t->dateTime('pericia_em')->nullable();
                $t->string('pericia_local', 160)->nullable();
                $t->date('decidido_em')->nullable();
                $t->date('prazo_recurso_ate')->nullable()->comment('referência; a carta de decisão manda');
                $t->boolean('avisar_whatsapp')->default(false)->comment('o paciente pediu os avisos pelo WhatsApp');
                $t->text('observacao')->nullable();
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->index(['business_id', 'plano_id'], 'dr_pedidos_biz_plano_idx');
                $t->index(['business_id', 'situacao'], 'dr_pedidos_biz_sit_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('created_by')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('dr_eventos')) {
            Schema::create('dr_eventos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('pedido_id');
                $t->string('tipo', 12)->comment('situacao|aviso');
                $t->string('situacao', 20)->nullable();
                $t->json('detalhe')->nullable();
                $t->unsignedInteger('autor_id')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'pedido_id'], 'dr_eventos_biz_pedido_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('pedido_id')->references('id')->on('dr_pedidos');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('dr_documentos')) {
            Schema::create('dr_documentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('pedido_id')->nullable();
                $t->string('modelo', 40)->comment('chave do modelo em ModelosDeDocumento');
                $t->string('versao_modelo', 10);
                $t->json('campos')->comment('campo => valor preenchido');
                $t->longText('texto')->comment('texto final, com o aviso educativo');
                $t->unsignedInteger('autor_id');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'created_at'], 'dr_documentos_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('pedido_id')->references('id')->on('dr_pedidos');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (historico do dossie).'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (historico do dossie).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
            }
        }
        Schema::dropIfExists('dr_documentos');
        Schema::dropIfExists('dr_eventos');
        Schema::dropIfExists('dr_pedidos');
    }
};
