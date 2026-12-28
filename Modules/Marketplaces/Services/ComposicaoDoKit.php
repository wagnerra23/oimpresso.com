<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Services;

use App\Product;
use App\Utils\ProductUtil;
use App\Variation;

/**
 * Do que UM kit (`products.type = combo`) é feito, na unidade de estoque de cada componente. Mesma conta da
 * venda (`ProductUtil::calculateComboDetails`: quantidade × multiplicador da unidade), sem `num_uf`, que lê o
 * separador da sessão e aqui o caminho é o da fila. Usada pelo pedido que vira venda e pelo saldo do anúncio.
 *
 * Tier 0: componente de outra empresa não entra; a empresa vem de quem chama.
 */
class ComposicaoDoKit
{
    public function __construct(private ProductUtil $productUtil)
    {
    }

    public static function ehKit(?Product $produto): bool
    {
        // getAttribute: o Larastan deduz o enum da migration original, sem 'combo'.
        return $produto !== null && (string) $produto->getAttribute('type') === 'combo';
    }

    /**
     * Os componentes de um kit, ou o motivo de não dar para usá-lo.
     *
     * @return non-empty-list<array{product_id: int, variation_id: int, quantity: float, enable_stock: bool}>|string
     */
    public function porUnidade(int $businessId, Variation $kit): array|string
    {
        $nome = 'kit '.($kit->sub_sku ?: $kit->id);
        $componentes = [];
        foreach ((array) $kit->combo_variations as $c) {
            $variacao = Variation::query()->with('product')
                ->whereHas('product', fn ($q) => $q->where('business_id', $businessId))
                ->find((int) ($c['variation_id'] ?? 0));
            $quantidade = (float) ($c['quantity'] ?? 0);
            if ($variacao === null || $quantidade <= 0) {
                return "{$nome} tem componente sem quantidade ou que não existe mais: revise a composição no cadastro do produto";
            }
            if (self::ehKit($variacao->product)) {
                // A venda não abre kit dentro de kit: sairia sem baixar o que está dentro.
                return "{$nome} tem outro kit na composição: troque pelos componentes no cadastro do produto";
            }
            $componentes[] = [
                'product_id' => (int) $variacao->product_id,
                'variation_id' => (int) $variacao->id,
                'quantity' => $quantidade * (float) $this->productUtil->getMultiplierOf2Units($variacao->product->unit_id, $c['unit_id'] ?? null),
                'enable_stock' => (int) $variacao->product->enable_stock === 1,
            ];
        }

        return $componentes !== [] ? $componentes : "{$nome} está sem composição: informe os componentes no cadastro do produto";
    }
}
