<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dinheiro que passa pela gaveta e não é venda (UC-VLOJ-600): vale-presente vendido ou devolvido e o que a cliente pagou a
 * mais e virou saldo. Conta no esperado do turno, e o fechamento não o lança como receita.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cash_register_transactions', 'sem_receita')) {
            Schema::table('cash_register_transactions', fn (Blueprint $t) => $t->boolean('sem_receita')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('cash_register_transactions', fn (Blueprint $t) => $t->dropColumn('sem_receita'));
    }
};
