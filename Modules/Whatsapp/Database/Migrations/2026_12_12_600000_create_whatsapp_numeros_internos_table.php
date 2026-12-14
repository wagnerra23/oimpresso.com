<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Números internos da empresa no WhatsApp (US-FORJA-014): o celular do DONO que recebe os avisos do
 * motor de decisão pelo canal da própria empresa. A conversa desse número não é de cliente: some da
 * caixa de entrada do atendimento, do disparo em massa e da memória de cliente, e o robô de menu não
 * responde a ele.
 *
 * Uma linha por forma do número (com e sem o 9 do celular brasileiro, como `customer_external_id`
 * chega do canal: "+55…"). `user_id` é quem é dono do número; trocar o celular troca as linhas.
 * Tier 0 (ADR 0093): `business_id` indexado; a mesma chave em duas empresas é dado de duas empresas.
 * Sem FK física (lane sqlite), como as tabelas do motor. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_numeros_internos')) {
            return;
        }

        Schema::create('whatsapp_numeros_internos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('user_id');
            $table->string('numero', 32)->comment('"+55…" como customer_external_id/phone_e164 das conversas');
            $table->string('motivo', 30)->default('aviso_do_dono');
            $table->timestamps();

            $table->unique(['business_id', 'numero'], 'wni_biz_numero_uq');
            $table->index(['business_id', 'user_id'], 'wni_biz_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_numeros_internos');
    }
};
