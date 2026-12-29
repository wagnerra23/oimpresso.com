<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transporte complementar da venda, gravado pela Nova venda V3 (UC-V430): Renavam do veículo,
 * modalidade (rodoviário, motoboy…), UF de destino, código e data da coleta. Não são campos da
 * NF-e; o [L] decidiu mantê-los (18/12/2026) porque algumas empresas precisam deles.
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
            'renavam' => fn (Blueprint $t) => $t->string('renavam', 11)->nullable(),
            'modalidade_transporte' => fn (Blueprint $t) => $t->string('modalidade_transporte', 30)->nullable(),
            'uf_destino_transporte' => fn (Blueprint $t) => $t->string('uf_destino_transporte', 2)->nullable(),
            'codigo_coleta' => fn (Blueprint $t) => $t->string('codigo_coleta', 30)->nullable(),
            'data_coleta' => fn (Blueprint $t) => $t->date('data_coleta')->nullable(),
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
