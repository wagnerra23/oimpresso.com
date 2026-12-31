<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\User;

/**
 * Quem recebe preço de compra do servidor, na empresa que ligou a regra `custo_so_para_quem_ve` (US-ESTOQUE-014, UC-EST-94).
 *
 * Custo é o preço de compra do produto e tudo que o revela: margem e lucro por produto ou por venda. O total de uma compra vê
 * também quem paga ao fornecedor ou tem o relatório de compras, senão não trabalha. Soma de período, saldo do fornecedor,
 * imposto, Financeiro e os módulos com permissão própria de custo seguem a permissão deles.
 */
final class CustoSoParaQuemVe
{
    /** Nomes com que o custo e a margem saem do servidor. */
    public const CAMPOS = ['default_purchase_price', 'dpp_inc_tax', 'purchase_price', 'purchase_price_inc_tax', 'pp_inc_tax', 'pp_without_discount', 'profit_percent',
        'last_purchased_price', 'stock_price', 'mfg_production_cost', 'item_level_purchase_price_total'];

    /** Total de um documento de compra. */
    public const TOTAIS = ['final_total', 'total_before_tax', 'tax_amount', 'discount_amount'];

    /** Documentos cujo total é preço de compra. */
    public const DOCUMENTOS = ['purchase', 'purchase_order', 'purchase_requisition', 'purchase_return', 'purchase_transfer', 'sell_transfer', 'stock_adjustment', 'opening_stock',
        'production_purchase', 'production_sell'];

    public const PAGA = ['purchase.payments', 'edit_purchase_payment', 'delete_purchase_payment', 'purchase_n_sell_report.view'];

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** Sem a regra, todos veem, como sempre foi. */
    public function ve(int $empresa, ?User $quem = null): bool
    {
        $quem ??= self::pessoa();

        return ! $this->regras->ligada($empresa, 'custo_so_para_quem_ve') || ($quem?->can('view_purchase_price') ?? false);
    }

    /** O total de uma compra. */
    public function veTotal(int $empresa, ?User $quem = null): bool
    {
        $quem ??= self::pessoa();

        return $this->ve($empresa, $quem) || ($quem?->canAny(self::PAGA) ?? false);
    }

    /** O valor do estoque é saldo vezes preço de compra: além da permissão dele, pede ver o custo. */
    public function veValorDoEstoque(?User $quem = null): bool
    {
        $quem ??= self::pessoa();

        return $quem !== null && $quem->can('view_product_stock_value') && $this->ve((int) $quem->business_id, $quem);
    }

    /**
     * A mesma resposta com os campos em branco, em qualquer nível.
     *
     * @param  list<string>  $campos
     */
    public static function tirar(mixed $dado, array $campos = self::CAMPOS): mixed
    {
        if ($dado instanceof \Illuminate\Contracts\Support\Arrayable) {
            $dado = $dado->toArray();
        }
        if ($dado instanceof \stdClass) {
            return (object) self::tirar((array) $dado, $campos);
        }
        if (! is_array($dado)) {
            return $dado;
        }
        foreach ($dado as $campo => $valor) {
            $dado[$campo] = is_string($campo) && in_array($campo, $campos, true) ? null : self::tirar($valor, $campos);
        }

        return $dado;
    }

    private static function pessoa(): ?User
    {
        $quem = auth()->user();

        return $quem instanceof User ? $quem : null;
    }
}
