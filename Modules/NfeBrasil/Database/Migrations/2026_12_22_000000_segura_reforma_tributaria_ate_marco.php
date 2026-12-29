<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Decisão [W] 2026-12-22: "Segurar até março".
 *
 * Volta o Simples e o MEI ao estado de antes do #12652: CBS e IBS (leiaute PL_010_V1) de novo
 * opt-in por empresa, default `legacy`. Regime normal (CRT 3) não muda: o NfeService emite o
 * grupo sempre para ele (ADR 0442), seja qual for esta chave.
 *
 * Funciona com a 2026_12_17_000000 já aplicada ou não:
 *  - o default da coluna volta a `legacy`;
 *  - toda linha `full` volta a `legacy`, MENOS a da empresa que ligou pela tela
 *    Tributação > Config default: a última mudança da chave no activity_log
 *    (`nfe.tributacao` / `config_default.upserted`, antes ≠ depois) termina no valor atual.
 *    `hybrid_2026` nunca foi posto pela 2026_12_17, então fica como está.
 *
 * Para religar em março: uma migration nova com o mesmo UPDATE da 2026_12_17 original
 * (legacy/nulo → full) e o default da coluna em `full`, mais os fallbacks `?: 'full'` no
 * NfeService, no ConfigDefaultController e na tela.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nfe_business_configs')
            || ! Schema::hasColumn('nfe_business_configs', 'reforma_tributaria_modo')) {
            return;
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE nfe_business_configs ALTER COLUMN reforma_tributaria_modo SET DEFAULT 'legacy'");
        }

        $ligouPelaTela = self::ligadasPelaTela();

        DB::table('nfe_business_configs')
            ->where('reforma_tributaria_modo', 'full')
            ->when($ligouPelaTela !== [], fn ($q) => $q->whereNotIn('business_id', $ligouPelaTela))
            ->update(['reforma_tributaria_modo' => 'legacy', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Não religa: religar é decisão do [W] (ver docblock).
    }

    /** business_id cuja última mudança da chave, feita na tela, foi para `full`. */
    public static function ligadasPelaTela(): array
    {
        if (! Schema::hasTable('activity_log')) {
            return [];
        }

        $ultima = [];
        DB::table('activity_log')
            ->where('log_name', 'nfe.tributacao')
            ->where('description', 'config_default.upserted')
            ->orderBy('id')
            ->select(['id', 'properties'])
            ->each(function ($linha) use (&$ultima) {
                $p = json_decode((string) $linha->properties, true);
                $biz = $p['business_id'] ?? null;
                $antes = $p['reforma_tributaria_modo']['antes'] ?? null;
                $depois = $p['reforma_tributaria_modo']['depois'] ?? null;
                if ($biz !== null && $depois !== null && $antes !== $depois) {
                    $ultima[(int) $biz] = $depois;
                }
            });

        return array_keys(array_filter($ultima, fn ($modo) => $modo === 'full'));
    }
};
