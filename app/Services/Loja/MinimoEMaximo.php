<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mínimo e máximo de cada tamanho e cor em cada loja (chave `minimo_maximo`) e a reposição sugerida.
 *
 * REGRA: posição = saldo − reservado + o que já vem (transferência, compra, pedido e requisição em aberto). Se a posição
 * é menor ou igual ao mínimo, repõe até o máximo. Quem não tem mínimo e máximo gravado fica de fora.
 * De onde vem: da loja escolhida (o centro), ou da loja com mais sobra; o que não der para transferir vira compra.
 * Sobra de quem manda: o saldo livre menos o máximo dela, ou, no centro e em loja sem máximo, menos o que ela vende em 30 dias
 * (o centro com mínimo gravado fica com o mínimo).
 *
 * Só sugere: a transferência nasce pendente e a compra nasce como requisição, pelas rotas que já existem.
 * Não substitui o estoque mínimo do produto (`alert_quantity`), que segue valendo para o aviso e o pedido automático.
 */
final class MinimoEMaximo
{
    public const DIAS = 30;

    public function __construct(private readonly SaldosDaRede $saldos, private readonly Remanejamento $remanejamento) {}

    /**
     * A grade de um produto para editar: uma linha por variação, uma coluna por loja.
     *
     * @param  array<int, string>  $lojas
     */
    public function grade(int $biz, array $lojas, int $produto): ?array
    {
        $rede = $this->saldos->ler($biz, array_keys($lojas), self::DIAS, fn ($q) => $q->where('p.id', $produto));
        if ($rede === []) {
            return null;
        }
        $regras = $this->regras($biz, array_keys($lojas), array_keys($rede));
        $linhas = [];
        foreach ($rede as $variacao => $peca) {
            $celulas = [];
            foreach ($peca['lojas'] as $loja => $x) {
                $r = $regras[$variacao][$loja] ?? null;
                $celulas[$loja] = ['minimo' => $r['minimo'] ?? null, 'maximo' => $r['maximo'] ?? null, 'saldo' => $x['saldo'], 'vendeu' => $x['vendeu']];
            }
            $linhas[] = ['variation_id' => $variacao, 'grade' => $peca['grade'] === '' ? 'Única' : $peca['grade'], 'ordem' => TamanhoECor::separar($peca['grade']), 'lojas' => (object) $celulas];
        }
        usort($linhas, fn ($a, $b) => [$a['ordem'][1], TamanhoECor::ordem($a['ordem'][0])] <=> [$b['ordem'][1], TamanhoECor::ordem($b['ordem'][0])]);

        return ['produto' => ['id' => $produto, 'nome' => reset($rede)['nome']], 'linhas' => array_map(fn ($l) => array_diff_key($l, ['ordem' => 1]), $linhas)];
    }

    /** @return list<array{id: int, nome: string, sku: string, definidos: int}> produtos para escolher; com regra gravada primeiro */
    public function produtos(int $biz, string $busca): array
    {
        $like = '%'.addcslashes(trim($busca), '%_\\').'%';

        return DB::table('products as p')->where('p.business_id', $biz)->whereNull('p.deleted_at')->where('p.is_inactive', 0)
            ->where('p.enable_stock', 1)->whereIn('p.type', ['single', 'variable'])
            ->when(trim($busca) !== '', fn ($q) => $q->where(fn ($x) => $x->where('p.name', 'like', $like)->orWhere('p.sku', 'like', $like)))
            ->select(['p.id', 'p.name', 'p.sku'])
            ->selectSub(DB::table('loja_minimo_maximo as r')->selectRaw('COUNT(*)')->where('r.business_id', $biz)->whereColumn('r.product_id', 'p.id'), 'definidos')
            ->orderByDesc('definidos')->orderBy('p.name')->limit(30)->get()
            ->map(fn ($p) => ['id' => (int) $p->id, 'nome' => (string) $p->name, 'sku' => (string) $p->sku, 'definidos' => (int) $p->definidos])->all();
    }

    /**
     * Grava as células mexidas; mínimo e máximo vazios apagam a regra daquela loja. Tudo ou nada.
     *
     * @param  list<int>  $lojas  as do usuário
     * @param  list<array{location_id: int, variation_id: int, minimo: ?float, maximo: ?float}>  $celulas
     */
    public function gravar(int $biz, int $usuario, array $lojas, array $celulas): int
    {
        $produtos = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)
            ->whereNull('v.deleted_at')->whereIn('v.id', array_column($celulas, 'variation_id'))->pluck('v.product_id', 'v.id');
        foreach ($celulas as $c) {
            if (! in_array((int) $c['location_id'], $lojas, true) || ! $produtos->has($c['variation_id'])) {
                throw ValidationException::withMessages(['celulas' => 'Loja ou peça que você não pode mexer.']);
            }
            if (($c['minimo'] === null) !== ($c['maximo'] === null)) {
                throw ValidationException::withMessages(['celulas' => 'Preencha o mínimo e o máximo, ou deixe os dois vazios.']);
            }
            if ($c['maximo'] !== null && ((float) $c['maximo'] <= 0 || (float) $c['minimo'] > (float) $c['maximo'])) {
                throw ValidationException::withMessages(['celulas' => 'O máximo tem de ser maior que zero e não pode ser menor que o mínimo.']);
            }
        }

        return DB::transaction(function () use ($biz, $usuario, $celulas, $produtos) {
            foreach ($celulas as $c) {
                $chave = ['business_id' => $biz, 'location_id' => (int) $c['location_id'], 'variation_id' => (int) $c['variation_id']];
                if ($c['maximo'] === null) {
                    DB::table('loja_minimo_maximo')->where($chave)->delete();

                    continue;
                }
                DB::table('loja_minimo_maximo')->upsert([$chave + ['product_id' => (int) $produtos[$c['variation_id']], 'minimo' => $c['minimo'], 'maximo' => $c['maximo'],
                    'alterado_por' => $usuario, 'created_at' => now(), 'updated_at' => now()]], array_keys($chave), ['minimo', 'maximo', 'alterado_por', 'updated_at']);
            }

            return count($celulas);
        });
    }

    /**
     * @param  array<int, string>  $lojas
     * @param  int|null  $centro  loja que abastece as outras; nulo = a loja com mais sobra
     * @return array{transferencias: list<array>, compras: list<array{loja: array{id: int, nome: string}, pecas: float|int, linhas: list<array>}>}
     */
    public function sugerir(int $biz, array $lojas, ?int $centro, bool $soComprar = false): array
    {
        $lojas = array_diff_key($lojas, array_flip(app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($biz))); // US-ESTOQUE-020
        $ids = array_keys($lojas);
        $comRegra = DB::table('loja_minimo_maximo')->select('variation_id')->where('business_id', $biz)->whereIn('location_id', $ids);
        $rede = $this->saldos->ler($biz, $ids, self::DIAS, fn ($q) => $q->whereIn('v.id', $comRegra));
        $regras = $this->regras($biz, $ids, array_keys($rede));
        $comprando = $this->comprando($biz, $ids, array_keys($rede));

        $pares = [];
        $compras = [];
        foreach ($rede as $variacao => $peca) {
            $precisa = [];
            $sobra = [];
            foreach ($peca['lojas'] as $loja => $x) {
                $r = $regras[$variacao][$loja] ?? null;
                $posicao = round($x['livre'] + $x['chegando'] + ($comprando["{$loja}:{$variacao}"] ?? 0.0), 4);
                if ($r !== null && $posicao <= $r['minimo'] && $r['maximo'] > $posicao) {
                    $precisa[$loja] = ['falta' => round($r['maximo'] - $posicao, 4), 'posicao' => $posicao] + $r;
                }
                $guarda = $loja === $centro ? ($r['minimo'] ?? max(0.0, $x['vendeu'])) : ($r['maximo'] ?? max(0.0, $x['vendeu']));
                if (! $soComprar && ($centro === null || $loja === $centro) && $x['livre'] > $guarda) {
                    $sobra[$loja] = round($x['livre'] - $guarda, 4);
                }
            }
            uasort($precisa, fn ($a, $b) => $b['falta'] <=> $a['falta']);
            foreach ($precisa as $destino => $p) {
                $falta = $p['falta'];
                arsort($sobra);
                foreach ($sobra as $origem => $tem) {
                    if ($falta <= 0) {
                        break;
                    }
                    if ($origem === $destino || $tem <= 0) {
                        continue;
                    }
                    $qtd = min($falta, $tem);
                    $pares["{$origem}:{$destino}"][] = $this->remanejamento->linha($variacao, $peca, $qtd) + [
                        'saldo_origem' => $peca['lojas'][$origem]['saldo'], 'vendeu_origem' => $peca['lojas'][$origem]['vendeu'], 'vendeu_destino' => $peca['lojas'][$destino]['vendeu'],
                    ];
                    $falta = round($falta - $qtd, 4);
                    $sobra[$origem] = round($tem - $qtd, 4);
                }
                if ($falta > 0) {
                    $compras[$destino][] = $this->remanejamento->linha($variacao, $peca, $falta) + ['posicao' => $p['posicao'], 'minimo' => $p['minimo'], 'maximo' => $p['maximo']];
                }
            }
        }

        return [
            'transferencias' => $this->remanejamento->transferencias($pares, $lojas),
            'compras' => array_map(fn ($loja, $linhas) => ['loja' => ['id' => $loja, 'nome' => $lojas[$loja]],
                'pecas' => array_sum(array_column($linhas, 'quantidade')), 'linhas' => $linhas], array_keys($compras), array_values($compras)),
        ];
    }

    /** @return array<int, array<int, array{minimo: float, maximo: float}>> variação => loja => regra */
    private function regras(int $biz, array $lojas, array $variacoes): array
    {
        $saida = [];
        foreach (array_chunk($variacoes, 1000) as $lote) {
            foreach (DB::table('loja_minimo_maximo')->where('business_id', $biz)->whereIn('location_id', $lojas)->whereIn('variation_id', $lote)->get() as $r) {
                $saida[(int) $r->variation_id][(int) $r->location_id] = ['minimo' => (float) $r->minimo, 'maximo' => (float) $r->maximo];
            }
        }

        return $saida;
    }

    /** Compra que ainda não chegou, pedido e requisição em aberto: clicar duas vezes não pede duas vezes. @return array<string, float> "loja:variação" */
    public function comprando(int $biz, array $lojas, array $variacoes): array
    {
        $saida = [];
        $emAberto = [
            [['purchase'], ['ordered', 'pending'], 'l.quantity - l.quantity_returned'],
            [['purchase_order', 'purchase_requisition'], ['ordered', 'partial'], 'GREATEST(l.quantity - l.po_quantity_purchased, 0)'],
        ];
        foreach (array_chunk($variacoes, 1000) as $lote) {
            foreach ($emAberto as [$tipos, $situacoes, $conta]) {
                foreach (DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)
                    ->whereIn('t.location_id', $lojas)->whereIn('t.type', $tipos)->whereIn('t.status', $situacoes)->whereIn('l.variation_id', $lote)
                    ->groupBy('t.location_id', 'l.variation_id')->get(['t.location_id as loja', 'l.variation_id as v', DB::raw("SUM({$conta}) as q")]) as $r) {
                    $saida["{$r->loja}:{$r->v}"] = ($saida["{$r->loja}:{$r->v}"] ?? 0.0) + (float) $r->q;
                }
            }
        }

        return $saida;
    }
}
