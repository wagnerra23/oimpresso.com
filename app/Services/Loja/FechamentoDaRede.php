<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\FinanceiroDaDevolucao;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * O dia de todas as lojas numa tela, com o que falta resolver em cada uma (caso M11, chave `fechamento_da_rede`,
 * UC-VLOJ-420 a 422).
 *
 * Pendências: caixa aberto, caixa que fechou com diferença, transferência no caminho, falta sem destino, peça a separar e
 * venda sem receber. Fechar o dia é uma assinatura: guarda quanto a loja tinha vendido e quem conferiu, e não mexe em
 * caixa, venda nem estoque. Venda lançada, cancelada ou devolvida depois aparece como mudança.
 *
 *   vendido  = vendas finalizadas do dia − devoluções lançadas no dia, a mesma conta do Resumo e do Comparar (UC-VLOJ-742);
 *   recebido = pagamentos dessas vendas + o que delas foi recebido só em Lançamentos (UC-VLOJ-822) − o que voltou à cliente nas devoluções do dia, em dinheiro ou em crédito (o crédito conta
 *              como recebido na venda em que ela o gasta). Devolução que só abate conta a receber não devolve nada.
 *
 * Tier 0: empresa e lojas sempre recebidas.
 */
final class FechamentoDaRede
{
    public const CHAVE = 'fechamento_da_rede';

    private const EPS = 0.005;

    /**
     * @param  array<int, string>  $lojas  id => nome, as da pessoa
     * @return list<array<string, mixed>>
     */
    public function doDia(int $biz, Carbon $dia, array $lojas): array
    {
        $ids = array_keys($lojas);
        $inicio = $dia->copy()->startOfDay();
        $fim = $dia->copy()->endOfDay();
        $doDia = fn (string $tipo) => DB::table('transactions as t')->where('t.business_id', $biz)->where('t.type', $tipo)->whereIn('t.location_id', $ids)
            ->whereBetween('t.transaction_date', [$inicio, $fim])->when($tipo === 'sell', fn ($q) => $q->where('t.status', 'final'), fn ($q) => $q->where('t.status', '<>', 'cancelled'))->groupBy('t.location_id');
        $vendas = $doDia('sell')->selectRaw('t.location_id, COUNT(*) as n, SUM(t.final_total) as total')->get()->keyBy('location_id');
        $devolvido = $doDia('sell_return')->selectRaw('t.location_id, SUM(t.final_total) as total')->pluck('total', 'location_id');
        $pendencias = $this->pendencias($biz, $ids, $inicio, $fim);
        $recebido = $doDia('sell')->join('transaction_payments as p', 'p.transaction_id', '=', 't.id')
            ->selectRaw('t.location_id, SUM(IF(p.is_return = 1, -1 * p.amount, p.amount)) as total')->pluck('total', 'location_id');
        // Recebida na tela do Financeiro, a venda não ganha pagamento. A mesma regra do Caixa do dia, que não conta duas vezes a que tem os dois.
        $emLancamentos = array_map(fn (int $loja): float => app(PagamentoDaVendaPeloFinanceiro::class)->recebidoSoNoFinanceiro($biz, DB::table('transactions')->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')->where('transactions.location_id', $loja)->whereBetween('transactions.transaction_date', [$inicio, $fim])), array_combine($ids, $ids));
        $soAbate = array_map(fn (string $opcao) => FinanceiroDaDevolucao::PREFIXOS[$opcao].'%', [DevolucaoOcorrencia::FIN_PARCELA, DevolucaoOcorrencia::FIN_COBRAR]);
        $voltou = $doDia('sell_return')->join('transaction_payments as p', 'p.transaction_id', '=', 't.id')
            ->whereRaw("NOT (p.method = 'other' AND (COALESCE(p.transaction_no, '') LIKE ? OR COALESCE(p.transaction_no, '') LIKE ?))", $soAbate)
            ->selectRaw('t.location_id, SUM(IF(p.is_return = 1, -1 * p.amount, p.amount)) as total')->pluck('total', 'location_id');
        $fechados = DB::table('loja_fechamentos as f')->leftJoin('users as u', 'u.id', '=', 'f.fechado_por')->where('f.business_id', $biz)->where('f.dia', $dia->toDateString())
            ->whereIn('f.location_id', $ids)->get(['f.*', 'u.first_name'])->keyBy('location_id');

        $saida = [];
        foreach ($lojas as $id => $nome) {
            $voltaram = round((float) ($devolvido[$id] ?? 0), 2);
            $v = ['vendas' => (int) ($vendas[$id]->n ?? 0), 'total' => round((float) ($vendas[$id]->total ?? 0) - $voltaram, 2)];
            $f = $fechados[$id] ?? null;
            $entrou = round((float) ($recebido[$id] ?? 0) + $emLancamentos[$id] - (float) ($voltou[$id] ?? 0), 2);
            $saida[] = ['id' => $id, 'loja' => $nome, 'vendas' => $v['vendas'], 'total' => $v['total'], 'devolvido' => $voltaram,
                'recebido' => $entrou,
                'devolvido_sem_dinheiro' => max(0.0, round($voltaram - (float) ($voltou[$id] ?? 0), 2)), // abatida ou acertada à parte: por isso vendido − recebido não é o que falta
                'pendencias' => $pendencias[$id] ?? [],
                'fechado' => $f === null ? null : ['quem' => $f->first_name, 'quando' => (string) $f->updated_at, 'observacao' => $f->observacao, 'total' => round((float) $f->total, 2),
                    'mudou' => (int) $f->vendas !== $v['vendas'] || abs((float) $f->total - $v['total']) > self::EPS
                        || count($pendencias[$id] ?? []) > (int) $f->pendencias
                        || ($f->recebido !== null && $entrou < (float) $f->recebido - self::EPS)]]; // recebimento excluído depois da assinatura; o que entra depois é o prazo sendo pago
        }

        return $saida;
    }

    /** Assina o dia da loja. Com pendência, pede a explicação. Assinar de novo atualiza. */
    public function fechar(int $biz, int $loja, string $nome, Carbon $dia, ?string $observacao, int $userId): void
    {
        if ($dia->isAfter(Carbon::today())) {
            throw new LojaException('Este dia ainda não chegou.');
        }
        $linha = $this->doDia($biz, $dia, [$loja => $nome])[0];
        if ($linha['pendencias'] !== [] && trim((string) $observacao) === '') {
            throw new LojaException('A loja ainda tem pendência. Resolva ou escreva o motivo para fechar assim mesmo.');
        }
        $chave = ['business_id' => $biz, 'location_id' => $loja, 'dia' => $dia->toDateString()];
        $dados = ['vendas' => $linha['vendas'], 'total' => $linha['total'], 'recebido' => $linha['recebido'], 'pendencias' => count($linha['pendencias']), 'observacao' => $observacao, 'fechado_por' => $userId, 'updated_at' => now()];
        if (DB::table('loja_fechamentos')->where($chave)->update($dados) === 0) {
            DB::table('loja_fechamentos')->insertOrIgnore($chave + $dados + ['created_at' => now()]);
        }
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<array{tipo: string, texto: string, valor: ?float, link: ?string}>>
     */
    private function pendencias(int $biz, array $ids, Carbon $inicio, Carbon $fim): array
    {
        $p = [];
        $soma = [];
        $por = function (int $loja, string $tipo, string $texto, ?float $valor, ?string $link) use (&$p): void {
            $p[$loja][] = ['tipo' => $tipo, 'texto' => $texto, 'valor' => $valor, 'link' => $link];
        };
        // Caixa aberto é pendência até fechar, seja de que dia for; o do dia seguinte ainda não é deste.
        foreach (DB::table('cash_registers as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->where('c.business_id', $biz)->whereIn('c.location_id', $ids)
            ->where('c.status', 'open')->where('c.created_at', '<=', $fim)->orderBy('c.created_at')->get(['c.location_id', 'c.created_at', 'u.first_name']) as $c) {
            $por((int) $c->location_id, 'caixa_aberto', sprintf('Caixa de %s aberto desde %s', $c->first_name ?? 'alguém', Carbon::parse($c->created_at)->format('d/m H:i')), null, null);
        }
        foreach (DB::table('cash_registers as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->leftJoin('cash_register_transactions as m', 'm.cash_register_id', '=', 'c.id')
            ->where('c.business_id', $biz)->whereIn('c.location_id', $ids)->where('c.status', 'close')->whereBetween('c.closed_at', [$inicio, $fim])
            ->groupBy('c.id', 'c.location_id', 'c.closing_amount', 'c.closing_note', 'u.first_name')->orderBy('c.id')
            // A mesma conta do "esperado em dinheiro" do fechamento: abertura + vendas − devoluções − despesas em dinheiro.
            ->selectRaw("c.location_id, c.closing_amount, c.closing_note, u.first_name, COALESCE(SUM(CASE WHEN m.transaction_type = 'initial' THEN m.amount
                WHEN m.pay_method = 'cash' AND m.transaction_type = 'sell' THEN m.amount WHEN m.pay_method = 'cash' AND m.transaction_type IN ('refund', 'expense') THEN -1 * m.amount ELSE 0 END), 0) as esperado")->get() as $c) {
            $diferenca = round((float) $c->closing_amount - (float) $c->esperado, 2);
            if (abs($diferenca) > self::EPS) {
                $por((int) $c->location_id, 'diferenca', sprintf('Caixa de %s fechou com %s%s', $c->first_name ?? 'alguém', $diferenca < 0 ? 'falta' : 'sobra',
                    trim((string) $c->closing_note) === '' ? '' : ': '.$c->closing_note), $diferenca, null);
            }
        }
        foreach (DB::table('transactions as s')->join('transactions as e', 'e.transfer_parent_id', '=', 's.id')->where('s.business_id', $biz)->where('s.type', 'sell_transfer')
            ->where('s.status', 'in_transit')->where('s.transaction_date', '<=', $fim)->whereIn('e.location_id', $ids)->orderBy('s.id')
            ->whereNotIn('s.id', DB::table('transferencia_faltas')->where('business_id', $biz)->whereNotNull('falta_transferencia_id')->select('falta_transferencia_id'))
            ->get(['e.location_id', 's.ref_no', 's.transaction_date']) as $t) {
            $por((int) $t->location_id, 'transferencia', sprintf('Transferência %s a caminho desde %s', $t->ref_no, Carbon::parse($t->transaction_date)->format('d/m')), null, '/loja/receber-transferencias');
        }
        foreach (DB::table('transferencia_faltas')->where('business_id', $biz)->whereNull('decisao')->whereIn('destino_id', $ids)->where('created_at', '<=', $fim)
            ->groupBy('destino_id')->selectRaw('destino_id, SUM(falta) as q')->get() as $f) {
            $por((int) $f->destino_id, 'falta', sprintf('%s peças faltaram em transferência e esperam destino', MovimentoEntreLojas::qtd((float) $f->q)), null, '/loja/receber-transferencias');
        }
        foreach (DB::table('loja_separacoes')->where('business_id', $biz)->whereIn('situacao', ['separar', 'pronta'])->where('origem', '<>', 'reserva')->whereIn('loja_sai', $ids)
            ->where('created_at', '<=', $fim)->groupBy('loja_sai')->selectRaw('loja_sai, COUNT(*) as n')->get() as $s) {
            $por((int) $s->loja_sai, 'separacao', $s->n.' pedidos para separar ou entregar', null, '/loja/separacao');
        }
        // Venda do dia que ficou sem receber (o crediário também: a gerente confere se era para ser a prazo).
        $abertas = DB::table('transactions as t')->leftJoinSub(DB::table('transaction_payments')->groupBy('transaction_id')
            ->selectRaw('transaction_id, SUM(IF(is_return = 1, -1 * amount, amount)) as pago'), 'p', 'p.transaction_id', '=', 't.id')
            ->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')->whereIn('t.location_id', $ids)
            ->whereBetween('t.transaction_date', [$inicio, $fim])->where('t.payment_status', '<>', 'paid')->orderBy('t.id')
            ->get(['t.id', 't.location_id', 't.invoice_no', 't.final_total', DB::raw('t.final_total - COALESCE(p.pago, 0) as falta')])->keyBy('id');
        $centavos = fn (string $campo): array => $abertas->map(fn ($v): int => (int) round((float) $v->{$campo} * 100))->all();
        foreach (app(PagamentoDaVendaPeloFinanceiro::class)->dividas($biz, $centavos('falta'), $centavos('final_total')) as $id => $falta) {
            if ($falta > 0) {
                $v = $abertas[$id];
                $v->falta = $falta / 100;
                $soma[(int) $v->location_id][] = $v;
            }
        }
        foreach ($soma as $loja => $lista) {
            $por($loja, 'sem_receber', sprintf('%d %s sem receber: %s', count($lista), count($lista) === 1 ? 'venda' : 'vendas', implode(', ', array_slice(array_map(fn ($v) => (string) $v->invoice_no, $lista), 0, 5))
                .(count($lista) > 5 ? '…' : '')), round(array_sum(array_map(fn ($v) => (float) $v->falta, $lista)), 2), null);
        }

        return $p;
    }
}
