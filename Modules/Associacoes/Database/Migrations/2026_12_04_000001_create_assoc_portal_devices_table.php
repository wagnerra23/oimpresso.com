<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Lembrar este aparelho" na área da associada (ADR 0451 D6 · UC-AMB-20/21). Só aditiva.
 *
 * Mesmo mecanismo do portal do paciente (`fisio_portal_devices`, UC-FPP-22/23): o aparelho
 * lembrado é um segredo aleatório num cookie httpOnly cifrado; aqui fica SÓ o sha256 dele,
 * amarrado à linha do link (`token_id`) e ao business. Link revogado ou trocado revoga os
 * aparelhos (PortalAssociadaService::revogarAtivos); depois de `remembered_until` o PIN volta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_portal_devices')) {
            return;
        }

        Schema::create('assoc_portal_devices', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->unsignedBigInteger('token_id');
            $t->char('device_hash', 64)->comment('sha256 do segredo do cookie; o segredo em claro não é guardado');
            $t->dateTime('remembered_until');
            $t->dateTime('revoked_at')->nullable();
            $t->timestamps();
            $t->unique('device_hash', 'assoc_portal_dev_hash_unique');
            $t->index(['business_id', 'token_id'], 'assoc_portal_dev_biz_token_idx');
            $t->foreign('business_id')->references('id')->on('business');
            $t->foreign('token_id')->references('id')->on('assoc_portal_tokens');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_portal_devices');
    }
};
