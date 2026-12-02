<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Camada de dados do Juridico — ferramenta do advogado da associação (ADR 0461 · lote J1 · US-JURIDICO-001..005).
 *
 *  - jr_advogados     → perfil OAB de quem tem `juridico.access` (número e UF). Cadastro simples, sem nota,
 *                       ranking nem preço (TED OAB/SP 2025: só cadastro é permitido).
 *  - jr_autorizacoes  → a escolha do associado: qual advogado, o que ele pode ver (escopo), a finalidade e como
 *                       foi manifestada. Revogar grava a data e corta o acesso; nunca se apaga.
 *  - jr_casos         → o caso aberto pela autorização (tipo do benefício e situação).
 *  - jr_cnis          → cada leitura do extrato do CNIS: vínculos e tempo lidos do texto. Só inclusão.
 *  - jr_documentos    → procuração e contrato de honorários gerados, com o texto final e o hash. Só inclusão.
 *  - jr_assinaturas   → assinatura ICP-Brasil (.p7s) conferida de cada parte num documento. Só inclusão.
 *  - jr_prazos        → prazos processuais e administrativos do caso; só o cumprimento muda.
 *  - jr_acessos       → todo acesso e toda mudança no caso e na autorização. Só inclusão.
 *
 * Toda tabela tem business_id com FK (ADR 0093). Plano (`lc_planos.id`) e paciente são lidos só pelos Models do
 * módulo dono, sem FK para tabela de outro módulo (ADR 0461 D5).
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['jr_cnis', 'jr_documentos', 'jr_assinaturas', 'jr_acessos'];

    public function up(): void
    {
        if (! Schema::hasTable('jr_advogados')) {
            Schema::create('jr_advogados', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->string('oab_numero', 20);
                $t->char('oab_uf', 2);
                $t->string('situacao', 10)->default('ativo')->comment('ativo|desligado');
                $t->timestamps();
                $t->unique(['business_id', 'user_id'], 'jr_advogados_biz_user_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('jr_autorizacoes')) {
            Schema::create('jr_autorizacoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                // Plano e paciente do LinhaCuidado; sem FK: lidos pelo Model do dono (ADR 0461 D5).
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('advogado_id');
                $t->json('escopo')->comment('lista de chaves de config juridico.escopos');
                $t->string('finalidade', 255);
                $t->string('meio', 30)->comment('config juridico.meios');
                $t->dateTime('concedida_em');
                $t->unsignedInteger('registrada_por');
                $t->dateTime('revogada_em')->nullable();
                $t->unsignedInteger('revogada_por')->nullable();
                $t->string('motivo_revogacao', 255)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'plano_id'], 'jr_aut_biz_plano_idx');
                $t->index(['business_id', 'advogado_id', 'revogada_em'], 'jr_aut_biz_adv_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('advogado_id')->references('id')->on('jr_advogados');
                $t->foreign('registrada_por')->references('id')->on('users');
                $t->foreign('revogada_por')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('jr_casos')) {
            Schema::create('jr_casos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('autorizacao_id');
                $t->unsignedBigInteger('advogado_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('tipo', 30)->default('outro')->comment('config juridico.tipos_caso');
                $t->string('situacao', 20)->default('novo')->comment('novo|em_andamento|encerrado');
                $t->timestamps();
                $t->unique(['autorizacao_id'], 'jr_casos_aut_uq');
                $t->index(['business_id', 'advogado_id'], 'jr_casos_biz_adv_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autorizacao_id')->references('id')->on('jr_autorizacoes');
                $t->foreign('advogado_id')->references('id')->on('jr_advogados');
            });
        }

        if (! Schema::hasTable('jr_cnis')) {
            Schema::create('jr_cnis', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->char('texto_hash', 64)->comment('sha256 do texto lido');
                $t->json('vinculos');
                $t->json('resumo')->comment('dias, anos/meses/dias, pendências; nunca valor de benefício');
                $t->string('arquivo', 255)->nullable()->comment('PDF do CNIS no disco privado');
                $t->unsignedInteger('importado_por');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'caso_id'], 'jr_cnis_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
                $t->foreign('importado_por')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('jr_documentos')) {
            Schema::create('jr_documentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->string('modelo', 30)->comment('config juridico.modelos');
                $t->string('versao_modelo', 10);
                $t->json('campos');
                $t->longText('texto');
                $t->char('texto_hash', 64);
                $t->unsignedInteger('autor_id');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'caso_id'], 'jr_documentos_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('jr_assinaturas')) {
            Schema::create('jr_assinaturas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('documento_id');
                $t->string('papel', 20)->comment('outorgante|advogado');
                $t->char('documento_hash', 64);
                $t->string('certificado_titular', 191);
                $t->string('certificado_emissor', 191);
                $t->string('certificado_serial', 80);
                $t->string('certificado_sha256', 120);
                $t->dateTime('certificado_validade');
                $t->boolean('cadeia_verificada')->default(false);
                $t->text('assinatura_cms');
                $t->unsignedInteger('enviada_por');
                $t->timestamp('created_at')->useCurrent();
                $t->unique(['documento_id', 'papel'], 'jr_assinaturas_doc_papel_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('documento_id')->references('id')->on('jr_documentos');
                $t->foreign('enviada_por')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('jr_prazos')) {
            Schema::create('jr_prazos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->string('tipo', 20)->comment('processual|administrativo');
                $t->string('descricao', 160);
                $t->date('inicio')->comment('data da intimação, ciência ou publicação');
                $t->unsignedSmallInteger('dias');
                $t->string('contagem', 10)->comment('uteis|corridos');
                $t->date('vence_em');
                $t->dateTime('cumprido_em')->nullable();
                $t->unsignedInteger('cumprido_por')->nullable();
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->index(['business_id', 'caso_id', 'vence_em'], 'jr_prazos_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
                $t->foreign('cumprido_por')->references('id')->on('users');
                $t->foreign('created_by')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('jr_acessos')) {
            Schema::create('jr_acessos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('autorizacao_id')->nullable();
                $t->unsignedBigInteger('caso_id')->nullable();
                $t->unsignedInteger('user_id')->nullable();
                $t->string('acao', 40);
                $t->json('detalhes')->nullable()->comment('só ids e campos; nunca conteúdo do dossiê');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'autorizacao_id'], 'jr_acessos_biz_aut_idx');
                $t->index(['business_id', 'caso_id'], 'jr_acessos_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autorizacao_id')->references('id')->on('jr_autorizacoes');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (historico do caso).'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (historico do caso).'");
            }
            // A autorização só muda para ser revogada (uma vez) e nunca se apaga: é a prova do consentimento.
            DB::unprepared('DROP TRIGGER IF EXISTS trg_jr_autorizacoes_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_jr_autorizacoes_no_DELETE BEFORE DELETE ON jr_autorizacoes FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'jr_autorizacoes nao se apaga: revogue.'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_jr_autorizacoes_no_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_jr_autorizacoes_no_UPDATE BEFORE UPDATE ON jr_autorizacoes FOR EACH ROW
                BEGIN
                    IF OLD.revogada_em IS NOT NULL
                       OR NOT (OLD.plano_id <=> NEW.plano_id) OR NOT (OLD.paciente_id <=> NEW.paciente_id)
                       OR NOT (OLD.advogado_id <=> NEW.advogado_id) OR NOT (OLD.escopo <=> NEW.escopo)
                       OR NOT (OLD.concedida_em <=> NEW.concedida_em) OR NOT (OLD.business_id <=> NEW.business_id) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'jr_autorizacoes so muda para ser revogada.';
                    END IF;
                END");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach ([...self::SO_INCLUSAO, 'jr_autorizacoes'] as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
            }
        }
        Schema::dropIfExists('jr_acessos');
        Schema::dropIfExists('jr_prazos');
        Schema::dropIfExists('jr_assinaturas');
        Schema::dropIfExists('jr_documentos');
        Schema::dropIfExists('jr_cnis');
        Schema::dropIfExists('jr_casos');
        Schema::dropIfExists('jr_autorizacoes');
        Schema::dropIfExists('jr_advogados');
    }
};
