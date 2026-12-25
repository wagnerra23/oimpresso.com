<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico do empenho (US-COMVIS-052 · UC-CVPNL-21): correção, reforço e anulação, com quem fez, quando, o motivo e o que mudou.
 * O empenhado continua em `comvis_empenho_itens`; aqui só se acrescenta linha. Idempotente e reversível.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('comvis_empenho_movimentos')) {
            return;
        }
        Schema::create('comvis_empenho_movimentos', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('empenho_id');
            $t->string('tipo', 12)->comment('correcao, reforco ou anulacao');
            $t->string('motivo', 200);
            $t->json('mudancas_json')->comment('o que mudou, em frases');
            $t->unsignedInteger('user_id')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'empenho_id'], 'idx_cv_emp_mov_biz_empenho');
            $t->foreign('business_id', 'fk_cv_emp_mov_business')->references('id')->on('business')->onDelete('cascade');
            $t->foreign('empenho_id', 'fk_cv_emp_mov_empenho')->references('id')->on('comvis_empenhos')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comvis_empenho_movimentos');
    }
};
