<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Progresso da trilha educativa de neurociência da dor (US-LC-009 · ADR 0461 D2). Uma linha por lição
 * concluída no plano; o conteúdo da lição mora no config do módulo. business_id com FK (ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lc_trilha')) {
            return;
        }
        Schema::create('lc_trilha', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('plano_id');
            $t->string('licao', 30);
            $t->string('origem', 10)->default('equipe')->comment('equipe|paciente');
            $t->unsignedInteger('registrado_por')->nullable();
            $t->timestamp('concluida_em');
            $t->timestamps();
            $t->unique(['plano_id', 'licao'], 'lc_trilha_plano_licao_uq');
            $t->index(['business_id', 'plano_id'], 'lc_trilha_biz_plano_idx');
            $t->foreign('business_id')->references('id')->on('business');
            $t->foreign('plano_id')->references('id')->on('lc_planos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lc_trilha');
    }
};
