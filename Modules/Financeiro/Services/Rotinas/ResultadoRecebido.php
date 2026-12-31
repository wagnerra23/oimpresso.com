<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\Transaction;
use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\AgrupamentoDeTitulos;
use Modules\Financeiro\Services\DevolucaoSemEscolhaAPagar;
use Modules\Financeiro\Services\ParcelaDeDevolucaoAPagar;
use Modules\Financeiro\Services\Recursos\PagasSemConta;

/**
 * O mesmo mês pelas duas contas (US-FIN-101): vendido e gasto (pela competência) e recebido e pago (pela data do dinheiro),
 * por conta do plano. A venda paga entra nas duas, com ou sem a regra D2 (`PagasSemConta`). A conta que recebeu uma renegociação ou um agrupamento é aberta nas contas que entraram nele.
 */
final class ResultadoRecebido extends Consulta
{
    public function chave(): string
    {
        return 'resultado_recebido';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'mes', 'rotulo' => 'Mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->format('Y-m')]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        return $this->doMes($biz, (string) ($d['mes'] ?? ''));
    }

    /** O quadro do mês. Também lido pelo portal do contador. @return array{colunas: list<string>, linhas: list<list<string>>, resumo: list<array{0: string, 1: string}>, avisos: list<string>} */
    public function doMes(int $biz, string $escolhido): array
    {
        [$mes, $de, $ate] = self::mesInteiro(['mes' => $escolhido]);
        $sinal = "IF(t.tipo = 'receber', 1, -1)";
        $chave = AgrupamentoDeTitulos::PREFIXO_CHAVE.'%';
        $vendido = DB::table('fin_titulos as t')->where('t.business_id', $biz)->where('t.competencia_mes', $mes)->where('t.status', '!=', 'cancelado')->whereNull('t.deleted_at')
            ->where(fn ($q) => $q->whereNull('t.origem_chave')->orWhere('t.origem_chave', 'not like', $chave))->groupBy('t.plano_conta_id')
            ->selectRaw("t.plano_conta_id, SUM(t.valor_total * {$sinal}) AS soma")->pluck('soma', 'plano_conta_id')->map(fn ($v) => self::centavos($v))->all();
        $recebido = $this->dinheiro($biz, $de, $ate)->where(fn ($q) => $q->whereNull('t.origem_chave')->orWhere('t.origem_chave', 'not like', $chave))->groupBy('t.plano_conta_id')
            ->selectRaw('t.plano_conta_id, SUM((b.valor_baixa + b.juros + b.multa - b.desconto) * '.$sinal.') AS soma')->pluck('soma', 'plano_conta_id')->map(fn ($v) => self::centavos($v))->all();
        // A despesa paga em Despesas não vira baixa: o dinheiro dela está no pagamento, e a conta do plano, no título.
        $emDespesas = DB::table('transaction_payments as p')->join('transactions as x', 'x.id', '=', 'p.transaction_id')
            ->leftJoin('fin_titulos as t', fn ($j) => $j->on('t.origem_id', '=', 'x.id')->on('t.business_id', '=', 'x.business_id')->where('t.origem', 'despesa')->whereNull('t.parcela_numero')->whereNull('t.deleted_at'))
            ->where('x.business_id', $biz)->where('p.business_id', $biz)->where('x.type', 'expense')->whereBetween('p.paid_on', [$de.' 00:00:00', $ate.' 23:59:59'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulo_baixas as b')->whereColumn('b.transaction_payment_id', 'p.id')->whereColumn('b.business_id', 'p.business_id'))
            ->groupBy('t.plano_conta_id')->selectRaw('t.plano_conta_id, SUM(IF(p.is_return = 1, p.amount, -p.amount)) AS soma')->pluck('soma', 'plano_conta_id')->map(fn ($v) => self::centavos($v))->all();
        foreach ($emDespesas as $plano => $c) {
            $recebido[$plano] = ($recebido[$plano] ?? 0) + $c;
        }
        foreach ($this->dosGrupos($biz, $de, $ate, $chave) as $plano => $c) {
            $recebido[$plano] = ($recebido[$plano] ?? 0) + $c;
        }
        // Venda e compra pagas que ficaram sem conta viva: entram nas duas colunas, pelo mês delas e pelo dia do dinheiro (US-FIN-115).
        $pagas = app(PagasSemConta::class);
        $foraDaDre = 0;
        foreach ($pagas->vendido($biz, $mes) as $plano => $c) {
            $vendido[$plano] = ($vendido[$plano] ?? 0) + $c;
            $foraDaDre += $c;
        }
        foreach ($pagas->recebido($biz, $de, $ate) as $plano => $c) {
            $recebido[$plano] = ($recebido[$plano] ?? 0) + $c;
        }
        $planos = DB::table('fin_planos_conta')->where('business_id', $biz)->whereIn('id', array_filter([...array_keys($vendido), ...array_keys($recebido)]))->orderBy('codigo')->get(['id', 'codigo', 'nome', 'tipo']);
        if (isset($vendido[0]) || isset($recebido[0])) {
            $planos->push((object) ['id' => 0, 'codigo' => '', 'nome' => 'Vendas e compras pagas (a classificar)', 'tipo' => 'receita']);
        }
        $doResultado = $planos->whereIn('tipo', ['receita', 'despesa', 'custo']);
        $soma = fn (array $v) => $doResultado->sum(fn ($p) => $v[$p->id] ?? 0);

        return $this->quadro(['Conta', 'Vendido ou gasto', 'Recebido ou pago'], $doResultado->map(fn ($p) => [trim("{$p->codigo} {$p->nome}"), self::reais($vendido[$p->id] ?? 0), self::reais($recebido[$p->id] ?? 0)])->values()->all(),
            [['Resultado pelo vendido', self::reais($soma($vendido))], ['Resultado pelo recebido', self::reais($soma($recebido))]],
            ['Empréstimo, aplicação e imposto retido não entram: são dinheiro que muda de lugar.', ...($foraDaDre === 0 ? [] : ['O vendido daqui conta '.self::reais($foraDaDre).' de vendas menos compras já pagas que a DRE do mês não mostra.']),
                ...(($devolvido = $this->devolvidoSemDesconto($biz, $de, $ate)) === 0 ? [] : ['O vendido não desconta '.self::reais($devolvido).' devolvidos de vendas do mês. É o caso do que virou reembolso, crédito, vale ou cobrança normal.'])]);
    }

    /**
     * O devolvido de vendas do mês que o vendido não desconta, com a D2 ligada ou desligada. "Abater", "parcela" e a devolução sem
     * escolha geram uma conta a pagar, e ela desconta; reembolso, crédito, vale e "cobrar" cancelam essa conta ou não a criam. Centavos.
     */
    private function devolvidoSemDesconto(int $biz, string $de, string $ate): int
    {
        $devolucoes = DB::table('transactions as d')->join('transactions as x', fn ($j) => $j->on('x.id', '=', 'd.return_parent_id')->on('x.business_id', '=', 'd.business_id'))
            ->where('d.business_id', $biz)->where('d.type', 'sell_return')->whereNull('d.cancelled_at')
            ->where('x.type', 'sell')->where('x.status', 'final')->whereNull('x.cancelled_at')->whereBetween('x.transaction_date', [$de.' 00:00:00', $ate.' 23:59:59'])
            ->where(fn ($q) => Transaction::filtrarSemBonificacao($q, 'x.sub_type'))->get(['d.id', 'x.id as venda', 'd.final_total']);
        if ($devolucoes->isEmpty()) {
            return 0;
        }
        $ocorrencias = DB::table('devolucao_ocorrencias')->where('business_id', $biz)->whereIn('origem_transaction_id', $devolucoes->pluck('venda'))->pluck('id');
        $aPagar = DB::table('fin_titulos')->where('business_id', $biz)->where('tipo', 'pagar')->where('status', '!=', 'cancelado')->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereIn('origem_chave', $ocorrencias->map(fn ($id) => ParcelaDeDevolucaoAPagar::chave((int) $id)))
                // A chave da devolução sem escolha pode trazer a versão no fim: "devolucao_venda_sr:12_v2".
                ->orWhere(fn ($q) => $q->where('origem_chave', 'like', addcslashes(DevolucaoSemEscolhaAPagar::PREFIXO, '_').'%')
                    ->whereIn(DB::raw("SUBSTRING_INDEX(SUBSTRING_INDEX(origem_chave, ':', -1), '_v', 1)"), $devolucoes->pluck('id')->map(fn ($id) => (string) $id))))->sum('valor_total');

        return max(0, $devolucoes->sum(fn ($d) => self::centavos($d->final_total)) - self::centavos($aPagar));
    }

    /** @return array<int, int> plano => centavos recebidos pelos agrupamentos, na proporção das contas de cada um */
    private function dosGrupos(int $biz, string $de, string $ate, string $chave): array
    {
        $saida = [];
        $porGrupo = $this->dinheiro($biz, $de, $ate)->where('t.origem_chave', 'like', $chave)->groupBy('t.origem_chave', 't.tipo')->selectRaw('t.origem_chave, t.tipo, '.self::DINHEIRO.' AS soma')->get();
        foreach ($porGrupo as $g) {
            $itens = DB::table('fin_titulo_agrupamento_itens as i')->join('fin_titulos as t', 't.id', '=', 'i.titulo_id')->where('i.business_id', $biz)
                ->where('i.agrupamento_id', (int) substr($g->origem_chave, strlen(AgrupamentoDeTitulos::PREFIXO_CHAVE)))->where('i.tipo', $g->tipo)->orderBy('i.id')->get(['t.plano_conta_id', 'i.valor']);
            $total = $itens->sum(fn ($i) => self::centavos($i->valor));
            $resta = $dinheiro = self::centavos($g->soma);
            foreach ($itens as $n => $i) {
                $parte = $n === $itens->count() - 1 ? $resta : (int) round($dinheiro * self::centavos($i->valor) / max(1, $total));
                $resta -= $parte;
                $saida[(int) $i->plano_conta_id] = ($saida[(int) $i->plano_conta_id] ?? 0) + $parte * ($g->tipo === 'receber' ? 1 : -1);
            }
        }

        return $saida;
    }
}
