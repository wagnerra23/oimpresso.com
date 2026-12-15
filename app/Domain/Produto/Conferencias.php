<?php

declare(strict_types=1);

namespace App\Domain\Produto;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que está "a conferir" no produto (`product_conferencias`): um aviso por motivo, gravado pela
 * migração do Delphi. Conferido = `conferido_em` preenchido; a linha fica como histórico. A pessoa
 * confere, ninguém corrige sozinho (decisão de 2026-12-14,
 * memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md).
 * Tier 0 (ADR 0093): toda leitura e escrita filtra a empresa.
 */
final class Conferencias
{
    /** Motivo gravado pelo importador => texto da tela. Motivo fora daqui aparece como veio. */
    public const MOTIVOS = [
        'formula_sem_composicao' => 'Fórmula sem lista de materiais',
        'sem_ncm' => 'Sem NCM válido',
        'sem_nome' => 'Sem descrição',
        'sem_tipo' => 'Sem tipo do item',
        'tipo_nome_diverge' => 'Nome do tipo diferente do modelo',
        'variacao' => 'Era variação no Delphi',
        'unidade_compra_diferente' => 'Unidade de compra diferente',
        'codigo_fornecedor_repetido' => 'Código do fornecedor repetido',
    ];

    private static ?bool $tabela = null;

    public static function disponivel(): bool
    {
        return self::$tabela ??= Schema::hasTable('product_conferencias');
    }

    public static function rotulo(string $motivo): string
    {
        return self::MOTIVOS[$motivo] ?? $motivo;
    }

    /** A empresa tem algum aviso em aberto? Decide se o filtro "A conferir" aparece. */
    public static function temPendentes(int $businessId): bool
    {
        return self::disponivel()
            && DB::table('product_conferencias')->where('business_id', $businessId)->whereNull('conferido_em')->exists();
    }

    /** Só os produtos com aviso em aberto (o filtro da lista). */
    public static function filtrarPendentes(\Illuminate\Database\Eloquent\Builder|Builder $query): void
    {
        $query->whereExists(function (Builder $s) {
            $s->selectRaw('1')->from('product_conferencias as pcf')
                ->whereColumn('pcf.product_id', 'products.id')
                ->whereColumn('pcf.business_id', 'products.business_id')
                ->whereNull('pcf.conferido_em');
        });
    }

    /**
     * Quantos avisos em aberto cada produto da página tem (só os que têm algum).
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public static function pendentesPorProduto(int $businessId, array $ids): array
    {
        if ($ids === [] || ! self::disponivel()) {
            return [];
        }

        return DB::table('product_conferencias')
            ->where('business_id', $businessId)->whereIn('product_id', $ids)->whereNull('conferido_em')
            ->groupBy('product_id')
            ->pluck(DB::raw('COUNT(*)'), 'product_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (int) $n])
            ->all();
    }

    /**
     * Os avisos do produto: em aberto primeiro, depois os conferidos (histórico).
     *
     * @return list<array{id: int, motivo: string, rotulo: string, detalhe: string|null, conferido_em: string|null, conferido_por: string|null}>
     */
    public static function doProduto(int $businessId, int $productId): array
    {
        if (! self::disponivel()) {
            return [];
        }

        return DB::table('product_conferencias as pcf')
            ->leftJoin('users as u', function ($j) {
                $j->on('u.id', '=', 'pcf.conferido_por')->on('u.business_id', '=', 'pcf.business_id');
            })
            ->where('pcf.business_id', $businessId)
            ->where('pcf.product_id', $productId)
            ->orderByRaw('pcf.conferido_em IS NOT NULL')->orderBy('pcf.id')
            ->get(['pcf.id', 'pcf.motivo', 'pcf.detalhe', 'pcf.conferido_em', 'u.first_name', 'u.last_name'])
            ->map(fn (object $c): array => [
                'id' => (int) $c->id,
                'motivo' => (string) $c->motivo,
                'rotulo' => self::rotulo((string) $c->motivo),
                'detalhe' => $c->detalhe !== null && $c->detalhe !== '' ? (string) $c->detalhe : null,
                'conferido_em' => $c->conferido_em !== null ? substr((string) $c->conferido_em, 0, 10) : null,
                'conferido_por' => $c->conferido_em !== null
                    ? (trim(($c->first_name ?? '').' '.($c->last_name ?? '')) ?: null)
                    : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Marca o aviso como conferido. Só o aviso do produto e da empresa; o já conferido não muda.
     * Devolve false quando o aviso não é deste produto/empresa.
     */
    public static function conferir(int $businessId, int $productId, int $conferenciaId, int $userId): bool
    {
        $alvo = DB::table('product_conferencias')
            ->where('id', $conferenciaId)->where('product_id', $productId)->where('business_id', $businessId);
        if (! $alvo->exists()) {
            return false;
        }
        (clone $alvo)->whereNull('conferido_em')->update([
            'conferido_em' => now(), 'conferido_por' => $userId, 'updated_at' => now(),
        ]);

        return true;
    }
}
