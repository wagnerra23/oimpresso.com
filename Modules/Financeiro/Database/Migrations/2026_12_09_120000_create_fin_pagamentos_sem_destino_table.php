<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pagamento de boleto que entrou no banco sem título aberto para baixar (US-FIN-089).
 *
 * Uma linha por COBRANÇA paga que o listener não pôde baixar: o título de origem já estava
 * quitado (boleto pago duas vezes depois de uma reemissão), foi cancelado, não existe nesta
 * empresa, ou a empresa não tem conta bancária resolvida. A linha não mexe em título nem em
 * baixa: é a pendência que o financeiro decide (devolver, usar como crédito, baixar em outro).
 *
 * O UNIQUE (business_id, cobranca_id) é a idempotência: o banco avisar de novo não duplica.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fin_pagamentos_sem_destino')) {
            return;
        }

        Schema::create('fin_pagamentos_sem_destino', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->unsignedBigInteger('cobranca_id');
            $t->unsignedInteger('titulo_id')->nullable();
            $t->string('motivo', 30);
            $t->decimal('valor_pago', 22, 4);
            $t->date('paga_em');
            $t->string('status', 20)->default('pendente');
            $t->string('resolucao', 30)->nullable();
            $t->unsignedInteger('resolvido_por')->nullable();
            $t->dateTime('resolvido_em')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'cobranca_id'], 'fin_pag_sem_destino_biz_cob_uq');
            $t->index(['business_id', 'status'], 'fin_pag_sem_destino_biz_status_idx');
            $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fin_pagamentos_sem_destino');
    }
};
