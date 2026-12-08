<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Respostas dos instrumentos comuns nos marcos basal, 4, 8 e 12 semanas (US-LC-003 · ADR 0461 D2).
 * Uma resposta por instrumento e marco no plano. O escore guarda o número e a versão da regra que o
 * calculou, nunca interpretação (ADR 0461 D8). business_id com FK (ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lc_respostas')) {
            return;
        }
        Schema::create('lc_respostas', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('plano_id');
            $t->string('instrumento', 16);
            $t->string('marco', 8)->comment('basal|s4|s8|s12');
            $t->json('respostas');
            $t->decimal('escore', 6, 2)->nullable();
            $t->string('versao_regra', 40);
            $t->string('origem', 10)->default('equipe')->comment('equipe|paciente');
            $t->unsignedInteger('registrado_por')->nullable();
            $t->timestamps();
            $t->unique(['plano_id', 'instrumento', 'marco'], 'lc_respostas_plano_instr_marco_uq');
            $t->index(['business_id', 'plano_id'], 'lc_respostas_biz_plano_idx');
            $t->foreign('business_id')->references('id')->on('business');
            $t->foreign('plano_id')->references('id')->on('lc_planos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lc_respostas');
    }
};
