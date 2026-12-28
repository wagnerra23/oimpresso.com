<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use Illuminate\Support\Facades\DB;

/**
 * O que já foi pago por um produto, por fornecedor (US-COM-036): último preço, menor preço, quantas compras e o código
 * que o fornecedor usa. Só lê as compras recebidas da empresa; bonificação (custo zero) não conta como preço.
 * Tier 0 (ADR 0093): a empresa é sempre explícita.
 */
final class PrecosPorFornecedor
{
    /**
     * @param  list<int>  $variacoes
     * @param  list<int>|null  $filiais  nulo = todas
     * @return array<int, list<array{fornecedor_id: int, fornecedor: string, ultimo: float, em: string, menor: float, compras: int, codigo: ?string}>>
     *                                                                                                                                               variação → fornecedores, o mais recente primeiro
     */
    public function dosProdutos(int $businessId, array $variacoes, ?array $filiais = null): array
    {
        if ($variacoes === []) {
            return [];
        }
        $linhas = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->join('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $businessId)->where('t.type', 'purchase')->where('t.status', 'received')
            ->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais))
            ->whereIn('pl.variation_id', $variacoes)->where('pl.purchase_price_inc_tax', '>', 0)
            ->selectRaw("pl.variation_id, c.id as fornecedor_id, COALESCE(NULLIF(c.supplier_business_name, ''), c.name) as fornecedor, c.tax_number,
                MIN(pl.purchase_price_inc_tax) as menor, COUNT(DISTINCT t.id) as compras, MAX(t.transaction_date) as em,
                SUBSTRING_INDEX(GROUP_CONCAT(pl.purchase_price_inc_tax ORDER BY t.transaction_date DESC, pl.id DESC), ',', 1) as ultimo")
            ->groupBy('pl.variation_id', 'c.id', 'c.supplier_business_name', 'c.name', 'c.tax_number')->orderByDesc('em')->get();
        $codigos = DB::table('compras_produto_fornecedor')->where('business_id', $businessId)->whereIn('variation_id', $variacoes)
            ->get()->keyBy(fn ($l) => $l->variation_id.'|'.$l->cnpj_fornecedor);

        $saida = [];
        foreach ($linhas as $l) {
            $saida[(int) $l->variation_id][] = [
                'fornecedor_id' => (int) $l->fornecedor_id, 'fornecedor' => (string) $l->fornecedor, 'ultimo' => (float) $l->ultimo,
                'em' => substr((string) $l->em, 0, 10), 'menor' => (float) $l->menor, 'compras' => (int) $l->compras,
                'codigo' => $codigos[$l->variation_id.'|'.preg_replace('/\D/', '', (string) $l->tax_number)]->codigo_fornecedor ?? null,
            ];
        }

        return $saida;
    }
}
