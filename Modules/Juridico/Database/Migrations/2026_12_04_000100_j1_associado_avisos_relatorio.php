<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fim do lote J1 do Jurídico (ADR 0461): US-JURIDICO-007, 008 e 011.
 *
 *  - jr_autorizacoes.registrada_por → aceita vazio: a escolha feita pelo próprio associado no app não tem usuário
 *                                      da equipe (meio `app_do_associado`, US-JURIDICO-011).
 *  - jr_casos.resultado              → deferido | negado | outro, só no caso encerrado. É o que o relatório da
 *                                      associação conta (US-JURIDICO-008).
 *  - jr_prazos.aviso_associado       → perícia | recurso | audiência: o prazo vira aviso ao associado que pediu.
 *  - jr_prazos.levar                 → o que levar, escrito pelo advogado. A mensagem leva só isto e a data
 *                                      (US-JURIDICO-007).
 *  - jr_pedidos_aviso                → o associado pediu (ou cancelou) o aviso de prazo pelo WhatsApp. Só o
 *                                      cancelamento muda a linha; pedir de novo cria outra.
 *  - jr_avisos_prazo                 → um aviso por prazo, reservado (UNIQUE) ANTES do envio: rodar o comando duas
 *                                      vezes nunca manda duas mensagens. Guarda só o resultado do envio.
 *
 * Colunas novas e vazias: nada muda para quem não usa. business_id com FK (ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jr_autorizacoes')) {
            Schema::table('jr_autorizacoes', function (Blueprint $t) {
                $t->unsignedInteger('registrada_por')->nullable()->change();
            });
        }

        if (Schema::hasTable('jr_casos') && ! Schema::hasColumn('jr_casos', 'resultado')) {
            Schema::table('jr_casos', function (Blueprint $t) {
                $t->string('resultado', 20)->nullable()->after('situacao')->comment('config juridico.resultados_caso; só no encerrado');
            });
        }

        if (Schema::hasTable('jr_prazos') && ! Schema::hasColumn('jr_prazos', 'aviso_associado')) {
            Schema::table('jr_prazos', function (Blueprint $t) {
                $t->string('aviso_associado', 20)->nullable()->after('vence_em')->comment('config juridico.avisos_associado');
                $t->string('levar', 160)->nullable()->after('aviso_associado')->comment('o que levar; vai na mensagem ao associado');
            });
        }

        if (! Schema::hasTable('jr_pedidos_aviso')) {
            Schema::create('jr_pedidos_aviso', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->unsignedBigInteger('paciente_id')->comment('lido pelo Model do dono; sem FK (ADR 0461 D5)');
                $t->dateTime('pedido_em');
                $t->dateTime('cancelado_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'caso_id', 'cancelado_em'], 'jr_pedidos_aviso_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
            });
        }

        if (! Schema::hasTable('jr_avisos_prazo')) {
            Schema::create('jr_avisos_prazo', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->unsignedBigInteger('prazo_id');
                $t->string('resultado', 40)->comment('enviando|enviado|sem_contato|motivo devolvido pelo canal');
                $t->timestamps();
                $t->unique(['prazo_id'], 'jr_avisos_prazo_prazo_uq');
                $t->index(['business_id', 'caso_id'], 'jr_avisos_prazo_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
                $t->foreign('prazo_id')->references('id')->on('jr_prazos');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_jr_pedidos_aviso_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_jr_pedidos_aviso_no_DELETE BEFORE DELETE ON jr_pedidos_aviso FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'jr_pedidos_aviso nao se apaga: cancele.'");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('jr_avisos_prazo')) {
            Schema::create('jr_avisos_prazo', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->unsignedBigInteger('prazo_id');
                $t->string('resultado', 40)->comment('enviando|enviado|sem_contato|motivo devolvido pelo canal');
                $t->timestamps();
                $t->unique(['prazo_id'], 'jr_avisos_prazo_prazo_uq');
                $t->index(['business_id', 'caso_id'], 'jr_avisos_prazo_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
                $t->foreign('prazo_id')->references('id')->on('jr_prazos');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_jr_pedidos_aviso_no_DELETE');
        }
        Schema::dropIfExists('jr_avisos_prazo');
        Schema::dropIfExists('jr_pedidos_aviso');
        if (Schema::hasTable('jr_prazos') && Schema::hasColumn('jr_prazos', 'aviso_associado')) {
            Schema::table('jr_prazos', function (Blueprint $t) {
                $t->dropColumn(['aviso_associado', 'levar']);
            });
        }
        if (Schema::hasTable('jr_casos') && Schema::hasColumn('jr_casos', 'resultado')) {
            Schema::table('jr_casos', function (Blueprint $t) {
                $t->dropColumn('resultado');
            });
        }
        // registrada_por fica aceitando vazio: voltar a NOT NULL quebraria as escolhas feitas no app.
    }
};
