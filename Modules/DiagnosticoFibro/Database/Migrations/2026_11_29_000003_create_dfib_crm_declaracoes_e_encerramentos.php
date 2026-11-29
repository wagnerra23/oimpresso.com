<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-DFIB-005 (ADR 0458 D2/D12). Duas tabelas só-inclusão:
 * - `dfib_crm_declaracoes`: quem pode confirmar é o médico com CRM ativo. A clínica declara o CRM,
 *   a situação, a data em que conferiu no portal do conselho e quem declarou; a última declaração
 *   do médico na empresa vale. Inativar = nova declaração. A consulta automática ao CFM fica pendente.
 * - `dfib_encerramentos`: o médico encerra a avaliação sem usar o cálculo (direito de não usar, D12);
 *   fica registrado e não bloqueia o atendimento.
 */
return new class extends Migration
{
    private const TABELAS = ['dfib_crm_declaracoes', 'dfib_encerramentos'];

    public function up(): void
    {
        if (! Schema::hasTable('dfib_crm_declaracoes')) {
            Schema::create('dfib_crm_declaracoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('user_id')->comment('médico declarado');
                $t->string('crm_numero', 20);
                $t->char('crm_uf', 2);
                $t->string('situacao', 10)->comment('ativo | inativo');
                $t->string('fonte', 10)->default('manual')->comment('manual = declaração da clínica; cfm = consulta automática (pendente)');
                $t->date('conferido_em')->comment('data em que a clínica conferiu a situação no conselho');
                $t->unsignedInteger('declarado_por')->comment('responsável pela declaração');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'user_id', 'id'], 'dfib_crm_decl_biz_user_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (! Schema::hasTable('dfib_encerramentos')) {
            Schema::create('dfib_encerramentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('avaliacao_id')->unique();
                $t->unsignedInteger('user_id')->comment('médico que encerrou sem usar o cálculo');
                $t->text('motivo')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('avaliacao_id')->references('id')->on('dfib_avaliacoes');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::TABELAS as $tab) {
                foreach (['UPDATE', 'DELETE'] as $op) {
                    DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tab}_no_{$op}");
                    DB::unprepared("CREATE TRIGGER trg_{$tab}_no_{$op} BEFORE {$op} ON {$tab} FOR EACH ROW
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tab} so aceita inclusao (ADR 0458 D8).'");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::TABELAS as $tab) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tab}_no_UPDATE");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tab}_no_DELETE");
            }
        }
        Schema::dropIfExists('dfib_encerramentos');
        Schema::dropIfExists('dfib_crm_declaracoes');
    }
};
