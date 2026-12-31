<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use Illuminate\Support\Facades\DB;

/** A busca de peça das telas da loja (`_shared/BuscaDePeca.tsx`): um tamanho por linha, por nome ou código. Tier 0: empresa recebida. */
trait BuscaDePecas
{
    /** @return list<array{product_id: int, peca: string, variation_id: int, nome: string}> */
    protected function achadas(int $biz, string $termo): array
    {
        $termo = addcslashes(trim($termo), '%_\\');
        if (mb_strlen($termo) < 2) {
            return [];
        }

        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereNull('p.deleted_at')->whereNull('v.deleted_at')
            ->where('p.type', '!=', 'modifier')->where(fn ($q) => $q->where('p.name', 'like', "%{$termo}%")->orWhere('p.sku', 'like', "%{$termo}%")->orWhere('v.sub_sku', 'like', "%{$termo}%")->orWhere('v.ean', $termo))
            ->orderBy('p.name')->orderBy('v.id')->limit(60)->get(['p.id as peca', 'p.name', 'v.id', 'v.name as tamanho', 'v.sub_sku'])
            ->map(fn ($l) => ['product_id' => (int) $l->peca, 'peca' => (string) $l->name, 'variation_id' => (int) $l->id, 'nome' => $l->name.($l->tamanho === 'DUMMY' ? '' : ' '.$l->tamanho)." ({$l->sub_sku})"])->all();
    }
}
