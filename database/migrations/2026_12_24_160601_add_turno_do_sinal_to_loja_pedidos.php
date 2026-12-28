<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O sinal da reserva no turno do caixa (UC-VLOJ-542): qual linha do turno é a entrada e qual é a devolução. O fechamento do
 * turno lança como receita o que ele tem sem venda; por aqui o Financeiro sabe que o sinal não é (vira venda, ou volta).
 */
return new class extends Migration
{
    private const COLUNAS = ['sinal_turno_id', 'sinal_volta_turno_id'];

    public function up(): void
    {
        if (! Schema::hasTable('loja_pedidos') || Schema::hasColumn('loja_pedidos', 'sinal_turno_id')) {
            return;
        }
        Schema::table('loja_pedidos', function (Blueprint $t) {
            foreach (self::COLUNAS as $coluna) {
                $t->unsignedInteger($coluna)->nullable()->index()->comment('cash_register_transactions');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('loja_pedidos', 'sinal_turno_id')) {
            Schema::table('loja_pedidos', fn (Blueprint $t) => $t->dropColumn(self::COLUNAS));
        }
    }
};
