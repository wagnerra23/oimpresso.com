<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que a empresa tem a receber e a pagar, e o que entrou e saiu, somando a venda, a compra, a despesa e a folha com o
 * que foi recebido, pago ou lançado direto no Financeiro. O saldo de cada conta é o de `PagamentoDaVendaPeloFinanceiro`,
 * o mesmo que a comissão e a cobrança usam: cada dinheiro conta uma vez.
 *
 * O título lançado direto no Financeiro não tem loja, como a mensalidade: só entra para quem vê todas.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class ContasDaEmpresa
{
    /** Títulos que já estão contados pela conta de origem deles. */
    private const COM_ORIGEM = ['venda', 'compra', 'despesa', 'folha', 'recurring'];

    /** Baixas que não são dinheiro: as que quitam sem ninguém pagar e o desconto concedido. */
    private const SEM_ENTRADA = [...PagamentoDaVendaPeloFinanceiro::MEIOS_SEM_DINHEIRO, 'desconto'];

    public function __construct(private readonly PagamentoDaVendaPeloFinanceiro $financeiro)
    {
    }

    /**
     * Em aberto agora nas contas destes tipos (`transactions.type`).
     *
     * @param list<string> $tipos
     * @param list<int>|null $lojas null = todas
     * @return array{total:float, atrasado:float}
     */
    public function emAberto(int $biz, array $tipos, CarbonImmutable $hoje, ?array $lojas): array
    {
        // Vencimento: data + prazo; sem prazo, a própria data.
        $vence = "DATE(CASE WHEN t.pay_term_type = 'months' THEN DATE_ADD(t.transaction_date, INTERVAL COALESCE(t.pay_term_number, 0) MONTH) ELSE DATE_ADD(t.transaction_date, INTERVAL COALESCE(t.pay_term_number, 0) DAY) END)";
        $pagoEm = fn (string $t) => "(SELECT COALESCE(SUM(IF(p.is_return = 1, -p.amount, p.amount)), 0) FROM transaction_payments p WHERE p.transaction_id = {$t}.id)";
        $devolvido = "(SELECT COALESCE(SUM(r.final_total - {$pagoEm('r')}), 0) FROM transactions r WHERE r.business_id = t.business_id AND r.return_parent_id = t.id AND r.type IN ('sell_return', 'purchase_return') AND r.status = 'final')";
        $contas = DB::table('transactions as t')->where('t.business_id', $biz)->whereIn('t.type', $tipos)->whereIn('t.status', ['final', 'received'])->whereIn('t.payment_status', ['due', 'partial'])
            ->whereRaw(\App\Transaction::sqlSemBonificacao('t.sub_type')) // presente não é dívida do cliente
            ->when($lojas !== null, fn ($q) => $q->whereIn('t.location_id', $lojas))
            ->selectRaw("t.id, {$vence} as vence, t.final_total as total, t.final_total - {$pagoEm('t')} - {$devolvido} as falta")->get();

        $soma = ['total' => 0, 'atrasado' => 0];
        foreach ($contas->chunk(1000) as $parte) {
            $falta = $parte->mapWithKeys(fn ($c) => [(int) $c->id => self::centavos($c->falta)])->all();
            $falta = $this->financeiro->saldos($biz, $falta, $parte->mapWithKeys(fn ($c) => [(int) $c->id => self::centavos($c->total)])->all());
            foreach ($this->nosTitulos($biz, $parte->pluck('id')->map(fn ($id) => (int) $id)->values()->all()) as $id => $aberto) {
                $falta[$id] = min($falta[$id], $aberto);
            }
            foreach ($parte as $c) {
                $valor = max(0, $falta[(int) $c->id]);
                $soma['total'] += $valor;
                $soma['atrasado'] += $c->vence < $hoje->toDateString() ? $valor : 0;
            }
        }

        return ['total' => $soma['total'] / 100, 'atrasado' => $soma['atrasado'] / 100];
    }

    /**
     * Em aberto nos títulos lançados direto no Financeiro, a parcela de um agrupamento inclusive (as contas agrupadas
     * já saíram do saldo delas).
     *
     * @return array{total:float, atrasado:float}
     */
    public function lancadoNoFinanceiro(int $biz, string $lado, CarbonImmutable $hoje): array
    {
        if (! $this->temFinanceiro()) {
            return ['total' => 0.0, 'atrasado' => 0.0];
        }
        $titulos = DB::table('fin_titulos')->where('business_id', $biz)->where('tipo', $lado)->whereNull('deleted_at')->whereIn('status', ['aberto', 'parcial'])->where('valor_aberto', '>', 0)
            ->whereNotIn('origem', self::COM_ORIGEM)->get(['id', 'titulo_pai_id', 'vencimento', 'valor_aberto']);
        $deConta = $this->pedacosDeConta($biz, $titulos->pluck('titulo_pai_id', 'id')->filter()->all());
        $titulos = $titulos->reject(fn ($t) => isset($deConta[$t->id]));
        $soma = fn ($ts) => $ts->sum(fn ($t) => self::centavos($t->valor_aberto)) / 100;

        return ['total' => (float) $soma($titulos), 'atrasado' => (float) $soma($titulos->filter(fn ($t) => substr((string) $t->vencimento, 0, 10) < $hoje->toDateString()))];
    }

    /**
     * Dinheiro que entrou (`receber`) ou saiu (`pagar`) no período: o pago nas próprias contas mais a baixa feita no
     * Financeiro que não nasceu de um pagamento delas.
     */
    public function movimento(int $biz, string $lado, CarbonImmutable $de, CarbonImmutable $ate): float
    {
        $tipos = $lado === 'receber' ? ['sell', 'purchase_return'] : ['purchase', 'expense', 'payroll', 'sell_return'];
        $nasContas = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('t.business_id', $biz)->whereIn('t.type', $tipos)
            ->whereBetween('p.paid_on', [$de->startOfDay(), $ate->endOfDay()])->sum(DB::raw('IF(p.is_return = 1, -p.amount, p.amount)'));
        $noFinanceiro = ! $this->temFinanceiro() ? 0 : DB::table('fin_titulo_baixas as b')->join('fin_titulos as f', fn ($j) => $j->on('f.id', '=', 'b.titulo_id')->on('f.business_id', '=', 'b.business_id'))
            ->where('b.business_id', $biz)->where('f.tipo', $lado)->where('f.status', '!=', 'cancelado')->whereNull('f.deleted_at')->whereNull('b.transaction_payment_id')
            ->where(fn ($q) => $q->whereNull('b.meio_pagamento')->orWhereNotIn('b.meio_pagamento', self::SEM_ENTRADA))->whereBetween('b.data_baixa', [$de->toDateString(), $ate->toDateString()])
            // O boleto do título também lança o pagamento na venda: contar a baixa dele somaria duas vezes.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('transaction_payments as p')->where('p.business_id', $biz)->whereRaw("p.transaction_no = CONCAT('PG-TIT-', b.cobranca_id)"))
            ->sum('b.valor_baixa');

        return round((float) $nasContas + (float) $noFinanceiro, 2);
    }

    /**
     * O que ainda está aberto nos títulos de cada conta e nos pedaços deles: a perda e a folha paga no Financeiro só
     * aparecem aqui.
     *
     * @param list<int> $contas
     * @return array<int, int> conta => centavos; conta sem título vivo não vem
     */
    private function nosTitulos(int $biz, array $contas): array
    {
        if ($contas === [] || ! $this->temFinanceiro()) {
            return [];
        }
        $vivos = fn () => DB::table('fin_titulos')->where('business_id', $biz)->whereNull('deleted_at')->where('status', '!=', 'cancelado');
        $titulos = $vivos()->whereIn('origem', ['venda', 'compra', 'despesa', 'folha'])->whereIn('origem_id', $contas)->get(['id', 'origem_id as conta', 'valor_aberto']);
        $aberto = [];
        $vistos = [];
        for ($nivel = 0; $nivel < 12 && $titulos->isNotEmpty(); $nivel++) {
            $contaDe = $titulos->pluck('conta', 'id')->all();
            foreach ($titulos as $t) {
                $aberto[(int) $t->conta] = ($aberto[(int) $t->conta] ?? 0) + self::centavos($t->valor_aberto);
            }
            $vistos = [...$vistos, ...array_keys($contaDe)];
            $titulos = $vivos()->whereIn('titulo_pai_id', array_keys($contaDe))->get(['id', 'titulo_pai_id', 'valor_aberto'])->whereNotIn('id', $vistos)
                ->map(fn ($t) => (object) ['id' => $t->id, 'conta' => $contaDe[$t->titulo_pai_id], 'valor_aberto' => $t->valor_aberto]);
        }

        return $aberto;
    }

    /**
     * Títulos que são pedaço de uma venda, compra, despesa ou folha (a baixa em partes divide o título): o saldo da
     * conta já os traz.
     *
     * @param array<int, int> $pais título => título de cima
     * @return array<int, true>
     */
    private function pedacosDeConta(int $biz, array $pais): array
    {
        $achados = [];
        for ($nivel = 0; $nivel < 12 && $pais !== []; $nivel++) {
            $acima = DB::table('fin_titulos')->where('business_id', $biz)->whereIn('id', array_unique($pais))->get(['id', 'origem', 'titulo_pai_id'])->keyBy('id');
            $proximo = [];
            foreach ($pais as $titulo => $pai) {
                $p = $acima[$pai] ?? null;
                if ($p !== null && in_array($p->origem, self::COM_ORIGEM, true)) {
                    $achados[$titulo] = true;
                } elseif ($p?->titulo_pai_id) {
                    $proximo[$titulo] = (int) $p->titulo_pai_id;
                }
            }
            $pais = $proximo;
        }

        return $achados;
    }

    private function temFinanceiro(): bool
    {
        return Schema::hasTable('fin_titulos') && Schema::hasTable('fin_titulo_baixas');
    }

    private static function centavos(mixed $v): int
    {
        return (int) round((float) $v * 100);
    }
}
