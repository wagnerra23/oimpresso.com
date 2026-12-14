<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bateria de testes com reavaliação (US-EF-004 · ADR 0461). Uma linha por aplicação: TC6 (metros),
 * sentar-levantar em 30 s (repetições), TUG (segundos), Borg CR10 e dor antes e depois. A dor de
 * 24 h vem do check-in do app (Model do Fisio), não é digitada aqui. Só inclusão.
 * `plano_id`/`paciente_id` vêm do LinhaCuidado, sem FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ef_baterias')) {
            Schema::create('ef_baterias', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->date('aplicada_em');
                $t->unsignedSmallInteger('tc6_m')->nullable()->comment('teste de caminhada de 6 minutos, metros');
                $t->unsignedTinyInteger('sentar_levantar_30s')->nullable()->comment('repetições em 30 s');
                $t->decimal('tug_s', 4, 1)->nullable()->comment('Timed Up and Go, segundos');
                $t->unsignedTinyInteger('borg')->comment('Borg CR10 ao fim da bateria');
                $t->unsignedTinyInteger('dor_antes');
                $t->unsignedTinyInteger('dor_depois');
                $t->string('observacao', 500)->nullable();
                $t->unsignedInteger('autor_id');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'aplicada_em'], 'ef_baterias_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ef_baterias_no_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_ef_baterias_no_UPDATE BEFORE UPDATE ON ef_baterias FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ef_baterias so aceita inclusao (ADR 0461).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ef_baterias_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_ef_baterias_no_DELETE BEFORE DELETE ON ef_baterias FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ef_baterias nao se apaga (ADR 0461).'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ef_baterias_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ef_baterias_no_DELETE');
        }
        Schema::dropIfExists('ef_baterias');
    }
};
