<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Compras\Services\CurvaAbcReposicao;

/**
 * Contagem rotativa (chave `contagem_rotativa`, G11): em vez de parar a loja uma vez por ano, conta um pouco por dia, e o que
 * vende mais é contado mais vezes. Só monta a lista; contar e aprovar é a Contagem de estoque de sempre.
 *
 *   classe  A = as peças que somam 80% do vendido na loja em 90 dias; B = até 95%; C = o resto e o que não vendeu;
 *   conta de novo a cada 30 dias (A), 90 (B) e 180 (C). Peça nunca contada está vencida;
 *   ordem   = a mais atrasada primeiro (dias sem contar ÷ prazo da classe); nunca contada antes de todas, A antes de B antes de C.
 *
 * Tier 0: empresa e loja recebidas.
 */
final class ContagemRotativa
{
    public const REGRA = 'contagem_rotativa';

    public const PRAZO = ['A' => 30, 'B' => 90, 'C' => 180];

    public const POR_DIA = 50;

    private const DIAS = 90;

    public function __construct(private readonly VendasDasPecas $vendas, private readonly RegrasDaLoja $regras) {}

    public function ligada(int $biz): bool
    {
        return $this->regras->ligada($biz, self::REGRA);
    }

    /** @return array{itens: list<int>, classes: list<array{classe: string, prazo: int, total: int, em_dia: int, para_contar: int}>} */
    public function doDia(int $biz, int $loja): array
    {
        $vendeu = array_filter($this->vendas->porPeca($biz, [$loja], now()->subDays(self::DIAS), now(), fn ($q) => $q->where('p.enable_stock', 1)), fn ($v) => $v['valor'] > 0);
        // Conta quem tem saldo na loja (positivo ou negativo) ou vendeu nela.
        $pecas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->where('p.enable_stock', 1)->whereIn('p.type', ['single', 'variable'])
            ->whereNull('v.deleted_at')->whereNull('p.deleted_at')->leftJoin('variation_location_details as d', fn ($j) => $j->on('d.variation_id', '=', 'v.id')->where('d.location_id', $loja))
            ->where(fn ($q) => $q->where('d.qty_available', '<>', 0)->orWhereIn('v.id', array_keys($vendeu) ?: [0]))->pluck('v.id')->map(fn ($id) => (int) $id)->all();
        $contada = DB::table('estoque_contagem_itens as i')->join('estoque_contagens as c', 'c.id', '=', 'i.contagem_id')->where('c.business_id', $biz)->where('c.location_id', $loja)
            ->where('c.status', '<>', 'cancelada')->groupBy('i.variation_id')->selectRaw('i.variation_id as v, MAX(i.contado_em) as em')->pluck('em', 'v')->all();

        $classe = $this->classes($vendeu);
        $resumo = array_map(fn ($c, $prazo) => ['classe' => $c, 'prazo' => $prazo, 'total' => 0, 'em_dia' => 0, 'para_contar' => 0], array_keys(self::PRAZO), self::PRAZO);
        $posicao = array_flip(array_keys(self::PRAZO));
        $vencidas = [];
        foreach ($pecas as $id) {
            $c = $classe[$id] ?? 'C';
            $sem = isset($contada[$id]) ? (int) Carbon::parse($contada[$id])->startOfDay()->diffInDays(today()) : null;
            $vencida = $sem === null || $sem >= self::PRAZO[$c];
            $resumo[$posicao[$c]]['total']++;
            $resumo[$posicao[$c]][$vencida ? 'para_contar' : 'em_dia']++;
            if ($vencida) {
                $vencidas[] = ['id' => $id, 'nunca' => $sem === null ? 0 : 1, 'classe' => $posicao[$c], 'atraso' => $sem === null ? 0.0 : $sem / self::PRAZO[$c], 'valor' => $vendeu[$id]['valor'] ?? 0.0];
            }
        }
        usort($vencidas, fn ($a, $b) => [$a['nunca'], $b['atraso'], $a['classe'], $b['valor'], $a['id']] <=> [$b['nunca'], $a['atraso'], $b['classe'], $a['valor'], $b['id']]);

        return ['itens' => array_column(array_slice($vencidas, 0, self::POR_DIA), 'id'), 'classes' => $resumo];
    }

    /** @param  array<int, array{pecas: float, valor: float}>  $vendeu @return array<int, string> a peça que cruza o limite ainda é da classe de cima, como na curva de compras */
    private function classes(array $vendeu): array
    {
        uasort($vendeu, fn ($a, $b) => $b['valor'] <=> $a['valor']);
        $total = array_sum(array_column($vendeu, 'valor'));
        $acumulado = 0.0;
        $saida = [];
        foreach ($vendeu as $id => $v) {
            $saida[$id] = $acumulado < CurvaAbcReposicao::LIMITE_A ? 'A' : ($acumulado < CurvaAbcReposicao::LIMITE_B ? 'B' : 'C');
            $acumulado += $v['valor'] / $total * 100;
        }

        return $saida;
    }
}
