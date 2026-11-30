<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-DFIB-012 (ADR 0458 D2/D6): a assinatura do médico sobre a conclusão registrada. Só inclusão:
 * assinar não se desfaz (trigger + model). Uma por avaliação. Guarda nome e CRM da época, o hash do
 * documento entregue ao prontuário e o resultado da entrega (quem recebe implementa o contrato
 * `App\Contracts\Prontuario\RecebeAvaliacaoAssinada`; sem ninguém ligado, nada é entregue).
 */
return new class extends Migration
{
    private const TABELA = 'dfib_assinaturas';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELA)) {
            Schema::create(self::TABELA, function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('avaliacao_id')->unique();
                $t->unsignedBigInteger('registro_id')->unique();
                $t->unsignedInteger('user_id')->comment('médico que assinou (o mesmo que registrou a conclusão)');
                $t->string('medico_nome', 191);
                $t->string('crm_numero', 20);
                $t->char('crm_uf', 2);
                $t->unsignedBigInteger('crm_declaracao_id')->comment('declaração de CRM ativo vigente na assinatura (US-DFIB-005)');
                $t->char('documento_hash', 64)->comment('sha256 do documento entregue ao prontuário');
                $t->boolean('prontuario_entregue')->default(false);
                $t->string('prontuario_referencia', 100)->nullable();
                $t->string('prontuario_motivo', 60)->nullable()->comment('por que não foi entregue: sem_prontuario, sem_paciente, ...');
                $t->timestamp('created_at')->useCurrent();
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('avaliacao_id')->references('id')->on('dfib_avaliacoes');
                $t->foreign('registro_id')->references('id')->on('dfib_registros');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared('DROP TRIGGER IF EXISTS trg_'.self::TABELA."_no_{$op}");
                DB::unprepared('CREATE TRIGGER trg_'.self::TABELA."_no_{$op} BEFORE {$op} ON ".self::TABELA." FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '".self::TABELA." so aceita inclusao (ADR 0458 D2).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_'.self::TABELA.'_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_'.self::TABELA.'_no_DELETE');
        }
        Schema::dropIfExists(self::TABELA);
    }
};
