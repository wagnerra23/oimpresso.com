<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recordatório 24h e plano alimentar por porções (US-NUT-003 · ADR 0461).
 *
 *  - nut_recordatorios       → o que o paciente comeu num dia, contado ao nutricionista;
 *  - nut_planos_alimentares  → o plano prescrito, por refeição, com alimento e porção em texto.
 *                              O vigente é o mais recente por `vigente_desde`.
 *
 * Sem cálculo de nutrientes: a TACO só entra com os termos de reuso conferidos (DoD da US).
 * Só inclusão: corrigir é gravar outro. `plano_id`/`paciente_id` vêm do LinhaCuidado, sem FK.
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['nut_recordatorios', 'nut_planos_alimentares'];

    public function up(): void
    {
        if (! Schema::hasTable('nut_recordatorios')) {
            Schema::create('nut_recordatorios', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->date('dia')->comment('o dia lembrado (as 24h anteriores à consulta)');
                $t->json('itens')->comment('[{refeicao, horario, alimento, quantidade}]');
                $t->unsignedInteger('autor_id');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'dia'], 'nut_recordatorios_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('nut_planos_alimentares')) {
            Schema::create('nut_planos_alimentares', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->date('vigente_desde');
                $t->json('refeicoes')->comment('[{refeicao, horario, itens: [{alimento, porcao}]}]');
                $t->string('orientacao', 2000)->nullable();
                $t->unsignedInteger('autor_id');
                $t->string('crn_registro', 20)->comment('CRN do autor na prescrição');
                $t->char('crn_uf', 2);
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'vigente_desde'], 'nut_planos_alim_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (ADR 0461).'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (Res. CFN 594/2017).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
            }
        }
        Schema::dropIfExists('nut_planos_alimentares');
        Schema::dropIfExists('nut_recordatorios');
    }
};
