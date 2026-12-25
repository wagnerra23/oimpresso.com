<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** O custo que o produto deveria ter, e quanto o mês gastou a mais ou a menos do que ele, na compra e na fabricação. */
final class CustoPadrao extends Assunto
{
    public function regra(): string
    {
        return 'custo_padrao';
    }

    public function titulo(): string
    {
        return 'Custo padrão';
    }

    public function explica(): string
    {
        return 'O custo que cada produto deveria ter e quanto o real passou dele nos últimos 30 dias.';
    }

    public function permissaoDeVer(): string
    {
        return 'view_purchase_price';
    }

    public function botao(): string
    {
        return 'Definir custo padrão';
    }

    public function campos(Contexto $c): array
    {
        return ['produto' => ['rotulo' => 'Produto', 'tipo' => 'produto'], 'custo' => ['rotulo' => 'Custo por unidade', 'tipo' => 'numero', 'minimo' => 0.0001], 'desde' => ['rotulo' => 'Vale desde', 'tipo' => 'data', 'inicial' => now()->startOfMonth()->toDateString()]];
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'desde' => ['Vale desde', 'data'], 'custo' => ['Padrão', 'custo'], 'real' => ['Real em 30 dias', 'custo'], 'quantidade' => ['Entrou', 'qtd'], 'variacao' => ['Variação', 'pct'], 'valor' => ['A mais ou a menos', 'dinheiro'],
            'situacao' => ['Situação', 'selo']];
    }

    public function numeros(Contexto $c): array
    {
        $l = collect($this->linhas($c));

        return [['rotulo' => 'Acima do padrão', 'valor' => $l->sum(fn ($x) => max(0, $x['valor'] ?? 0)), 'tipo' => 'dinheiro', 'nota' => 'em 30 dias'], ['rotulo' => 'Abaixo do padrão', 'valor' => -$l->sum(fn ($x) => min(0, $x['valor'] ?? 0)), 'tipo' => 'dinheiro', 'nota' => 'economia em 30 dias']];
    }

    public function linhas(Contexto $c): iterable
    {
        // Cada entrada é comparada com o padrão que valia no dia dela.
        $padrao = '(SELECT s.custo FROM estoque_custo_padrao s WHERE s.business_id = t.business_id AND s.variation_id = l.variation_id AND s.desde <= DATE(t.transaction_date) ORDER BY s.desde DESC LIMIT 1)';
        $entradas = DB::query()->fromSub(DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $c->empresa)->whereIn('t.type', ['purchase', 'production_purchase'])->where('t.status', 'received')
            ->where('t.transaction_date', '>=', now()->subDays(30)->startOfDay())->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->selectRaw("l.variation_id, l.quantity - l.quantity_returned as q, l.purchase_price_inc_tax as custo, {$padrao} as padrao"), 'e')->whereNotNull('e.padrao')->groupBy('e.variation_id')
            ->selectRaw('e.variation_id, SUM(q) as q, SUM(q * custo) as real_total, SUM(q * padrao) as padrao_total');

        return Listas::comProduto(DB::table('estoque_custo_padrao as x'), $c->empresa, 'x.variation_id')->where('x.business_id', $c->empresa)->leftJoinSub($entradas, 'r', 'r.variation_id', '=', 'x.variation_id')
            ->whereRaw('x.desde = (SELECT MAX(y.desde) FROM estoque_custo_padrao y WHERE y.business_id = x.business_id AND y.variation_id = x.variation_id AND y.desde <= ?)', [now()->toDateString()])->orderBy('p.name')
            ->selectRaw('x.*, r.q, r.real_total, r.padrao_total, '.Listas::produto().' as produto')->get()->map(function ($x) {
                $tem = (float) $x->q > 0;
                $variacao = $tem && $x->padrao_total > 0 ? ($x->real_total / $x->padrao_total - 1) * 100 : null;

                return ['id' => $x->id, 'produto' => $x->produto, 'desde' => $x->desde, 'custo' => (float) $x->custo, 'real' => $tem ? $x->real_total / $x->q : null, 'quantidade' => (float) $x->q, 'variacao' => $variacao, 'valor' => $tem ? round($x->real_total - $x->padrao_total, 2) : null,
                    'situacao' => match (true) {
                        $variacao === null => ['Sem entrada', 'neutral'], $variacao > 2 => ['Acima do padrão', 'destructive'], $variacao < -2 => ['Abaixo do padrão', 'success'], default => ['No padrão', 'success'],
                    }];
            })->sortByDesc(fn ($x) => abs($x['valor'] ?? 0))->values()->all();
    }

    public function gravar(Contexto $c, array $d): string
    {
        DB::table('estoque_custo_padrao')->updateOrInsert(['business_id' => $c->empresa, 'variation_id' => $d['produto'], 'desde' => $d['desde']], ['custo' => $d['custo'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Custo padrão gravado. O anterior continua valendo para as datas dele.';
    }
}
