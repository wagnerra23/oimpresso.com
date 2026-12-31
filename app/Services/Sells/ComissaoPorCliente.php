<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Services\Acesso\ContasDaPessoa;
use App\Services\Pessoas\LojasDaPessoa;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Comissão do representante por cliente, liberada por parcela recebida — P-156 (Sabor Brasil).
 *
 * Como o Delphi faz (medido no `COMISSAO_FINANCEIRO`, 1.643 lançamentos): uma linha por parcela,
 * comissão = valor da parcela × % gravado na venda. A base é a parcela inteira, com ST, porque a
 * soma das parcelas é o total da nota (981 de 1.011 vendas). Frete: nenhuma venda medida tinha.
 *
 * Quem ganha: o representante da venda (`transactions.commission_agent`). Qual %: o congelado na
 * venda (`transactions.comissao_cliente_percentual`, trait `CongelaComissaoDoCliente`). Venda
 * sem esse % não entra: quem não usa a regra não vê nada mudar.
 *
 * Situação de cada parcela (`fin_titulos` da venda, com os pedaços que a baixa em partes separou), na data `$hoje`:
 *   liberada = o que o cliente já pagou dela · vencida = o que falta e o vencimento passou · aberta = o resto.
 * Agrupar não é receber: a parcela agrupada só libera quando a do grupo é recebida (US-FIN-096).
 * Venda sem título no Financeiro conta como uma parcela do total, liberada se a venda está paga.
 * O devolvido pelo cliente sai da base, da última parcela para a primeira (US-FIN-096).
 *
 * Quem só vê parte das contas (US-FIN-102) recebe só as vendas e as parcelas dela.
 *
 * Só calcula: não grava, não mexe na regra da US-COMM-015 nem no relatório de comissão de hoje.
 */
final class ComissaoPorCliente
{
    /** @return list<array{representante_id:int, aberta:float, liberada:float, vencida:float, parcelas:list<array<string,mixed>>}> */
    public function doPeriodo(int $biz, string $inicio, string $fim, CarbonInterface $hoje, ?int $representanteId = null): array
    {
        $vendas = DB::table('transactions')
            ->where('business_id', $biz)->where('type', 'sell')->where('status', 'final')
            ->where('comissao_cliente_percentual', '>', 0)->whereNotNull('commission_agent')
            ->whereBetween(DB::raw('date(transaction_date)'), [$inicio, $fim])
            ->whereRaw(LojasDaPessoa::sql())
            ->when($representanteId, fn ($q) => $q->where('commission_agent', $representanteId))
            ->orderBy('id')
            ->get(['id', 'invoice_no', 'commission_agent', 'comissao_cliente_percentual', 'final_total', 'payment_status', 'transaction_date']);

        $titulos = DB::table('fin_titulos')->where('business_id', $biz)->where('origem', 'venda')
            ->where('tipo', 'receber')->where('status', '<>', 'cancelado')->whereNull('deleted_at')
            ->whereIn('origem_id', $vendas->pluck('id'))
            ->orderBy('parcela_numero')->orderBy('id')
            ->get(['id', 'origem_id', 'parcela_numero', 'valor_total', 'vencimento', 'status'])
            ->groupBy('origem_id');

        // A conta é feita com todas as parcelas da venda; quem só vê parte das contas recebe as linhas das que ela vê.
        $visiveis = ContasDaPessoa::limitada($biz) ? ContasDaPessoa::limitar(DB::table('fin_titulos')->where('business_id', $biz)->where('origem', 'venda')->whereIn('origem_id', $vendas->pluck('id')), $biz)->pluck('id')->flip()->all() : null;
        $recebido = app(PagamentoDaVendaPeloFinanceiro::class)->recebidoPorTitulo($biz, $vendas->pluck('id')->map(fn ($id) => (int) $id)->all());
        $devolvido = DB::table('transactions')->where('business_id', $biz)->where('type', 'sell_return')->whereIn('return_parent_id', $vendas->pluck('id'))
            ->groupBy('return_parent_id')->selectRaw('return_parent_id, SUM(final_total) as soma')->pluck('soma', 'return_parent_id');
        $cent = fn (mixed $v): int => (int) round(((float) $v) * 100);

        $porRep = [];
        foreach ($vendas as $v) {
            $parcelas = $titulos->get($v->id) ?? $this->vendaComoParcela($v);
            $rep = (int) $v->commission_agent;
            $porRep[$rep] ??= ['representante_id' => $rep, 'aberta' => 0.0, 'liberada' => 0.0, 'vencida' => 0.0, 'parcelas' => []];
            $partes = $parcelas->map(function ($p) use ($recebido, $cent): array {
                $r = $recebido[(int) $p->id] ?? ['total' => $cent($p->valor_total), 'coberto' => 0, 'dinheiro' => 0, 'sem_dinheiro' => 0];
                $base = $r['total'];
                // Quitado sem baixa que o explique (título antigo ou importado): vale a situação dele. Coberto inteiro, o
                // compensado no agrupamento também conta; em parte, só o dinheiro.
                $pago = ($p->status === 'quitado' && $r['sem_dinheiro'] === 0) || $r['coberto'] >= $base ? $base : $r['dinheiro'];

                return ['p' => $p, 'base' => $base, 'pago' => $pago];
            })->values()->all();
            $sobra = $cent($devolvido[$v->id] ?? 0);
            for ($k = count($partes) - 1; $k >= 0 && $sobra > 0; $k--) {
                $corte = min($sobra, $partes[$k]['base']);
                $partes[$k]['base'] -= $corte;
                $sobra -= $corte;
            }
            foreach ($partes as ['p' => $p, 'base' => $base, 'pago' => $pago]) {
                if ($visiveis !== null && $p->id && ! isset($visiveis[$p->id])) {
                    continue;
                }
                $pago = min($pago, $base);
                $falta = (string) $p->vencimento < $hoje->toDateString() ? 'vencida' : 'aberta';
                $total = round($base * (float) $v->comissao_cliente_percentual / 100) / 100;
                $liberada = $pago === $base ? $total : round($pago * (float) $v->comissao_cliente_percentual / 100) / 100;
                // Uma linha por situação; a segunda leva o que resta, para as duas somarem a comissão da parcela.
                foreach ([['liberada', $pago, $liberada], [$falta, $base - $pago, round($total - $liberada, 2)]] as [$situacao, $valor, $comissao]) {
                    if ($valor === 0) {
                        continue;
                    }
                    $porRep[$rep][$situacao] = round($porRep[$rep][$situacao] + $comissao, 2);
                    $porRep[$rep]['parcelas'][] = [
                        'venda_id' => (int) $v->id, 'invoice_no' => $v->invoice_no, 'titulo_id' => $p->id ? (int) $p->id : null,
                        'parcela' => (int) $p->parcela_numero, 'vencimento' => (string) $p->vencimento,
                        'base' => $valor / 100, 'percentual' => (float) $v->comissao_cliente_percentual,
                        'comissao' => $comissao, 'situacao' => $situacao,
                    ];
                }
            }
        }

        return array_values($porRep);
    }

    /**
     * Venda sem título no Financeiro: uma parcela do total.
     *
     * @return \Illuminate\Support\Collection<int, \stdClass>
     */
    private function vendaComoParcela(\stdClass $v): \Illuminate\Support\Collection
    {
        $unica = new \stdClass();
        $unica->id = null;
        $unica->parcela_numero = 1;
        $unica->valor_total = $v->final_total;
        $unica->vencimento = substr((string) $v->transaction_date, 0, 10);
        $unica->status = $v->payment_status === 'paid' ? 'quitado' : 'aberto';

        return collect([$unica]);
    }
}
