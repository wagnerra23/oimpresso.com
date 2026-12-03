<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Avisos ao associado já enviados pelo WhatsApp (C2 · US-ASSOC-027). Só tipo, chave e data: o
 * texto não fica aqui (está na conversa do Modules/Whatsapp). Serve para o mesmo aviso não sair
 * duas vezes. Tabela nova e vazia: sem efeito em empresa sem o pacote.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assoc_avisos')) {
            Schema::create('assoc_avisos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associada_id');
                $t->string('tipo', 20)->comment('prazo_direitos · consulta · etapa_laudo');
                $t->string('chave', 120)->comment('o que foi avisado, ex.: etapa:4, consulta:123');
                $t->timestamp('enviado_em');
                $t->timestamps();
                $t->unique(['business_id', 'associada_id', 'tipo', 'chave'], 'assoc_avisos_unico');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associada_id')->references('id')->on('assoc_associadas');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_avisos');
    }
};
