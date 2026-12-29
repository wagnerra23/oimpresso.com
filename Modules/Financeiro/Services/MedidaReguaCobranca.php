<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Quanto do a receber segue em aberto N dias depois do vencimento — a régua funciona se esse
 * número cai. Só lê: nada é gravado.
 *
 * Para cada N: títulos a receber (não cancelados, não apagados) com vencimento dentro da janela e
 * `vencimento + N <= hoje`. "Pago até o dia N" = baixas válidas com `data_baixa <= vencimento + N`
 * somam o `valor_total`. Baixa válida: não é estorno, não foi estornada e não é baixa por perda
 * (perda não é pagamento). Conta títulos, não dinheiro: o resultado não leva valor.
 *
 * Tier 0 (ADR 0093): `business_id` explícito no título e na baixa.
 */
class MedidaReguaCobranca
{
    /**
     * @param  list<int>  $dias
     * @return list<array{dias: int, titulos: int, em_aberto: int, percentual_em_aberto: float}>
     */
    public function medir(int $businessId, array $dias, int $janela, ?string $hoje = null): array
    {
        $hoje = Carbon::parse($hoje ?? now()->toDateString())->startOfDay();
        $saida = [];
        foreach ($dias as $n) {
            $n = max(0, (int) $n);
            $linhas = DB::table('fin_titulos as t')
                ->where('t.business_id', $businessId)
                ->where('t.tipo', 'receber')
                ->where('t.status', '!=', 'cancelado')
                ->whereNull('t.deleted_at')
                ->where('t.valor_total', '>', 0)
                ->whereBetween('t.vencimento', [$hoje->copy()->subDays($janela)->toDateString(), $hoje->copy()->subDays($n)->toDateString()])
                ->select('t.valor_total')
                ->selectSub(fn ($q) => $q->from('fin_titulo_baixas as b')
                    ->selectRaw('COALESCE(SUM(b.valor_baixa), 0)')
                    ->whereColumn('b.titulo_id', 't.id')
                    ->where('b.business_id', $businessId)
                    ->whereNull('b.estorno_de_id')
                    ->whereNotExists(fn ($e) => $e->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))
                    ->where('b.meio_pagamento', '!=', 'perda')
                    ->whereRaw('b.data_baixa <= DATE_ADD(t.vencimento, INTERVAL ? DAY)', [$n]), 'pago')
                ->get();

            $total = $linhas->count();
            $abertos = $linhas->filter(fn ($l) => (float) $l->pago < (float) $l->valor_total - 0.005)->count();
            $saida[] = [
                'dias' => $n,
                'titulos' => $total,
                'em_aberto' => $abertos,
                'percentual_em_aberto' => $total > 0 ? round($abertos * 100 / $total, 1) : 0.0,
            ];
        }

        return $saida;
    }
}
