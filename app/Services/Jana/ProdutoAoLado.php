<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O produto ao lado da conversa da Jana. É do núcleo, por isso mora em `app/`.
 *
 * As permissões são as do painel de detalhe de Produtos: `product.view` abre; preço e custo têm cada um
 * a sua; saldo e reservado somam só os locais da pessoa.
 */
final class ProdutoAoLado implements FichaAoLado
{
    public function tipo(): string
    {
        return 'produto';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if (! $usuario instanceof User || ! $usuario->can('product.view')) {
            return null;
        }
        $p = DB::table('products as p')
            ->leftJoin('units as u', fn ($j) => $j->on('u.id', '=', 'p.unit_id')->where('u.business_id', $businessId))
            ->where('p.business_id', $businessId)
            ->where('p.id', $id)
            ->first(['p.name', 'p.sku', 'p.enable_stock', 'p.alert_quantity', 'u.short_name']);
        if ($p === null) {
            return null;
        }

        $variacoes = DB::table('variations')->where('product_id', $id)->whereNull('deleted_at')
            ->get(['id', 'default_sell_price', 'default_purchase_price']);
        $controla = (bool) $p->enable_stock;
        $locais = $usuario->permitted_locations($businessId);
        $quantidade = fn (float $q): string => rtrim(rtrim(number_format($q, 4, ',', '.'), '0'), ',').rtrim(' '.$p->short_name);
        $reservado = $controla ? $this->reservado($businessId, $id, $variacoes->pluck('id'), $locais) : 0.0;

        return new Ficha(
            caminho: 'Cadastro › Produtos',
            titulo: (string) $p->name,
            campos: Ficha::campos([
                ['codigo', 'Código', (string) $p->sku],
                ['estoque', 'Em estoque', $controla ? $quantidade($this->saldo($id, $variacoes->pluck('id'), $locais)) : 'Não controla estoque'],
                ['minimo', 'Mínimo', $controla && (float) $p->alert_quantity > 0 ? $quantidade((float) $p->alert_quantity) : ''],
                ['reservado', 'Reservado', $reservado > 0 ? $quantidade($reservado) : ''],
                ['preco', 'Preço sem imposto', $usuario->can('access_default_selling_price') ? $this->faixa($variacoes->pluck('default_sell_price')) : ''],
                ['custo', 'Custo sem imposto', $usuario->can('view_purchase_price') ? $this->faixa($variacoes->pluck('default_purchase_price')) : ''],
            ]),
            href: "/products?ver={$id}",
            rotuloDoLink: 'Abrir em Produtos',
        );
    }

    /** @param array<int>|string $locais  `all` ou os ids dos locais da pessoa */
    private function saldo(int $id, Collection $variacoes, array|string $locais): float
    {
        return (float) DB::table('variation_location_details')
            ->where('product_id', $id)
            ->whereIn('variation_id', $variacoes)
            ->when($locais !== 'all', fn ($q) => $q->whereIn('location_id', (array) $locais))
            ->sum('qty_available');
    }

    /** @param array<int>|string $locais */
    private function reservado(int $businessId, int $id, Collection $variacoes, array|string $locais): float
    {
        if (! Schema::hasTable('stock_reservations')) {
            return 0.0;
        }

        return (float) DB::table('stock_reservations')
            ->where('business_id', $businessId)
            ->where('product_id', $id)
            ->where('status', 'active')
            ->whereIn('variation_id', $variacoes)
            ->when($locais !== 'all', fn ($q) => $q->whereIn('location_id', (array) $locais))
            ->sum('qty_reserved');
    }

    /** Um valor só, ou "de … a …" quando as variações têm preços diferentes. */
    private function faixa(Collection $valores): string
    {
        $valores = $valores->filter(fn ($v) => $v !== null)->map(fn ($v) => round((float) $v, 2));
        if ($valores->isEmpty()) {
            return '';
        }
        [$de, $ate] = [$valores->min(), $valores->max()];

        return $de === $ate ? Ficha::reais($de) : 'de '.Ficha::reais($de).' a '.Ficha::reais($ate);
    }
}
