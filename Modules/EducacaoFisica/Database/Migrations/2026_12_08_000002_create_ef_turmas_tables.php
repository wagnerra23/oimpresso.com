<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turmas, matrículas com lista de espera e presença por QR Code (US-EF-005 · ADR 0461).
 *
 *  - ef_turmas     → grade semanal (dia, horário, duração), vagas e modalidade;
 *  - ef_matriculas → paciente na turma: `ativa`, `espera` (ordem de chegada) ou `saiu`;
 *  - ef_presencas  → uma por matrícula e aula, via QR da aula ou manual. Só inclusão.
 *
 * `plano_id`/`paciente_id` vêm do LinhaCuidado, sem FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ef_turmas')) {
            Schema::create('ef_turmas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('nome', 80);
                $t->string('modalidade', 30);
                $t->unsignedTinyInteger('dia_semana')->comment('1 = segunda … 7 = domingo (ISO)');
                $t->time('horario');
                $t->unsignedSmallInteger('duracao_min');
                $t->unsignedSmallInteger('vagas');
                $t->boolean('ativa')->default(true);
                $t->unsignedInteger('criada_por');
                $t->timestamps();
                $t->index(['business_id', 'ativa'], 'ef_turmas_biz_ativa_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('criada_por')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('ef_matriculas')) {
            Schema::create('ef_matriculas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('turma_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('situacao', 10)->comment('ativa|espera|saiu');
                $t->timestamp('chegou_em')->comment('ordem da lista de espera');
                $t->timestamp('saiu_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'turma_id', 'situacao'], 'ef_matriculas_biz_turma_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('turma_id')->references('id')->on('ef_turmas');
            });
        }

        if (! Schema::hasTable('ef_presencas')) {
            Schema::create('ef_presencas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('turma_id');
                $t->unsignedBigInteger('matricula_id');
                $t->date('aula_em');
                $t->string('via', 10)->comment('qr|manual');
                $t->timestamp('created_at')->useCurrent();
                $t->unique(['matricula_id', 'aula_em'], 'ef_presencas_mat_aula_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('matricula_id')->references('id')->on('ef_matriculas');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ef_presencas_no_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_ef_presencas_no_UPDATE BEFORE UPDATE ON ef_presencas FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ef_presencas so aceita inclusao (ADR 0461).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ef_presencas_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_ef_presencas_no_DELETE BEFORE DELETE ON ef_presencas FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ef_presencas nao se apaga (ADR 0461).'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ef_presencas_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ef_presencas_no_DELETE');
        }
        Schema::dropIfExists('ef_presencas');
        Schema::dropIfExists('ef_matriculas');
        Schema::dropIfExists('ef_turmas');
    }
};
