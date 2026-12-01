<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Camada de dados do Medicina (ADR 0461 D1/D4 · US-MED-001/003/005).
 *
 *  - med_medicos       → perfil do médico: usuário da empresa com CRM, UF e especialidade;
 *  - med_registros     → prontuário SOAP com CID-10. Só inclusão (CFM 1.821/2007): o banco recusa
 *                        UPDATE e DELETE; correção é ADENDO (linha nova apontando a original);
 *  - med_alergias      → alergias do paciente. Não se apagam: ficam inativas;
 *  - med_medicamentos  → medicamentos em uso. Não se apagam: ficam suspensos. `origem` e
 *                        `prescricao_externa_id` já esperam a Memed (US-MED-002, planejada);
 *  - med_escores       → PHQ-9, GAD-7 e ISI aplicados, com as respostas e o escore calculado. Só inclusão;
 *  - med_acessos       → log de todo acesso ao prontuário. Só inclusão.
 *
 * Toda tabela tem business_id com FK (ADR 0093). `plano_id` (lc_planos, LinhaCuidado) e
 * `paciente_id` (paciente comum, Fisio/NucleoPaciente) NÃO têm FK: são de outros módulos e só
 * são lidos pelo Model do dono (ADR 0461 D5, declarado no SCOPE).
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['med_registros', 'med_escores', 'med_acessos'];

    private const SEM_EXCLUSAO = ['med_alergias', 'med_medicamentos'];

    public function up(): void
    {
        if (! Schema::hasTable('med_medicos')) {
            Schema::create('med_medicos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->string('crm_numero', 10);
                $t->char('crm_uf', 2);
                $t->string('especialidade', 20);
                $t->string('rqe', 10)->nullable()->comment('registro de qualificação de especialista, quando houver');
                $t->boolean('ativo')->default(true);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'user_id'], 'med_medicos_biz_user_uq');
                $t->unique(['business_id', 'crm_uf', 'crm_numero'], 'med_medicos_biz_crm_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('med_registros')) {
            Schema::create('med_registros', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                // Plano (LinhaCuidado) e paciente comum: sem FK, lidos pelo Model do dono (ADR 0461 D5).
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('medico_id');
                $t->unsignedInteger('user_id');
                $t->string('tipo', 10)->default('consulta')->comment('consulta|adendo');
                $t->unsignedBigInteger('registro_pai_id')->nullable()->comment('adendo: o registro que ele complementa');
                $t->text('subjetivo')->nullable();
                $t->text('objetivo')->nullable();
                $t->text('avaliacao')->nullable();
                $t->text('conduta')->nullable();
                $t->text('adendo')->nullable();
                $t->string('cid_principal', 8)->nullable();
                $t->json('cids_secundarios')->nullable();
                $t->boolean('psiquiatria')->default(false)->comment('nota de psiquiatria: só médicos leem (ADR 0461 D4)');
                $t->date('guardar_ate')->comment('CFM 1.821/2007: 20 anos');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'created_at'], 'med_registros_biz_pac_idx');
                $t->index(['business_id', 'plano_id'], 'med_registros_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('medico_id')->references('id')->on('med_medicos');
                $t->foreign('user_id')->references('id')->on('users');
                $t->foreign('registro_pai_id')->references('id')->on('med_registros');
            });
        }

        if (! Schema::hasTable('med_alergias')) {
            Schema::create('med_alergias', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('substancia', 120);
                $t->string('reacao', 255)->nullable();
                $t->string('gravidade', 10)->comment('leve|moderada|grave');
                $t->string('situacao', 10)->default('ativa')->comment('ativa|inativa — alergia não se apaga');
                $t->date('inativada_em')->nullable();
                $t->unsignedBigInteger('medico_id');
                $t->timestamps();
                $t->index(['business_id', 'paciente_id'], 'med_alergias_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('medico_id')->references('id')->on('med_medicos');
            });
        }

        if (! Schema::hasTable('med_medicamentos')) {
            Schema::create('med_medicamentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('nome', 160);
                $t->string('posologia', 255)->nullable()->comment('como o paciente usa, informado — o oimpresso não calcula dose');
                $t->date('inicio')->nullable();
                $t->string('situacao', 10)->default('em_uso')->comment('em_uso|suspenso — não se apaga');
                $t->date('suspenso_em')->nullable();
                $t->string('origem', 10)->default('informado')->comment('informado|memed (US-MED-002, planejada)');
                $t->string('prescricao_externa_id', 64)->nullable();
                $t->unsignedBigInteger('medico_id');
                $t->timestamps();
                $t->index(['business_id', 'paciente_id'], 'med_medicamentos_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('medico_id')->references('id')->on('med_medicos');
            });
        }

        if (! Schema::hasTable('med_escores')) {
            Schema::create('med_escores', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('instrumento', 10)->comment('phq9|gad7|isi');
                $t->json('respostas');
                $t->unsignedSmallInteger('escore');
                $t->unsignedSmallInteger('maximo');
                $t->boolean('atencao')->default(false)->comment('PHQ-9 item 9 pontuado: revisar com o paciente');
                $t->date('aplicado_em');
                $t->unsignedBigInteger('medico_id');
                $t->unsignedInteger('user_id');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'instrumento'], 'med_escores_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('medico_id')->references('id')->on('med_medicos');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('med_acessos')) {
            Schema::create('med_acessos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id')->nullable();
                $t->unsignedBigInteger('paciente_id')->nullable();
                $t->unsignedInteger('user_id')->nullable();
                $t->string('acao', 30);
                $t->json('detalhes')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'created_at'], 'med_acessos_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (CFM 1.821/2007, ADR 0461 D4).'");
            }
            foreach (array_merge(self::SO_INCLUSAO, self::SEM_EXCLUSAO) as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (CFM 1.821/2007, ADR 0461 D4).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
            }
            foreach (array_merge(self::SO_INCLUSAO, self::SEM_EXCLUSAO) as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
            }
        }
        Schema::dropIfExists('med_acessos');
        Schema::dropIfExists('med_escores');
        Schema::dropIfExists('med_medicamentos');
        Schema::dropIfExists('med_alergias');
        Schema::dropIfExists('med_registros');
        Schema::dropIfExists('med_medicos');
    }
};
