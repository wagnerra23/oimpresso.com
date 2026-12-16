<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transcrição de áudio por canal de atendimento — decisão [W] 2026-12-11.
 *
 * `channels.transcreve_audio`: o canal decide se o áudio recebido vai para a transcrição (Whisper).
 * Nasce desligado: quem liga aceita mandar o áudio do cliente ao provedor e pagar pelo uso. Grava
 * quem mudou e quando.
 * `whatsapp_transcricao_usos`: um registro por áudio transcrito (empresa, canal, segundos), base da
 * cobrança por uso. Tier 0 (ADR 0093): business_id indexado e com FK. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('channels') && ! Schema::hasColumn('channels', 'transcreve_audio')) {
            Schema::table('channels', function (Blueprint $table) {
                $table->boolean('transcreve_audio')->default(false)
                    ->comment('transcrever áudio recebido (cobrado por uso)');
                $table->timestamp('transcreve_audio_alterado_em')->nullable();
                $table->unsignedInteger('transcreve_audio_alterado_por')->nullable();
            });
        }

        if (! Schema::hasTable('whatsapp_transcricao_usos')) {
            Schema::create('whatsapp_transcricao_usos', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id')->index();
                $table->unsignedBigInteger('channel_id')->nullable()->index();
                $table->unsignedBigInteger('message_id');
                $table->unsignedInteger('segundos')->nullable()->comment('duração do áudio; null se o provedor não informou');
                $table->timestamp('created_at')->nullable();

                $table->unique(['business_id', 'message_id'], 'wtu_biz_msg_uq');
                $table->index(['business_id', 'channel_id', 'created_at'], 'wtu_biz_canal_quando');
                $table->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_transcricao_usos');
        if (Schema::hasTable('channels') && Schema::hasColumn('channels', 'transcreve_audio')) {
            Schema::table('channels', function (Blueprint $table) {
                $table->dropColumn(['transcreve_audio', 'transcreve_audio_alterado_em', 'transcreve_audio_alterado_por']);
            });
        }
    }
};
