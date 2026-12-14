<?php

declare(strict_types=1);

namespace App\Services\Purchase;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Pedido de compra atrasado (onda E parte 3): a data que o fornecedor prometeu (`delivery_date`)
 * já passou e ainda falta item para chegar.
 *
 * A MESMA régua do cartão do gerente (`Modules\Forja\Services\Motor\Fontes\CompraAtrasadaFonte`, com
 * o padrão `compra_dias_atraso` = 1): pedido `purchase_order` em `ordered` ou `partial`, entrega
 * prometida até ontem, e alguma linha com `quantity > po_quantity_purchased` (a mesma conta do
 * recebimento do pedido, `PedidosAbertosDoFornecedor`). Assim a lista de pedidos marca "atrasado" nos
 * mesmos pedidos em que o gerente propõe cobrar o fornecedor.
 *
 * Só LÊ. Tier 0 (ADR 0093): pedido filtrado pela empresa; `purchase_lines` não tem `business_id` e
 * entra só pelos ids dos pedidos desta empresa.
 */
final class PedidosAtrasados
{
    /** Status de pedido ainda aberto (concluído sai da conta). */
    public const ABERTOS = ['ordered', 'partial'];

    /**
     * Dias de atraso de UM pedido já lido (a linha da lista), ou null quando não está atrasado.
     * `restante` é o Σ(quantity − po_quantity_purchased) do pedido.
     */
    public static function diasDeAtraso(?string $entrega, string $status, float $restante, CarbonInterface $hoje): ?int
    {
        if ($entrega === null || $entrega === '' || ! in_array($status, self::ABERTOS, true) || $restante <= 0) {
            return null;
        }
        $prometido = \Carbon\CarbonImmutable::parse($entrega)->startOfDay();
        $dia = \Carbon\CarbonImmutable::parse($hoje->toDateString())->startOfDay();
        if ($prometido->greaterThanOrEqualTo($dia)) {
            return null;
        }

        return (int) $prometido->diffInDays($dia);
    }

    /**
     * Os pedidos atrasados da empresa, do mais atrasado para o menos (empate: o mais antigo).
     *
     * @return list<int>
     */
    public function ids(int $businessId, CarbonInterface $hoje, int $limite = 20): array
    {
        if ($businessId <= 0 || $limite <= 0) {
            return [];
        }

        $pedidos = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'purchase_order')
            ->whereIn('status', self::ABERTOS)
            ->whereNotNull('delivery_date')
            ->whereDate('delivery_date', '<', $hoje->toDateString())
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->limit($limite * 3)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        if ($pedidos === []) {
            return [];
        }

        $comFalta = DB::table('purchase_lines')
            ->whereIn('transaction_id', $pedidos)
            ->whereColumn('quantity', '>', 'po_quantity_purchased')
            ->distinct()
            ->pluck('transaction_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_slice(array_values(array_filter($pedidos, static fn (int $id): bool => in_array($id, $comFalta, true))), 0, $limite);
    }
}
