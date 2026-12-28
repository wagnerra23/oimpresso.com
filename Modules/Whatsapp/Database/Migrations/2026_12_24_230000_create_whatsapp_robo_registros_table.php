<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** O que o assistente virtual entendeu e fez em cada resposta (US-WA-333). O texto fica em `messages`; aqui, só o desfecho. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_robo_registros')) {
            return;
        }
        Schema::create('whatsapp_robo_registros', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('conversation_id');
            $t->unsignedBigInteger('recebida_id');
            $t->unsignedBigInteger('resposta_id')->nullable();
            $t->string('desfecho', 20)->comment('conversa|preco|andamento|pessoa|parar');
            $t->string('motivo', 40)->nullable();
            $t->json('dados_json')->nullable();
            $t->timestamps();

            $t->unique(['business_id', 'recebida_id'], 'wrr_biz_recebida_uq');
            $t->index(['business_id', 'conversation_id', 'created_at'], 'wrr_biz_conv_idx');
            $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_robo_registros');
    }
};
