<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de documentos e motor de processos da associação (US-ASSOC-007/008/009/012/013/014 · ADR 0463 D3/D4).
 *
 *  - `assoc_documentos` ganha a situação (enviado → em_conferencia → aceito | recusado, recusa com motivo),
 *    quem conferiu, a versão anterior que a nova substitui (sem apagar), o hash do arquivo, a associada que
 *    enviou pelo link + PIN e a data do aviso de vencimento. Os documentos que já existiam foram enviados
 *    pela própria associação e já valiam: entram como `aceito` (nada muda para eles).
 *  - `assoc_documento_vistas`: trilha de quem abriu cada documento.
 *  - `assoc_processo_modelos`, `assoc_processos`, `assoc_processo_eventos`: processo é cadastro (etapas,
 *    checklist de documentos, responsável, prazo); cada pedido aberto é uma instância com linha do tempo.
 *  - `assoc_negativas`: onde o pedido travou (órgão, cidade, etapa, o que disseram). Nunca público.
 *  - `assoc_laudo_conferencias`: só o resultado da conferência dos 7 itens do laudo (o laudo mora no
 *    núcleo do paciente; aqui não entra conteúdo de saúde, só quais critérios do manual faltaram).
 *
 * Toda tabela nova tem `business_id` indexado com FK (ADR 0093). Idempotente.
 */
return new class extends Migration
{
    private const NOVAS = ['assoc_laudo_conferencias', 'assoc_negativas', 'assoc_processo_eventos', 'assoc_processos', 'assoc_processo_modelos', 'assoc_documento_vistas'];

    private const COLUNAS = ['situacao', 'conferido_por', 'conferido_em', 'recusa_motivo', 'substitui_id', 'substituido_em', 'hash_sha256', 'associada_id', 'aviso_vencimento_em'];

    public function up(): void
    {
        if (Schema::hasTable('assoc_documentos') && ! Schema::hasColumn('assoc_documentos', 'situacao')) {
            Schema::table('assoc_documentos', function (Blueprint $t) {
                $t->string('situacao', 20)->default('enviado')->comment('enviado|em_conferencia|aceito|recusado');
                $t->unsignedInteger('conferido_por')->nullable();
                $t->dateTime('conferido_em')->nullable();
                $t->string('recusa_motivo', 255)->nullable()->comment('visível a quem enviou');
                $t->unsignedBigInteger('substitui_id')->nullable()->comment('versão anterior (continua guardada)');
                $t->dateTime('substituido_em')->nullable()->comment('quando uma versão nova entrou no lugar');
                $t->char('hash_sha256', 64)->nullable();
                $t->unsignedBigInteger('associada_id')->nullable()->comment('associada que enviou pelo link + PIN');
                $t->date('aviso_vencimento_em')->nullable()->comment('aviso dos 30 dias já dado');
                $t->index(['business_id', 'situacao'], 'assoc_docs_biz_situacao_idx');
            });
            // Os documentos de antes foram enviados pela própria associação e já valiam.
            DB::table('assoc_documentos')->update(['situacao' => 'aceito']);
        }

        if (! Schema::hasTable('assoc_documento_vistas')) {
            Schema::create('assoc_documento_vistas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('documento_id');
                $t->unsignedInteger('user_id')->nullable();
                $t->unsignedBigInteger('associada_id')->nullable();
                $t->dateTime('visto_em');
                $t->index(['business_id', 'documento_id'], 'assoc_docvis_biz_doc_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('documento_id')->references('id')->on('assoc_documentos');
            });
        }

        if (! Schema::hasTable('assoc_processo_modelos')) {
            Schema::create('assoc_processo_modelos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('chave', 40)->nullable()->comment('modelo pronto de origem; null = cadastrado pela associação');
                $t->string('nome', 120);
                $t->string('categoria', 20)->comment('associacao|cadastro_oficial|direito');
                $t->string('descricao', 255)->nullable();
                $t->json('etapas')->comment('[{nome, prazo_dias}]');
                $t->json('documentos')->nullable()->comment('tipos do catálogo exigidos');
                $t->string('modelo_url', 191)->nullable()->comment('documento de apoio do site');
                $t->boolean('ativo')->default(true);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'chave'], 'assoc_procmod_biz_chave_unique');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (! Schema::hasTable('assoc_processos')) {
            Schema::create('assoc_processos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('modelo_id');
                $t->unsignedBigInteger('associacao_id');
                $t->unsignedBigInteger('associada_id')->nullable()->comment('pedido de direito de uma associada');
                $t->string('titulo', 160);
                $t->unsignedInteger('responsavel_id')->nullable();
                $t->date('prazo')->nullable();
                $t->unsignedSmallInteger('etapa')->default(0)->comment('índice da etapa atual');
                $t->date('etapa_desde');
                $t->string('situacao', 20)->default('aberto')->comment('aberto|concluido');
                $t->dateTime('concluido_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'situacao'], 'assoc_proc_biz_situacao_idx');
                $t->index(['business_id', 'associada_id'], 'assoc_proc_biz_associada_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('modelo_id')->references('id')->on('assoc_processo_modelos');
                $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
            });
        }

        if (! Schema::hasTable('assoc_processo_eventos')) {
            Schema::create('assoc_processo_eventos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('processo_id');
                $t->string('tipo', 20)->comment('aberto|etapa|nota|concluido');
                $t->unsignedSmallInteger('etapa')->nullable();
                $t->string('texto', 500)->nullable();
                $t->unsignedInteger('user_id')->nullable();
                $t->dateTime('em');
                $t->index(['business_id', 'processo_id'], 'assoc_procev_biz_proc_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('processo_id')->references('id')->on('assoc_processos');
            });
        }

        if (! Schema::hasTable('assoc_negativas')) {
            Schema::create('assoc_negativas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associada_id');
                $t->unsignedBigInteger('processo_id')->nullable();
                $t->string('orgao', 40)->comment('inss|detran|sefaz|prefeitura|transporte|outro');
                $t->string('cidade', 120)->nullable();
                $t->string('etapa', 40)->comment('pedido|pericia|analise|recurso|outro');
                $t->text('o_que_disseram')->nullable();
                $t->unsignedBigInteger('documento_id')->nullable()->comment('a negativa por escrito (motor de documentos)');
                $t->boolean('pela_associada')->default(true);
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'orgao', 'etapa'], 'assoc_neg_biz_orgao_etapa_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associada_id')->references('id')->on('assoc_associadas');
            });
        }

        if (! Schema::hasTable('assoc_laudo_conferencias')) {
            Schema::create('assoc_laudo_conferencias', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associada_id');
                $t->json('itens')->comment('os 7 critérios do manual: chave => cumpre');
                $t->unsignedTinyInteger('conferidos');
                $t->string('motivo', 500)->nullable()->comment('o que faltou, visível a quem enviou');
                $t->unsignedInteger('user_id')->nullable();
                $t->dateTime('conferido_em');
                $t->index(['business_id', 'associada_id'], 'assoc_laudoconf_biz_assoc_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associada_id')->references('id')->on('assoc_associadas');
            });
        }
    }

    public function down(): void
    {
        foreach (self::NOVAS as $tabela) {
            Schema::dropIfExists($tabela);
        }
        if (Schema::hasTable('assoc_documentos') && Schema::hasColumn('assoc_documentos', 'situacao')) {
            Schema::table('assoc_documentos', function (Blueprint $t) {
                $t->dropIndex('assoc_docs_biz_situacao_idx');
                $t->dropColumn(self::COLUNAS);
            });
        }
    }
};
