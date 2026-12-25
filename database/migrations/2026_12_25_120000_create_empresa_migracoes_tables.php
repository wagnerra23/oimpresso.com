<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lista de volta de `empresa:migrar`: o que mudou, onde e como era antes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresa_migracoes', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('origem_id');
            $t->unsignedInteger('destino_id');
            $t->string('situacao', 20)->default('feita'); // feita | desfeita
            $t->json('resumo')->nullable();
            $t->timestamp('desfeita_em')->nullable();
            $t->timestamps();
        });
        Schema::create('empresa_migracao_itens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('migracao_id')->constrained('empresa_migracoes');
            $t->string('tipo', 12); // empresa | valor | apagada | criada
            $t->string('tabela', 64);
            $t->string('registro_id', 64)->nullable();
            $t->string('coluna', 64)->nullable();
            $t->longText('antes')->nullable();
            $t->longText('depois')->nullable();
            $t->index(['migracao_id', 'tipo', 'tabela'], 'empresa_migracao_itens_busca');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresa_migracao_itens');
        Schema::dropIfExists('empresa_migracoes');
    }
};
