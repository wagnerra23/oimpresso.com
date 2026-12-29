<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Balcao\VendaPerdida;
use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** O que os clientes pediram e a loja não tinha, nos últimos 30 dias: quanto se perdeu, o que comprar e se depois vendeu. */
final class PedidosQueFaltaram extends Assunto
{
    public function __construct(private readonly MovimentoInterno $movimento) {}

    public function regra(): string
    {
        return VendaPerdida::REGRA;
    }

    public function titulo(): string
    {
        return 'Vendas perdidas';
    }

    public function explica(): string
    {
        return 'O que o cliente pediu e não havia, nos últimos 30 dias, do mais pedido para o menos. O mesmo cliente pedindo a mesma peça no mês conta uma vez.';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase.create';
    }

    public function colunas(): array
    {
        return ['peca' => ['O que pediram', 'texto'], 'filial' => ['Filial', 'texto'], 'pedidos' => ['Pedidos', 'qtd'], 'quantidade' => ['Peças que faltaram', 'qtd'], 'venda' => ['Venda perdida', 'dinheiro'], 'margem' => ['Margem perdida', 'custo'],
            'vendeu' => ['Vendeu depois', 'qtd'], 'recuperado' => ['Margem recuperada', 'custo'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['requisitar' => ['rotulo' => 'Pedir compra', 'confirma' => 'Cria uma requisição de compra aberta.', 'campos' => ['quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $grupos = $this->perdidas($c)->groupBy(fn (\stdClass $x) => $x->location_id.'-'.($x->variation_id ?? 'd'.substr(sha1(mb_strtolower((string) $x->descricao)), 0, 12)));
        $vendeu = $this->vendidasDepois($c);

        return $grupos->map(function (Collection $g, string $id) use ($vendeu) {
            $qtd = (float) $g->sum('quantidade');
            $margem = $g->sum(fn (\stdClass $x) => $x->custo === null ? 0 : $x->quantidade * ($x->preco - $x->custo));
            $depois = (float) ($vendeu[$id] ?? 0);
            $semPedido = (float) $g->whereNull('requisicao_id')->sum('quantidade');
            $primeira = $g->first();

            return ['id' => $id, 'peca' => $primeira->peca ?? $primeira->descricao, 'filial' => $primeira->filial, 'pedidos' => $g->count(), 'quantidade' => round($qtd, 4),
                'venda' => round($g->sum(fn (\stdClass $x) => $x->quantidade * (float) $x->preco), 2), 'margem' => round($margem, 2), 'vendeu' => round($depois, 4),
                'recuperado' => round(min($depois, $qtd) * ($qtd > 0 ? $margem / $qtd : 0), 2),
                'situacao' => match (true) {
                    $primeira->variation_id === null => ['Fora do cadastro', 'neutral'], $semPedido > 0 => ['Falta pedir', 'warning'], $depois > 0 => ['Vendeu depois', 'success'], default => ['Compra pedida', 'neutral'],
                },
                'acoes' => $semPedido > 0 && $primeira->variation_id !== null && (int) $primeira->enable_stock === 1 ? ['requisitar'] : [], 'valores' => ['requisitar' => ['quantidade' => round($semPedido, 4)]]];
        })->sortBy([['pedidos', 'desc'], ['quantidade', 'desc']])->values();
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        [$filial, $peca] = array_pad(array_map('intval', explode('-', $id)), 2, 0);
        $c->podeFilial($filial) || $this->recusar('Esta filial não é sua.');
        $abertos = DB::table('vendas_perdidas')->where('business_id', $c->empresa)->where('location_id', $filial)->where('variation_id', $peca)->whereNull('requisicao_id')
            ->where('created_at', '>=', now()->subDays(VendaPerdida::DIAS))->lockForUpdate()->pluck('id');
        if ($abertos->isEmpty()) {
            $this->recusar('A compra desta peça já foi pedida. Atualize a tela.');
        }
        $r = $this->movimento->requisicao($c->empresa, $filial, [['variation_id' => $peca, 'quantidade' => $d['quantidade']]], 'Clientes pediram e não havia', (int) $c->usuario->id);
        DB::table('vendas_perdidas')->whereIn('id', $abertos)->update(['requisicao_id' => $r->id, 'updated_at' => now()]);

        return "Requisição {$r->ref_no} criada.";
    }

    /** @return Collection<int, \stdClass> */
    private function perdidas(Contexto $c): Collection
    {
        return DB::table('vendas_perdidas as x')->join('business_locations as f', 'f.id', '=', 'x.location_id')->leftJoin('variations as v', 'v.id', '=', 'x.variation_id')
            ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'v.product_id')->where('p.business_id', $c->empresa))
            ->where('x.business_id', $c->empresa)->where('x.created_at', '>=', now()->subDays(VendaPerdida::DIAS))->when($c->filiais !== null, fn ($q) => $q->whereIn('x.location_id', $c->filiais))
            ->orderBy('x.id')->limit(5000)->selectRaw('x.*, f.name as filial, p.enable_stock, '.Listas::produto().' as peca')->get();
    }

    /** Quanto se vendeu de cada peça na filial depois do primeiro pedido perdido. @return Collection<string, mixed> "filial-variação" => quantidade */
    private function vendidasDepois(Contexto $c): Collection
    {
        $primeira = DB::table('vendas_perdidas')->where('business_id', $c->empresa)->whereNotNull('variation_id')->where('created_at', '>=', now()->subDays(VendaPerdida::DIAS))
            ->groupBy('location_id', 'variation_id')->selectRaw('location_id, variation_id, MIN(created_at) as desde');

        return DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')
            ->joinSub($primeira, 'x', fn ($j) => $j->on('x.location_id', '=', 't.location_id')->on('x.variation_id', '=', 'l.variation_id')->on('l.created_at', '>=', 'x.desde'))
            ->where('t.business_id', $c->empresa)->where('t.type', 'sell')->where('t.status', 'final')->where('t.transaction_date', '>=', now()->subDays(VendaPerdida::DIAS + 1))
            ->groupBy('t.location_id', 'l.variation_id')->selectRaw("CONCAT(t.location_id, '-', l.variation_id) as chave, SUM(l.quantity - l.quantity_returned) as q")->pluck('q', 'chave');
    }
}
