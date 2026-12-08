<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos médicos do prontuário (US-MED-004/006/007 · ADR 0461 · ADR 0472): laudo da Lei 15.176,
 * pedido de exames, encaminhamento interno e atestado. Só inclusão (CFM 1.821/2007): o Model e o
 * banco recusam alterar e apagar; corrigir é emitir outro. Assina-se pelo serviço único de
 * assinatura do LinhaCuidado (`medicina-documento`). `codigo_verificacao` é aleatório e não revela
 * o id nem o paciente: é o que vai no QR. business_id com FK (ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('med_documentos')) {
            Schema::create('med_documentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('tipo', 16)->comment('laudo|exames|encaminhamento|atestado');
                $t->json('conteudo');
                $t->char('codigo_verificacao', 32)->unique();
                $t->unsignedBigInteger('medico_id');
                $t->unsignedInteger('user_id');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'tipo'], 'med_documentos_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('medico_id')->references('id')->on('med_medicos');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_med_documentos_no_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_med_documentos_no_UPDATE BEFORE UPDATE ON med_documentos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'med_documentos so aceita inclusao (CFM 1.821/2007).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_med_documentos_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_med_documentos_no_DELETE BEFORE DELETE ON med_documentos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'med_documentos nao se apaga (CFM 1.821/2007).'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_med_documentos_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_med_documentos_no_DELETE');
        }
        Schema::dropIfExists('med_documentos');
    }
};
