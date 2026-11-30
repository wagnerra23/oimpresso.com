<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos FHIR materializados no destino depois do aceite (ADR 0459 D2 · US-NP-008). Um por recurso
 * do Bundle aceito, mais o `Provenance` do aceite, ligados ao paciente LOCAL que o usuário escolheu.
 * Guarda a origem (envio_uuid, empresa de origem) e o sha256 do pacote. Só inclusão: correção é
 * versão nova; o banco recusa UPDATE e DELETE.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_recursos_fhir')) {
            Schema::create('np_recursos_fhir', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index()->comment('empresa dona do dado (o destino que aceitou)');
                // Paciente local (contact da própria empresa), escolhido no aceite; sem FK (D1).
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('recebimento_id');
                $t->char('origem_envio_uuid', 36)->comment('mesmo valor de np_envios na origem');
                $t->unsignedInteger('business_origem_id');
                $t->string('resource_type', 40);
                $t->string('fhir_id', 64);
                $t->unsignedSmallInteger('versao')->default(1)->comment('correção = versão nova, nunca UPDATE');
                $t->longText('recurso')->comment('JSON do recurso FHIR como veio no pacote (ou o Provenance gerado no aceite)');
                $t->char('pacote_sha256', 64)->comment('sha256 do pacote aceito, igual ao do envio');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'resource_type'], 'np_rec_fhir_biz_pac_idx');
                $t->unique(['business_id', 'business_origem_id', 'resource_type', 'fhir_id', 'versao'], 'np_rec_fhir_versao_uniq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('business_origem_id')->references('id')->on('business');
                $t->foreign('recebimento_id')->references('id')->on('np_recebimentos');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_np_recursos_fhir_no_{$op}");
                DB::unprepared("CREATE TRIGGER trg_np_recursos_fhir_no_{$op} BEFORE {$op} ON np_recursos_fhir FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_recursos_fhir so aceita inclusao; correcao e versao nova (ADR 0459 D2).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_recursos_fhir_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_recursos_fhir_no_DELETE');
        }
        Schema::dropIfExists('np_recursos_fhir');
    }
};
