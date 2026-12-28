<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parada marcada da máquina (US-COMVIS-047): manutenção que ocupa o posto e não deixa pôr etapa naquele horário.
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('pcp_paradas_maquina')) {
            return;
        }
        Schema::create('pcp_paradas_maquina', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('posto_id');
            $t->dateTime('inicio');
            $t->dateTime('fim');
            $t->string('motivo', 150);
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'posto_id', 'inicio'], 'idx_pcp_paradas_biz_posto');
            $t->foreign('business_id', 'fk_pcp_paradas_business')->references('id')->on('business')->onDelete('cascade');
            $t->foreign('posto_id', 'fk_pcp_paradas_posto')->references('id')->on('pcp_postos')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pcp_paradas_maquina');
    }
};
