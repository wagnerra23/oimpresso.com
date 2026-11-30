<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Avaliação e registro auditável (ADR 0458 D2/D8 · US-DFIB-010/013). As duas tabelas só aceitam
 * inclusão: a avaliação guarda o que o paciente respondeu (pré-preenchimento); o registro guarda,
 * uma vez por avaliação, o que o médico confirmou item a item, a saída do núcleo, a versão, o
 * commit, o modo vigente, os diferenciais e a decisão. Sem nome nem documento do paciente (D8):
 * só o `contact_id`, que fica na empresa.
 */
return new class extends Migration
{
    private const TABELAS = ['dfib_avaliacoes', 'dfib_registros'];

    public function up(): void
    {
        if (! Schema::hasTable('dfib_avaliacoes')) {
            Schema::create('dfib_avaliacoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('contact_id')->nullable()->index();
                $t->json('itens_paciente')->comment('item 1–26 → resposta do paciente ou null; só pré-preenche (D2)');
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (! Schema::hasTable('dfib_registros')) {
            Schema::create('dfib_registros', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('avaliacao_id')->unique();
                $t->unsignedInteger('user_id')->index()->comment('médico que confirmou e decidiu');
                $t->string('modo', 12)->comment('modo vigente no uso: pesquisa | producao');
                $t->string('versao_nucleo', 20);
                $t->string('commit_sha', 40)->nullable();
                $t->char('entrada_hash', 64)->comment('sha256 dos itens confirmados, em ordem');
                $t->json('itens')->comment('[{n, paciente, confirmado, corrigido}] — decisão do médico por item');
                $t->json('saida_nucleo');
                $t->json('diferenciais');
                $t->string('decisao', 12)->comment('concorda | discorda');
                $t->text('motivo')->nullable()->comment('obrigatório quando discorda (D8)');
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
        Schema::dropIfExists('dfib_registros');
        Schema::dropIfExists('dfib_avaliacoes');
    }
};
