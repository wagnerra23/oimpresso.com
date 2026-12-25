<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Consentimento e pedido de apagar dados do cliente (UC-VLOJ-379 a 382): o que ele autorizou ou pediu, quando, por onde e quem atendeu. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_pedidos_de_dados')) {
            return;
        }
        Schema::create('loja_pedidos_de_dados', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('contact_id');
            $t->string('tipo', 15)->comment('consentimento | apagar');
            $t->boolean('whatsapp')->nullable();
            $t->boolean('email')->nullable();
            $t->string('pedido_por', 15)->comment('loja | whatsapp | email | telefone');
            $t->json('resumo')->nullable()->comment('quantos registros foram limpos; nunca o dado');
            $t->unsignedInteger('user_id');
            $t->timestamp('created_at')->nullable();
            $t->index(['business_id', 'contact_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_pedidos_de_dados');
    }
};
