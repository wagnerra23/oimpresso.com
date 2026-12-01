<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Linha de cuidado da fibromialgia no Fisio (ADR 0461, lote 6).
 *
 *  - `fisio_questionnaires.instrument` ganha `tsk` (Escala Tampa de Cinesiofobia), `tc6` (teste de
 *    caminhada de 6 minutos) e `tug` (Timed Up and Go) — US-FISIO-080. A TSK só aparece e aceita
 *    resposta se estiver em `config('fisio.instrumentos_liberados')` (licença a confirmar); TC6 e
 *    TUG são testes de desempenho, sem texto de questionário.
 *  - `fisio_progression_decisions` — US-FISIO-082: a decisão do fisioterapeuta sobre a sugestão
 *    de progressão pela regra de dor (aprovada ou recusada), com a evidência que o servidor usou.
 *    Faz parte do prontuário: sem UPDATE nem DELETE (model e trigger).
 *
 * Aditiva e idempotente. O down() não tira valor do enum: dado clínico sem exclusão.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fisio_questionnaires')) {
            Schema::table('fisio_questionnaires', function (Blueprint $t) {
                $t->enum('instrument', ['eva', 'rmdq', 'psfs', 'lefs', 'spadi', 'acr2016', 'fiqr', 'pgic', 'sentar_levantar_30s', 'tsk', 'tc6', 'tug'])->change(); // igual ao bloco de memory/dominio/fisio.md (o dominio:check lê o literal)
            });
        }

        if (! Schema::hasTable('fisio_progression_decisions')) {
            Schema::create('fisio_progression_decisions', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->foreignId('patient_id')->constrained('fisio_patients');
                $t->foreignId('program_id')->nullable()->constrained('fisio_programs');
                $t->enum('rule', ['reduzir_carga', 'aumentar_duracao'])->comment('regra que gerou a sugestão (RegraProgressao)'); // igual ao bloco de memory/dominio/fisio.md
                $t->enum('decision', ['aprovada', 'recusada']); // igual ao bloco de memory/dominio/fisio.md
                $t->json('evidence')->comment('dores e datas que o servidor usou, mais a versão da regra');
                $t->date('evidence_until')->comment('data do último check-in da evidência: a mesma evidência não volta a sugerir');
                $t->string('note', 500)->nullable();
                $t->unsignedInteger('decided_by');
                $t->dateTime('decided_at');
                $t->timestamp('created_at')->nullable();
                $t->index(['business_id', 'patient_id'], 'fisio_prog_dec_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('decided_by')->references('id')->on('users');
            });
        }

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_fisio_progression_decisions_no_update');
            DB::unprepared("CREATE TRIGGER trg_fisio_progression_decisions_no_update BEFORE UPDATE ON fisio_progression_decisions FOR EACH ROW
                BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Decisao de progressao e prontuario: nao se altera.'; END");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_fisio_progression_decisions_no_delete');
            DB::unprepared("CREATE TRIGGER trg_fisio_progression_decisions_no_delete BEFORE DELETE ON fisio_progression_decisions FOR EACH ROW
                BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Decisao de progressao e prontuario: nao se apaga.'; END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_fisio_progression_decisions_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_fisio_progression_decisions_no_delete');
        }
        Schema::dropIfExists('fisio_progression_decisions');
    }
};