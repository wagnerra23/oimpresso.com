<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E1 · ADR 0478 — o laudo que se monta sozinho e a jornada que anda sozinha.
 *
 *  - `fisio_escalas_pre_consulta` (E1-03): dor, fadiga e função de 0 a 10 que o paciente responde
 *    no celular antes da consulta. Uma por atendimento (UNIQUE). Relato do paciente: não muda e não
 *    se apaga (model + trigger), como a pré-anamnese.
 *  - `fisio_jornada_eventos` (E1-07): a linha do tempo da pessoa — consulta realizada, escalas
 *    respondidas, laudo pronto. Um evento por referência (UNIQUE), então repetir não duplica.
 *    Só inclusão. Nada clínico no título: o detalhe fica no registro de origem.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fisio_escalas_pre_consulta')) {
            Schema::create('fisio_escalas_pre_consulta', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('patient_id');
                $t->unsignedBigInteger('appointment_id')->nullable()->unique();
                $t->unsignedTinyInteger('dor')->comment('0 = sem dor · 10 = a pior dor');
                $t->unsignedTinyInteger('fadiga')->comment('0 = sem cansaço · 10 = exausta');
                $t->unsignedTinyInteger('funcao')->comment('0 = não consegui fazer nada · 10 = fiz tudo o que queria');
                $t->string('canal', 12)->default('link')->comment('link | portal');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'patient_id', 'created_at'], 'fisio_escalas_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (! Schema::hasTable('fisio_jornada_eventos')) {
            Schema::create('fisio_jornada_eventos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('patient_id');
                $t->string('tipo', 30)->comment('ver EventoDaJornada::TIPOS');
                $t->string('titulo', 160);
                $t->string('referencia_tipo', 40);
                $t->unsignedBigInteger('referencia_id');
                $t->timestamp('ocorreu_em');
                $t->timestamp('created_at')->useCurrent();
                $t->unique(['business_id', 'tipo', 'referencia_tipo', 'referencia_id'], 'fisio_jornada_ref_unq');
                $t->index(['business_id', 'patient_id', 'ocorreu_em'], 'fisio_jornada_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['fisio_escalas_pre_consulta', 'fisio_jornada_eventos'] as $tabela) {
                foreach (['UPDATE', 'DELETE'] as $op) {
                    DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_{$op}");
                    DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_{$op} BEFORE {$op} ON {$tabela} FOR EACH ROW
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (ADR 0478).'");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['fisio_escalas_pre_consulta', 'fisio_jornada_eventos'] as $tabela) {
                foreach (['UPDATE', 'DELETE'] as $op) {
                    DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_{$op}");
                }
            }
        }
        Schema::dropIfExists('fisio_jornada_eventos');
        Schema::dropIfExists('fisio_escalas_pre_consulta');
    }
};
