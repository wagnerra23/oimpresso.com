<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Recebido e Pago só com dinheiro que andou (US-FIN-104). Agrupar não é receber, e a despesa paga na tela de Despesas,
 * que não vira baixa, também saiu do caixa. Desligada, os números seguem como sempre foram.
 */
final class SoDinheiro
{
    public const CHAVE = 'so_dinheiro';

    /**
     * Tira a perda e o desconto, como sempre; com a função ligada, tira também a compensação.
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function recebidas($query, int $businessId, string $coluna = 'meio_pagamento')
    {
        TituloBaixa::semPerda($query, $coluna);
        if (self::ligada($businessId)) {
            $query->where(fn ($q) => $q->whereNull($coluna)->orWhere($coluna, '!=', TituloBaixa::MEIO_COMPENSACAO));
        }

        return $query;
    }

    /**
     * O que a empresa recebeu sem dinheiro, trocando o que tinha a receber pelo que devia à mesma pessoa. Entra na base
     * do imposto pelo recebimento; o resto do agrupamento só conta quando a parcela dele for paga.
     */
    public static function trocado(int $businessId, string $de, string $ate): float
    {
        if (! self::ligada($businessId)) {
            return 0.0;
        }
        $soma = 0.0;
        DB::table('fin_titulo_agrupamento_itens as i')
            ->join('fin_titulo_agrupamentos as g', fn ($j) => $j->on('g.id', '=', 'i.agrupamento_id')->on('g.business_id', '=', 'i.business_id'))
            ->join('fin_titulo_baixas as b', fn ($j) => $j->on('b.id', '=', 'i.baixa_id')->on('b.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->whereNull('g.desfeito_em')->whereNull('i.estorno_baixa_id')->whereBetween('b.data_baixa', [$de, $ate])
            ->groupBy('i.agrupamento_id')
            ->selectRaw("SUM(IF(i.tipo = 'receber', i.valor, 0)) AS receber, SUM(IF(i.tipo = 'pagar', i.valor, 0)) AS pagar")->get()
            ->each(function ($g) use (&$soma): void {
                $soma += min((float) $g->receber, (float) $g->pagar);
            });

        return round($soma, 2);
    }

    /**
     * Pago na tela de Despesas. Sem datas, vale o filtro que já está em `$titulos`.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\Modules\Financeiro\Models\Titulo>|null  $titulos  os títulos que a pessoa vê; null = todos
     * @return array{valor: float, qtd: int}
     */
    public static function despesasPagas(int $businessId, ?string $de = null, ?string $ate = null, $titulos = null): array
    {
        if (! self::ligada($businessId)) {
            return ['valor' => 0.0, 'qtd' => 0];
        }
        $r = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')
            ->where('t.business_id', $businessId)->where('p.business_id', $businessId)->where('t.type', 'expense')
            ->when($de !== null, fn ($q) => $q->whereBetween('p.paid_on', [$de.' 00:00:00', $ate.' 23:59:59']))
            ->when($titulos !== null, fn ($q) => $q->whereIn('t.id', (clone $titulos)->where('tipo', 'pagar')->where('origem', 'despesa')
                ->where('status', '!=', 'cancelado')->select('origem_id')))
            ->selectRaw('COALESCE(SUM(IF(p.is_return = 1, -p.amount, p.amount)), 0) AS valor, COUNT(*) AS qtd')->first();

        return ['valor' => round((float) $r->valor, 2), 'qtd' => (int) $r->qtd];
    }

    /** @return array<string, float> dia => pago na tela de Despesas */
    public static function despesasPorDia(int $businessId, string $de, string $ate): array
    {
        if (! self::ligada($businessId)) {
            return [];
        }

        return DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')
            ->where('t.business_id', $businessId)->where('p.business_id', $businessId)->where('t.type', 'expense')
            ->whereBetween('p.paid_on', [$de.' 00:00:00', $ate.' 23:59:59'])->groupByRaw('DATE(p.paid_on)')
            ->selectRaw('DATE(p.paid_on) AS dia, SUM(IF(p.is_return = 1, -p.amount, p.amount)) AS valor')->pluck('valor', 'dia')->map(fn ($v) => (float) $v)->all();
    }

    private static function ligada(int $businessId): bool
    {
        return app(RecursosDoFinanceiro::class)->ligado($businessId, self::CHAVE);
    }
}
