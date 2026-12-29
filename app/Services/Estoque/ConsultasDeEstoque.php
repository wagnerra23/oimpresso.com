<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Services\Suprimentos\MercadoriaPresa;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O que a tela Consultas de estoque responde (US-ESTOQUE-011). Só lê.
 *
 *   saldo numa data = saldo de hoje − o que se moveu depois dela; o valor usa o custo da última entrada até o dia
 *   saldo previsto  = saldo + a chegar (compras não recebidas e o que falta dos pedidos) − prometido (reservas ativas)
 *                    − o que está em endereço bloqueado, na empresa que ligou os endereços (a mesma conta do plano)
 *   cobertura       = saldo ÷ média diária do que saiu nos últimos 90 dias
 * Tier 0 (ADR 0093): a empresa é sempre explícita; a filial vem do que o usuário pode ver.
 */
final class ConsultasDeEstoque
{
    /** Janela da saída, e o tempo sem sair que faz a mercadoria ser parada. */
    public const JANELA = 90;

    /** Saldo para mais dias do que isto é excesso. */
    public const EXCESSO = 180;

    /** O custo médio dos lotes que restam (k); sem lote, o da última entrada (c); sem entrada, o do cadastro. */
    private const CUSTO = 'COALESCE(k.valor / NULLIF(k.qtd, 0), c.custo, v.dpp_inc_tax, 0)';

    public function __construct(private readonly MovimentosDoEstoque $movimentos, private readonly CompromissosDoEstoque $compromissos, private readonly MercadoriaPresa $presa) {}

    /**
     * @param  list<int>|null  $filiais
     * @return Collection<int, \stdClass> variation_id, location_id, produto, sku, ncm, unidade, local, saldo, custo, valor
     */
    public function naData(int $businessId, ?array $filiais, string $dia, string $busca = ''): Collection
    {
        $depois = $this->movimentos->consulta($businessId, $filiais)->where('dia', '>', $dia)
            ->groupBy('variation_id', 'location_id')->selectRaw('variation_id, location_id, SUM(qtd) as qtd');

        return $this->base($businessId, $filiais, $busca)
            ->leftJoinSub($depois, 'd', fn ($j) => $j->on('d.variation_id', '=', 's.variation_id')->on('d.location_id', '=', 's.location_id'))
            ->leftJoinSub($this->custoAte($businessId, $dia), 'c', fn ($j) => $j->on('c.variation_id', '=', 's.variation_id')->where('c.ordem', 1))
            ->leftJoinSub($this->lotes($businessId, $filiais, $dia), 'k', fn ($j) => $j->on('k.variation_id', '=', 's.variation_id')->on('k.location_id', '=', 's.location_id'))
            ->whereRaw('s.saldo - COALESCE(d.qtd, 0) <> 0')
            ->selectRaw($this->colunas().', CAST(s.saldo - COALESCE(d.qtd, 0) AS DECIMAL(22,4)) as saldo, '.self::CUSTO.' as custo,
                ROUND((s.saldo - COALESCE(d.qtd, 0)) * '.self::CUSTO.', 2) as valor')
            ->orderBy('produto')->orderBy('s.location_id')->get();
    }

    /**
     * Hoje, por produto e filial: previsto, giro e a situação (ruptura, vai_faltar, parado, excesso ou normal).
     *
     * @param  list<int>|null  $filiais
     * @return Collection<int, \stdClass>
     */
    public function situacao(int $businessId, ?array $filiais, string $busca = ''): Collection
    {
        $hoje = Carbon::today();
        $fora = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId);
        $desde = $hoje->copy()->subDays(self::JANELA)->toDateString();
        $giro = $this->movimentos->consulta($businessId, $filiais)->groupBy('variation_id', 'location_id')->selectRaw(
            "variation_id, location_id, SUM(IF(tipo IN ('sell','production_sell','sell_return') AND dia > ?, -qtd, 0)) as saiu,
             MAX(IF(tipo IN ('sell','production_sell'), dia, NULL)) as ultima_saida, MIN(IF(qtd > 0, dia, NULL)) as primeira_entrada", [$desde]);
        $bloqueadas = $this->presa->bloqueadas($businessId);
        $porLocal = fn (string $a) => fn ($j) => $j->on("$a.variation_id", '=', 's.variation_id')->on("$a.location_id", '=', 's.location_id');

        return $this->base($businessId, $filiais, $busca)
            ->leftJoinSub($giro, 'g', $porLocal('g'))->leftJoinSub($this->compromissos->aChegar($businessId, $filiais), 'a', $porLocal('a'))
            ->leftJoinSub($this->compromissos->prometido($businessId, $filiais), 'r', $porLocal('r'))->leftJoinSub($this->lotes($businessId, $filiais, $hoje->toDateString()), 'k', $porLocal('k'))
            ->leftJoinSub($this->custoAte($businessId, $hoje->toDateString()), 'c', fn ($j) => $j->on('c.variation_id', '=', 's.variation_id')->where('c.ordem', 1))
            ->whereRaw('(s.saldo <> 0 OR COALESCE(a.qtd, 0) > 0 OR COALESCE(r.qtd, 0) > 0 OR COALESCE(g.saiu, 0) > 0)')
            ->selectRaw($this->colunas().', s.saldo, COALESCE(r.qtd, 0) as prometido, COALESCE(a.qtd, 0) as a_chegar,
                CAST(s.saldo + COALESCE(a.qtd, 0) - COALESCE(r.qtd, 0) AS DECIMAL(22,4)) as previsto, COALESCE(g.saiu, 0) as saiu, g.ultima_saida, g.primeira_entrada,
                '.self::CUSTO.' as custo, ROUND(GREATEST(s.saldo, 0) * '.self::CUSTO.', 2) as valor')
            ->orderBy('produto')->orderBy('s.location_id')->get()
            ->map(function (\stdClass $l) use ($hoje, $desde, $bloqueadas): \stdClass {
                $l->bloqueado = $bloqueadas[$l->variation_id][$l->location_id] ?? 0.0;
                if ($l->bloqueado > 0) {
                    $l->previsto = round((float) $l->previsto - $l->bloqueado, 4);
                }
                $l->cobertura = $l->saldo > 0 && $l->saiu > 0 ? (int) floor((float) $l->saldo / ((float) $l->saiu / self::JANELA)) : null;
                $ultima = $l->ultima_saida ?? $l->primeira_entrada;
                $l->dias_parado = $ultima === null ? null : (int) Carbon::parse($ultima)->diffInDays($hoje);
                $l->situacao = match (true) {
                    $l->saldo <= 0 && ($l->saiu > 0 || $l->prometido > 0) => 'ruptura',
                    $l->previsto < 0 => 'vai_faltar',
                    $l->saldo > 0 && $l->saiu <= 0 && $ultima !== null && $ultima <= $desde => 'parado',
                    $l->cobertura !== null && $l->cobertura > self::EXCESSO => 'excesso',
                    default => 'normal',
                };

                return $l;
            })
            // US-ESTOQUE-020: o local que não vende conta no valor, mas não está parado, em excesso nem faltando.
            ->each(function (\stdClass $l) use ($fora): void {
                $l->situacao = in_array((int) $l->location_id, $fora, true) ? 'normal' : $l->situacao;
            });
    }

    /**
     * Os números do alto da tela, da lista inteira.
     *
     * @param  Collection<int, \stdClass>  $linhas  de `situacao()`
     * @return array{valor: float, giro: float|null, situacoes: array<string, array{itens: int, valor: float}>}
     */
    public function resumo(Collection $linhas): array
    {
        $valor = round((float) $linhas->sum('valor'), 2);
        $saiu = (float) $linhas->sum(fn ($l) => max(0.0, (float) $l->saiu) * (float) $l->custo);
        $situacoes = [];
        foreach (['ruptura', 'vai_faltar', 'parado', 'excesso', 'normal'] as $s) {
            $grupo = $linhas->where('situacao', $s);
            $situacoes[$s] = ['itens' => $grupo->count(), 'valor' => round((float) $grupo->sum('valor'), 2)];
        }

        return ['valor' => $valor, 'giro' => $valor > 0 ? round($saiu * 365 / self::JANELA / $valor, 1) : null, 'situacoes' => $situacoes];
    }

    /**
     * Saldo que merece ser olhado antes da contagem: negativo, diferente do próprio extrato, ou custo que mudou 5 vezes de uma entrada para a outra.
     *
     * @param  list<int>|null  $filiais
     * @return Collection<int, \stdClass>
     */
    public function estranhos(int $businessId, ?array $filiais): Collection
    {
        $extrato = $this->movimentos->consulta($businessId, $filiais)->groupBy('variation_id', 'location_id')->selectRaw('variation_id, location_id, SUM(qtd) as qtd');
        $saldos = $this->base($businessId, $filiais)
            ->leftJoinSub($extrato, 'e', fn ($j) => $j->on('e.variation_id', '=', 's.variation_id')->on('e.location_id', '=', 's.location_id'))
            ->whereRaw('(s.saldo < 0 OR s.saldo <> COALESCE(e.qtd, 0))')
            ->selectRaw($this->colunas().", s.saldo, COALESCE(e.qtd, 0) as esperado, IF(s.saldo <> COALESCE(e.qtd, 0), 'extrato', 'negativo') as motivo")->orderBy('produto')->get();
        $custos = $this->base($businessId, $filiais)
            ->joinSub($this->custoAte($businessId, Carbon::today()->toDateString()), 'c', fn ($j) => $j->on('c.variation_id', '=', 's.variation_id')->where('c.ordem', 1))
            ->whereRaw('c.anterior > 0 AND c.custo > 0 AND (c.custo >= c.anterior * 5 OR c.anterior >= c.custo * 5)')
            ->selectRaw($this->colunas().", c.custo as saldo, c.anterior as esperado, 'custo' as motivo")->orderBy('produto')->get()->unique('variation_id');

        return $saldos->concat($custos)->values();
    }

    /**
     * Fornecedores nos últimos 12 meses: prazo dos pedidos, devolução e preço. Nota de 0 a 10, para quem tem prazo medido:
     * prazo pesa 5, qualidade 3 e preço 2 (aumento médio de 10% por compra zera a parte do preço).
     *
     * @param  list<int>|null  $filiais
     * @return list<array<string, mixed>>
     */
    public function fornecedores(int $businessId, ?array $filiais): array
    {
        $hoje = Carbon::today()->toDateString();
        $desde = Carbon::today()->subYear()->toDateString();
        $doTipo = fn (string $tipo) => DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $businessId)->where('t.type', $tipo)->whereDate('t.transaction_date', '>=', $desde)
            ->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais));

        $entregas = $doTipo('purchase_order')->whereNotNull('t.delivery_date')->whereNull('t.pedido_encerrado_em')
            ->leftJoin('purchase_lines as r', 'r.purchase_order_line_id', '=', 'l.id')
            ->leftJoin('transactions as c', fn ($j) => $j->on('c.id', '=', 'r.transaction_id')->where('c.status', 'received'))
            ->groupBy('t.contact_id', 'l.id', 'l.quantity', 't.delivery_date')
            ->selectRaw('t.contact_id, DATE(t.delivery_date) as prometido, DATE(MAX(c.transaction_date)) as chegou, COALESCE(SUM(IF(c.id IS NULL, 0, r.quantity)), 0) >= l.quantity as completo')->get()
            ->map(fn ($e) => (object) ['contact_id' => $e->contact_id, 'prometido' => $e->prometido, 'fim' => $e->completo ? $e->chegou : $hoje, 'completo' => (bool) $e->completo])
            // Ainda dentro do prazo e sem chegar tudo: não conta nem a favor nem contra.
            ->filter(fn ($e) => $e->completo || $e->prometido < $hoje)->groupBy('contact_id');
        $qualidade = $doTipo('purchase')->where('t.status', 'received')->groupBy('t.contact_id')
            ->selectRaw('t.contact_id, COUNT(DISTINCT t.id) as compras, SUM(l.quantity) as qtd, SUM(l.quantity_returned) as devolvida')->get()->keyBy('contact_id');
        $precos = DB::query()->fromSub($doTipo('purchase')->where('t.status', 'received')->where('l.purchase_price', '>', 0)
            ->selectRaw('t.contact_id, l.purchase_price as preco, LAG(l.purchase_price) OVER (PARTITION BY t.contact_id, l.variation_id ORDER BY t.transaction_date, l.id) as antes'), 'p')
            ->whereNotNull('antes')->groupBy('contact_id')->selectRaw('contact_id, AVG(preco / antes - 1) * 100 as variacao')->pluck('variacao', 'contact_id');

        $ids = $entregas->keys()->merge($qualidade->keys())->unique();
        $nomes = DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $ids)->selectRaw("id, COALESCE(NULLIF(supplier_business_name, ''), name) as nome")->pluck('nome', 'id');
        $linhas = [];
        foreach ($nomes as $id => $nome) {
            $e = $entregas->get($id, collect());
            $noPrazo = $e->isEmpty() ? null : round($e->filter(fn ($x) => $x->fim <= $x->prometido)->count() / $e->count() * 100, 1);
            $atrasos = $e->filter(fn ($x) => $x->fim > $x->prometido);
            $q = $qualidade[$id] ?? null;
            $devolvido = $q === null || $q->qtd <= 0 ? null : round((float) $q->devolvida / (float) $q->qtd * 100, 1);
            $variacao = isset($precos[$id]) ? round((float) $precos[$id], 1) : null;
            $peso = 0;
            $soma = 0.0;
            foreach ([
                [5, $noPrazo === null ? null : $noPrazo / 10],
                [3, $devolvido === null ? null : 10 - $devolvido / 10],
                [2, $variacao === null ? null : 10 - min(10, max(0, $variacao))],
            ] as [$p, $parte]) {
                $peso += $parte === null ? 0 : $p;
                $soma += $p * (float) $parte;
            }
            $linhas[] = [
                'id' => (int) $id, 'nome' => (string) $nome, 'compras' => (int) ($q->compras ?? 0), 'no_prazo' => $noPrazo,
                'atraso_medio' => $atrasos->isEmpty() ? null : (int) round($atrasos->avg(fn ($x) => Carbon::parse($x->prometido)->diffInDays($x->fim))),
                'devolvido' => $devolvido, 'variacao_preco' => $variacao,
                // Sem prazo medido não há nota: só "não devolvi nada" daria 10 a quem ninguém avaliou.
                'nota' => $noPrazo === null ? null : round($soma / $peso, 1),
            ];
        }
        usort($linhas, fn ($a, $b) => [$b['nota'], $b['compras']] <=> [$a['nota'], $a['compras']]);

        return $linhas;
    }

    /** Pedidos com a data prometida vencida e mercadoria faltando. @param  list<int>|null  $filiais */
    public function pedidosAtrasados(int $businessId, ?array $filiais): int
    {
        return DB::table('transactions')->where('business_id', $businessId)->where('type', 'purchase_order')->whereIn('status', ['ordered', 'partial'])
            ->whereDate('delivery_date', '<', Carbon::today())->when($filiais !== null, fn ($q) => $q->whereIn('location_id', $filiais))->count();
    }

    /** @param  list<int>|null  $filiais */
    private function base(int $businessId, ?array $filiais, string $busca = ''): Builder
    {
        $saldos = DB::table('variation_location_details')->groupBy('variation_id', 'location_id')->selectRaw('variation_id, location_id, SUM(qty_available) as saldo');
        $busca = addcslashes(trim($busca), '%_\\');

        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->joinSub($saldos, 's', 's.variation_id', '=', 'v.id')->join('business_locations as f', 'f.id', '=', 's.location_id')
            ->where('p.business_id', $businessId)->where('f.business_id', $businessId)->where('p.enable_stock', 1)
            ->when($filiais !== null, fn ($q) => $q->whereIn('s.location_id', $filiais))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('p.name', 'like', "%$busca%")->orWhere('v.sub_sku', 'like', "$busca%")->orWhere('v.ean', $busca)));
    }

    private function colunas(): string
    {
        return "s.variation_id, s.location_id, p.id as product_id, IF(p.type = 'variable', CONCAT(p.name, ' ', v.name), p.name) as produto, v.sub_sku as sku, p.ncm, u.short_name as unidade, f.name as local";
    }

    /** Custo de cada entrada até o dia, da mais nova (ordem 1) para a mais velha, com o da entrada anterior ao lado. */
    private function custoAte(int $businessId, string $dia): Builder
    {
        return DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $businessId)
            ->where(fn ($q) => $q->where('t.type', 'opening_stock')->orWhere(fn ($w) => $w->whereIn('t.type', ['purchase', 'production_purchase'])->where('t.status', 'received')))
            ->whereDate('t.transaction_date', '<=', $dia)->where('l.purchase_price', '>', 0)
            ->selectRaw('l.variation_id, l.purchase_price + COALESCE(l.item_tax, 0) as custo,
                LEAD(l.purchase_price + COALESCE(l.item_tax, 0)) OVER (PARTITION BY l.variation_id ORDER BY t.transaction_date DESC, l.id DESC) as anterior,
                ROW_NUMBER() OVER (PARTITION BY l.variation_id ORDER BY t.transaction_date DESC, l.id DESC) as ordem');
    }

    /**
     * O que restava de cada lote no fim do dia, somado por produto e filial: quantidade e quanto custou. O valor do estoque é o
     * dos lotes que ainda estão lá, não o da última entrada: 100 a 10 e 1 a 30 valem 1.030, não 3.030.
     *
     * @param  list<int>|null  $filiais
     */
    private function lotes(int $businessId, ?array $filiais, string $dia): Builder
    {
        $voltou = DB::table('transactions as r')->where('r.business_id', $businessId)->where('r.type', 'sell_return')->whereNotNull('r.return_parent_id')
            ->groupBy('r.return_parent_id')->selectRaw('r.return_parent_id, DATE(MIN(r.transaction_date)) as dia');
        $usado = DB::table('transaction_sell_lines_purchase_lines as m')->join('purchase_lines as pl', 'pl.id', '=', 'm.purchase_line_id')
            ->join('transactions as pt', fn ($j) => $j->on('pt.id', '=', 'pl.transaction_id')->where('pt.business_id', $businessId))
            ->leftJoin('transaction_sell_lines as sl', 'sl.id', '=', 'm.sell_line_id')->leftJoin('stock_adjustment_lines as al', 'al.id', '=', 'm.stock_adjustment_line_id')
            ->join('transactions as t', 't.id', '=', DB::raw('COALESCE(sl.transaction_id, al.transaction_id)'))->whereDate('t.transaction_date', '<=', $dia)
            // O que o cliente devolveu depois do dia ainda estava com ele. A venda cancelada nunca contou como saída.
            ->leftJoinSub($voltou, 'v', 'v.return_parent_id', '=', 't.id')
            ->groupBy('m.purchase_line_id')->selectRaw("m.purchase_line_id, SUM(m.quantity - IF(v.dia > ? AND t.status <> 'cancelled', 0, m.qty_returned)) as qtd", [$dia]);
        $devolvido = DB::table('transactions as r')->where('r.business_id', $businessId)->where('r.type', 'purchase_return')->whereNotNull('r.return_parent_id')->whereDate('r.transaction_date', '<=', $dia)
            ->groupBy('r.return_parent_id')->selectRaw('r.return_parent_id');
        $resta = 'GREATEST(l.quantity - COALESCE(u.qtd, 0) - IF(d.return_parent_id IS NULL, 0, l.quantity_returned), 0)';

        return DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $businessId)
            ->leftJoinSub($usado, 'u', 'u.purchase_line_id', '=', 'l.id')->leftJoinSub($devolvido, 'd', 'd.return_parent_id', '=', 't.id')
            ->where(fn ($q) => $q->where('t.type', 'opening_stock')->orWhere(fn ($w) => $w->whereIn('t.type', ['purchase', 'production_purchase', 'purchase_transfer'])->where('t.status', 'received')))
            ->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais))->whereDate('t.transaction_date', '<=', $dia)
            ->groupBy('l.variation_id', 't.location_id')->selectRaw("l.variation_id, t.location_id, SUM({$resta}) as qtd, SUM({$resta} * (l.purchase_price + COALESCE(l.item_tax, 0))) as valor");
    }
}
