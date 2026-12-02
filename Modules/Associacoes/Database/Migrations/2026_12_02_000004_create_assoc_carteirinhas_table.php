<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Pedido da carteirinha da associada em 6 etapas (US-ASSOC-019). Só etapa, datas e recado: laudo e
 * documento clínico nunca entram aqui (ADR 0463 D3).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assoc_carteirinhas')) {
            Schema::create('assoc_carteirinhas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associada_id');
                $t->unsignedTinyInteger('etapa')->default(1)->comment('1 pedido · 2 documentos · 3 UBS · 4 avaliação · 5 laudo · 6 carteirinha');
                $t->json('datas')->nullable();
                $t->string('recado', 280)->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'associada_id'], 'assoc_cart_biz_assda_unique');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associada_id')->references('id')->on('assoc_associadas');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_carteirinhas');
    }
};
