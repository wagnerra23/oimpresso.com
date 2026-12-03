<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Código público do cadastro pelo link e QR da associação (E1-01 · ADR 0478). Só letras minúsculas
 * e números; o mesmo código vai no cartaz impresso, então não vence sozinho — a associação troca
 * quando quiser (o código antigo deixa de abrir). Não identifica ninguém: é da associação.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_associacoes') && ! Schema::hasColumn('assoc_associacoes', 'cadastro_codigo')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->string('cadastro_codigo', 16)->nullable()->unique()->comment('E1-01: link e QR do cadastro em 30 s');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('assoc_associacoes', 'cadastro_codigo')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->dropUnique(['cadastro_codigo']);
                $t->dropColumn('cadastro_codigo');
            });
        }
    }
};
