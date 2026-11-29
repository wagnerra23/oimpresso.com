<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O pacote que chegou ao DESTINO, pendente de aceite (ADR 0459 D2/D3 · US-NP-007). O JSON original
 * fica guardado como prova, com o sha256 igual ao do envio. O conteúdo nunca muda: o banco recusa
 * DELETE e só aceita, enquanto pendente, gravar a decisão (aceite, recusa ou cancelamento — US-NP-008/009).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_recebimentos')) {
            Schema::create('np_recebimentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index()->comment('empresa de destino');
                $t->char('envio_uuid', 36)->unique()->comment('mesmo valor em np_envios da origem');
                $t->unsignedInteger('business_origem_id')->index();
                $t->unsignedBigInteger('convite_id')->comment('convite do próprio destino que autorizou a chegada');
                $t->longText('pacote')->comment('Bundle FHIR exatamente como saiu; o sha256 é deste texto');
                $t->char('sha256', 64);
                $t->json('tipos');
                $t->string('situacao', 10)->default('pendente')->comment('pendente | aceito | recusado | cancelado');
                // Paciente local do destino, vinculado no aceite (US-NP-008); sem FK (D1).
                $t->unsignedBigInteger('paciente_id')->nullable();
                $t->unsignedInteger('decidido_por')->nullable();
                $t->timestamp('decidido_em')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'situacao', 'created_at'], 'np_receb_biz_situacao_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('business_origem_id')->references('id')->on('business');
                $t->foreign('convite_id')->references('id')->on('np_convites');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_recebimentos_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_np_recebimentos_no_DELETE BEFORE DELETE ON np_recebimentos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_recebimentos nao se apaga (ADR 0459 D2).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_recebimentos_guarda_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_np_recebimentos_guarda_UPDATE BEFORE UPDATE ON np_recebimentos FOR EACH ROW
                BEGIN
                    IF OLD.situacao <> 'pendente' OR NEW.situacao NOT IN ('aceito', 'recusado', 'cancelado')
                        OR NOT (NEW.business_id <=> OLD.business_id) OR NOT (NEW.envio_uuid <=> OLD.envio_uuid)
                        OR NOT (NEW.business_origem_id <=> OLD.business_origem_id) OR NOT (NEW.convite_id <=> OLD.convite_id)
                        OR NOT (NEW.pacote <=> OLD.pacote) OR NOT (NEW.sha256 <=> OLD.sha256)
                        OR NOT (NEW.tipos <=> OLD.tipos) OR NOT (NEW.created_at <=> OLD.created_at) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_recebimentos so registra a decisao, uma vez (ADR 0459 D2).';
                    END IF;
                END");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_recebimentos_no_DELETE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_recebimentos_guarda_UPDATE');
        }
        Schema::dropIfExists('np_recebimentos');
    }
};
