<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Valor de título mudado pelo financeiro espera o dono (decisão [W] 2026-12-14).
 *
 * Quem não é o dono muda o valor e o título NÃO muda: nasce uma pendência com o valor anterior e o
 * novo. O dono confirma (o título passa ao valor novo) ou recusa (fica o antigo). Até lá o motor
 * cobra o valor antigo, porque o título não mudou. Uma pendência aberta por título: pedir de novo
 * substitui a anterior (status `substituido`), sem apagar nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fin_titulo_valor_pendencias')) {
            return;
        }
        Schema::create('fin_titulo_valor_pendencias', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->unsignedInteger('titulo_id');
            $t->decimal('valor_anterior', 22, 4);
            $t->decimal('valor_novo', 22, 4);
            $t->string('status', 20)->default('pendente');
            $t->unsignedInteger('solicitado_por');
            $t->unsignedInteger('decidido_por')->nullable();
            $t->timestamp('decidido_em')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'status'], 'fin_tit_valor_pend_biz_status_idx');
            $t->index(['titulo_id', 'status'], 'fin_tit_valor_pend_titulo_status_idx');
            $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            $t->foreign('titulo_id')->references('id')->on('fin_titulos')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fin_titulo_valor_pendencias');
    }
};
