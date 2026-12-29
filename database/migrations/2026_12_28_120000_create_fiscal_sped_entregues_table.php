<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-FISCAL-028: os saldos do SPED que a empresa entregou, para o K280 corrigir o que mudou depois. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fiscal_sped_entregues')) {
            return;
        }
        Schema::create('fiscal_sped_entregues', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->date('competencia');
            $t->char('sha256', 64);
            $t->longText('saldos')->nullable();
            $t->longText('correcoes')->nullable();
            $t->unsignedInteger('guardado_por')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'competencia'], 'fiscal_sped_entregues_biz_mes_uq');
            $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_sped_entregues');
    }
};
