<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Camada de dados do Psicologia (ADR 0461 D4 · US-PSI-001/002/003).
 *
 *  - psi_psicologos    → perfil CRP do psicólogo na empresa;
 *  - psi_registros     → registro privado (Res. CFP 001/2009), cifrado com chave da empresa.
 *                        Sem exclusão e sem alteração: correção é registro novo que retifica;
 *  - psi_autorizacoes  → o autor libera os registros dele de um paciente a outro psicólogo;
 *  - psi_evolucoes     → evolução curta para a equipe, escrita e publicada pelo psicólogo.
 *                        Nenhuma coluna liga a evolução ao registro privado (nunca é derivada dele);
 *  - psi_acessos       → log de todo acesso, inclusive tentativa negada. Só inclusão.
 *
 * Toda tabela tem business_id com FK (ADR 0093). `plano_id` e `paciente_id` são os ids do
 * LinhaCuidado e do NucleoPaciente: lidos só pelo Model do dono, sem FK para tabela de outro módulo.
 * Os triggers só existem no MySQL; os Models recusam o mesmo em qualquer banco.
 */
return new class extends Migration
{
    /** Tabelas só-inclusão: o banco recusa UPDATE e DELETE. */
    private const SO_INCLUSAO = ['psi_registros', 'psi_evolucoes', 'psi_acessos'];

    public function up(): void
    {
        if (! Schema::hasTable('psi_psicologos')) {
            Schema::create('psi_psicologos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->string('crp', 20)->comment('número de inscrição no CRP, ex.: 12/34567');
                $t->char('uf', 2);
                $t->boolean('ativo')->default(true);
                $t->timestamps();
                $t->unique(['business_id', 'user_id'], 'psi_psicologos_biz_user_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('psi_registros')) {
            Schema::create('psi_registros', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                // Plano do LinhaCuidado e paciente comum; sem FK: lidos pelo Model do dono (ADR 0461 D5).
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('autor_id')->comment('psi_psicologos.id');
                $t->string('tipo', 16)->comment('demanda|evolucao|encaminhamento|encerramento (Res. CFP 001/2009 art. 2º)');
                $t->date('atendido_em');
                $t->longText('conteudo')->comment('cifrado com a chave da empresa; nunca em claro no banco');
                $t->unsignedBigInteger('retifica_id')->nullable()->comment('registro que este corrige; o original fica');
                $t->date('guardar_ate')->comment('guarda mínima de 5 anos (Res. CFP 001/2009 art. 4º)');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'autor_id'], 'psi_registros_biz_pac_autor_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('psi_psicologos');
                $t->foreign('retifica_id')->references('id')->on('psi_registros');
            });
        }

        if (! Schema::hasTable('psi_autorizacoes')) {
            Schema::create('psi_autorizacoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('autor_id')->comment('quem libera os registros dele');
                $t->unsignedBigInteger('psicologo_id')->comment('quem passa a ler');
                $t->unsignedBigInteger('paciente_id');
                $t->timestamp('concedida_em');
                $t->timestamp('revogada_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'psicologo_id', 'paciente_id'], 'psi_autorizacoes_biz_psi_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('psi_psicologos');
                $t->foreign('psicologo_id')->references('id')->on('psi_psicologos');
            });
        }

        if (! Schema::hasTable('psi_evolucoes')) {
            Schema::create('psi_evolucoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('autor_id')->comment('psi_psicologos.id');
                $t->string('texto', 600)->comment('escrito pelo psicólogo para a equipe; nunca derivado do registro privado');
                $t->timestamp('publicada_em');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'publicada_em'], 'psi_evolucoes_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('psi_psicologos');
            });
        }

        if (! Schema::hasTable('psi_acessos')) {
            Schema::create('psi_acessos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id')->nullable();
                $t->unsignedBigInteger('paciente_id')->nullable();
                $t->string('acao', 30);
                $t->json('detalhes')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'created_at'], 'psi_acessos_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (ADR 0461 D4).'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (Res. CFP 001/2009).'");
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
        Schema::dropIfExists('psi_acessos');
        Schema::dropIfExists('psi_evolucoes');
        Schema::dropIfExists('psi_autorizacoes');
        Schema::dropIfExists('psi_registros');
        Schema::dropIfExists('psi_psicologos');
    }
};