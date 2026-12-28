<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Packs de fábrica: quantas peças de cada tamanho vêm na caixa (chave de loja `pack_na_compra`). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_packs')) {
            return;
        }
        Schema::create('loja_packs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id');
            $table->string('nome', 80);
            $table->json('composicao')->comment('[{"tamanho":"P","pecas":1}, ...] na ordem da tela');
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'nome'], 'loja_packs_nome_unico');
            $table->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_packs');
    }
};
