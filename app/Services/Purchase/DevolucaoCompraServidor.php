<?php

declare(strict_types=1);

namespace App\Services\Purchase;

use Illuminate\Support\Facades\DB;

/**
 * Onda 0 do roteiro "Devolução V3.2 em produção" — a base segura da devolução de compra.
 *
 * Duas regras que o navegador não pode decidir:
 *   1. EMPRESA (Tier 0, ADR 0093): local, fornecedor, imposto, produto e variação que chegam no
 *      request têm que ser da empresa da sessão. A devolução avulsa (`CombinedPurchaseReturnController`)
 *      aceitava ids de outra empresa e `ProductUtil::decreaseProductQuantity` baixava o estoque
 *      dela (auditoria do roteiro, 2026-12-02).
 *   2. VALOR (regra mestre): imposto e total saem da conta feita aqui, sobre as linhas, e não do
 *      `tax_amount` / `final_total` que o formulário manda. É a MESMA conta do JS das telas
 *      (`purchase_return.js::update_table_total` e `purchase_return/add.blade.php`):
 *      imposto = soma das linhas × alíquota do imposto ÷ 100; total = soma + imposto.
 *
 * Lógica sem estado; as consultas são só de leitura.
 */
class DevolucaoCompraServidor
{
    /**
     * Confere que tudo o que o formulário mandou é da empresa. Devolve a mensagem para o
     * operador quando algo não é, ou null quando está tudo certo.
     *
     * @param  array<int,array<string,mixed>>  $produtos  linhas com product_id e variation_id
     */
    public function foraDaEmpresa(int $businessId, $locationId, $contactId, $taxId, array $produtos): ?string
    {
        if ($locationId !== null && $locationId !== '') {
            $localOk = DB::table('business_locations')
                ->where('business_id', $businessId)
                ->where('id', (int) $locationId)
                ->exists();
            if (! $localOk) {
                return 'O local escolhido não é desta empresa.';
            }
        }

        if ($contactId !== null && $contactId !== '') {
            $contatoOk = DB::table('contacts')
                ->where('business_id', $businessId)
                ->where('id', (int) $contactId)
                ->exists();
            if (! $contatoOk) {
                return 'O fornecedor escolhido não é desta empresa.';
            }
        }

        if ($taxId !== null && $taxId !== '') {
            $impostoOk = DB::table('tax_rates')
                ->where('business_id', $businessId)
                ->where('id', (int) $taxId)
                ->exists();
            if (! $impostoOk) {
                return 'O imposto escolhido não é desta empresa.';
            }
        }

        foreach ($produtos as $produto) {
            $variacaoOk = DB::table('variations')
                ->join('products', 'products.id', '=', 'variations.product_id')
                ->where('products.business_id', $businessId)
                ->where('variations.id', (int) ($produto['variation_id'] ?? 0))
                ->where('variations.product_id', (int) ($produto['product_id'] ?? 0))
                ->exists();
            if (! $variacaoOk) {
                return 'Um dos produtos da devolução não é desta empresa.';
            }
        }

        return null;
    }

    /**
     * Imposto e total da devolução a partir da soma das linhas (já sem formatação) e do imposto
     * da empresa. A alíquota é lida do banco, nunca do request.
     *
     * @return array{total_before_tax: float, tax_amount: float, final_total: float}
     */
    public function totais(int $businessId, float $somaDasLinhas, $taxId): array
    {
        $aliquota = 0.0;
        if ($taxId !== null && $taxId !== '') {
            $aliquota = (float) (DB::table('tax_rates')
                ->where('business_id', $businessId)
                ->where('id', (int) $taxId)
                ->value('amount') ?? 0);
        }

        $imposto = round($somaDasLinhas * $aliquota / 100, 4);

        return [
            'total_before_tax' => round($somaDasLinhas, 4),
            'tax_amount' => $imposto,
            'final_total' => round($somaDasLinhas + $imposto, 4),
        ];
    }
}
