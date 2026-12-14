<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-SS-004 · encaminhamentos à rede a partir do checklist de direitos do Modules/Direitos.
 *
 *  - `ss_encaminhamentos`: o direito encaminhado (chave do catálogo do Direitos, com a versão da regra e as
 *    respostas que o sustentaram), o destino na rede, a situação e o retorno (cifrado no model). Sem DELETE
 *    (trigger): encaminhamento errado é encerrado como "não atendido", com o motivo no retorno.
 *
 * `plano_id` e `paciente_id` são do LinhaCuidado e do paciente comum: sem FK para tabela de outro módulo
 * (ADR 0461 D5).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ss_encaminhamentos')) {
            Schema::create('ss_encaminhamentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('direito', 40)->comment('chave em Modules\Direitos\Services\ChecklistDireitos::direitos()');
                $t->string('regra_versao', 20)->comment('ChecklistDireitos::VERSAO no momento do encaminhamento');
                $t->json('respostas')->comment('respostas do checklist que sustentaram a regra');
                $t->string('destino', 80);
                $t->string('situacao', 14)->default('enviado')->comment('enviado|em_andamento|atendido|nao_atendido');
                $t->text('retorno')->nullable()->comment('cifrado no model');
                $t->date('retorno_em')->nullable();
                $t->unsignedInteger('created_by');
                $t->unsignedInteger('atualizado_por')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'plano_id'], 'ss_encam_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('created_by')->references('id')->on('users');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_encaminhamentos_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_ss_encaminhamentos_no_DELETE BEFORE DELETE ON ss_encaminhamentos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ss_encaminhamentos nao se apaga (US-SS-004).'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_encaminhamentos_no_DELETE');
        }
        Schema::dropIfExists('ss_encaminhamentos');
    }
};
