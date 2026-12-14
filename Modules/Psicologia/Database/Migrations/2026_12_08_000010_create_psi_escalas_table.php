<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Escalas aplicadas pelo psicólogo (US-PSI-004 · ADR 0461 D4).
 *
 * Uma linha por aplicação. As respostas item a item são cifradas com a chave da empresa (como o
 * registro privado); o escore fica em claro para o gráfico. `alerta` marca o item 9 do PHQ-9
 * positivo: só o AUTOR vê o aviso. Sem alteração e sem exclusão — aplicação errada se corrige
 * com outra aplicação. `plano_id`/`paciente_id` são ids do LinhaCuidado/NucleoPaciente, sem FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('psi_escalas')) {
            Schema::create('psi_escalas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('autor_id')->comment('psi_psicologos.id');
                $t->string('escala', 10)->comment('phq9|gad7|pcs|hads (config psicologia.escalas)');
                $t->date('aplicada_em');
                $t->text('respostas')->comment('pontos por item, cifrados com a chave da empresa');
                $t->unsignedSmallInteger('escore');
                $t->boolean('alerta')->default(false)->comment('item 9 do PHQ-9 > 0: aviso só ao autor');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'escala'], 'psi_escalas_biz_pac_esc_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('psi_psicologos');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_psi_escalas_no_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_psi_escalas_no_UPDATE BEFORE UPDATE ON psi_escalas FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'psi_escalas so aceita inclusao (ADR 0461 D4).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_psi_escalas_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_psi_escalas_no_DELETE BEFORE DELETE ON psi_escalas FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'psi_escalas nao se apaga (Res. CFP 001/2009).'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_psi_escalas_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_psi_escalas_no_DELETE');
        }
        Schema::dropIfExists('psi_escalas');
    }
};
