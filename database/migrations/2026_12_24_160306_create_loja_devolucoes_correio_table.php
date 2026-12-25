<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Autorização de devolução pelo correio do que foi comprado no site (UC-VLOJ-440 a 443). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_devolucoes_correio')) {
            return;
        }
        Schema::create('loja_devolucoes_correio', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('codigo', 12); // o que a cliente escreve no pacote
            $t->unsignedInteger('transaction_id');
            $t->unsignedBigInteger('ocorrencia_id'); // a devolução que espera a peça
            $t->unsignedInteger('loja_recebe');
            $t->date('postar_ate');
            $t->string('rastreio', 40)->nullable();
            $t->dateTime('postada_em')->nullable();
            $t->string('situacao', 12); // autorizada | postada | recebida | cancelada
            $t->boolean('reembolso_pendente')->default(false); // devolver o dinheiro no canal
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['business_id', 'codigo'], 'loja_dev_correio_codigo_uq');
            $t->index(['business_id', 'situacao'], 'loja_dev_correio_situacao_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_devolucoes_correio');
    }
};
