<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-RB-060/061 — histórico do envio da cobrança ao cliente quando ela é emitida.
 *
 * Uma linha por (cobrança, canal): o UNIQUE garante um envio só por canal, mesmo que o evento chegue
 * duas vezes. `status` = enviado | nao_enviado (com `motivo`: sem_contato, opt_out_email, sem_celular,
 * sem_canal, fallback_whatsapp…). Irmã de `fin_titulo_lembretes`, que guarda os lembretes da régua;
 * aqui não há título — a cobrança pode ser de fatura recorrente, venda ou avulsa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fin_cobranca_envios')) {
            return;
        }
        Schema::create('fin_cobranca_envios', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->unsignedBigInteger('cobranca_id');
            $t->string('canal', 20);
            $t->string('status', 20);
            $t->string('motivo', 60)->nullable();
            $t->timestamp('enviado_em')->nullable();
            $t->timestamps();
            $t->unique(['cobranca_id', 'canal'], 'fin_cobranca_envios_cobranca_canal_uq');
            $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            $t->foreign('cobranca_id')->references('id')->on('cobrancas')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fin_cobranca_envios');
    }
};
