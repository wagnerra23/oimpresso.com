<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Adicional do plano (Jana Pro) que a empresa pediu e a plataforma ligou, recusou ou desligou (UC-PRO-08). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plano_adicionais')) {
            return;
        }
        Schema::create('plano_adicionais', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->string('adicional', 40);
            $t->string('situacao', 12);
            $t->unsignedInteger('pedido_por')->nullable();
            $t->unsignedInteger('decidido_por')->nullable();
            $t->timestamp('decidido_em')->nullable();
            $t->string('motivo', 255)->nullable();
            $t->timestamps();
            $t->index(['business_id', 'adicional', 'situacao']);
            $t->index(['situacao', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plano_adicionais');
    }
};
