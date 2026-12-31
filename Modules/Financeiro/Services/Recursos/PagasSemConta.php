<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\Transaction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\ContaAClassificar;
use Modules\Financeiro\Services\RetencaoNfseTituloService;

/**
 * Venda e compra já pagas que não têm conta viva no Financeiro (US-FIN-115). Só leitura.
 *
 * Sem a regra D2 (ADR 0482) ligada na empresa, pagar a venda em Vendas cancela a conta dela, e a venda paga na hora nem
 * chega a ter uma. Quem soma só `fin_titulos` perde a venda no dia em que ela é paga. Aqui ela é lida da operação, pelo
 * mês dela, e o que o fechamento do caixa já contou sai, para o mesmo dinheiro não entrar duas vezes.
 *
 * Com a D2 ligada a conta fica viva e quitada, e nada daqui aparece. Tier 0: a empresa vem de quem chama e filtra tudo.
 */
final class PagasSemConta
{
    /** Sinal do lado: venda soma, compra tira. */
    private const SINAL = "IF(x.type = 'sell', 1, -1)";

    /** Formas que não são dinheiro andando: vale e saldo do cliente, retenção da nota e desconto na folha. */
    private const SEM_DINHEIRO = ['advance', RetencaoNfseTituloService::METODO, \App\Services\Loja\CompraDaFuncionaria::METODO];

    /** @return array<int, int> conta do plano => centavos vendidos (compra, negativo) no mês, sem o que veio do caixa */
    public function vendido(int $biz, string $mes): array
    {
        $soma = [];
        $inicio = \Carbon\CarbonImmutable::parse($mes.'-01')->startOfDay();
        foreach ($this->operacoes($biz)->where('x.transaction_date', '>=', $inicio->toDateTimeString())->where('x.transaction_date', '<', $inicio->addMonth()->toDateTimeString())
            ->groupBy('x.type', 't.plano_conta_id')->selectRaw('x.type, t.plano_conta_id, SUM(x.final_total * '.self::SINAL.') AS soma')->get() as $l) {
            $this->somar($soma, $biz, $l);
        }
        // O fechamento do caixa lançado em Finanças › Caixa é uma conta só, no mês em que fechou: a parte destas operações sai dela.
        foreach ($this->operacoes($biz)->join('cash_register_transactions as c', 'c.transaction_id', '=', 'x.id')
            ->join('fin_titulos as cx', fn ($j) => $j->on('cx.origem_id', '=', 'c.cash_register_id')->on('cx.business_id', '=', 'x.business_id')->where('cx.origem', 'caixa')
                ->where('cx.status', '!=', 'cancelado')->whereNull('cx.deleted_at'))
            ->where('cx.competencia_mes', $mes)->where(fn ($q) => $q->whereNull('c.transaction_type')->orWhere('c.transaction_type', '!=', 'initial'))
            ->when(Schema::hasColumn('cash_register_transactions', 'sem_receita'), fn ($q) => $q->whereNull('c.sem_receita'))
            // Conta que ainda estava viva quando o caixa foi lançado ficou fora dele.
            ->where(fn ($q) => $q->whereNull('t.id')->orWhereColumn('t.updated_at', '<=', 'cx.created_at'))
            ->groupBy('x.type', 'cx.plano_conta_id')->selectRaw("x.type, cx.plano_conta_id, -1 * SUM(IF(c.type = 'credit', c.amount, -1 * c.amount)) AS soma")->get() as $l) {
            $this->somar($soma, $biz, $l);
        }

        return $soma;
    }

    /** @return array<int, int> conta do plano => centavos que entraram (ou saíram, negativo) e não têm baixa */
    public function recebido(int $biz, string $de, string $ate): array
    {
        $soma = [];
        foreach ($this->operacoes($biz)->join('transaction_payments as p', 'p.transaction_id', '=', 'x.id')->where('p.business_id', $biz)
            ->whereBetween('p.paid_on', [$de.' 00:00:00', $ate.' 23:59:59'])->whereNotIn('p.method', self::SEM_DINHEIRO)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulo_baixas as b')->whereColumn('b.transaction_payment_id', 'p.id')->whereColumn('b.business_id', 'p.business_id'))
            ->groupBy('x.type', 't.plano_conta_id')->selectRaw('x.type, t.plano_conta_id, SUM(IF(p.is_return = 1, -1 * p.amount, p.amount + COALESCE(p.acrescimo_multa, 0) + COALESCE(p.acrescimo_juros, 0)) * '.self::SINAL.') AS soma')->get() as $l) {
            $this->somar($soma, $biz, $l);
        }

        return $soma;
    }

    /**
     * As operações que o fechamento do caixa lançado já contou. Dar conta própria a elas faria a DRE contar a venda duas vezes.
     *
     * @param  list<int>  $ids  transactions
     * @return list<int>
     */
    public static function noCaixaLancado(int $biz, array $ids): array
    {
        return DB::table('cash_register_transactions as c')->join('cash_registers as r', 'r.id', '=', 'c.cash_register_id')
            ->join('fin_titulos as cx', fn ($j) => $j->on('cx.origem_id', '=', 'r.id')->on('cx.business_id', '=', 'r.business_id')->where('cx.origem', 'caixa')->where('cx.status', '!=', 'cancelado')->whereNull('cx.deleted_at'))
            ->where('r.business_id', $biz)->whereIn('c.transaction_id', $ids)->where(fn ($q) => $q->whereNull('c.transaction_type')->orWhere('c.transaction_type', '!=', 'initial'))
            ->distinct()->pluck('c.transaction_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @param array<int, int> $soma */
    private function somar(array &$soma, int $biz, object $l): void
    {
        $plano = (int) ($l->plano_conta_id ?? ContaAClassificar::existente($biz, $l->type === 'sell' ? ContaAClassificar::CODIGO_RECEITA : ContaAClassificar::CODIGO_DESPESA) ?? 0);
        $soma[$plano] = ($soma[$plano] ?? 0) + (int) round(((float) $l->soma) * 100);
    }

    /** O mesmo conjunto que a D2 traz de volta (`SimuladorRegrasDre::transacoesD2`): efetiva, paga, não desfeita, sem conta viva. */
    private function operacoes(int $biz): Builder
    {
        $origem = "IF(x.type = 'sell', 'venda', 'compra')";

        return DB::table('transactions as x')
            ->leftJoin('fin_titulos as t', fn ($j) => $j->on('t.origem_id', '=', 'x.id')->on('t.business_id', '=', 'x.business_id')->whereRaw("t.origem = {$origem}")->whereNull('t.parcela_numero')->whereNull('t.deleted_at'))
            ->where('x.business_id', $biz)->whereNull('x.cancelled_at')->where('x.payment_status', 'paid')
            ->where(fn ($q) => $q->where(fn ($v) => $v->where('x.type', 'sell')->where('x.status', 'final'))->orWhere(fn ($c) => $c->where('x.type', 'purchase')->where('x.status', 'received')))
            ->where(fn ($q) => Transaction::filtrarSemBonificacao($q, 'x.sub_type'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulos as v')->whereColumn('v.origem_id', 'x.id')->whereColumn('v.business_id', 'x.business_id')
                ->whereRaw("v.origem = {$origem}")->where('v.status', '!=', 'cancelado')->whereNull('v.deleted_at'));
    }
}
