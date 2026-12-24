<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que voltou à cliente, para sair da base da comissão por valor recebido (chave
 * `comissao_desconta_devolucao`, UC-VLOJ-13 e 14). A venda paga conta 100; devolvida, tem de voltar a 0.
 *
 * O que sai, na data em que voltou (e não na da venda: comissão já paga não muda, o mês seguinte compensa):
 *  - reembolso em dinheiro, Pix ou estorno no cartão, lançado na devolução;
 *  - vale-troca e crédito. Não saiu dinheiro, mas a loja já deve aquele valor em mercadoria. Quando o vale
 *    paga outra venda, ele entra como recebido dela: sem tirar aqui, os mesmos 100 pagariam comissão 2 vezes;
 *  - parcela a pagar da devolução, só quando o Financeiro paga em dinheiro. Antes disso nada voltou, e a que
 *    é compensada com uma venda em aberto nunca foi recebida, então não há o que descontar.
 *
 * "Cobrar normalmente" não devolve nada e fica fora. Só lê. Tier 0: empresa explícita.
 */
final class ReembolsoNaComissao
{
    /** Pagamentos da devolução que não são valor entregue à cliente: parcela a pagar e "cobrar normalmente". */
    private const SEM_ENTREGA = ['PD-DV-%', 'CN-DV-%'];

    /**
     * Devolvido por vendedora no período.
     *
     * @param  callable(Builder): mixed  $filtro  filtros da venda, no alias `t` (loja)
     * @param  int|null  $vendedora  só a parte dela
     * @return Collection<int|string, float> vendedora => valor
     */
    public function porVendedora(int $businessId, ?string $de, ?string $ate, callable $filtro, ?int $vendedora = null): Collection
    {
        $soma = $this->naDevolucao($businessId, $de, $ate, $filtro, $vendedora);
        foreach ($this->pagoPeloFinanceiro($businessId, $de, $ate, $filtro, $vendedora) as $quem => $valor) {
            $soma[$quem] = round(($soma[$quem] ?? 0) + $valor, 4);
        }

        return $soma;
    }

    private function naDevolucao(int $businessId, ?string $de, ?string $ate, callable $filtro, ?int $vendedora): Collection
    {
        $q = DB::table('transactions as sr')
            ->join('transactions as t', 't.id', '=', 'sr.return_parent_id')
            ->join('transaction_payments as p', 'p.transaction_id', '=', 'sr.id')
            ->where('sr.type', 'sell_return')->where('sr.status', 'final');
        foreach (self::SEM_ENTREGA as $prefixo) {
            $q->where(fn ($w) => $w->whereNull('p.transaction_no')->orWhere('p.transaction_no', 'not like', $prefixo));
        }

        return $this->somar($q, 'p.amount', 'p.paid_on', $businessId, $de, $ate, $filtro, $vendedora);
    }

    private function pagoPeloFinanceiro(int $businessId, ?string $de, ?string $ate, callable $filtro, ?int $vendedora): Collection
    {
        if (! Schema::hasTable('fin_titulo_baixas') || ! Schema::hasTable('devolucao_ocorrencias')) {
            return collect();
        }
        // `devolucao_venda:{ocorrência}` (com escolha) e `devolucao_venda_sr:{devolução}[_vN]` (sem escolha).
        $id = "SUBSTRING_INDEX(SUBSTRING_INDEX(ft.origem_chave, ':', -1), '_v', 1)";
        $q = DB::table('fin_titulo_baixas as b')
            ->join('fin_titulos as ft', fn ($j) => $j->on('ft.id', '=', 'b.titulo_id')->on('ft.business_id', '=', 'b.business_id'))
            ->leftJoin('devolucao_ocorrencias as o', fn ($j) => $j->whereRaw("ft.origem_chave LIKE 'devolucao\\_venda:%'")
                ->whereRaw("o.id = {$id}")->on('o.business_id', '=', 'b.business_id'))
            ->leftJoin('transactions as sr', fn ($j) => $j->whereRaw("ft.origem_chave LIKE 'devolucao\\_venda\\_sr:%'")
                ->whereRaw("sr.id = {$id}")->on('sr.business_id', '=', 'b.business_id'))
            ->join('transactions as t', fn ($j) => $j->whereRaw('t.id = COALESCE(o.origem_transaction_id, sr.return_parent_id)'))
            ->where('b.business_id', $businessId)->where('ft.tipo', 'pagar')
            ->where('ft.origem_chave', 'like', 'devolucao\\_venda%')
            ->where(fn ($w) => $w->whereNull('b.meio_pagamento')->orWhereNotIn('b.meio_pagamento', PagamentoDaVendaPeloFinanceiro::MEIOS_SEM_DINHEIRO));

        return $this->somar($q, 'b.valor_baixa', 'b.data_baixa', $businessId, $de, $ate, $filtro, $vendedora);
    }

    private function somar(Builder $q, string $valor, string $data, int $businessId, ?string $de, ?string $ate, callable $filtro, ?int $vendedora): Collection
    {
        $divisao = VendaDividida::juntar($q, $businessId);
        $q->where('t.business_id', $businessId)->where('t.type', 'sell')->where('t.status', 'final');
        if (! empty($de) && ! empty($ate)) {
            $q->whereBetween(DB::raw("date({$data})"), [$de, $ate]);
        }
        $filtro($q);

        return $q->when($vendedora !== null, fn ($w) => $w->whereRaw("{$divisao['vendedora']} = ?", [$vendedora]))
            ->groupByRaw($divisao['vendedora'])->selectRaw("{$divisao['vendedora']} AS vendedora, SUM({$valor} * {$divisao['peso']}) AS total")
            ->pluck('total', 'vendedora')->map(fn ($v) => (float) $v);
    }
}
