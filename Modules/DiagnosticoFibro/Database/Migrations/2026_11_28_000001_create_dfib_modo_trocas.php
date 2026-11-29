<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trocas de modo por empresa (ADR 0458 D4 · US-DFIB-004). Só inclusão: o modo vigente é a última
 * linha da empresa, e o histórico é a prova de quem trocou, quando, com que versão e condição.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dfib_modo_trocas')) {
            Schema::create('dfib_modo_trocas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('modo', 12)->comment('desligado | pesquisa | producao');
                $t->string('versao_algoritmo', 20);
                $t->string('cep_parecer', 60)->nullable();
                $t->string('protocolo', 120)->nullable();
                $t->string('notificacao_anvisa', 60)->nullable();
                $t->unsignedInteger('user_id')->nullable()->index();
                $t->timestamp('created_at')->useCurrent();
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_dfib_modo_trocas_no_{$op}");
                DB::unprepared("CREATE TRIGGER trg_dfib_modo_trocas_no_{$op} BEFORE {$op} ON dfib_modo_trocas FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'dfib_modo_trocas so aceita inclusao (ADR 0458 D4).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_dfib_modo_trocas_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_dfib_modo_trocas_no_DELETE');
        }
        Schema::dropIfExists('dfib_modo_trocas');
    }
};
