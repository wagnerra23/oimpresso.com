<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Termo de telenutrição e prescrição de suplementos (US-NUT-006 · ADR 0461 · ADR 0472).
 *
 *  - nut_termos_telenutricao      → aceite do paciente ao termo da Res. CFN 760/2023, por versão
 *                                   do texto (o hash prova qual texto foi aceito);
 *  - nut_prescricoes_suplementos  → prescrição da Res. CFN 656/2020, com o CRN carimbado.
 *                                   Assinada com ICP-Brasil pelo serviço único (`nutricao-suplemento`).
 *
 * Só inclusão. `plano_id`/`paciente_id` vêm do LinhaCuidado, sem FK.
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['nut_termos_telenutricao', 'nut_prescricoes_suplementos'];

    public function up(): void
    {
        if (! Schema::hasTable('nut_termos_telenutricao')) {
            Schema::create('nut_termos_telenutricao', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('versao', 20)->comment('config nutricao.termo_telenutricao.versao');
                $t->char('texto_hash', 64)->comment('sha256 do texto aceito');
                $t->date('aceito_em');
                $t->string('forma', 20)->comment('papel|eletronica');
                $t->unsignedInteger('autor_id')->comment('quem registrou o aceite');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id'], 'nut_termos_tele_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('nut_prescricoes_suplementos')) {
            Schema::create('nut_prescricoes_suplementos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->date('prescrito_em');
                $t->json('itens')->comment('[{suplemento, composicao, forma, dose, frequencia, duracao}]');
                $t->string('orientacao', 2000)->nullable();
                $t->unsignedInteger('autor_id');
                $t->string('crn_registro', 20);
                $t->char('crn_uf', 2);
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id'], 'nut_presc_supl_biz_plano_idx');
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
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (ADR 0461).'");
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
        Schema::dropIfExists('nut_prescricoes_suplementos');
        Schema::dropIfExists('nut_termos_telenutricao');
    }
};
