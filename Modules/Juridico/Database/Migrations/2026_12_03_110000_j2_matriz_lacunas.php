<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lote J2 · ondas 4 e 5 do AdvPerícia (US-JURIDICO-017/018 · ADR 0468).
 *
 *  - jr_sugestoes_matriz → sugestão de ligação prova × quesito feita pela IA. É RASCUNHO (`pendente`) até o
 *                          advogado decidir; aceitar grava a ligação em jr_prova_quesito (só inclusão) com quem e
 *                          quando, e a sugestão passa a `aceita` apontando a linha gravada. O motivo pode citar dado
 *                          de saúde: cifrado pelo model.
 *  - jr_pedidos_lacuna   → pedido gerado para fechar uma lacuna (ao paciente ou a um profissional). É REGISTRO do
 *                          que o advogado revisou e decidiu pedir: o sistema não envia mensagem. Só inclusão. O texto
 *                          é cifrado pelo model.
 *
 * Toda tabela tem business_id indexado com FK (ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jr_sugestoes_matriz')) {
            Schema::create('jr_sugestoes_matriz', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->unsignedBigInteger('prova_id');
                $t->unsignedBigInteger('quesito_id');
                $t->string('forca', 8)->comment('forte|parcial');
                $t->text('motivo')->nullable()->comment('cifrado pelo model');
                $t->string('status', 10)->default('pendente')->comment('pendente|aceita|descartada');
                $t->unsignedBigInteger('ligacao_id')->nullable()->comment('jr_prova_quesito gravada no aceite');
                $t->unsignedInteger('gerada_por');
                $t->unsignedInteger('decidido_por')->nullable();
                $t->timestamp('decidido_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'caso_id', 'status'], 'jr_sug_matriz_biz_caso_st_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
                $t->foreign('prova_id')->references('id')->on('jr_provas');
                $t->foreign('quesito_id')->references('id')->on('jr_quesitos');
            });
        }

        if (! Schema::hasTable('jr_pedidos_lacuna')) {
            Schema::create('jr_pedidos_lacuna', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->unsignedBigInteger('quesito_id');
                $t->string('destinatario', 16)->comment('paciente|medico|fisioterapeuta|psicologo');
                $t->longText('texto')->comment('cifrado pelo model');
                $t->unsignedInteger('registrado_por');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'caso_id'], 'jr_pedidos_lacuna_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
                $t->foreign('quesito_id')->references('id')->on('jr_quesitos');
            });

            if (DB::connection()->getDriverName() === 'mysql') {
                DB::unprepared('DROP TRIGGER IF EXISTS trg_jr_pedidos_lacuna_no_UPDATE');
                DB::unprepared("CREATE TRIGGER trg_jr_pedidos_lacuna_no_UPDATE BEFORE UPDATE ON jr_pedidos_lacuna FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'jr_pedidos_lacuna so aceita inclusao (historico do caso).'");
                DB::unprepared('DROP TRIGGER IF EXISTS trg_jr_pedidos_lacuna_no_DELETE');
                DB::unprepared("CREATE TRIGGER trg_jr_pedidos_lacuna_no_DELETE BEFORE DELETE ON jr_pedidos_lacuna FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'jr_pedidos_lacuna nao se apaga (historico do caso).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_jr_pedidos_lacuna_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_jr_pedidos_lacuna_no_DELETE');
        }
        Schema::dropIfExists('jr_pedidos_lacuna');
        Schema::dropIfExists('jr_sugestoes_matriz');
    }
};
