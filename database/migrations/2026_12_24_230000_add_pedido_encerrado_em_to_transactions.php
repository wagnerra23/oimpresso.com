<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-ESTOQUE-009: pedido de compra encerrado com saldo que o fornecedor não vai entregar. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'pedido_encerrado_em')) {
            Schema::table('transactions', fn (Blueprint $t) => $t->timestamp('pedido_encerrado_em')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('transactions', fn (Blueprint $t) => $t->dropColumn('pedido_encerrado_em'));
    }
};
