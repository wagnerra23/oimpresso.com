<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O que a IA achou ao revisar o texto de uma arte (US-COMVIS-060): guardado para não pagar duas vezes pelo mesmo arquivo.
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('comvis_leituras_ia')) {
            return;
        }
        Schema::create('comvis_leituras_ia', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('media_id');
            $t->json('resultado_json');
            $t->unsignedInteger('user_id')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'media_id'], 'uq_cv_leitura_media');
            $t->foreign('business_id', 'fk_cv_leituras_business')->references('id')->on('business')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comvis_leituras_ia');
    }
};
