<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Product;
use App\TaxRate;
use App\Variation;
use Illuminate\Http\Request;

/**
 * Editar produto por quem não vê o custo (regra `custo_so_para_quem_ve`, UC-EST-92). A tela não recebe o custo nem a % de
 * lucro, que o revela, e o servidor não aceita nenhum dos dois dessa pessoa: o custo gravado fica, e a % de lucro é
 * refeita com ele quando o preço de venda muda.
 */
final class ProdutoSemCusto
{
    /** Campos de custo e de margem do produto simples e do kit, no envio. */
    private const DO_PRODUTO = ['single_dpp', 'single_dpp_inc_tax', 'profit_percent', 'item_level_purchase_price_total', 'purchase_price_inc_tax'];

    /** Os mesmos, na grade do Editar e na edição em massa. */
    private const DA_VARIACAO = ['dpp', 'dpp_inc_tax', 'profit_percent', 'default_purchase_price'];

    /** Partes do formulário antigo que regravam o custo de todas as variações: só com quem o vê. */
    private const DO_FORMULARIO_ANTIGO = ['product_variation', 'product_variation_edit', 'combo_variation_id'];

    public function __construct(private readonly CustoDaTransferencia $custo) {}

    public function esconde(int $empresa): bool
    {
        return ! $this->custo->veCusto($empresa);
    }

    /** @param  array<string, mixed>  $linha @return array<string, mixed> */
    public function semCusto(array $linha): array
    {
        foreach (['compra', 'margem', 'defaultPurchasePrice', 'purchasePriceIncTax', 'profitPercent'] as $campo) {
            if (array_key_exists($campo, $linha)) {
                $linha[$campo] = null;
            }
        }

        return $linha;
    }

    /** Tira o custo e a margem do que chegou. Falso quando o envio é do formulário antigo, que não sabe gravar sem eles. */
    public function limpar(Request $request): bool
    {
        if ($request->hasAny(self::DO_FORMULARIO_ANTIGO)) {
            return false;
        }
        $dados = array_diff_key((array) $request->input(), array_flip(self::DO_PRODUTO));
        if (is_array($dados['variacoes_editadas'] ?? null)) {
            $dados['variacoes_editadas'] = $this->semOsDaVariacao($dados['variacoes_editadas']);
        }
        foreach (is_array($dados['products'] ?? null) ? $dados['products'] : [] as $id => $produto) {
            if (is_array($produto) && is_array($produto['variations'] ?? null)) {
                $dados['products'][$id]['variations'] = $this->semOsDaVariacao($produto['variations']);
            }
        }
        $request->replace($dados);

        return true;
    }

    /** @return array<int, float> o preço de venda de cada variação antes de gravar, para `refazer` saber o que mudou */
    public function vendas(int $produtoId): array
    {
        return Variation::where('product_id', $produtoId)->pluck('default_sell_price', 'id')->map(fn ($v) => (float) $v)->all();
    }

    /**
     * Depois de gravar: a % de lucro da variação que mudou de preço e, trocado o imposto, o custo com imposto de todas
     * voltam a combinar com o custo que ficou. O que não mudou não é tocado.
     *
     * @param  array<int, float>  $vendasAntes
     */
    public function refazer(Product $produto, array $vendasAntes, bool $impostoMudou): void
    {
        $aliquota = $impostoMudou ? (float) (TaxRate::where('business_id', $produto->business_id)->find((int) $produto->tax)->amount ?? 0) : 0.0;
        foreach (Variation::where('product_id', $produto->id)->get() as $variacao) {
            $custo = (float) $variacao->default_purchase_price;
            $venda = (float) $variacao->default_sell_price;
            $novo = $impostoMudou ? ['dpp_inc_tax' => round($custo * (1 + $aliquota / 100), 4)] : [];
            if (abs($venda - ($vendasAntes[(int) $variacao->id] ?? $venda)) >= 0.00005) {
                $novo['profit_percent'] = $custo == 0.0 ? 0 : round(($venda - $custo) / $custo * 100, 4);
            }
            if ($novo !== []) {
                $variacao->update($novo);
            }
        }
    }

    /** @param  array<mixed>  $linhas @return array<mixed> */
    private function semOsDaVariacao(array $linhas): array
    {
        return array_map(fn (mixed $l): mixed => is_array($l) ? array_diff_key($l, array_flip(self::DA_VARIACAO)) : $l, $linhas);
    }
}
