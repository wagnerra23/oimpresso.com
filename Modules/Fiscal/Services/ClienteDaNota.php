<?php

namespace Modules\Fiscal\Services;

use Illuminate\Support\Facades\DB;

/**
 * Quem é o cliente de cada NF-e/NFC-e, com uma regra só para a lista de /fiscal/nfe e a do Painel.
 *
 * O que a nota trouxer em `metadata` vale primeiro; sem isso, o cadastro do cliente da venda ligada a ela.
 * Em 2026-12-17 nenhuma emissão gravava `dest_name`: lendo só `metadata`, a coluna saía "—" em toda nota.
 */
class ClienteDaNota
{
    /**
     * Cliente da venda de cada nota, numa consulta só. Chave = transaction_id. Só da empresa: o filtro
     * vai explícito nas duas tabelas, porque o query builder não passa pelo escopo do model (ADR 0093).
     *
     * @param  array<int, int|null>  $transactionIds
     * @return array<int, object>
     */
    public static function dasVendas(int $businessId, array $transactionIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $transactionIds))));
        if ($businessId <= 0 || $ids === []) {
            return [];
        }

        return DB::table('transactions as t')
            ->join('contacts as c', function ($j) use ($businessId) {
                $j->on('c.id', '=', 't.contact_id')->where('c.business_id', '=', $businessId);
            })
            ->where('t.business_id', $businessId)
            ->whereIn('t.id', $ids)
            ->get(['t.id', 'c.name', 'c.supplier_business_name', 'c.tax_number', 'c.cpf_cnpj', 'c.state'])
            ->keyBy('id')
            ->all();
    }

    /**
     * Nome (razão social antes, como o emissor), documento e UF. Campo sem dado sai null.
     *
     * @param  array<string, mixed>  $metadata
     * @return array{nome: string|null, cnpj: string|null, cpf: string|null, uf: string|null}
     */
    public static function campos(array $metadata, ?object $cliente): array
    {
        $doc = $cliente ? (string) preg_replace('/\D/', '', (string) ($cliente->tax_number ?: $cliente->cpf_cnpj)) : '';
        $nome = $cliente ? trim((string) ($cliente->supplier_business_name ?: $cliente->name)) : '';
        $uf = $cliente ? strtoupper(trim((string) $cliente->state)) : '';

        return [
            'nome' => $metadata['dest_name'] ?? ($nome !== '' ? $nome : null),
            'cnpj' => $metadata['dest_cnpj'] ?? (strlen($doc) === 14 ? $doc : null),
            'cpf'  => $metadata['dest_cpf'] ?? (strlen($doc) === 11 ? $doc : null),
            'uf'   => $metadata['dest_uf'] ?? (preg_match('/^[A-Z]{2}$/', $uf) ? $uf : null),
        ];
    }
}
