<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Illuminate\Support\Facades\DB;

/** Os dias de lembrete do grupo do cliente, para a régua (US-FIN-105). Função desligada ou grupo sem regra: a régua da empresa. */
final class DiasDaReguaPorGrupo
{
    public function __construct(private readonly RecursosDoFinanceiro $recursos)
    {
    }

    /** @return array<int, list<int>> grupo => dias depois do vencimento; lista vazia = não lembrar */
    public function daEmpresa(int $businessId): array
    {
        if (! $this->recursos->ligado($businessId, 'regua_por_grupo')) {
            return [];
        }

        return array_map(fn ($dias) => array_values(array_map('intval', (array) $dias)), (array) ($this->recursos->opcoes($businessId, 'regua_por_grupo')['grupos'] ?? []));
    }

    /**
     * @param  array<int, list<int>>  $regra
     * @param  iterable<int|null>  $clientes
     * @return array<int, list<int>> cliente => dias do grupo dele; quem não está aqui segue a régua da empresa
     */
    public function dosClientes(int $businessId, array $regra, iterable $clientes): array
    {
        $ids = collect($clientes)->filter()->unique()->values();
        if ($regra === [] || $ids->isEmpty()) {
            return [];
        }

        return DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $ids)->whereIn('customer_group_id', array_keys($regra))
            ->pluck('customer_group_id', 'id')->map(fn ($g) => $regra[(int) $g])->all();
    }
}
