<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Category;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Mais vendidas e encalhadas, por tamanho e cor (P65), e as peças que vestem diferente do tamanho (IA-G03). Só lê.
 *
 *  - encalhada: tem saldo, não vendeu no período e já estava na loja antes de ele começar (a primeira entrada é mais
 *    velha que o período). Peça que chegou ontem não é encalhe;
 *  - giro por tamanho e cor: vendido ÷ (vendido + saldo de agora), para o tamanho que vende muito e o que sobra
 *    aparecerem lado a lado.
 */
final class MaisVendidas
{
    public const REGRA = 'mais_vendidas_por_tamanho';

    public const VESTE = 'veste_diferente';

    private const LIMITE = 100;

    /** Trocas entre tamanhos da mesma peça para apontar, e a parte delas que vai para o mesmo lado. */
    private const TROCAS_MINIMAS = 3;

    private const MESMO_LADO = 70.0;

    public function __construct(private readonly VendasDasPecas $vendas) {}

    /**
     * @param  list<int>  $lojas
     * @return array{vendidas: list<array>, encalhadas: list<array>, tamanhos: list<array>, cores: list<array>, totais: array{pecas: float, valor: float, parado: float|null, parado_pecas: float}, outras: array{pecas: float, valor: float}|null}
     */
    public function montar(int $biz, array $lojas, CarbonInterface $de, CarbonInterface $ate, ?int $categoria, bool $verCusto): array
    {
        $quais = $categoria === null ? null : fn ($q) => $q->where(fn ($x) => $x->where('p.category_id', $categoria)->orWhere('p.sub_category_id', $categoria));
        $vendeu = $this->vendas->porPeca($biz, $lojas, $de, $ate, $quais);
        $fichas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereNull('p.deleted_at')->whereNull('v.deleted_at')
            ->where('p.enable_stock', 1)->whereIn('p.type', ['single', 'variable'])->when($quais !== null, $quais ?? fn ($q) => $q)
            ->leftJoinSub(DB::table('variation_location_details')->whereIn('location_id', $lojas)->groupBy('variation_id')->selectRaw('variation_id, SUM(qty_available) as saldo'), 's', 's.variation_id', '=', 'v.id')
            ->where(fn ($q) => $q->whereIn('v.id', array_keys($vendeu) ?: [0])->orWhere('s.saldo', '>', 0))
            ->get(['v.id', 'v.name as grade', 'v.sub_sku', 'v.dpp_inc_tax', 'p.name', 's.saldo']);
        $entrou = $this->primeiraEntrada($biz, $lojas, $fichas->filter(fn ($f) => ! isset($vendeu[(int) $f->id]))->pluck('id')->all());

        $vendidas = $encalhadas = $tamanhos = $cores = [];
        $parado = $paradoPecas = 0.0;
        foreach ($fichas as $f) {
            [$tamanho, $cor] = TamanhoECor::separar((string) $f->grade);
            $v = $vendeu[(int) $f->id] ?? ['pecas' => 0.0, 'valor' => 0.0];
            $saldo = round((float) $f->saldo, 4);
            $linha = ['variation_id' => (int) $f->id, 'peca' => (string) $f->name, 'tamanho' => $tamanho, 'cor' => $cor, 'sku' => (string) $f->sub_sku, 'pecas' => $v['pecas'], 'valor' => $v['valor'], 'saldo' => $saldo];
            if ($v['pecas'] > 0) {
                $vendidas[] = $linha;
            } elseif ($saldo > 0 && isset($entrou[(int) $f->id]) && $entrou[(int) $f->id] < $de->toDateString()) {
                $custo = round($saldo * (float) $f->dpp_inc_tax, 2);
                $encalhadas[] = $linha + ['desde' => $entrou[(int) $f->id], 'custo' => $verCusto ? $custo : null];
                $parado += $custo;
                $paradoPecas += $saldo;
            }
            foreach ([[&$tamanhos, $tamanho], [&$cores, $cor]] as [&$lista, $nome]) {
                if ($nome === '') {
                    continue;
                }
                $chave = mb_strtoupper($nome);
                $lista[$chave] ??= ['nome' => $nome, 'pecas' => 0.0, 'valor' => 0.0, 'saldo' => 0.0]; // @phpstan-ignore nullCoalesce.offset (a lista vem por referência)
                $lista[$chave]['pecas'] += $v['pecas'];
                $lista[$chave]['valor'] += $v['valor'];
                $lista[$chave]['saldo'] += max(0.0, $saldo);
            }
            unset($lista);
        }
        usort($vendidas, fn ($a, $b) => [$b['pecas'], $b['valor'], $a['peca']] <=> [$a['pecas'], $a['valor'], $b['peca']]);
        usort($encalhadas, fn ($a, $b) => [$b['custo'] ?? $b['saldo'], $a['desde']] <=> [$a['custo'] ?? $a['saldo'], $b['desde']]);
        uksort($tamanhos, fn ($a, $b) => TamanhoECor::ordem((string) $a) <=> TamanhoECor::ordem((string) $b));
        uasort($cores, fn ($a, $b) => $b['pecas'] <=> $a['pecas']);

        // UC-VLOJ-807: o que vendeu e não tem linha (serviço, item sem controle de estoque, cadastro apagado, depois da linha 100)
        // vai numa linha só, para a tabela somar o total de cima.
        $vendidas = array_slice($vendidas, 0, self::LIMITE);
        $resto = fn (string $campo, int $casas): float => round(array_sum(array_column($vendeu, $campo)) - array_sum(array_column($vendidas, $campo)), $casas);
        $outras = ['pecas' => $resto('pecas', 4), 'valor' => $resto('valor', 2)];

        return [
            'vendidas' => $vendidas, 'outras' => array_filter($outras, fn (float $n) => $n !== 0.0) === [] ? null : $outras, 'encalhadas' => array_slice($encalhadas, 0, self::LIMITE),
            'tamanhos' => $this->comParte($tamanhos), 'cores' => $this->comParte($cores),
            'totais' => ['pecas' => round(array_sum(array_column($vendeu, 'pecas')), 4), 'valor' => round(array_sum(array_column($vendeu, 'valor')), 2),
                'parado' => $verCusto ? round($parado, 2) : null, 'parado_pecas' => round($paradoPecas, 4)],
        ];
    }

    /**
     * Peças em que a cliente devolveu um tamanho e levou outro da mesma peça até 30 dias depois, quase sempre para o mesmo
     * lado. Subiu de tamanho = a peça veste pequeno. Cliente do balcão não entra: não dá para saber que é a mesma pessoa.
     *
     * @param  list<int>  $lojas
     * @return list<array{peca: string, trocas: int, maior: int, menor: int, diz: string}>
     */
    public function vesteDiferente(int $biz, array $lojas, CarbonInterface $de, CarbonInterface $ate): array
    {
        $trocas = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')->join('contacts as c', 'c.id', '=', 't.contact_id')
            ->join('transactions as t2', fn ($j) => $j->on('t2.contact_id', '=', 't.contact_id')->on('t2.business_id', '=', 't.business_id'))
            ->join('transaction_sell_lines as l2', fn ($j) => $j->on('l2.transaction_id', '=', 't2.id')->on('l2.product_id', '=', 'l.product_id'))
            ->join('variations as v2', 'v2.id', '=', 'l2.variation_id')
            ->where('t.business_id', $biz)->where('p.business_id', $biz)->whereIn('t.location_id', $lojas)->where('t.type', 'sell')->where('t.status', 'final')->where('c.is_default', 0)
            ->whereBetween('t.transaction_date', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])->where('l.quantity_returned', '>', 0)
            ->where('t2.type', 'sell')->where('t2.status', 'final')->whereColumn('t2.transaction_date', '>', 't.transaction_date')
            ->whereRaw('t2.transaction_date <= DATE_ADD(t.transaction_date, INTERVAL 30 DAY)')->whereColumn('l2.variation_id', '<>', 'l.variation_id')->whereRaw('l2.quantity > l2.quantity_returned')
            ->orderBy('l.id')->orderBy('t2.transaction_date')->get(['l.id', 'p.id as produto', 'p.name', 'v.name as era', 'v2.name as virou']);
        $pecas = [];
        foreach ($trocas->unique('id') as $t) { // uma linha devolvida conta uma troca só
            [$era] = TamanhoECor::separar((string) $t->era);
            [$virou] = TamanhoECor::separar((string) $t->virou);
            $lado = TamanhoECor::ordem($virou) <=> TamanhoECor::ordem($era);
            if ($era === '' || $virou === '' || $lado === 0) {
                continue; // trocou a cor
            }
            $pecas[(int) $t->produto] ??= ['peca' => (string) $t->name, 'maior' => 0, 'menor' => 0];
            $pecas[(int) $t->produto][$lado > 0 ? 'maior' : 'menor']++;
        }
        $saida = [];
        foreach ($pecas as $p) {
            $total = $p['maior'] + $p['menor'];
            if ($total >= self::TROCAS_MINIMAS && max($p['maior'], $p['menor']) / $total * 100 >= self::MESMO_LADO) {
                $saida[] = $p + ['trocas' => $total, 'diz' => $p['maior'] > $p['menor'] ? 'Veste pequeno: ofereça um tamanho acima.' : 'Veste grande: ofereça um tamanho abaixo.'];
            }
        }
        usort($saida, fn ($a, $b) => $b['trocas'] <=> $a['trocas']);

        return $saida;
    }

    /** @return array<int, string> categorias da empresa, para o filtro */
    public function categorias(int $biz): array
    {
        return Category::query()->where('business_id', $biz)->where('category_type', 'product')->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** @return array<int, string> variação => dia da primeira entrada (compra, estoque inicial ou transferência recebida) */
    private function primeiraEntrada(int $biz, array $lojas, array $variacoes): array
    {
        $saida = [];
        foreach (array_chunk($variacoes, 1000) as $lote) {
            foreach (DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)->whereIn('t.location_id', $lojas)
                ->whereIn('t.type', ['purchase', 'opening_stock', 'purchase_transfer'])->where('t.status', 'received')->whereIn('l.variation_id', $lote)
                ->groupBy('l.variation_id')->get(['l.variation_id as v', DB::raw('MIN('.ChegadaDaPeca::DIA.') as dia')]) as $r) {
                $saida[(int) $r->v] = (string) $r->dia;
            }
        }

        return $saida;
    }

    /** @return list<array{nome: string, pecas: float, valor: float, saldo: float, parte: float, giro: float|null}> */
    private function comParte(array $lista): array
    {
        $total = array_sum(array_column($lista, 'pecas'));

        return array_values(array_map(fn ($l) => ['nome' => $l['nome'], 'pecas' => round($l['pecas'], 4), 'valor' => round($l['valor'], 2), 'saldo' => round($l['saldo'], 4),
            'parte' => $total > 0 ? round($l['pecas'] / $total * 100, 1) : 0.0,
            'giro' => $l['pecas'] + $l['saldo'] > 0 ? round($l['pecas'] / ($l['pecas'] + $l['saldo']) * 100, 1) : null], $lista));
    }
}
