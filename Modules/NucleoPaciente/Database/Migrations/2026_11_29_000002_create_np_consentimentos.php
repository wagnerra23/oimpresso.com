<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A ordem do paciente para enviar o histórico (ADR 0459 D2/D5 · US-NP-005). Mora na ORIGEM
 * (`business_id`); o destino vem só do convite. A linha é prova: o banco recusa DELETE e só aceita
 * preencher `revoked_at` uma vez — revogar não apaga (padrão `assoc_consentimentos`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_consentimentos')) {
            Schema::create('np_consentimentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index()->comment('empresa de origem (onde o paciente consentiu)');
                $t->char('fhir_id', 36)->unique()->comment('id do Consent exportado; não expõe id interno');
                // Paciente local da origem; sem FK: o núcleo não depende de tabela de outro módulo (D1).
                $t->unsignedBigInteger('paciente_id')->index();
                $t->unsignedBigInteger('convite_id');
                $t->unsignedInteger('business_destino_id')->index()->comment('resolvido pelo convite, nunca pelo formulário');
                $t->string('finalidade', 20);
                $t->json('tipos')->comment('tipos de recurso FHIR autorizados (Patient vai sempre)');
                $t->date('periodo_inicio')->nullable();
                $t->date('periodo_fim')->nullable();
                $t->string('validade', 10)->comment('uma_vez | continuo');
                $t->date('valido_ate')->nullable();
                $t->string('texto_versao', 40);
                $t->char('texto_sha256', 64);
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('revoked_at')->nullable();
                $t->index(['business_id', 'paciente_id', 'created_at'], 'np_consent_biz_paciente_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('business_destino_id')->references('id')->on('business');
                $t->foreign('convite_id')->references('id')->on('np_convites');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_consentimentos_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_np_consentimentos_no_DELETE BEFORE DELETE ON np_consentimentos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_consentimentos nao se apaga: revogue (ADR 0459 D2).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_consentimentos_guarda_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_np_consentimentos_guarda_UPDATE BEFORE UPDATE ON np_consentimentos FOR EACH ROW
                BEGIN
                    IF OLD.revoked_at IS NOT NULL OR NEW.revoked_at IS NULL
                        OR NOT (NEW.business_id <=> OLD.business_id) OR NOT (NEW.fhir_id <=> OLD.fhir_id)
                        OR NOT (NEW.paciente_id <=> OLD.paciente_id) OR NOT (NEW.convite_id <=> OLD.convite_id)
                        OR NOT (NEW.business_destino_id <=> OLD.business_destino_id) OR NOT (NEW.finalidade <=> OLD.finalidade)
                        OR NOT (NEW.tipos <=> OLD.tipos) OR NOT (NEW.periodo_inicio <=> OLD.periodo_inicio)
                        OR NOT (NEW.periodo_fim <=> OLD.periodo_fim) OR NOT (NEW.validade <=> OLD.validade)
                        OR NOT (NEW.valido_ate <=> OLD.valido_ate) OR NOT (NEW.texto_versao <=> OLD.texto_versao)
                        OR NOT (NEW.texto_sha256 <=> OLD.texto_sha256) OR NOT (NEW.created_at <=> OLD.created_at) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_consentimentos so registra a revogacao, uma vez (ADR 0459 D2).';
                    END IF;
                END");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_consentimentos_no_DELETE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_consentimentos_guarda_UPDATE');
        }
        Schema::dropIfExists('np_consentimentos');
    }
};
