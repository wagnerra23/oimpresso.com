<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ANTT/RNTRC do transportador e marca dos volumes, gravados pela Nova venda V3 (UC-V434). Os dois
 * são do grupo de transporte da NF-e (`veicTransp/RNTC`, até 20 caracteres; `vol/marca`, até 60).
 * O cadastro de transportadoras não tem ANTT, então ele se digita na venda, como a placa.
 *
 * Nullable e no fim da tabela, como o `mod_frete`: venda antiga e venda do Blade ficam null, e o
 * ALTER é instantâneo no MySQL 8 (sem `after`). Sem índice: ninguém filtra por eles.
 */
return new class extends Migration
{
    /** @return array<string, callable(Blueprint): void> */
    private function colunas(): array
    {
        return [
            'rntc' => fn (Blueprint $t) => $t->string('rntc', 20)->nullable(),
            'marca_volumes' => fn (Blueprint $t) => $t->string('marca_volumes', 60)->nullable(),
        ];
    }

    public function up(): void
    {
        foreach ($this->colunas() as $coluna => $criar) {
            if (! Schema::hasColumn('transactions', $coluna)) {
                Schema::table('transactions', fn (Blueprint $table) => $criar($table));
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->colunas()) as $coluna) {
            if (Schema::hasColumn('transactions', $coluna)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn($coluna));
            }
        }
    }
};
