<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** O que cada pessoa alcança além da função: as vendas de quem é da equipe dela, e só as contas de certos centros de custo (UC-SEGU-39). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('acesso_alcances')) {
            return;
        }
        Schema::create('acesso_alcances', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->string('tipo', 10); // equipe (alvo = users.id) | centro (alvo = fin_centros_custo.id)
            $t->unsignedInteger('alvo_id');
            $t->timestamp('created_at')->nullable();
            $t->unique(['user_id', 'tipo', 'alvo_id']);
            $t->index(['business_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acesso_alcances');
    }
};
