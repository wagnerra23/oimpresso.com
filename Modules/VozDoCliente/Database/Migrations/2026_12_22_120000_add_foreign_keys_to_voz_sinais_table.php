<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Chaves estrangeiras de `voz_sinais` (Tier 0, ADR 0093: tabela de negócio tem `business_id`
 * indexado + FK). A migration de criação (2026_07_28_100000) deixou `business_id`, `user_id` e
 * `triado_por` sem FK — achado 1.3 da auditoria do VozDoCliente (2026-12-22).
 *
 * Regras de exclusão:
 *  - `business_id` → `business.id` ON DELETE RESTRICT: o chamado é a prova do que o cliente disse
 *    e não sai junto com a empresa (dever de guarda, lápide 2026-07-27 em memory/proibicoes.md).
 *  - `user_id` e `triado_por` → `users.id` ON DELETE SET NULL: o `autor_nome` guarda o nome no
 *    momento do relato justamente para sobreviver à remoção do usuário.
 *
 * Tipos: `business.id` e `users.id` são INT UNSIGNED, as colunas também (medido em produção em
 * 2026-12-22, junto com 0 órfãos nas três colunas, sobre 1 linha).
 *
 * Aditiva e idempotente: coluna que já tem FK não ganha outra. Coluna com linha órfã não ganha a
 * FK (o ALTER falharia e travaria o deploy): o caso sai no log e no STDERR. Só MySQL — o SQLite
 * dos testes não altera tabela existente com FK.
 */
return new class extends Migration
{
    /** [coluna, nome da FK, tabela referenciada, regra ON DELETE] */
    private const FKS = [
        ['business_id', 'voz_sinais_business_fk', 'business', 'restrict'],
        ['user_id', 'voz_sinais_user_fk', 'users', 'set null'],
        ['triado_por', 'voz_sinais_triado_por_fk', 'users', 'set null'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('voz_sinais')) {
            return;
        }

        foreach (self::FKS as [$coluna, $fk, $ref, $regra]) {
            if (! Schema::hasTable($ref) || $this->temFk($coluna)) {
                continue;
            }

            $orfaos = DB::table('voz_sinais')->whereNotNull($coluna)
                ->whereNotIn($coluna, DB::table($ref)->select('id'))->count();
            if ($orfaos > 0) {
                Log::warning('vozdocliente.fk.orfaos', ['coluna' => $coluna, 'linhas' => $orfaos]);
                fwrite(STDERR, "  ! voz_sinais.{$coluna}: {$orfaos} linha(s) órfã(s) — FK não criada\n");

                continue;
            }

            Schema::table('voz_sinais', function (Blueprint $t) use ($coluna, $fk, $ref, $regra) {
                $nova = $t->foreign($coluna, $fk)->references('id')->on($ref);
                $regra === 'restrict' ? $nova->restrictOnDelete() : $nova->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('voz_sinais')) {
            return;
        }

        $existentes = array_column(Schema::getForeignKeys('voz_sinais'), 'name');
        foreach (self::FKS as [, $fk]) {
            if (in_array($fk, $existentes, true)) {
                Schema::table('voz_sinais', fn (Blueprint $t) => $t->dropForeign($fk));
            }
        }
    }

    private function temFk(string $coluna): bool
    {
        foreach (Schema::getForeignKeys('voz_sinais') as $chave) {
            if (($chave['columns'] ?? null) === [$coluna]) {
                return true;
            }
        }

        return false;
    }
};
