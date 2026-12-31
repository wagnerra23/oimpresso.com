<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chave com que o daemon do WhatsApp assina cada entrega (US-WA-338). Uma linha por chave, por canal: a
 * troca cria a nova antes de mandá-la ao daemon e dá prazo à anterior, então nunca há um instante em que
 * o app só conheça a chave que o daemon não usa.
 *
 * Fica fora de `channels.config_json` de propósito: quem grava o canal regrava o JSON inteiro, e uma
 * gravação simultânea apagaria a chave recém-criada, deixando o canal mudo.
 *
 * Tier 0 (ADR 0093): `business_id` indexado e com FK. `segredo` é cifrado pela Model.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_webhook_segredos')) {
            return;
        }

        Schema::create('whatsapp_webhook_segredos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('business_id');
            $table->unsignedBigInteger('channel_id');
            $table->text('segredo')->comment('cifrado (APP_KEY)');
            $table->timestamp('no_daemon_em')->nullable()->comment('o daemon confirmou que gravou a chave');
            $table->timestamp('confirmado_em')->nullable()->comment('primeira entrega real assinada com ela');
            $table->timestamp('url_antiga_ate')->nullable()->comment('URL já sem segredo; até quando a antiga (?wh=) vale');
            $table->timestamp('aceito_ate')->nullable()->comment('nulo = chave atual; data = chave trocada, com prazo');
            $table->timestamps();

            $table->index(['business_id', 'aceito_ate'], 'wws_biz_aceito_idx');
            $table->index('channel_id', 'wws_canal_idx');
            $table->foreign('business_id', 'wws_biz_fk')->references('id')->on('business')->onDelete('cascade');
            $table->foreign('channel_id', 'wws_canal_fk')->references('id')->on('channels')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_webhook_segredos');
    }
};
