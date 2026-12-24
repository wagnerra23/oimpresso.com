<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * O dia da loja numa tela só (chave `resumo_da_loja`, IA-P06): vendido, contra o mesmo dia da semana passada, o que mais
 * saiu e o que ficou pendente. Frases montadas por regra, sem IA: o número é o dos relatórios. Só lê.
 *
 *   vendido = vendas finalizadas do dia − o que foi devolvido no dia (de qualquer venda), como nas Metas do mês.
 */
final class ResumoDaLoja
{
    public const REGRA = 'resumo_da_loja';

    public function __construct(private readonly VendasDasPecas $vendas, private readonly CaixaPorLoja $caixas) {}

    /**
     * @param  array<int, string>  $lojas
     * @return array{dia: string, vendas: int, vendido: float, devolvido: float, ticket: float|null, antes: float, variacao: float|null, mais_vendidas: list<array{nome: string, pecas: float}>, pendencias: list<string>, frase: string}
     */
    public function doDia(int $biz, array $lojas, CarbonInterface $dia): array
    {
        $ids = array_keys($lojas);
        $hoje = $this->dia($biz, $ids, $dia);
        $antes = $this->dia($biz, $ids, $dia->copy()->subWeek());
        $variacao = $antes['liquido'] > 0 ? round(($hoje['liquido'] - $antes['liquido']) / $antes['liquido'] * 100, 1) : null;
        $pecas = $this->vendas->porPeca($biz, $ids, $dia, $dia);
        uasort($pecas, fn ($a, $b) => [$b['pecas'], $b['valor']] <=> [$a['pecas'], $a['valor']]);
        $pecas = array_slice(array_filter($pecas, fn ($p) => $p['pecas'] > 0), 0, 5, true);
        $nomes = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereIn('v.id', array_keys($pecas))
            ->get(['v.id', 'p.name', 'v.name as grade'])->mapWithKeys(fn ($v) => [(int) $v->id => $v->name.($v->grade === 'DUMMY' ? '' : ' '.$v->grade)]);

        return [
            'dia' => $dia->toDateString(), 'vendas' => $hoje['vendas'], 'vendido' => $hoje['liquido'], 'devolvido' => $hoje['devolvido'],
            'ticket' => $hoje['vendas'] > 0 ? round($hoje['bruto'] / $hoje['vendas'], 2) : null, 'antes' => $antes['liquido'], 'variacao' => $variacao,
            'mais_vendidas' => array_values(array_map(fn ($id, $p) => ['nome' => (string) ($nomes[$id] ?? 'Peça removida'), 'pecas' => $p['pecas']], array_keys($pecas), $pecas)),
            'pendencias' => $this->pendencias($biz, $ids, $dia), 'frase' => $this->frase($hoje, $antes['liquido'], $variacao, $dia),
        ];
    }

    /** @return array{vendas: int, bruto: float, devolvido: float, liquido: float} */
    private function dia(int $biz, array $lojas, CarbonInterface $dia): array
    {
        $base = fn (string $tipo) => DB::table('transactions')->where('business_id', $biz)->where('type', $tipo)->whereIn('location_id', $lojas)
            ->whereBetween('transaction_date', [$dia->copy()->startOfDay(), $dia->copy()->endOfDay()]);
        $v = $base('sell')->where('status', 'final')->selectRaw('COUNT(*) as n, COALESCE(SUM(final_total), 0) as total')->first();
        $bruto = round((float) $v->total, 2);
        $devolvido = round((float) $base('sell_return')->where('status', '<>', 'cancelled')->sum('final_total'), 2);

        return ['vendas' => (int) $v->n, 'bruto' => $bruto, 'devolvido' => $devolvido, 'liquido' => round($bruto - $devolvido, 2)];
    }

    /** O que ficou aberto agora, e não no dia escolhido: é pendência até alguém resolver. @return list<string> */
    private function pendencias(int $biz, array $lojas, CarbonInterface $dia): array
    {
        $saida = [];
        foreach ($this->caixas->doDia($biz, $dia->copy()->startOfDay(), $dia->copy()->endOfDay(), $lojas) as $c) {
            if ($c['turnos_abertos'] > 0 && $c['aberto_desde'] < today()->toDateTimeString()) {
                $saida[] = "{$c['loja']}: caixa aberto desde ".date('d/m', (int) strtotime($c['aberto_desde'])).'.';
            }
        }
        $chegando = DB::table('transactions')->where('business_id', $biz)->where('type', 'purchase_transfer')->whereIn('location_id', $lojas)->where('status', 'in_transit')->count();
        if ($chegando > 0) {
            $saida[] = $chegando === 1 ? '1 transferência a caminho para receber.' : "{$chegando} transferências a caminho para receber.";
        }

        return $saida;
    }

    private function frase(array $hoje, float $antes, ?float $variacao, CarbonInterface $dia): string
    {
        $reais = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
        $semana = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'][$dia->dayOfWeek];
        $texto = $hoje['vendas'] === 0 ? 'Nenhuma venda em '.$dia->format('d/m').' ('.$semana.')'
            : 'Em '.$dia->format('d/m')." ({$semana}), {$reais($hoje['liquido'])} em ".($hoje['vendas'] === 1 ? '1 venda' : "{$hoje['vendas']} vendas");

        return $texto.match (true) {
            $variacao === null && $antes <= 0 => '.',
            $variacao >= 0 => ', '.number_format((float) $variacao, 1, ',', '.')."% acima do mesmo dia da semana passada ({$reais($antes)}).",
            default => ', '.number_format(abs((float) $variacao), 1, ',', '.')."% abaixo do mesmo dia da semana passada ({$reais($antes)}).",
        };
    }
}
