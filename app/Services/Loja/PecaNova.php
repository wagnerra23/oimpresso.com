<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Events\ProductsCreatedOrModified;
use App\Product;
use App\Unit;
use App\Utils\ProductUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cadastra a peça que chegou na compra e ainda não existe, simples ou com grade ("M/Preto"), pelo mesmo caminho do
 * cadastro de produto. Sem preço de venda, a peça nasce fora de venda, para ninguém vender a zero.
 */
final class PecaNova
{
    public function __construct(private readonly ProductUtil $util) {}

    /**
     * @param  array{nome: string, ncm: string|null, category_id: int|null, custo: float, preco: float, grade: array<string, string|null>}  $peca  grade: nome do tamanho => código de barras; ['' => ean] é peça simples
     * @param  list<int>  $lojas
     * @return array{product_id: int, variacoes: array<string, int>}
     */
    public function criar(int $businessId, int $userId, array $peca, array $lojas): array
    {
        $unidade = Unit::query()->where('business_id', $businessId)->whereNull('base_unit_id')
            ->orderByRaw("CASE WHEN LOWER(short_name) IN ('un', 'und', 'unid', 'pc', 'pç', 'pcs') THEN 0 ELSE 1 END")->orderBy('id')->value('id');
        if ($unidade === null) {
            throw ValidationException::withMessages(['geral' => 'Cadastre uma unidade de medida (por exemplo, "un") antes de criar peças.']);
        }
        $simples = array_keys($peca['grade']) === [''];
        $this->codigosLivres($businessId, array_values(array_filter($peca['grade'])));

        $dados = [
            'name' => $peca['nome'], 'business_id' => $businessId, 'created_by' => $userId, 'type' => $simples ? 'single' : 'variable', 'unit_id' => (int) $unidade,
            'category_id' => $peca['category_id'], 'sku' => $simples && $peca['grade'][''] ? $peca['grade'][''] : ' ', 'barcode_type' => 'C128', 'tax_type' => 'exclusive',
            'enable_stock' => 1, 'not_for_selling' => $peca['preco'] > 0 ? 0 : 1, 'ncm' => $peca['ncm'] ?: null,
        ];
        $produto = Product::create($dados);
        event(new ProductsCreatedOrModified($dados, 'added'));
        if (trim((string) $produto->sku) === '') {
            $produto->sku = $this->util->generateProductSku((string) $produto->id); // @phpstan-ignore assign.propertyType
            $produto->save();
        }
        $produto->product_locations()->sync($lojas);

        $margem = (float) $this->util->get_percent($peca['custo'], $peca['preco']); // @phpstan-ignore argument.type, argument.type
        if ($simples) {
            $this->util->createSingleProductVariation($produto, $produto->sku, $peca['custo'], $peca['custo'], $margem, $peca['preco'], $peca['preco'], [], $peca['grade']['']);
        } else {
            $this->util->createVariableProductVariations($produto, [['name' => GradeCruzada::MODELO, 'variations' => array_map(fn (string $nome, ?string $ean) => [
                'value' => $nome, 'sub_sku' => (string) $ean, 'ean' => $ean, 'default_purchase_price' => $peca['custo'], 'dpp_inc_tax' => $peca['custo'], 'profit_percent' => $margem,
                'default_sell_price' => $peca['preco'], 'sell_price_inc_tax' => $peca['preco'],
            ], array_map('strval', array_keys($peca['grade'])), array_values($peca['grade']))]], 'with_out_variation', $businessId);
        }
        // O modelo da empresa pode ter o mesmo tamanho com outra caixa ("m/preto"): casa sem olhar maiúsculas.
        $criadas = DB::table('variations')->where('product_id', $produto->id)->pluck('id', 'name')->mapWithKeys(fn ($id, $nome) => [mb_strtolower((string) $nome) => (int) $id])->all();
        $variacoes = [];
        foreach (array_keys($peca['grade']) as $nome) {
            $variacoes[(string) $nome] = $simples ? (int) reset($criadas) : $criadas[mb_strtolower((string) $nome)];
        }

        return ['product_id' => (int) $produto->id, 'variacoes' => $variacoes];
    }

    /** @param  list<string>  $codigos */
    private function codigosLivres(int $businessId, array $codigos): void
    {
        $usado = $codigos === [] ? null : DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
            ->whereNull('v.deleted_at')->whereNull('p.deleted_at')->where(fn ($q) => $q->whereIn('v.sub_sku', $codigos)->orWhereIn('v.ean', $codigos)->orWhereIn('p.sku', $codigos))->first(['p.name', 'v.sub_sku', 'v.ean']);
        if ($usado !== null) {
            throw ValidationException::withMessages(['geral' => 'O código de barras '.(in_array($usado->ean, $codigos, true) ? $usado->ean : $usado->sub_sku)." já é da peça {$usado->name}. Escolha essa peça na linha em vez de criar outra."]);
        }
    }
}
