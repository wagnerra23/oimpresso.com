<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Camada de dados do LinhaCuidado (ADR 0461 D2/D3 · US-LC-001/002/004).
 *
 *  - lc_linhas   → a linha de cuidado (fibromialgia é a 1ª);
 *  - lc_planos   → plano compartilhado (FHIR CarePlan) de um paciente numa linha;
 *  - lc_membros  → equipe (FHIR CareTeam): profissionais por papel de conselho, paciente e cuidador;
 *  - lc_metas    → metas com responsável e prazo (FHIR Goal);
 *  - lc_acessos  → log de todo acesso ao caso. Só inclusão: o banco recusa UPDATE e DELETE.
 *
 * Toda tabela tem business_id com FK (ADR 0093). O paciente é `paciente_id`, o mesmo id que o
 * NucleoPaciente usa: lido só pelo Model do módulo dono, sem FK para tabela de outro módulo (D5).
 * Nenhuma tabela de prontuário de profissão mora aqui (D4).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lc_linhas')) {
            Schema::create('lc_linhas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('codigo', 30);
                $t->string('nome', 120);
                $t->timestamps();
                $t->unique(['business_id', 'codigo'], 'lc_linhas_biz_codigo_uq');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (! Schema::hasTable('lc_planos')) {
            Schema::create('lc_planos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->char('fhir_id', 36)->unique()->comment('id do CarePlan exportado; não expõe id interno');
                $t->unsignedBigInteger('linha_id');
                // Paciente comum (mesmo id do NucleoPaciente); sem FK: lido pelo Model do dono (ADR 0461 D5).
                $t->unsignedBigInteger('paciente_id');
                $t->string('titulo', 160);
                $t->string('situacao', 12)->default('ativo')->comment('rascunho|ativo|pausado|concluido|cancelado (FHIR CarePlan.status)');
                $t->date('inicio')->comment('marco basal');
                $t->date('fim')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'paciente_id'], 'lc_planos_biz_paciente_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('linha_id')->references('id')->on('lc_linhas');
            });
        }

        if (! Schema::hasTable('lc_membros')) {
            Schema::create('lc_membros', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->string('tipo', 12)->comment('profissional|paciente|cuidador (FHIR CareTeam.participant)');
                $t->string('papel', 30);
                $t->unsignedInteger('user_id')->nullable()->comment('profissional: usuário da mesma empresa');
                $t->string('nome', 120)->nullable()->comment('cuidador: nome; paciente e profissional vêm do dono');
                $t->string('conselho', 8)->nullable()->comment('derivado do papel: CRM, CREFITO, CRP, CRN, CREF, CRESS');
                $t->string('registro', 20)->nullable();
                $t->char('uf', 2)->nullable();
                $t->boolean('coordenador')->default(false);
                $t->date('entrou_em');
                $t->date('saiu_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'plano_id'], 'lc_membros_biz_plano_idx');
                $t->index(['business_id', 'user_id'], 'lc_membros_biz_user_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('plano_id')->references('id')->on('lc_planos');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('lc_metas')) {
            Schema::create('lc_metas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('responsavel_id')->comment('lc_membros.id — profissional dono da meta');
                $t->string('descricao', 255);
                $t->date('prazo');
                $t->string('situacao', 16)->default('proposta')->comment('proposta|em_andamento|alcancada|nao_alcancada|cancelada (FHIR Goal)');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'plano_id'], 'lc_metas_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('plano_id')->references('id')->on('lc_planos');
                $t->foreign('responsavel_id')->references('id')->on('lc_membros');
            });
        }

        if (! Schema::hasTable('lc_acessos')) {
            Schema::create('lc_acessos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id')->nullable();
                $t->unsignedInteger('user_id')->nullable();
                $t->string('acao', 30);
                $t->json('detalhes')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'created_at'], 'lc_acessos_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('plano_id')->references('id')->on('lc_planos');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_lc_acessos_no_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_lc_acessos_no_UPDATE BEFORE UPDATE ON lc_acessos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'lc_acessos so aceita inclusao (ADR 0461 D4).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_lc_acessos_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_lc_acessos_no_DELETE BEFORE DELETE ON lc_acessos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'lc_acessos nao se apaga (ADR 0461 D4).'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_lc_acessos_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_lc_acessos_no_DELETE');
        }
        Schema::dropIfExists('lc_acessos');
        Schema::dropIfExists('lc_metas');
        Schema::dropIfExists('lc_membros');
        Schema::dropIfExists('lc_planos');
        Schema::dropIfExists('lc_linhas');
    }
};
