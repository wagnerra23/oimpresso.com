<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Quanto comprar de cada tamanho, por loja (chave `previsao_de_compra`, G06, IA-G01 e IA-G02). Conta aberta, sem IA, e a tela
 * mostra cada parte dela:
 *
 *   ritmo    = vendido nos últimos 90 dias ÷ dias em que havia peça na loja. Dia zerado e sem venda não conta: tamanho que
 *              faltou não pode parecer que não vende. No mínimo 1/4 dos dias, para um dia bom não virar um exagero;
 *   época    = vendas da categoria, no ano passado, nos dias que se quer cobrir ÷ nos 90 dias antes deles (por dia), entre
 *              metade e o dobro. Com menos de 30 peças num dos dois lados, vale 1 e a tela diz que não há histórico;
 *   previsão = ritmo × época × dias a cobrir;
 *   comprar  = previsão − saldo livre − o que já vem, para cima.
 *
 * Peça nova não tem ritmo: usa o que uma peça parecida vendeu nos primeiros dias dela. Só lê. Tier 0: empresa e lojas recebidas.
 */
final class PrevisaoDeCompra
{
    public const REGRA = 'previsao_de_compra';

    public const JANELA = 90;

    private const HISTORICO_MINIMO = 30;

    private const LINHAS = 300;

    public function __construct(private readonly SaldosDaRede $saldos, private readonly MinimoEMaximo $minimos, private readonly VendasDasPecas $vendas) {}

    /**
     * @param  array<int, string>  $lojas
     * @return array{lojas: list<array>, epocas: list<array{categoria: string, fator: float, com_historico: bool}>}
     */
    public function prever(int $biz, array $lojas, int $cobrir, ?int $categoria): array
    {
        $lojas = array_diff_key($lojas, array_flip(app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($biz))); // US-ESTOQUE-020
        $ids = array_keys($lojas);
        $quais = fn ($q) => $q->where('p.enable_stock', 1)->when($categoria, fn ($w) => $w->where(fn ($x) => $x->where('p.category_id', $categoria)->orWhere('p.sub_category_id', $categoria)));
        $venderam = $this->vendas->linhas($biz, $ids, now()->subDays(self::JANELA - 1), now(), $quais)->whereRaw('l.quantity > l.quantity_returned')->select('v.id');
        $rede = $this->saldos->ler($biz, $ids, self::JANELA - 1, fn ($q) => $q->whereIn('v.id', $venderam));
        if ($rede === []) {
            return ['lojas' => [], 'epocas' => []];
        }
        $variacoes = array_keys($rede);
        $comprando = $this->minimos->comprando($biz, $ids, $variacoes);
        $semPeca = $this->diasSemPeca($ids, $variacoes, $rede);
        $categorias = DB::table('products as p')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->where('p.business_id', $biz)->whereIn('p.id', array_unique(array_column($rede, 'produto')))
            ->get(['p.id', 'p.category_id', 'c.name'])->keyBy('id');
        $epocas = [];
        $porLoja = [];
        foreach ($rede as $variacao => $peca) {
            $cat = $categorias->get($peca['produto']);
            $catId = (int) ($cat->category_id ?? 0);
            $epocas[$catId] ??= ['categoria' => (string) ($cat->name ?? 'Sem categoria')] + $this->epoca($biz, $ids, $catId, $cobrir);
            foreach ($peca['lojas'] as $loja => $x) {
                if ($x['vendeu'] <= 0) {
                    continue;
                }
                $sem = $semPeca["{$loja}:{$variacao}"] ?? 0;
                $com = max((int) ceil(self::JANELA / 4), self::JANELA - $sem);
                $previsao = $x['vendeu'] / $com * $epocas[$catId]['fator'] * $cobrir;
                $vem = round($x['chegando'] + ($comprando["{$loja}:{$variacao}"] ?? 0.0), 4);
                $livre = max(0.0, $x['livre']);
                $porLoja[$loja][] = ['variation_id' => $variacao, 'product_id' => $peca['produto'], 'produto' => $peca['nome'], 'grade' => $peca['grade'], 'sku' => $peca['sku'], 'vendeu' => $x['vendeu'], 'sem_peca' => $sem,
                    'epoca' => $epocas[$catId]['fator'], 'previsao' => round($previsao, 1), 'saldo' => $livre, 'vem' => $vem, 'quantidade' => (int) max(0, ceil(round($previsao - $livre - $vem, 4)))];
            }
        }
        $saida = [];
        foreach ($lojas as $loja => $nome) {
            if (! isset($porLoja[$loja])) {
                continue;
            }
            $linhas = $porLoja[$loja];
            usort($linhas, fn ($a, $b) => [$a['produto'], TamanhoECor::ordem(TamanhoECor::separar($a['grade'])[0]), $a['grade']] <=> [$b['produto'], TamanhoECor::ordem(TamanhoECor::separar($b['grade'])[0]), $b['grade']]);
            $saida[] = ['loja' => ['id' => $loja, 'nome' => $nome], 'pecas' => array_sum(array_column($linhas, 'quantidade')), 'total' => count($linhas), 'linhas' => array_slice($linhas, 0, self::LINHAS)];
        }

        return ['lojas' => $saida, 'epocas' => array_values($epocas)];
    }

    /**
     * Peça nova pela parecida: o que ela vendeu nos primeiros dias em cada loja, por tamanho, vezes o ajuste da compradora.
     *
     * @param  array<int, string>  $lojas
     * @return array{chegou: string|null, dias: int, lojas: list<array{loja: string, pecas: int, tamanhos: list<array{tamanho: string, vendeu: float, comprar: int, parte: float}>}>}
     */
    public function pelaParecida(int $biz, array $lojas, int $produto, int $dias, float $ajuste): array
    {
        $chegou = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)->where('l.product_id', $produto)
            ->whereIn('t.type', ['purchase', 'opening_stock'])->where('t.status', 'received')->min(DB::raw(ChegadaDaPeca::DIA));
        if ($chegou === null) {
            return ['chegou' => null, 'dias' => 0, 'lojas' => []];
        }
        $de = Carbon::parse($chegou)->startOfDay();
        $ate = $de->copy()->addDays($dias - 1)->min(today());
        $nomes = DB::table('variations')->where('product_id', $produto)->pluck('name', 'id');
        $saida = [];
        foreach ($lojas as $loja => $nome) {
            $tamanhos = [];
            foreach ($this->vendas->porPeca($biz, [$loja], $de, $ate, fn ($q) => $q->where('p.id', $produto)) as $variacao => $v) {
                $tamanho = TamanhoECor::separar((string) ($nomes[$variacao] ?? ''))[0] ?: 'Único';
                $tamanhos[$tamanho] = ($tamanhos[$tamanho] ?? 0.0) + max(0.0, $v['pecas']);
            }
            $total = array_sum($tamanhos);
            if ($total <= 0) {
                continue;
            }
            uksort($tamanhos, fn ($a, $b) => TamanhoECor::ordem((string) $a) <=> TamanhoECor::ordem((string) $b));
            $linhas = array_map(fn ($t, $q) => ['tamanho' => (string) $t, 'vendeu' => round($q, 4), 'comprar' => (int) ceil(round($q * $ajuste / 100, 4)), 'parte' => round($q / $total * 100, 1)], array_keys($tamanhos), $tamanhos);
            $saida[] = ['loja' => $nome, 'pecas' => array_sum(array_column($linhas, 'comprar')), 'tamanhos' => $linhas];
        }

        return ['chegou' => $de->toDateString(), 'dias' => (int) $de->diffInDays($ate) + 1, 'lojas' => $saida];
    }

    /** @param  list<int>  $lojas @return array{fator: float, com_historico: bool} */
    private function epoca(int $biz, array $lojas, int $categoria, int $cobrir): array
    {
        $hoje = today()->subYear();
        $pecas = fn (CarbonInterface $de, CarbonInterface $ate): float => (float) $this->vendas->linhas($biz, $lojas, $de, $ate, fn ($q) => $categoria === 0 ? $q->whereNull('p.category_id') : $q->where('p.category_id', $categoria))
            ->sum(DB::raw('l.quantity - l.quantity_returned'));
        $depois = $pecas($hoje->copy()->addDay(), $hoje->copy()->addDays($cobrir));
        $antes = $pecas($hoje->copy()->subDays(self::JANELA - 1), $hoje);
        if ($depois < self::HISTORICO_MINIMO || $antes < self::HISTORICO_MINIMO) {
            return ['fator' => 1.0, 'com_historico' => false];
        }

        return ['fator' => round(min(2.0, max(0.5, ($depois / $cobrir) / ($antes / self::JANELA))), 2), 'com_historico' => true];
    }

    /**
     * Em quantos dos 90 dias a peça terminou o dia zerada e sem vender. Refaz o saldo de cada dia de trás para a frente, a
     * partir do saldo de agora, com as entradas e saídas do período.
     *
     * @return array<string, int> "loja:variação"
     */
    private function diasSemPeca(array $lojas, array $variacoes, array $rede): array
    {
        $inicio = today()->subDays(self::JANELA - 1);
        $mov = [];
        $vendeu = [];
        $somar = function (string $tabela, array $tipos, string $conta, int $sinal, ?callable $mais = null, string $diaDe = 'DATE(t.transaction_date)') use ($lojas, $variacoes, $inicio, &$mov, &$vendeu): void {
            foreach (array_chunk($variacoes, 1000) as $lote) {
                $q = DB::table("{$tabela} as l")->join('transactions as t', 't.id', '=', 'l.transaction_id')->whereIn('t.location_id', $lojas)->whereIn('l.variation_id', $lote)->whereIn('t.type', $tipos)->whereRaw("{$diaDe} >= ?", [$inicio->toDateString()]);
                foreach (($mais === null ? $q : $mais($q))->groupBy('t.location_id', 'l.variation_id', DB::raw($diaDe))->selectRaw("t.location_id as loja, l.variation_id as v, {$diaDe} as dia, SUM({$conta}) as q")->get() as $r) {
                    $k = "{$r->loja}:{$r->v}";
                    $mov[$k][$r->dia] = ($mov[$k][$r->dia] ?? 0.0) + $sinal * (float) $r->q;
                    if ($tipos === ['sell']) {
                        $vendeu[$k][$r->dia] = true;
                    }
                }
            }
        };
        // A devolução volta no dia da venda: um dia a mais com peça é erro para menos na previsão, e não para mais.
        $somar('transaction_sell_lines', ['sell'], 'l.quantity - l.quantity_returned', -1, fn ($q) => $q->where('t.status', 'final'));
        $somar('transaction_sell_lines', ['sell_transfer'], 'l.quantity', -1, fn ($q) => $q->where(fn ($w) => $w->where('t.status', 'final')->orWhere('t.sub_status', EstoqueEmTransito::MARCA)));
        $somar('purchase_lines', ['purchase', 'opening_stock', 'purchase_transfer', 'production_purchase'], 'l.quantity - COALESCE(l.quantity_returned, 0)', 1, fn ($q) => $q->where('t.status', 'received'), ChegadaDaPeca::DIA);
        $somar('purchase_lines', ['purchase_return'], 'COALESCE(l.quantity_returned, 0)', -1);
        $somar('stock_adjustment_lines', ['stock_adjustment'], 'l.quantity', -1);

        $sem = [];
        foreach ($rede as $v => $peca) {
            foreach ($peca['lojas'] as $loja => $x) {
                if ($x['vendeu'] <= 0) {
                    continue;
                }
                $k = "{$loja}:{$v}";
                $saldo = $x['saldo'];
                $conta = 0;
                for ($d = today(); $d >= $inicio; $d = $d->copy()->subDay()) {
                    $dia = $d->toDateString();
                    if ($saldo <= 0 && ! isset($vendeu[$k][$dia])) {
                        $conta++;
                    }
                    $saldo -= $mov[$k][$dia] ?? 0.0;
                }
                $sem[$k] = $conta;
            }
        }

        return $sem;
    }
}
