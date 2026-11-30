<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Auditoria do núcleo do paciente (ADR 0459 D2 · US-NP-001). Cada empresa grava a sua ponta; só
 * inclusão — o banco recusa UPDATE e DELETE. Guarda só metadado do evento, nunca conteúdo clínico
 * (o conteúdo mora em np_recebimentos/np_recursos_fhir, que nascem nos PRs 7 e 8).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_auditoria')) {
            Schema::create('np_auditoria', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('evento', 40)->comment('ver Auditoria::EVENTOS');
                $t->string('ator', 12)->comment('paciente | usuario | sistema');
                $t->unsignedInteger('user_id')->nullable()->index();
                // Paciente local da empresa; sem FK: o núcleo não depende de tabela de outro módulo (D1).
                $t->unsignedBigInteger('paciente_id')->nullable()->index();
                $t->string('referencia_tipo', 40)->nullable();
                $t->unsignedBigInteger('referencia_id')->nullable();
                $t->json('detalhes')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'created_at'], 'np_auditoria_biz_paciente_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_np_auditoria_no_{$op}");
                DB::unprepared("CREATE TRIGGER trg_np_auditoria_no_{$op} BEFORE {$op} ON np_auditoria FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_auditoria so aceita inclusao (ADR 0459 D2).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_auditoria_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_auditoria_no_DELETE');
        }
        Schema::dropIfExists('np_auditoria');
    }
};
