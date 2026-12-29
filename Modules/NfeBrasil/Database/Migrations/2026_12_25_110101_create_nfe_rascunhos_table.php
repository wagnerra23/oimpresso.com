<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NF-e de remessa, retorno e transferência em rascunho (UC-VLOJ-650 a 669). Só acrescenta.
 *
 * Nada aqui transmite. `pedido` guarda peças, quantidades e ids; CPF, CNPJ e endereço não são copiados.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nfe_rascunhos')) {
            return;
        }
        Schema::create('nfe_rascunhos', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('origem', 30); // condicional_saida, condicional_volta, condicional_simbolica, transferencia
            $t->unsignedBigInteger('origem_id');
            $t->string('tipo', 30); // App\Contracts\Fiscal\RascunhosDeNota
            $t->string('titulo', 120);
            $t->unsignedInteger('location_id');
            $t->string('situacao', 12)->default('rascunho'); // rascunho, emitida, descartado
            $t->json('pedido');
            $t->boolean('levar_credito')->default(false); // só na transferência para outro estado, regime normal
            $t->decimal('valor', 22, 2)->default(0);
            $t->string('cfop', 4)->nullable();
            $t->json('pendencias')->nullable(); // impedem transmitir
            $t->json('avisos')->nullable();
            $t->unsignedBigInteger('nfe_emissao_id')->nullable()->index('nfe_rasc_emissao_ix');
            $t->unsignedInteger('created_by')->nullable();
            $t->unsignedInteger('transmitida_por')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'origem', 'origem_id'], 'nfe_rasc_origem_un');
            $t->index(['business_id', 'situacao'], 'nfe_rasc_sit_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nfe_rascunhos');
    }
};
