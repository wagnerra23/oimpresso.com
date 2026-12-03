<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Camada de dados do EducacaoFisica (ADR 0461 · lote 7 · US-EF-001/002/003).
 *
 *  - ef_passagens         → passagem da fisio para o educador físico: resumo de alta, restrições e o
 *                            encaminhamento anexado (US-EF-002). Sem passagem não há prescrição.
 *  - ef_planos_individuais → plano individual assinado com o conselho do autor (CREF, ou CREFITO no
 *                            pilates) e o termo de consentimento da Res. CONFEF 542/2024 (US-EF-001).
 *                            Mudar o plano é assinar um novo que substitui o anterior.
 *  - ef_ajustes_dose      → decisão do profissional sobre a sugestão do motor de dose, com a evidência
 *                            (dor de 24 h, Borg) e a versão da regra (US-EF-003).
 *
 * As três são só inclusão: o banco recusa UPDATE e DELETE. Toda tabela tem business_id com FK
 * (ADR 0093). Plano e paciente são do LinhaCuidado/NucleoPaciente: sem FK para tabela de outro
 * módulo, lidos pelos Models do dono (ADR 0461 D5).
 */
return new class extends Migration
{
    private const TABELAS = ['ef_passagens', 'ef_planos_individuais', 'ef_ajustes_dose'];

    public function up(): void
    {
        if (! Schema::hasTable('ef_passagens')) {
            Schema::create('ef_passagens', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->text('resumo_alta');
                $t->json('restricoes')->nullable()->comment('lista de restrições em texto');
                $t->string('encaminhamento_path', 255);
                $t->string('encaminhamento_nome', 190);
                $t->string('encaminhamento_mime', 60);
                $t->char('encaminhamento_sha256', 64);
                $t->timestamp('fisio_assinado_em')->nullable()->comment('avaliação da fisio que originou o resumo');
                $t->unsignedInteger('recebido_por');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'created_at'], 'ef_passagens_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('recebido_por')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('ef_planos_individuais')) {
            Schema::create('ef_planos_individuais', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('passagem_id');
                $t->unsignedBigInteger('substitui_id')->nullable();
                $t->string('modalidade', 30);
                $t->text('objetivo');
                $t->unsignedTinyInteger('frequencia_semanal');
                $t->unsignedSmallInteger('volume_min')->comment('minutos por sessão');
                $t->unsignedTinyInteger('nivel');
                $t->unsignedTinyInteger('borg_alvo_min')->comment('Borg CR10');
                $t->unsignedTinyInteger('borg_alvo_max');
                $t->unsignedTinyInteger('dor_base')->comment('dor de base 0 a 10');
                $t->boolean('a_distancia')->default(false);
                $t->date('valido_ate')->nullable()->comment('a distância: até 30 dias (Res. CONFEF 542/2024)');
                $t->string('termo_versao', 40);
                $t->string('termo_canal', 12)->comment('presencial|app');
                $t->timestamp('termo_aceito_em');
                $t->unsignedInteger('assinado_por');
                $t->string('conselho', 10)->comment('CREF ou CREFITO na hora da assinatura');
                $t->string('registro', 20);
                $t->char('uf', 2);
                $t->char('assinatura_sha256', 64)->comment('hash do conteúdo assinado');
                $t->timestamp('assinado_em');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'id'], 'ef_planos_ind_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('assinado_por')->references('id')->on('users');
                $t->foreign('passagem_id')->references('id')->on('ef_passagens');
                $t->foreign('substitui_id')->references('id')->on('ef_planos_individuais');
            });
        }

        if (! Schema::hasTable('ef_ajustes_dose')) {
            Schema::create('ef_ajustes_dose', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('plano_individual_id');
                $t->unsignedTinyInteger('dor_base');
                $t->unsignedTinyInteger('dor_24h');
                $t->unsignedTinyInteger('borg');
                $t->string('regra', 16)->comment('subir_volume|voltar_nivel|manter');
                $t->string('versao', 20);
                $t->unsignedSmallInteger('volume_de');
                $t->unsignedSmallInteger('volume_para');
                $t->unsignedTinyInteger('nivel_de');
                $t->unsignedTinyInteger('nivel_para');
                $t->string('decisao', 10)->comment('aprovada|recusada');
                $t->string('nota', 500)->nullable();
                $t->unsignedInteger('autor_id');
                $t->string('conselho', 10);
                $t->string('registro', 20);
                $t->char('uf', 2);
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'id'], 'ef_ajustes_dose_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
                $t->foreign('plano_individual_id')->references('id')->on('ef_planos_individuais');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::TABELAS as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao.'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga.'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::TABELAS as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
            }
        }
        Schema::dropIfExists('ef_ajustes_dose');
        Schema::dropIfExists('ef_planos_individuais');
        Schema::dropIfExists('ef_passagens');
    }
};
