<?php

declare(strict_types=1);

namespace App\Domain\Produto;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Os códigos que o produto já teve (`product_codigos_anteriores`), gravados pela migração do Delphi
 * quando a troca de código está registrada lá (regra 5 de
 * memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md).
 *
 * Um código antigo pode hoje ser de outro produto: por isso, na busca, quem tem o código ATUAL vem
 * primeiro. Tier 0 (ADR 0093): toda leitura filtra a empresa, e a busca casa a empresa do produto.
 */
final class CodigosAnteriores
{
    private static ?bool $tabela = null;

    /** Sem a tabela (migration ainda não rodou no ambiente), nada muda na busca nem no painel. */
    public static function disponivel(): bool
    {
        return self::$tabela ??= Schema::hasTable('product_codigos_anteriores');
    }

    /** Condição "o produto já teve um código parecido com $like" para o `orWhere` da busca. */
    public static function casaNaBusca(EloquentBuilder|Builder $q, string $like): void
    {
        $q->orWhereExists(function (Builder $s) use ($like) {
            $s->selectRaw('1')->from('product_codigos_anteriores as pca')
                ->whereColumn('pca.product_id', 'products.id')
                ->whereColumn('pca.business_id', 'products.business_id')
                ->where('pca.codigo', 'like', $like);
        });
    }

    /**
     * Quem foi achado SÓ porque já teve o código digitado vai depois de quem tem esse código hoje.
     * Produto sem código anterior fica com 0 e a ordem da lista não muda para ele.
     */
    public static function ordenarCodigoAtualPrimeiro(EloquentBuilder|Builder $query, string $busca): void
    {
        $codigo = trim($busca);
        if ($codigo === '' || preg_match('/\s/u', $codigo) === 1) {
            return;
        }
        $query->orderByRaw(
            'CASE WHEN EXISTS (SELECT 1 FROM product_codigos_anteriores pca_o'
            .' WHERE pca_o.product_id = products.id AND pca_o.business_id = products.business_id AND pca_o.codigo = ?)'
            .' AND products.sku <> ? THEN 1 ELSE 0 END',
            [$codigo, $codigo]
        );
    }

    /**
     * Para cada produto da página, o código anterior que casou com a busca (para a linha dizer por
     * que o produto apareceu). Só a empresa; busca vazia = nada.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public static function achadosNaBusca(int $businessId, array $ids, string $busca): array
    {
        $termos = preg_split('/\s+/u', trim($busca), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($ids === [] || $termos === [] || ! self::disponivel()) {
            return [];
        }
        $linhas = DB::table('product_codigos_anteriores')
            ->where('business_id', $businessId)
            ->whereIn('product_id', $ids)
            ->where(function (Builder $q) use ($termos) {
                foreach ($termos as $termo) {
                    $q->orWhere('codigo', 'like', '%'.addcslashes($termo, chr(92).'%_').'%');
                }
            })
            ->orderBy('codigo')
            ->get(['product_id', 'codigo']);

        $achados = [];
        foreach ($linhas as $l) {
            $achados[(int) $l->product_id] ??= (string) $l->codigo;
        }

        return $achados;
    }

    /**
     * Os códigos anteriores do produto, do mais recente para o mais antigo (sem data por último).
     *
     * @return list<array{codigo: string, trocado_em: string|null}>
     */
    public static function doProduto(int $businessId, int $productId): array
    {
        if (! self::disponivel()) {
            return [];
        }

        return DB::table('product_codigos_anteriores')
            ->where('business_id', $businessId)
            ->where('product_id', $productId)
            ->orderByRaw('trocado_em IS NULL')->orderByDesc('trocado_em')->orderBy('codigo')
            ->get(['codigo', 'trocado_em'])
            ->map(fn (object $l): array => [
                'codigo' => (string) $l->codigo,
                'trocado_em' => $l->trocado_em !== null ? substr((string) $l->trocado_em, 0, 10) : null,
            ])
            ->values()
            ->all();
    }
}
