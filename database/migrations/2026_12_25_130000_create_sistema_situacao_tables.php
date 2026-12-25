<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Situação do sistema, da plataforma inteira: nenhum dado de empresa.
 *
 * - `sistema_batimentos`: minutos de cada dia em que as tarefas automáticas rodaram.
 * - `sistema_avisos`: parada ou lentidão que a equipe publica, com começo e fim.
 * - `sistema_ensaios`: cada ensaio de restauração da cópia de segurança, com o tempo medido.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sistema_batimentos')) {
            Schema::create('sistema_batimentos', function (Blueprint $t) {
                $t->date('dia')->primary();
                $t->unsignedSmallInteger('minutos')->default(0);
                $t->timestamp('ultimo')->useCurrent();
            });
        }
        if (! Schema::hasTable('sistema_avisos')) {
            Schema::create('sistema_avisos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('titulo', 120);
                $t->string('texto', 1000)->nullable();
                $t->timestamp('comecou_em')->useCurrent();
                $t->timestamp('resolvido_em')->nullable()->index();
                $t->unsignedInteger('criado_por')->nullable();
            });
        }
        if (! Schema::hasTable('sistema_ensaios')) {
            Schema::create('sistema_ensaios', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->timestamp('copia_de')->nullable();
                $t->boolean('restaurou')->default(false);
                $t->boolean('ok')->default(false);
                $t->unsignedInteger('segundos');
                $t->text('detalhe')->nullable();
                $t->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['sistema_ensaios', 'sistema_avisos', 'sistema_batimentos'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
