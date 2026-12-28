<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Auditoria Jana 2026-12-22, lote L3 (P1.1 + P1.2 do eixo de segurança).
 *
 * A regra Tier 0 (ADR 0093) pede `business_id` indexado E com FK para `business`. Nestas tabelas o
 * índice existe e a FK faltava:
 *   jana_assuntos · jana_memoria_facts · jana_memoria_gabarito · jana_cache_semantico ·
 *   jana_negative_cache · jana_business_profile
 * (`jana_business_profile` não estava na lista da auditoria; tem o mesmo buraco e entrou aqui.)
 *
 * `jana_memoria_facts.business_id` nasceu `bigint unsigned` (2026_04_27_000001), tipo diferente de
 * `business.id` (`int(10) unsigned`), o que impede a FK. Aqui ele vira `int unsigned NOT NULL`.
 *
 * Medido em produção (leitura, 2026-12-22): 0 linhas órfãs (business_id que não existe em `business`)
 * nas seis tabelas. As linhas com business_id NULL (gabarito e cache, de escopo de plataforma)
 * continuam valendo: FK aceita NULL.
 *
 * Se em algum ambiente aparecer linha órfã, a FK daquela tabela NÃO entra e fica um Log::warning com a
 * contagem: o `migrate --force` do deploy não cai. A limpeza dessas linhas é decisão à parte.
 *
 * Fora daqui: as tabelas `mcp_cc_*` também não têm FK, mas a migration delas é do módulo Forja.
 *
 * Idempotente (FK só se não existir; tipo só se ainda for bigint). Só MySQL: o sqlite dos testes não
 * faz ALTER de FK.
 */
return new class extends Migration
{
    /** tabela => nome da FK */
    private const FKS = [
        'jana_assuntos' => 'fk_jana_assuntos_business',
        'jana_memoria_facts' => 'fk_jana_memoria_facts_business',
        'jana_memoria_gabarito' => 'fk_jana_memoria_gabarito_business',
        'jana_cache_semantico' => 'fk_jana_cache_semantico_business',
        'jana_negative_cache' => 'fk_jana_negative_cache_business',
        'jana_business_profile' => 'fk_jana_business_profile_business',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::FKS as $tabela => $fk) {
            if (! $this->tabelaExiste($tabela) || $this->fkExiste($tabela, $fk)) {
                continue;
            }

            $orfas = DB::table($tabela)
                ->leftJoin('business', 'business.id', '=', "{$tabela}.business_id")
                ->whereNotNull("{$tabela}.business_id")
                ->whereNull('business.id')
                ->count();
            if ($orfas > 0) {
                Log::warning('jana.migration.fk_business_pendente', ['tabela' => $tabela, 'linhas_orfas' => $orfas]);

                continue;
            }

            if ($tabela === 'jana_memoria_facts' && $this->tipoColuna($tabela) !== 'int') {
                DB::statement('ALTER TABLE jana_memoria_facts MODIFY business_id INT UNSIGNED NOT NULL');
            }

            DB::statement("ALTER TABLE {$tabela} ADD CONSTRAINT {$fk} FOREIGN KEY (business_id) REFERENCES business(id)");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::FKS as $tabela => $fk) {
            if ($this->tabelaExiste($tabela) && $this->fkExiste($tabela, $fk)) {
                DB::statement("ALTER TABLE {$tabela} DROP FOREIGN KEY {$fk}");
            }
        }
        // O tipo de jana_memoria_facts.business_id fica int: voltar a bigint só recriaria o impedimento.
    }

    private function tabelaExiste(string $tabela): bool
    {
        return DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $tabela)
            ->exists();
    }

    private function fkExiste(string $tabela, string $fk): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $tabela)
            ->where('CONSTRAINT_NAME', $fk)
            ->where('CONSTRAINT_TYPE', 'FOREIGN KEY')
            ->exists();
    }

    private function tipoColuna(string $tabela): string
    {
        return (string) DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $tabela)
            ->where('COLUMN_NAME', 'business_id')
            ->value('DATA_TYPE');
    }
};
