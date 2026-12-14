<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mural de discussão de caso (US-LC-007 · ADR 0461 D2/D4). Mensagem da equipe ligada ao plano (e,
 * por ele, ao paciente). Não é prontuário: a tela avisa para não copiar registro sigiloso. Só inclusão.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lc_mural')) {
            return;
        }
        Schema::create('lc_mural', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('plano_id');
            $t->unsignedBigInteger('membro_id')->comment('lc_membros.id de quem escreveu');
            $t->text('texto');
            $t->timestamps();
            $t->index(['business_id', 'plano_id', 'created_at'], 'lc_mural_biz_plano_idx');
            $t->foreign('business_id')->references('id')->on('business');
            $t->foreign('plano_id')->references('id')->on('lc_planos');
            $t->foreign('membro_id')->references('id')->on('lc_membros');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lc_mural');
    }
};
