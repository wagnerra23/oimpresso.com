<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Camada de dados do ServicoSocial (ADR 0461 · US-SS-001/002/003).
 *
 *  - ss_perfis         → perfil CRESS do assistente social na empresa (quem pode abrir o sigiloso);
 *  - ss_sigilosos      → compartimento sigiloso (Res. CFESS 556/2009): texto cifrado, sem DELETE;
 *  - ss_transferencias → transferência formal do sigiloso no desligamento. Só inclusão;
 *  - ss_documentos     → estudo social e parecer social (texto cifrado);
 *  - ss_laudos         → laudo biopsicossocial conjunto de um plano (Res. CFESS 557/2009);
 *  - ss_laudo_secoes   → uma seção por profissão, travada depois de assinada;
 *  - ss_assinaturas    → assinaturas ICP-Brasil (CMS destacado) de seção, conclusão e documento. Só inclusão;
 *  - ss_auditoria      → todo acesso e toda mudança. Só inclusão.
 *
 * Toda tabela tem business_id com FK (ADR 0093). `plano_id` e `paciente_id` são do LinhaCuidado e do
 * paciente comum: lidos só pelo Model do módulo dono, sem FK para tabela de outro módulo (ADR 0461 D5).
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['ss_assinaturas', 'ss_transferencias', 'ss_auditoria'];

    public function up(): void
    {
        if (! Schema::hasTable('ss_perfis')) {
            Schema::create('ss_perfis', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->string('cress_numero', 20);
                $t->string('cress_regiao', 40)->comment('ex.: 12ª Região');
                $t->char('uf', 2);
                $t->string('situacao', 10)->default('ativo')->comment('ativo|desligado');
                $t->dateTime('desligado_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'user_id'], 'ss_perfis_biz_user_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('ss_sigilosos')) {
            Schema::create('ss_sigilosos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id')->comment('lc_planos.id — lido pelo Model do LinhaCuidado');
                $t->unsignedBigInteger('paciente_id');
                $t->string('tipo', 20)->comment('anotacao|entrevista|visita|contato');
                $t->longText('texto')->comment('cifrado pela aplicação');
                $t->unsignedInteger('autor_user_id');
                $t->unsignedInteger('custodiante_user_id')->nullable()->comment('assistente social que guarda; muda só por transferência');
                $t->boolean('lacrado')->default(false)->comment('sem substituto: lacrado para o CRESS, ninguém abre');
                $t->timestamps();
                $t->index(['business_id', 'plano_id'], 'ss_sigilosos_biz_plano_idx');
                $t->index(['business_id', 'custodiante_user_id'], 'ss_sigilosos_biz_cust_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_user_id')->references('id')->on('users');
                $t->foreign('custodiante_user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('ss_transferencias')) {
            Schema::create('ss_transferencias', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('perfil_id');
                $t->unsignedInteger('de_user_id');
                $t->unsignedInteger('para_user_id')->nullable();
                $t->string('destino', 20)->comment('assistente_social|lacrado');
                $t->string('motivo', 255);
                $t->unsignedInteger('registros');
                $t->unsignedInteger('feita_por');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'perfil_id'], 'ss_transf_biz_perfil_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('perfil_id')->references('id')->on('ss_perfis');
                $t->foreign('de_user_id')->references('id')->on('users');
                $t->foreign('para_user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('ss_documentos')) {
            Schema::create('ss_documentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('tipo', 20)->comment('estudo_social|parecer_social');
                $t->longText('campos')->comment('campos do modelo CFESS, cifrados pela aplicação');
                $t->unsignedInteger('autor_user_id');
                $t->unsignedBigInteger('assinatura_id')->nullable();
                $t->char('documento_hash', 64)->nullable();
                $t->dateTime('assinado_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'plano_id'], 'ss_docs_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('ss_laudos')) {
            Schema::create('ss_laudos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->char('fhir_id', 36)->unique()->comment('id do documento exportado; não expõe id interno');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->json('conclusao_respostas')->nullable();
                $t->text('conclusao_texto')->nullable();
                $t->dateTime('conclusao_travada_em')->nullable()->comment('1ª assinatura da conclusão');
                $t->dateTime('concluido_em')->nullable()->comment('todas as assinaturas da conclusão');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'plano_id'], 'ss_laudos_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (! Schema::hasTable('ss_laudo_secoes')) {
            Schema::create('ss_laudo_secoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('laudo_id');
                $t->string('profissao', 30);
                $t->longText('texto')->nullable();
                $t->json('dados_modulo')->nullable()->comment('resumo lido do módulo dono quando a seção foi salva');
                $t->unsignedInteger('editado_por')->nullable();
                $t->dateTime('editado_em')->nullable();
                $t->unsignedBigInteger('assinatura_id')->nullable();
                $t->char('documento_hash', 64)->nullable();
                $t->dateTime('assinada_em')->nullable();
                $t->timestamps();
                $t->unique(['laudo_id', 'profissao'], 'ss_secoes_laudo_prof_uq');
                $t->index(['business_id', 'laudo_id'], 'ss_secoes_biz_laudo_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('laudo_id')->references('id')->on('ss_laudos');
            });
        }

        if (! Schema::hasTable('ss_assinaturas')) {
            Schema::create('ss_assinaturas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('alvo', 12)->comment('secao|conclusao|documento');
                $t->unsignedBigInteger('alvo_id');
                $t->string('profissao', 30)->nullable();
                $t->unsignedInteger('user_id');
                $t->string('conselho', 8);
                $t->string('registro', 20)->nullable();
                $t->char('uf', 2)->nullable();
                $t->char('documento_hash', 64)->comment('sha256 do documento assinado');
                $t->string('certificado_titular', 191);
                $t->string('certificado_emissor', 191);
                $t->string('certificado_serial', 80);
                $t->char('certificado_sha256', 64);
                $t->dateTime('certificado_validade');
                $t->boolean('cadeia_verificada')->default(false);
                $t->longText('assinatura_cms')->comment('CMS destacado (DER) em base64');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'alvo', 'alvo_id'], 'ss_assin_biz_alvo_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('ss_auditoria')) {
            Schema::create('ss_auditoria', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id')->nullable();
                $t->string('acao', 30);
                $t->unsignedBigInteger('plano_id')->nullable();
                $t->string('alvo', 20)->nullable();
                $t->unsignedBigInteger('alvo_id')->nullable();
                $t->json('detalhes')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'created_at'], 'ss_audit_biz_plano_idx');
                $t->index(['business_id', 'acao', 'created_at'], 'ss_audit_biz_acao_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (ADR 0461).'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (ADR 0461).'");
            }
            // Sigiloso não se apaga (Res. CFESS 556/2009): só muda de custodiante, por transferência.
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_sigilosos_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_ss_sigilosos_no_DELETE BEFORE DELETE ON ss_sigilosos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ss_sigilosos nao se apaga (Res. CFESS 556/2009).'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
            }
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_sigilosos_no_DELETE');
        }
        Schema::dropIfExists('ss_auditoria');
        Schema::dropIfExists('ss_assinaturas');
        Schema::dropIfExists('ss_laudo_secoes');
        Schema::dropIfExists('ss_laudos');
        Schema::dropIfExists('ss_documentos');
        Schema::dropIfExists('ss_transferencias');
        Schema::dropIfExists('ss_sigilosos');
        Schema::dropIfExists('ss_perfis');
    }
};
