<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Convite gerado pela empresa de destino (ADR 0459 D2 · US-NP-004). Só o hash do código fica no
 * banco; vence em 7 dias; uso único. A linha é prova: o banco recusa DELETE, recusa mudar código,
 * empresa ou validade, e recusa desfazer uso ou revogação já gravados.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_convites')) {
            Schema::create('np_convites', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->char('codigo_hash', 64)->unique()->comment('HMAC-SHA256 do código; o código puro nunca é gravado');
                $t->unsignedInteger('criado_por')->nullable();
                $t->timestamp('expires_at');
                $t->timestamp('usado_em')->nullable();
                $t->timestamp('revogado_em')->nullable();
                $t->unsignedInteger('revogado_por')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_convites_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_np_convites_no_DELETE BEFORE DELETE ON np_convites FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_convites nao se apaga (ADR 0459 D2).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_convites_guarda_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_np_convites_guarda_UPDATE BEFORE UPDATE ON np_convites FOR EACH ROW
                BEGIN
                    IF NOT (NEW.codigo_hash <=> OLD.codigo_hash) OR NOT (NEW.business_id <=> OLD.business_id)
                        OR NOT (NEW.expires_at <=> OLD.expires_at) OR NOT (NEW.created_at <=> OLD.created_at)
                        OR (OLD.usado_em IS NOT NULL AND NOT (NEW.usado_em <=> OLD.usado_em))
                        OR (OLD.revogado_em IS NOT NULL AND NOT (NEW.revogado_em <=> OLD.revogado_em)) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_convites so registra uso ou revogacao (ADR 0459 D2).';
                    END IF;
                END");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_convites_no_DELETE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_convites_guarda_UPDATE');
        }
        Schema::dropIfExists('np_convites');
    }
};
