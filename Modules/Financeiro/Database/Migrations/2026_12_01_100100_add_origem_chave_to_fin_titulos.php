<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-FIN-085 · `fin_titulos.origem_chave` — idempotência do título lançado por outro módulo.
 *
 * O UNIQUE antigo (business_id, origem, origem_id, parcela_numero) não serve para isso: `origem`
 * é um enum fechado (outro módulo cairia em 'manual' e colidiria entre si) e parcela NULL não
 * conta no UNIQUE do MySQL. A chave textual `tipo:id[:pN]` resolve os dois: NULL nas linhas de
 * sempre (nada muda nelas) e única por empresa quando preenchida.
 *
 * Aditiva e nullable; guardada por hasColumn/índice para rodar de novo sem erro.
 */
return new class extends Migration
{
    private const INDICE = 'uk_fin_titulos_origem_chave';

    public function up(): void
    {
        if (! Schema::hasTable('fin_titulos')) {
            return;
        }

        if (! Schema::hasColumn('fin_titulos', 'origem_chave')) {
            Schema::table('fin_titulos', function (Blueprint $table) {
                $table->string('origem_chave', 100)->nullable()->after('origem_id')
                    ->comment('tipo:id[:pN] do módulo de origem — idempotência do CriaTituloAReceber (US-FIN-085)');
            });
        }

        if (! Schema::hasIndex('fin_titulos', self::INDICE)) {
            Schema::table('fin_titulos', function (Blueprint $table) {
                $table->unique(['business_id', 'origem_chave'], self::INDICE);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('fin_titulos')) {
            return;
        }

        if (Schema::hasIndex('fin_titulos', self::INDICE)) {
            Schema::table('fin_titulos', function (Blueprint $table) {
                $table->dropUnique(self::INDICE);
            });
        }

        if (Schema::hasColumn('fin_titulos', 'origem_chave')) {
            Schema::table('fin_titulos', function (Blueprint $table) {
                $table->dropColumn('origem_chave');
            });
        }
    }
};
