<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pedido de entrada pendente do cadastro pelo link (E1-02 · ADR 0478).
 *
 * Quem ainda não é associada pede para entrar pelo link público: o POST não cria associada, não grava
 * aceite e não mexe em ficha nenhuma — grava aqui um pedido e manda pelo WhatsApp do número o link
 * para confirmar + PIN. Número novo não vira contato antes da confirmação: nome, cidade e celular
 * ficam cifrados aqui; o contato nasce só com o PIN certo. A associada e os aceites nascem só quando a dona do número
 * confirma com o PIN (prova de posse). Token e PIN só como hash; 5 PINs errados travam 30 min.
 * Nada é apagado: o pedido vence (`expires_at`) ou fica confirmado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_cadastros_pendentes')) {
            return;
        }
        Schema::create('assoc_cadastros_pendentes', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('associacao_id');
            $t->unsignedInteger('contact_id')->nullable()->comment('a ficha que já existia (nunca alterada antes da confirmação); null = número novo');
            $t->char('celular_hash', 64)->nullable()->comment('HMAC-SHA256 (chave do app) do celular canônico: chave do número nos pedidos e no lock (sem o número em claro)');
            $t->text('celular_cifrado')->nullable()->comment('número novo: celular, cifrado pela aplicação');
            $t->text('nome_cifrado')->nullable()->comment('número novo: nome digitado, cifrado; vira o contato só na confirmação');
            $t->text('cidade_cifrada')->nullable();
            $t->unsignedTinyInteger('bloqueios')->default(0)->comment('travas de 30 min; na 3ª o pedido é invalidado');
            $t->char('token_hash', 64)->unique('assoc_cad_pend_token_unique');
            $t->string('pin_hash', 255);
            $t->unsignedTinyInteger('tentativas')->default(0);
            $t->timestamp('travado_ate')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('confirmado_em')->nullable();
            $t->unsignedBigInteger('associada_id')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'contact_id'], 'assoc_cad_pend_biz_contato_idx');
            $t->index(['business_id', 'celular_hash'], 'assoc_cad_pend_biz_celular_idx');
            $t->foreign('business_id')->references('id')->on('business');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_cadastros_pendentes');
    }
};