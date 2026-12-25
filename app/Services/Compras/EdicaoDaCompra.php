<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Product;
use App\PurchaseLine;
use App\Transaction;
use App\Unit;
use App\Utils\Util;
use Illuminate\Support\Collection;

/**
 * Editar a compra sem perder o que a tela não mandou (US-COM-037).
 *
 * Campo AUSENTE do pedido mantém o que está gravado; campo presente e vazio limpa. Vale para a tela nova, para a tela
 * que já estava aberta antes da publicação, para o formulário antigo com campo escondido e para quem chama por fora.
 *
 * Os números entram como a tela os mostraria: na unidade em que o item foi comprado (10 caixas, não 120 unidades) e na
 * moeda da compra (o gravado dividido pelo câmbio), porque é assim que `PurchaseController@update` os lê.
 */
final class EdicaoDaCompra
{
    /** Casas que devolvem o mesmo número depois de dividir e multiplicar pelo câmbio e pela unidade (o banco guarda até 10). */
    private const CASAS = 12;

    private const VALORES_DO_ITEM = ['pp_without_discount', 'purchase_price', 'purchase_price_inc_tax', 'item_tax'];

    /** Número, fornecedor, imposto, prazo e pedidos ausentes o update() já mantém. */
    private const TEXTOS = [
        'status', 'discount_type', 'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4',
        'shipping_custom_field_1', 'shipping_custom_field_2', 'shipping_custom_field_3', 'shipping_custom_field_4', 'shipping_custom_field_5',
        'additional_expense_key_1', 'additional_expense_key_2', 'additional_expense_key_3', 'additional_expense_key_4',
    ];

    private const VALORES = [
        'total_before_tax', 'discount_amount', 'tax_amount', 'shipping_charges', 'final_total',
        'additional_expense_value_1', 'additional_expense_value_2', 'additional_expense_value_3', 'additional_expense_value_4',
    ];

    public function __construct(private readonly Util $util) {}

    /**
     * O pedido com o que faltava. Linha que não é desta compra fica como veio: quem recusa é o controlador.
     *
     * @param  array<string, mixed>  $pedido
     * @return array<string, mixed>
     */
    public function completar(Transaction $compra, array $pedido): array
    {
        $itens = is_array($pedido['purchases'] ?? null) ? $pedido['purchases'] : [];
        $gravadas = $compra->purchase_lines()->with('product')->get()->keyBy('id');
        if ($this->veioDaTelaAntiga($itens)) {
            [$pedido, $itens] = $this->naMoedaDaCompra($compra, $pedido, $itens);
        }

        $cambio = $this->cambio($compra);
        foreach (self::TEXTOS as $campo) {
            $pedido += [$campo => $compra->getAttribute($campo)];
        }
        // Desconto em porcentagem não é dinheiro: não passa pelo câmbio.
        $semCambio = $compra->discount_type === 'percentage' ? ['discount_amount'] : [];
        foreach (self::VALORES as $campo) {
            $pedido += [$campo => self::numero((float) $compra->getAttribute($campo) / (in_array($campo, $semCambio, true) ? 1 : $cambio))];
        }
        $pedido += ['exchange_rate' => $cambio, 'transaction_date' => (string) $compra->getRawOriginal('transaction_date')];

        if ($itens !== []) {
            foreach ($itens as $i => $item) {
                $linha = is_array($item) ? $gravadas->get((int) ($item['purchase_line_id'] ?? 0)) : null;
                if ($linha !== null) {
                    $itens[$i] = $item + $this->daLinha($linha, $cambio);
                }
            }
            $pedido['purchases'] = $itens;
        }

        return $pedido;
    }

    /** A unidade em que o item foi comprado, se ainda é uma unidade do produto. */
    public static function unidade(PurchaseLine $linha, int $empresa): ?Unit
    {
        $unidadeBase = self::produto($linha)?->unit_id;
        if (empty($linha->sub_unit_id) || empty($unidadeBase)) {
            return null;
        }

        return Unit::where('business_id', $empresa)->where('base_unit_id', $unidadeBase)
            ->where('base_unit_multiplier', '>', 0)->find($linha->sub_unit_id);
    }

    private static function produto(PurchaseLine $linha): ?Product
    {
        $produto = $linha->getRelationValue('product');

        return $produto instanceof Product ? $produto : null;
    }

    public static function cambio(Transaction $compra): float
    {
        return (float) $compra->exchange_rate > 0 ? (float) $compra->exchange_rate : 1.0;
    }

    /** @return array<string, mixed> o item gravado, no formato em que a tela o devolve */
    private function daLinha(PurchaseLine $linha, float $cambio): array
    {
        $unidade = self::unidade($linha, (int) self::produto($linha)?->business_id);
        $fator = $unidade === null ? 1.0 : (float) $unidade->base_unit_multiplier;
        $item = [
            'product_id' => $linha->product_id,
            'variation_id' => $linha->variation_id,
            'product_unit_id' => self::produto($linha)?->unit_id,
            'sub_unit_id' => $unidade?->id,
            'quantity' => self::numero((float) $linha->quantity / $fator),
            'discount_percent' => self::numero((float) $linha->discount_percent),
            'purchase_line_tax_id' => $linha->tax_id,
            'lot_number' => $linha->lot_number,
            'mfg_date' => $this->util->format_date_no_shift($linha->mfg_date),
            'exp_date' => $this->util->format_date_no_shift($linha->exp_date),
            'purchase_order_line_id' => $linha->purchase_order_line_id,
        ];
        foreach (self::VALORES_DO_ITEM as $campo) {
            $item[$campo] = self::numero((float) $linha->getAttribute($campo) * $fator / $cambio);
        }

        return $item;
    }

    /**
     * A tela publicada até 24/12/2026 mandava o nome da unidade e não mandava qual era. Ela mostrava os valores já
     * convertidos para a moeda da empresa.
     *
     * @param  array<mixed>  $itens
     */
    private function veioDaTelaAntiga(array $itens): bool
    {
        return (new Collection($itens))->contains(fn ($i) => is_array($i) && array_key_exists('unit_name', $i) && ! array_key_exists('product_unit_id', $i));
    }

    /**
     * Tela antiga com câmbio: os valores vieram na moeda da empresa e o servidor vai multiplicar pelo câmbio. Volta para a
     * moeda da compra antes.
     *
     * @param  array<string, mixed>  $pedido
     * @param  array<mixed>  $itens
     * @return array{0: array<string, mixed>, 1: array<mixed>}
     */
    private function naMoedaDaCompra(Transaction $compra, array $pedido, array $itens): array
    {
        $cambio = (float) ($pedido['exchange_rate'] ?? self::cambio($compra));
        if ($cambio <= 0 || $cambio === 1.0) {
            return [$pedido, $itens];
        }
        $dividir = function (array $dados, array $campos) use ($cambio): array {
            foreach ($campos as $campo) {
                if (is_scalar($dados[$campo] ?? null)) {
                    $dados[$campo] = self::numero((float) $this->util->num_uf($dados[$campo]) / $cambio);
                }
            }

            return $dados;
        };
        $porcentagem = ($pedido['discount_type'] ?? $compra->discount_type) === 'percentage';

        return [
            $dividir($pedido, $porcentagem ? array_diff(self::VALORES, ['discount_amount']) : self::VALORES),
            array_map(fn ($i) => is_array($i) ? $dividir($i, self::VALORES_DO_ITEM) : $i, $itens),
        ];
    }

    /** Com vírgula, como a tela manda: o servidor lê "ponto e três dígitos" como milhar. */
    private static function numero(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, self::CASAS, ',', ''), '0'), ',');
    }
}
