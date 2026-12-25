<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Empresa que saiu e teve os dados pessoais marcados para apagar, ou já apagados (UC-SAASS-25). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('acesso_encerramentos')) {
            return;
        }
        Schema::create('acesso_encerramentos', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->unique();
            $t->date('contrato_fim');
            $t->unsignedInteger('marcado_por');
            $t->timestamp('apagar_em')->nullable()->index();
            $t->timestamp('apagado_em')->nullable();
            $t->json('resumo')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acesso_encerramentos');
    }
};
