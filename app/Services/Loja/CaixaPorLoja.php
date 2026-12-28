<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Fechamento do dia por loja, para a tela Caixa: o que cada loja vendeu e quantos turnos ainda estão abertos nela.
 *
 * As vendas são as mesmas do "faturado do dia" (final, sem subtipo): a soma das linhas é o total da tela.
 * O turno aberto conta pelo estado de agora, e não pelo dia escolhido: é pendência até alguém fechar.
 */
final class CaixaPorLoja
{
    /**
     * @param  list<int>|null  $lojas  lojas do usuário; nulo = todas, e aí o que foi lançado sem loja vem numa linha própria
     * @return list<array{location_id: int|null, loja: string, vendas: int, total: float, turnos_abertos: int, aberto_desde: string|null}>
     */
    public function doDia(int $businessId, CarbonInterface $inicio, CarbonInterface $fim, ?array $lojas): array
    {
        $vendas = DB::table('transactions')->where('business_id', $businessId)->where('type', 'sell')->where('status', 'final')->whereNull('sub_type')
            ->whereBetween('transaction_date', [$inicio, $fim])->when($lojas !== null, fn ($q) => $q->whereIn('location_id', $lojas))
            ->groupBy('location_id')->get(['location_id', DB::raw('COUNT(*) as vendas'), DB::raw('SUM(final_total) as total')])->keyBy(fn ($r) => (int) $r->location_id);
        $turnos = DB::table('cash_registers')->where('business_id', $businessId)->where('status', 'open')
            ->when($lojas !== null, fn ($q) => $q->whereIn('location_id', $lojas))
            ->groupBy('location_id')->get(['location_id', DB::raw('COUNT(*) as abertos'), DB::raw('MIN(created_at) as desde')])->keyBy(fn ($r) => (int) $r->location_id);

        $nomes = DB::table('business_locations')->where('business_id', $businessId)->whereNull('deleted_at')
            ->when($lojas !== null, fn ($q) => $q->whereIn('id', $lojas))->orderBy('name')->pluck('name', 'id')->all();
        // Venda ou turno sem loja, ou de loja já excluída: linha própria, para a soma fechar com o total.
        foreach ($vendas->keys()->merge($turnos->keys())->diff(array_keys($nomes)) as $fora) {
            $nomes[$fora] = $fora === 0 ? 'Sem loja' : 'Loja excluída';
        }

        $linhas = [];
        foreach ($nomes as $id => $nome) {
            $linhas[] = [
                'location_id' => $id === 0 ? null : (int) $id,
                'loja' => (string) $nome,
                'vendas' => (int) ($vendas[$id]->vendas ?? 0),
                'total' => round((float) ($vendas[$id]->total ?? 0), 2),
                'turnos_abertos' => (int) ($turnos[$id]->abertos ?? 0),
                'aberto_desde' => isset($turnos[$id]->desde) ? (string) $turnos[$id]->desde : null,
            ];
        }

        return $linhas;
    }
}
