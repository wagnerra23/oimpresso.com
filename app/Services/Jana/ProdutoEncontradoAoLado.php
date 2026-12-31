<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Contracts\Jana\EncontraAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;

/**
 * Acha o produto pelo que a pessoa pediu na conversa da Jana (UC-JUNICA-31): o código ("produto
 * BAN-01", o SKU do produto ou de uma variação) ou o nome ("abre o produto banner lona").
 *
 * Código igual vem sozinho; senão, nome igual; senão, os que contêm o nome. Fica de fora o que a
 * lista de Produtos não mostra (o modificador). A ficha ({@see ProdutoAoLado}) confere de novo.
 */
final class ProdutoEncontradoAoLado implements EncontraAoLado
{
    public function tipo(): string
    {
        return 'produto';
    }

    public function comoPedir(): string
    {
        return 'produto (pelo código ou pelo nome, como "o produto banner lona")';
    }

    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array
    {
        if (! $usuario instanceof User || (int) $usuario->business_id !== $businessId || $businessId <= 0 || $limite <= 0 || ! $usuario->can('product.view')) {
            return [];
        }
        $termo = trim(preg_replace('/^(?:(?:a|o)\s+)?(?:ficha\s+)?(?:d[oa]s?\s+)?(?:produto\s+)?(?:c[óo]digo\s+)?/iu', '', trim($pedido)) ?? '');
        if (mb_strlen($termo) < 2) {
            return [];
        }
        // A mesma lista de Produtos: a empresa, sem modificador.
        $base = fn () => DB::table('products')
            ->where('products.business_id', $businessId)
            ->where('products.type', '!=', 'modifier')
            ->orderByDesc('products.id')
            ->limit($limite);
        $ids = fn ($q) => $q->pluck('products.id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $codigo = $ids($base()->where(fn ($q) => $q->where('products.sku', $termo)
            ->orWhereExists(fn ($v) => $v->from('variations')->whereColumn('variations.product_id', 'products.id')
                ->whereNull('variations.deleted_at')->where(fn ($c) => $c->where('variations.sub_sku', $termo)->orWhere('variations.ean', $termo)))));
        if ($codigo !== []) {
            return $codigo;
        }
        $igual = $ids($base()->where('products.name', $termo));
        if (count($igual) === 1) {
            return $igual;
        }
        $like = '%'.addcslashes($termo, '%_\\').'%';

        return $ids($base()->where('products.name', 'like', $like));
    }
}
