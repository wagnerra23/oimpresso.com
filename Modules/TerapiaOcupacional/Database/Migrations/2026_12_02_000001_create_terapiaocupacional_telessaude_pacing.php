<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Telessaúde (US-TO-005 · Res. COFFITO 619/2025) e diário de pacing (US-TO-004) do TerapiaOcupacional.
 *
 *  - to_termos          → termo de telessaúde emitido pela TO: versão, modalidades, texto e hash. Só inclusão.
 *  - to_termo_eventos   → aceite e revogação feitos pelo paciente (ou representante) no app, com IP,
 *                         navegador e hash do aceite. Só inclusão: a história do consentimento fica inteira.
 *  - to_pacing_cotas    → cota diária de blocos de atividade combinada com a TO. Só inclusão (a última vale).
 *  - to_pacing_registros→ energia, dor (0 a 10) e blocos feitos por período do dia, lançados pelo paciente.
 *                         O paciente corrige o próprio lançamento do dia (um por plano, dia e período).
 *  - to_pacing_alertas  → pico de atividade seguido de queda, um por plano e dia da queda. Só inclusão.
 *  - to_registros       → ganha `modalidade` (presencial | tele_sincrona | tele_assincrona) e o termo vigente.
 *
 * Toda tabela tem business_id com FK (ADR 0093); plano e paciente sem FK para outro módulo (ADR 0461 D5).
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['to_termos', 'to_termo_eventos', 'to_pacing_cotas', 'to_pacing_alertas'];

    public function up(): void
    {
        if (! Schema::hasTable('to_termos')) {
            Schema::create('to_termos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('versao', 20);
                $t->json('modalidades')->comment('tele_sincrona e/ou tele_assincrona');
                $t->text('texto');
                $t->char('texto_hash', 64);
                $t->unsignedInteger('autor_id');
                $t->string('crefito_registro', 20);
                $t->char('crefito_uf', 2);
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'created_at'], 'to_termos_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('to_termo_eventos')) {
            Schema::create('to_termo_eventos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('termo_id');
                $t->string('tipo', 10)->comment('aceite|revogacao');
                $t->string('nome', 120)->comment('quem aceitou ou revogou, como digitou no app');
                $t->string('papel', 14)->comment('paciente|representante');
                $t->string('ip', 45)->nullable();
                $t->string('user_agent', 255)->nullable();
                $t->char('hash', 64)->comment('SHA-256 do texto aceito + evento');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'termo_id', 'created_at'], 'to_termo_eventos_biz_termo_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('termo_id')->references('id')->on('to_termos');
            });
        }

        if (! Schema::hasTable('to_pacing_cotas')) {
            Schema::create('to_pacing_cotas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedTinyInteger('blocos_dia');
                $t->string('orientacao', 500)->nullable();
                $t->unsignedInteger('autor_id');
                $t->string('crefito_registro', 20);
                $t->char('crefito_uf', 2);
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'created_at'], 'to_pacing_cotas_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('to_pacing_registros')) {
            Schema::create('to_pacing_registros', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->date('dia');
                $t->string('periodo', 5)->comment('manha|tarde|noite');
                $t->unsignedTinyInteger('energia');
                $t->unsignedTinyInteger('dor');
                $t->unsignedTinyInteger('blocos');
                $t->string('nota', 280)->nullable();
                $t->timestamps();
                $t->unique(['plano_id', 'dia', 'periodo'], 'to_pacing_registros_plano_dia_periodo_uq');
                $t->index(['business_id', 'plano_id', 'dia'], 'to_pacing_registros_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (! Schema::hasTable('to_pacing_alertas')) {
            Schema::create('to_pacing_alertas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->date('dia_pico');
                $t->date('dia_queda');
                $t->unsignedTinyInteger('blocos_pico');
                $t->unsignedTinyInteger('cota');
                $t->decimal('energia_pico', 3, 1);
                $t->decimal('energia_queda', 3, 1);
                $t->decimal('dor_pico', 3, 1);
                $t->decimal('dor_queda', 3, 1);
                $t->string('whatsapp', 20)->comment('enfileirado|sem_canal|sem_consentimento|sem_telefone|pacote_off');
                $t->timestamp('created_at')->useCurrent();
                $t->unique(['plano_id', 'dia_queda'], 'to_pacing_alertas_plano_dia_uq');
                $t->index(['business_id', 'plano_id', 'created_at'], 'to_pacing_alertas_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (Schema::hasTable('to_registros') && ! Schema::hasColumn('to_registros', 'modalidade')) {
            Schema::table('to_registros', function (Blueprint $t) {
                $t->string('modalidade', 16)->default('presencial')->after('texto')->comment('presencial|tele_sincrona|tele_assincrona (Res. COFFITO 619/2025)');
                $t->unsignedBigInteger('termo_id')->nullable()->after('modalidade')->comment('termo de telessaúde vigente no atendimento remoto');
                $t->foreign('termo_id')->references('id')->on('to_termos');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao.'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga.'");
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
        if (Schema::hasColumn('to_registros', 'termo_id')) {
            Schema::table('to_registros', function (Blueprint $t) {
                $t->dropForeign(['termo_id']);
                $t->dropColumn(['modalidade', 'termo_id']);
            });
        }
        Schema::dropIfExists('to_pacing_alertas');
        Schema::dropIfExists('to_pacing_registros');
        Schema::dropIfExists('to_pacing_cotas');
        Schema::dropIfExists('to_termo_eventos');
        Schema::dropIfExists('to_termos');
    }
};