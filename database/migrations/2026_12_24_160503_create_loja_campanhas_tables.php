<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Campanhas da loja e quem já foi chamada (UC-VLOJ-520 a 526). Nada aqui manda mensagem. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_campanhas')) {
            Schema::create('loja_campanhas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index('loja_campanhas_biz_ix');
                $t->string('nome', 80);
                $t->json('filtro'); // o segmento: a lista é refeita a cada vez que a campanha abre
                $t->text('texto');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('loja_chamadas')) {
            Schema::create('loja_chamadas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->unsignedBigInteger('campanha_id')->nullable(); // nulo = lista do dia
                $t->string('motivo', 20)->nullable();
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['business_id', 'contact_id', 'created_at'], 'loja_chamadas_cliente_ix');
                $t->foreign('campanha_id')->references('id')->on('loja_campanhas')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_chamadas');
        Schema::dropIfExists('loja_campanhas');
    }
};
