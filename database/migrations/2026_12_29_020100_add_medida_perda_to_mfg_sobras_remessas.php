<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retalho com medida e corrida do aço, e peça perdida no terceiro (US-ESTOQUE-030). As duas tabelas já têm `business_id`
 * indexado e com FK (2026_12_25_000000). Só colunas novas, vazias ou zero: registro antigo segue valendo como estava.
 */
return new class extends Migration
{
    /** Tabela => coluna => como criar. */
    private function colunas(): array
    {
        return [
            'mfg_sobras' => [
                'comprimento_m' => fn (Blueprint $t) => $t->decimal('comprimento_m', 22, 4)->nullable(),
                'largura_m' => fn (Blueprint $t) => $t->decimal('largura_m', 22, 4)->nullable(),
                'espessura_mm' => fn (Blueprint $t) => $t->decimal('espessura_mm', 22, 4)->nullable(),
                'corrida' => fn (Blueprint $t) => $t->string('corrida')->nullable(),
                'origem_variation_id' => fn (Blueprint $t) => $t->unsignedInteger('origem_variation_id')->nullable(), // o material de onde o retalho saiu
            ],
            'mfg_remessas' => [
                'perdida_abatida' => fn (Blueprint $t) => $t->decimal('perdida_abatida', 22, 4)->default(0), // o que saiu da quantidade boa da ordem
                'perda_cobrada' => fn (Blueprint $t) => $t->decimal('perda_cobrada', 22, 4)->nullable(),
                'perda_cobrada_em' => fn (Blueprint $t) => $t->dateTime('perda_cobrada_em')->nullable(),
                'perda_descobrada_em' => fn (Blueprint $t) => $t->dateTime('perda_descobrada_em')->nullable(),
            ],
        ];
    }

    public function up(): void
    {
        foreach ($this->colunas() as $tabela => $colunas) {
            foreach ($colunas as $coluna => $criar) {
                if (Schema::hasTable($tabela) && ! Schema::hasColumn($tabela, $coluna)) {
                    Schema::table($tabela, $criar);
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->colunas() as $tabela => $colunas) {
            foreach (array_keys($colunas) as $coluna) {
                if (Schema::hasTable($tabela) && Schema::hasColumn($tabela, $coluna)) {
                    Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn($coluna));
                }
            }
        }
    }
};
