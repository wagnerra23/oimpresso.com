<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Minha aposentadoria" no app do associado (US-ASSOC-038 · ADR 0486 D3): uma linha por associado com o
 * que ele mesmo enviou para a conta de tempo da LC 142.
 *
 *  - `business_id` NOT NULL, indexado e com FK (ADR 0093); uma linha por associado.
 *  - Guarda só os vínculos LIDOS do extrato do CNIS (datas e tipo), nunca o PDF nem o salário.
 *  - `deficiencia_desde` é dado de saúde: só o próprio associado vê; a associação não lê esta tabela.
 *  - O associado apaga quando quiser (a linha some).
 *  Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_aposentadoria')) {
            return;
        }
        Schema::create('assoc_aposentadoria', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->unsignedBigInteger('associada_id');
            $t->char('sexo', 1)->nullable()->comment('F|M: a LC 142 tem tempos diferentes');
            $t->date('nascimento')->nullable();
            $t->date('deficiencia_desde')->nullable()->comment('informado pelo associado; estimativa');
            $t->json('vinculos')->nullable()->comment('vínculos lidos do CNIS (LeitorCnis), sem o PDF');
            $t->json('resumo')->nullable();
            $t->timestamp('extrato_lido_em')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'associada_id'], 'assoc_apos_biz_associada_uq');
            $t->foreign('business_id')->references('id')->on('business');
            $t->foreign('associada_id')->references('id')->on('assoc_associadas')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_aposentadoria');
    }
};
