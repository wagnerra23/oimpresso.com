<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Product;
use App\Utils\ProductUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Services\Tributacao\NaturezaFiscalService;

/**
 * Os dois produtos do core que o faturamento da OS usa (`OsViraVenda`), por empresa.
 *
 *   - `sku_material` (padrão CV-MATERIAL): as peças e os adicionais do orçamento → NF-e;
 *   - `sku_servico`  (padrão CV-SERVICO):  a instalação → NFS-e.
 *
 * Mesmo caminho de gravação do cadastro de produto do core (`Api/App/NovoProdutoController`):
 * `Product::create` + `product_locations` + `ProductUtil::createSingleProductVariation` com os
 * cinco preços zerados. O preço não mora no produto: cada linha da venda leva o valor gravado no
 * orçamento aceito. Nenhum valor é calculado aqui.
 *
 * Sem controle de estoque (`enable_stock = 0`): a venda da CV não baixa estoque, e o `OsViraVenda`
 * recusa produto que controla. Produto que já existe NÃO é alterado — se ele controla estoque, o
 * resultado diz e quem decide desligar é a empresa.
 *
 * Fiscal (D-NATUREZA, [W] 2026-10-06; US-COMVIS-006): este serviço NÃO escolhe imposto.
 *   - NCM, CFOP interno e CFOP externo do produto novo nascem VAZIOS (não com o default da coluna);
 *   - natureza (mercadoria × serviço) e item da LC 116 ficam `pendente` na fila do contador
 *     (`NaturezaFiscalService::marcarPendente`, que nunca decide e nunca desfaz decisão).
 *   O contador preenche no cadastro do produto e na tela de naturezas do NfeBrasil.
 *
 * Idempotente: acha pelo SKU dentro da empresa. Tier 0 (ADR 0093): `business_id` explícito em
 * toda leitura e gravação; produto de outra empresa com o mesmo SKU não conta.
 */
final class ProdutosDoFaturamento
{
    /** Campos fiscais do produto que nascem vazios: pendência do contador, não código inventado. */
    public const CAMPOS_FISCAIS_VAZIOS = ['ncm', 'cfop_interno', 'cfop_externo'];

    public function __construct(private readonly ProductUtil $productUtil) {}

    /**
     * @return list<array{papel: string, sku: string, product_id: int, criado: bool, controla_estoque: bool, natureza: string|null}>
     *
     * @throws \DomainException empresa inexistente ou SKU vazio na config
     */
    public function garantir(int $businessId): array
    {
        $business = DB::table('business')->where('id', $businessId)->first(['id', 'owner_id']);
        if ($business === null) {
            throw new \DomainException("Empresa {$businessId} não existe.");
        }

        $papeis = [
            'material' => ['sku' => (string) config('comunicacao-visual.faturamento.sku_material'), 'nome' => 'Comunicação visual — material (peças do orçamento)'],
            'servico' => ['sku' => (string) config('comunicacao-visual.faturamento.sku_servico'), 'nome' => 'Comunicação visual — serviço de instalação'],
        ];

        $saida = [];
        foreach ($papeis as $papel => $p) {
            if (trim($p['sku']) === '') {
                throw new \DomainException("SKU do produto de {$papel} vazio em comunicacao-visual.faturamento.");
            }
            $saida[] = $this->garantirUm($businessId, $this->autor($businessId, (int) $business->owner_id), $papel, $p['sku'], $p['nome']);
        }

        return $saida;
    }

    /** Quem aparece como autor do cadastro: o dono da empresa; sem dono, o primeiro usuário dela. */
    private function autor(int $businessId, int $dono): int
    {
        if ($dono > 0 && DB::table('users')->where('id', $dono)->where('business_id', $businessId)->exists()) {
            return $dono;
        }
        $primeiro = (int) DB::table('users')->where('business_id', $businessId)->orderBy('id')->value('id');
        if ($primeiro <= 0) {
            throw new \DomainException("Empresa {$businessId} sem usuário para constar como autor do cadastro.");
        }

        return $primeiro;
    }

    /** @return array{papel: string, sku: string, product_id: int, criado: bool, controla_estoque: bool, natureza: string|null} */
    private function garantirUm(int $businessId, int $dono, string $papel, string $sku, string $nome): array
    {
        $produto = Product::query()->where('business_id', $businessId)->where('sku', $sku)->first();
        $criado = false;

        if ($produto === null) {
            $produto = DB::transaction(function () use ($businessId, $dono, $sku, $nome) {
                $dados = [
                    'name' => $nome,
                    'business_id' => $businessId,
                    'created_by' => $dono,
                    'type' => 'single',
                    'unit_id' => DB::table('units')->where('business_id', $businessId)->whereNull('deleted_at')->orderBy('id')->value('id'),
                    'tax_type' => 'inclusive',
                    'enable_stock' => 0,
                    'sku' => $sku,
                    'barcode_type' => 'C128',
                ];
                foreach (self::CAMPOS_FISCAIS_VAZIOS as $campo) {
                    if (Schema::hasColumn('products', $campo)) {
                        $dados[$campo] = '';
                    }
                }
                $produto = Product::create($dados);

                $locais = DB::table('business_locations')->where('business_id', $businessId)
                    ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
                if ($locais !== []) {
                    $produto->product_locations()->sync($locais);
                }
                // Sem preço: cada linha da venda leva o valor do orçamento aceito.
                $this->productUtil->createSingleProductVariation($produto->id, $sku, 0, 0, 0, 0, 0);

                return $produto;
            });
            $criado = true;
        }

        $natureza = null;
        if (NaturezaFiscalService::disponivel()) {
            $natureza = (string) app(NaturezaFiscalService::class)->marcarPendente($businessId, (int) $produto->id)->natureza;
        }

        return [
            'papel' => $papel,
            'sku' => $sku,
            'product_id' => (int) $produto->id,
            'criado' => $criado,
            'controla_estoque' => (int) $produto->enable_stock === 1,
            'natureza' => $natureza,
        ];
    }
}
