<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Transaction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pedido da loja virtual ou do marketplace que sai de uma loja física: retirada pela cliente (M34) ou envio (G08).
 * Chave `pedido_do_site_na_loja`, UC-VLOJ-415 a 419.
 *
 * O pedido já entrou como venda no local do canal. Aqui se escolhe a loja: a sugerida tem todas as peças e, entre as que
 * têm, a que fica com mais saldo. Só sugere; quem manda é a pessoa.
 */
final class PedidoDoSite
{
    private const DIAS = 30;

    public function __construct(private readonly SeparacaoDaLoja $separacao, private readonly SaldosDaRede $saldos) {}

    /**
     * Pedidos sem loja escolhida, do local do canal que a pessoa usa.
     *
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>>
     */
    public function semLoja(int $biz, array $lojas): array
    {
        $vendas = $this->consulta($biz)->whereIn('t.location_id', $lojas)->where('t.transaction_date', '>=', now()->subDays(self::DIAS))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('loja_separacoes as s')->whereColumn('s.transaction_id', 't.id')->where('s.situacao', '<>', 'cancelada'))
            ->where(fn ($q) => $q->whereNull('t.shipping_status')->orWhereNotIn('t.shipping_status', ['shipped', 'delivered', 'cancelled']))
            ->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->orderBy('t.id')->limit(50)
            ->get(['t.id', 't.invoice_no', 't.transaction_date', 't.location_id', 't.shipping_details', 't.shipping_address', 't.source', 'c.name as cliente']);
        $pecas = $this->pecas($vendas->pluck('id')->map(fn ($i) => (int) $i)->all());
        $nomes = $this->separacao->lojasDaEmpresa($biz);
        $variacoes = array_values(array_unique(array_merge([], ...array_map(fn (array $p) => array_column($p, 'variation_id'), array_values($pecas)))));
        $rede = $variacoes === [] ? [] : $this->saldos->ler($biz, array_keys($nomes), 1, fn ($q) => $q->whereIn('v.id', $variacoes));

        return $vendas->filter(fn (object $v) => ($pecas[(int) $v->id] ?? []) !== [])->map(fn (object $v) => [
            'id' => (int) $v->id, 'numero' => (string) $v->invoice_no, 'data' => substr((string) $v->transaction_date, 0, 10), 'cliente' => $v->cliente,
            'canal' => $v->source === 'mercado_livre' ? 'Mercado Livre' : 'Loja virtual', 'frete' => $v->shipping_details, 'endereco' => $v->shipping_address,
            'modo' => preg_match('/retira|pickup|pick-up/i', (string) $v->shipping_details) === 1 ? 'retirada' : 'entrega',
            'itens' => $pecas[(int) $v->id], 'lojas' => $this->ordenar($pecas[(int) $v->id], $rede, $nomes, (int) $v->location_id),
        ])->values()->all();
    }

    /** @param  list<int>  $lojas  as da pessoa */
    public function mandarParaLoja(int $biz, int $vendaId, int $loja, string $modo, array $lojas, int $userId): int
    {
        return DB::transaction(function () use ($biz, $vendaId, $loja, $modo, $lojas, $userId) {
            $venda = Transaction::query()->where('business_id', $biz)->where('type', 'sell')->where('status', 'final')->whereIn('location_id', $lojas)->lockForUpdate()->findOrFail($vendaId);
            abort_unless($this->consulta($biz)->where('t.id', $vendaId)->exists(), 404);
            if (DB::table('loja_separacoes')->where('business_id', $biz)->where('transaction_id', $vendaId)->where('situacao', '<>', 'cancelada')->exists()) {
                throw new LojaException('Este pedido já está com uma loja.');
            }
            $pecas = [];
            foreach ($this->pecas([$vendaId])[$vendaId] ?? [] as $p) {
                $pecas[$p['variation_id']] = ($pecas[$p['variation_id']] ?? 0.0) + $p['quantidade'];
            }
            if ($pecas === []) {
                throw new LojaException('Este pedido não tem peça com estoque para separar.');
            }
            $canal = (int) $venda->location_id;
            // Do próprio local do canal a venda já baixou: não há o que segurar nem conferir.
            $itens = $loja === $canal ? array_map(fn ($v, $q) => ['variation_id' => (int) $v, 'quantidade' => $q], array_keys($pecas), $pecas) : $this->separacao->conferirLivre($biz, $loja, $pecas);

            return $this->separacao->criar($biz, ['origem' => 'site', 'transaction_id' => $vendaId, 'loja_sai' => $loja, 'loja_vendeu' => $canal, 'contact_id' => $venda->contact_id,
                'modo' => $modo, 'endereco' => $modo === 'entrega' ? (mb_substr((string) $venda->getAttribute('shipping_address'), 0, 300) ?: null) : null, 'created_by' => $userId], $itens);
        });
    }

    /**
     * @param  list<array{variation_id: int, quantidade: float}>  $pecas
     * @param  array<int, array{lojas: array<int, array{saldo: float, livre: float}>}>  $rede
     * @param  array<int, string>  $nomes
     * @return list<array{id: int, nome: string, tem_tudo: bool, sobra: float}> a sugerida primeiro
     */
    private function ordenar(array $pecas, array $rede, array $nomes, int $canal): array
    {
        $lojas = [];
        foreach ($nomes as $id => $nome) {
            $sobra = null;
            foreach ($pecas as $p) {
                $livre = $rede[$p['variation_id']]['lojas'][$id]['livre'] ?? 0.0;
                // O local do canal já baixou esta venda; sem ela, o que sobra é o saldo de agora.
                $resta = $id === $canal ? $livre : $livre - $p['quantidade'];
                $sobra = $sobra === null ? $resta : min($sobra, $resta);
            }
            $lojas[] = ['id' => $id, 'nome' => $nome, 'tem_tudo' => (float) $sobra >= 0, 'sobra' => round((float) $sobra, 4)];
        }
        usort($lojas, fn ($a, $b) => [$b['tem_tudo'], $b['sobra'], $a['nome']] <=> [$a['tem_tudo'], $a['sobra'], $b['nome']]);

        return $lojas;
    }

    /** Vendas que vieram do site ou do marketplace, no apelido `t`. */
    public function consulta(int $biz): Builder
    {
        $mkt = Schema::hasTable('mkt_orders');

        return DB::table('transactions as t')->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')
            ->where(fn ($q) => $q->whereNotNull('t.woocommerce_order_id')
                ->when($mkt, fn ($w) => $w->orWhereExists(fn ($s) => $s->select(DB::raw(1))->from('mkt_orders as m')->whereColumn('m.transaction_id', 't.id')->where('m.business_id', $biz))));
    }

    /**
     * @param  list<int>  $vendas
     * @return array<int, list<array{variation_id: int, quantidade: float, produto: string, grade: string, sku: string}>> só o que controla estoque
     */
    private function pecas(array $vendas): array
    {
        $saida = [];
        foreach (DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->whereIn('l.transaction_id', $vendas)->where('p.enable_stock', 1)->where('p.type', '<>', 'combo')->whereRaw('l.quantity > l.quantity_returned')->orderBy('l.id')
            ->get(['l.transaction_id', 'l.variation_id', DB::raw('l.quantity - l.quantity_returned as q'), 'p.name', 'p.type', 'v.name as grade', 'v.sub_sku']) as $l) {
            $saida[(int) $l->transaction_id][] = ['variation_id' => (int) $l->variation_id, 'quantidade' => (float) $l->q, 'produto' => (string) $l->name,
                'grade' => $l->type === 'variable' ? (string) $l->grade : '', 'sku' => (string) $l->sub_sku];
        }

        return $saida;
    }
}
