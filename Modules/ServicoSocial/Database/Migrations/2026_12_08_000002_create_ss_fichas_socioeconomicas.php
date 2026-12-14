<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-SS-005 · ficha socioeconômica compatível com o CadÚnico, digitada a partir da folha resumo (não há API
 * para integração automática).
 *
 *  - `ss_fichas_socioeconomicas`: uma linha por registro; a vigente é a mais recente. Só inclusão (trigger):
 *    corrigir é registrar de novo. Código familiar e observação cifrados no model.
 *
 * `plano_id` e `paciente_id` são do LinhaCuidado e do paciente comum: sem FK para tabela de outro módulo
 * (ADR 0461 D5).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ss_fichas_socioeconomicas')) {
            Schema::create('ss_fichas_socioeconomicas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->text('codigo_familiar')->nullable()->comment('cifrado no model');
                $t->date('cadunico_atualizado_em')->comment('data da última atualização no CadÚnico, da folha resumo');
                $t->unsignedTinyInteger('pessoas')->comment('pessoas na família');
                $t->decimal('renda_per_capita', 10, 2)->comment('renda per capita da folha resumo');
                $t->string('faixa', 20)->nullable()->comment('config servicosocial.cadunico.faixas');
                $t->json('beneficios')->comment('config servicosocial.cadunico.beneficios');
                $t->string('moradia', 12)->nullable()->comment('config servicosocial.cadunico.moradias');
                $t->text('observacao')->nullable()->comment('cifrado no model');
                $t->unsignedInteger('autor_user_id');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'id'], 'ss_fichas_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_user_id')->references('id')->on('users');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_ss_fichas_socioeconomicas_no_{$op}");
                DB::unprepared("CREATE TRIGGER trg_ss_fichas_socioeconomicas_no_{$op} BEFORE {$op} ON ss_fichas_socioeconomicas FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ss_fichas_socioeconomicas e so inclusao: registre de novo (US-SS-005).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_fichas_socioeconomicas_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_fichas_socioeconomicas_no_DELETE');
        }
        Schema::dropIfExists('ss_fichas_socioeconomicas');
    }
};
