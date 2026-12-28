<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lojas lado a lado, na mesma base (chave `comparar_lojas`, G14). Mesma base = a loja já vendia no começo do mesmo período do ano
 * passado e vendeu nos dois. Loja nova, reaberta ou parada aparece à parte e fora do crescimento da rede: senão abrir loja
 * pareceria vender mais. Só lê.
 *
 *   vendido = vendas finalizadas − devolvido no período, como nas Metas do mês; ticket = vendido bruto ÷ vendas;
 *   margem  = (peças líquidas × preço da linha − custo do lote) ÷ esse valor; peça sem lote amarrado deixa a margem em branco;
 *   meta    = soma das metas do mês, só quando o período é de meses inteiros (o mês corrente vale até hoje).
 *
 * Tier 0: empresa e lojas recebidas.
 */
final class CompararLojas
{
    public const REGRA = 'comparar_lojas';

    /**
     * @param  array<int, string>  $lojas
     * @return array{antes: array{de: string, ate: string}, lojas: list<array<string, mixed>>, total: array{agora: float, antes: float, cresceu: float|null, lojas: int}}
     */
    public function montar(int $biz, array $lojas, CarbonInterface $de, CarbonInterface $ate, bool $verMargem): array
    {
        $ids = array_keys($lojas);
        [$deAntes, $ateAntes] = [$de->copy()->subYearNoOverflow(), $ate->copy()->subYearNoOverflow()];
        $agora = $this->numeros($biz, $ids, $de, $ate, $verMargem);
        $antes = $this->numeros($biz, $ids, $deAntes, $ateAntes, $verMargem);
        $primeira = DB::table('transactions')->where('business_id', $biz)->whereIn('location_id', $ids)->where('type', 'sell')->where('status', 'final')->groupBy('location_id')
            ->selectRaw('location_id, MIN(DATE(transaction_date)) as dia')->pluck('dia', 'location_id');
        $metas = $this->metas($biz, $ids, $de, $ate);
        $linhas = [];
        $total = ['agora' => 0.0, 'antes' => 0.0, 'lojas' => 0];
        foreach ($lojas as $id => $nome) {
            [$a, $b] = [$agora[$id], $antes[$id]];
            if ($a['vendas'] === 0 && $b['vendas'] === 0) {
                continue;
            }
            // Uma semana de folga: loja que abriu em 2 de janeiro já vendia "no começo" de janeiro.
            $fora = match (true) {
                $a['vendas'] === 0 => 'Não vendeu neste período.',
                $b['vendas'] === 0, (string) $primeira[$id] > $deAntes->copy()->addDays(7)->toDateString() => 'Ainda não vendia no começo do período do ano passado.',
                default => null,
            };
            $cresceu = $b['vendido'] > 0 ? round(($a['vendido'] - $b['vendido']) / $b['vendido'] * 100, 1) : null;
            $linhas[] = ['id' => $id, 'nome' => $nome, 'agora' => $a, 'antes' => $b, 'cresceu' => $fora === null ? $cresceu : null, 'fora' => $fora,
                'meta' => $metas[$id] ?? null, 'meta_pct' => empty($metas[$id]) ? null : round($a['vendido'] / $metas[$id] * 100, 1)];
            if ($fora === null) {
                $total['agora'] += $a['vendido'];
                $total['antes'] += $b['vendido'];
                $total['lojas']++;
            }
        }
        usort($linhas, fn ($x, $y) => [$x['fora'] === null ? 0 : 1, $y['cresceu'] ?? 0, $y['agora']['vendido']] <=> [$y['fora'] === null ? 0 : 1, $x['cresceu'] ?? 0, $x['agora']['vendido']]);

        return ['antes' => ['de' => $deAntes->toDateString(), 'ate' => $ateAntes->toDateString()], 'lojas' => $linhas,
            'total' => ['agora' => round($total['agora'], 2), 'antes' => round($total['antes'], 2), 'lojas' => $total['lojas'], 'cresceu' => $total['antes'] > 0 ? round(($total['agora'] - $total['antes']) / $total['antes'] * 100, 1) : null]];
    }

    /** @return array<int, array{vendas: int, vendido: float, ticket: float|null, pecas_por_venda: float|null, margem_pct: float|null}> */
    private function numeros(int $biz, array $lojas, CarbonInterface $de, CarbonInterface $ate, bool $verMargem): array
    {
        $periodo = [$de->copy()->startOfDay(), $ate->copy()->endOfDay()];
        $base = fn (string $tipo) => DB::table('transactions')->where('business_id', $biz)->where('type', $tipo)->whereIn('location_id', $lojas)->whereBetween('transaction_date', $periodo)->groupBy('location_id');
        $vendas = $base('sell')->where('status', 'final')->selectRaw('location_id, COUNT(*) as n, SUM(final_total) as total')->get()->keyBy('location_id');
        $voltou = $base('sell_return')->where('status', '<>', 'cancelled')->selectRaw('location_id, SUM(final_total) as total')->pluck('total', 'location_id');
        $lote = DB::table('transaction_sell_lines_purchase_lines as m')->join('purchase_lines as pl', 'pl.id', '=', 'm.purchase_line_id')->join('transaction_sell_lines as x', 'x.id', '=', 'm.sell_line_id')
            ->join('transactions as xt', 'xt.id', '=', 'x.transaction_id')->where('xt.business_id', $biz)->whereIn('xt.location_id', $lojas)->whereBetween('xt.transaction_date', $periodo)
            ->groupBy('m.sell_line_id')->selectRaw('m.sell_line_id, SUM(m.quantity - m.qty_returned) as qtd, SUM((m.quantity - m.qty_returned) * pl.purchase_price_inc_tax) as custo');
        $linhas = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->leftJoinSub($lote, 'c', 'c.sell_line_id', '=', 'l.id')
            ->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')->whereIn('t.location_id', $lojas)->whereBetween('t.transaction_date', $periodo)->whereNull('l.parent_sell_line_id')
            ->groupBy('t.location_id')->selectRaw('t.location_id, SUM(l.quantity - l.quantity_returned) as pecas, SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) as valor, SUM(COALESCE(c.custo, 0)) as custo,
                SUM(CASE WHEN COALESCE(c.qtd, 0) + 0.00005 >= l.quantity - l.quantity_returned THEN 0 ELSE 1 END) as sem_lote')->get()->keyBy('location_id');
        $saida = [];
        foreach ($lojas as $id) {
            $n = (int) ($vendas[$id]->n ?? 0);
            $bruto = (float) ($vendas[$id]->total ?? 0);
            $l = $linhas->get($id);
            $valor = (float) ($l->valor ?? 0);
            $saida[$id] = ['vendas' => $n, 'vendido' => round($bruto - (float) ($voltou[$id] ?? 0), 2), 'ticket' => $n > 0 ? round($bruto / $n, 2) : null,
                'pecas_por_venda' => $n > 0 ? round((float) ($l->pecas ?? 0) / $n, 2) : null, 'margem_pct' => $verMargem && $valor > 0 && (int) $l->sem_lote === 0 ? round(($valor - (float) $l->custo) / $valor * 100, 1) : null];
        }

        return $saida;
    }

    /** @return array<int, float> */
    private function metas(int $biz, array $lojas, CarbonInterface $de, CarbonInterface $ate): array
    {
        if ($de->day !== 1 || ! ($ate->isLastOfMonth() || $ate->isToday())) {
            return [];
        }
        $meses = [];
        for ($m = Carbon::parse($de->toDateString()); $m <= $ate; $m = $m->copy()->addMonthNoOverflow()) {
            $meses[] = $m->format('Y-m');
        }

        return DB::table('loja_metas')->where('business_id', $biz)->whereIn('location_id', $lojas)->whereIn('mes', $meses)->groupBy('location_id')->selectRaw('location_id, SUM(valor) as v')
            ->pluck('v', 'location_id')->map(fn ($v) => (float) $v)->all();
    }
}
