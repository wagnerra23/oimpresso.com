<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-FISIO-011 (lote B, onda 1) — questionário pedido ao paciente pelo link do portal.
 *
 *  - `fisio_questionnaire_requests`: a clínica pede um questionário; o paciente responde no portal,
 *    uma frase por vez, sem ver a pontuação. A resposta vira uma linha normal de
 *    `fisio_questionnaires` (pontuada no servidor) e o pedido guarda o id dela. Cancelar é
 *    `cancelled_at` — o pedido não é apagado.
 *  - `instrument` é string (não enum): a lista fechada continua sendo a de `fisio_questionnaires`
 *    e o serviço só aceita instrumento disponível e com o texto da versão brasileira conferido.
 *
 * Só aditiva e idempotente (guardada por hasTable / hasColumn).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fisio_questionnaire_requests')) {
            Schema::create('fisio_questionnaire_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->foreignId('patient_id')->constrained('fisio_patients');
                $t->string('instrument', 40);
                $t->unsignedInteger('requested_by')->nullable();
                $t->dateTime('requested_at');
                $t->foreignId('questionnaire_id')->nullable()->constrained('fisio_questionnaires');
                $t->dateTime('cancelled_at')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'patient_id'], 'fisio_qreq_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (Schema::hasTable('fisio_questionnaires') && ! Schema::hasColumn('fisio_questionnaires', 'origin')) {
            Schema::table('fisio_questionnaires', function (Blueprint $t) {
                $t->string('origin', 20)->nullable()->after('instrument_version')->comment('clinica (transcrito pelo profissional) ou portal (respondido pelo paciente); nulo = clinica');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fisio_questionnaire_requests');
        if (Schema::hasTable('fisio_questionnaires') && Schema::hasColumn('fisio_questionnaires', 'origin')) {
            Schema::table('fisio_questionnaires', function (Blueprint $t) {
                $t->dropColumn('origin');
            });
        }
    }
};
