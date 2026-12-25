<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Product;
use App\Utils\ProductUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cria um produto simples do core para a gráfica, pelo caminho do cadastro de produto
 * (`Api/App/NovoProdutoController`): `Product::create` + locais + variação única.
 *
 * Usado pelo faturamento da OS (`ProdutosDoFaturamento`) e pelo catálogo pronto (`CatalogoPronto`).
 * Sem controle de estoque e com NCM e CFOP VAZIOS: pendência do contador, não código inventado.
 * Quem chama abre a transação. Tier 0 (ADR 0093): `business_id` explícito em tudo.
 */
final class ProdutoSemEstoque
{
    public const CAMPOS_FISCAIS_VAZIOS = ['ncm', 'cfop_interno', 'cfop_externo'];

    public function __construct(private readonly ProductUtil $productUtil) {}

    /**
     * @param  string|null  $sku  null = o código automático do cadastro (prefixo da empresa + id)
     * @param  float  $custo  preço de compra; sem ele a margem e o valor do estoque ficam errados até a primeira compra
     */
    public function criar(int $businessId, int $autor, string $nome, ?string $sku, ?int $unidadeId, float $preco = 0, string $tipoImposto = 'inclusive', float $custo = 0): Product
    {
        $dados = [
            'name' => $nome,
            'business_id' => $businessId,
            'created_by' => $autor,
            'type' => 'single',
            'unit_id' => $unidadeId,
            'tax_type' => $tipoImposto,
            'enable_stock' => 0,
            'sku' => $sku ?? ' ',
            'barcode_type' => 'C128',
        ];
        foreach (self::CAMPOS_FISCAIS_VAZIOS as $campo) {
            if (Schema::hasColumn('products', $campo)) {
                $dados[$campo] = '';
            }
        }
        $produto = Product::create($dados);

        if ($sku === null) {
            // A regra do ProductUtil::generateProductSku, sem depender da empresa da sessão.
            $prefixo = (string) DB::table('business')->where('id', $businessId)->value('sku_prefix');
            $sku = $prefixo.str_pad((string) $produto->id, 4, '0', STR_PAD_LEFT);
            $produto->sku = $sku;
            $produto->save();
        }

        $locais = DB::table('business_locations')->where('business_id', $businessId)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($locais !== []) {
            $produto->product_locations()->sync($locais);
        }
        // Número nativo: num_uf devolve como veio, sem a heurística de texto (UC-V423).
        $lucro = $custo > 0 ? round(($preco - $custo) / $custo * 100, 4) : 0;
        $this->productUtil->createSingleProductVariation($produto->id, $sku, $custo, $custo, $lucro, $preco, $preco);

        return $produto;
    }
}
