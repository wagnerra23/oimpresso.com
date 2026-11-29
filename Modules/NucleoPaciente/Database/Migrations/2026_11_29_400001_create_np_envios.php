<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada pacote que saiu da ORIGEM (ADR 0459 D2/D3 · US-NP-007). Só inclusão: a situação muda por
 * linha nova de evento, nunca por UPDATE — o banco recusa UPDATE e DELETE. Guarda a lista de
 * recursos e o sha256 do pacote; o conteúdo só vai ao destino (np_recebimentos).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_envios')) {
            Schema::create('np_envios', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index()->comment('empresa de origem');
                $t->char('envio_uuid', 36)->unique()->comment('mesmo valor em np_recebimentos; não expõe id interno');
                $t->unsignedBigInteger('consentimento_id');
                // Paciente local da origem; sem FK: o núcleo não depende de tabela de outro módulo (D1).
                $t->unsignedBigInteger('paciente_id')->index();
                $t->unsignedInteger('business_destino_id')->index()->comment('do convite, nunca do formulário');
                $t->string('situacao', 12)->comment('enviado');
                $t->json('tipos');
                $t->json('recursos')->comment('lista de {resourceType, id}');
                $t->char('sha256', 64);
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'consentimento_id'], 'np_envios_biz_consent_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('business_destino_id')->references('id')->on('business');
                $t->foreign('consentimento_id')->references('id')->on('np_consentimentos');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_np_envios_no_{$op}");
                DB::unprepared("CREATE TRIGGER trg_np_envios_no_{$op} BEFORE {$op} ON np_envios FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_envios so aceita inclusao (ADR 0459 D2).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_envios_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_envios_no_DELETE');
        }
        Schema::dropIfExists('np_envios');
    }
};
