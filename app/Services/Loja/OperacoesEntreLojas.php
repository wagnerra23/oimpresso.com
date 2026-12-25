<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * Cada vez que o dinheiro ou o crédito de uma loja passou por outra (caso M08, UC-VLOJ-670 a 679). Só lê.
 *
 * Quem deve a quem, em todo caso: quem ficou com o dinheiro deve a quem entregou a peça ou devolveu o valor.
 *
 *  - PARCELA: recebida no caixa da B, de venda da A → B deve à A. Vale o turno em que o dinheiro entrou, já com multa e juros.
 *  - TROCA: devolução paga no caixa da B, de venda da A → A deve à B. Virou crédito da cliente na B: A deve à B do mesmo jeito, porque a B
 *    assumiu o crédito e a A ficou com o dinheiro da venda.
 *  - CRÉDITO usado: a cliente gasta na C o crédito que a B deu → B deve à C. Os créditos são gastos do mais antigo para o mais novo, como
 *    numa fila. É isto que zera a conta quando ela troca na B e volta a comprar na A.
 *  - VALE-PRESENTE: vendido na A e usado na B → A deve à B; vendido ou devolvido em outro caixa que não o da loja do vale, também conta.
 *
 * O que NÃO entra: recebimento fora do caixa (Financeiro, boleto, link), que não é de loja nenhuma; e o custo da peça que mudou de loja,
 * que é da transferência.
 *
 * Tier 0: a empresa é sempre explícita.
 *
 * @phpstan-type Operacao array{chave: string, tipo: string, dia: string, deve: int, recebe: int, valor: int, documento: string}
 */
final class OperacoesEntreLojas
{
    public const TIPOS = ['parcela' => 'Recebimento de venda da outra loja', 'troca' => 'Troca ou devolução', 'credito' => 'Crédito de troca usado', 'vale' => 'Vale-presente'];

    /** @return array<string, array{chave: string, tipo: string, dia: string, deve: int, recebe: int, valor: int, documento: string}> por chave, valor em centavos */
    public function desde(int $biz, string $de): array
    {
        $saida = [];
        // A chave leva as duas lojas: se a operação mudar de loja, a antiga some e a nova aparece, e o acerto corrige as duas.
        $por = function (string $origem, string $tipo, string $dia, int $deve, int $recebe, float $valor, string $documento) use (&$saida, $de): void {
            $centavos = (int) round($valor * 100);
            if ($centavos === 0 || $deve === $recebe || $deve === 0 || $recebe === 0 || $dia < $de) {
                return;
            }
            if ($centavos < 0) {
                [$deve, $recebe, $centavos] = [$recebe, $deve, -$centavos];
            }
            $chave = "{$origem}:{$deve}:{$recebe}";
            $saida[$chave] = ['chave' => $chave, 'tipo' => $tipo, 'dia' => $dia, 'deve' => $deve, 'recebe' => $recebe, 'valor' => $centavos, 'documento' => mb_substr($documento, 0, 120)];
        };
        $this->peloCaixa($biz, $de, $por);
        $this->vales($biz, $de, $por);
        $this->creditos($biz, $de, $por);

        return $saida;
    }

    /** O dinheiro que passou por um turno, de venda ou devolução de outra loja. */
    private function peloCaixa(int $biz, string $de, callable $por): void
    {
        $linhas = DB::table('cash_register_transactions as m')->join('cash_registers as c', 'c.id', '=', 'm.cash_register_id')->join('transactions as t', 't.id', '=', 'm.transaction_id')
            ->leftJoin('transactions as v', 'v.id', '=', 't.return_parent_id')->where('c.business_id', $biz)->where('t.business_id', $biz)
            ->whereIn('t.type', ['sell', 'opening_balance', 'sell_return'])->whereIn('m.transaction_type', ['sell', 'refund'])->where('m.pay_method', '<>', 'advance')
            ->where('m.created_at', '>=', $de.' 00:00:00')->whereRaw('c.location_id <> COALESCE(v.location_id, t.location_id)')->orderBy('m.id')
            ->get(['m.id', 'm.amount', 'm.type', 'm.created_at', 'c.location_id as caixa', 't.type as documento', 't.invoice_no', 'v.invoice_no as da_venda', DB::raw('COALESCE(v.location_id, t.location_id) as dona')]);
        foreach ($linhas as $l) {
            $troca = $l->documento === 'sell_return';
            $por("caixa-{$l->id}", $troca ? 'troca' : 'parcela', substr((string) $l->created_at, 0, 10), (int) $l->caixa, (int) $l->dona, ($l->type === 'credit' ? 1 : -1) * (float) $l->amount,
                $troca ? "Devolução da venda {$l->da_venda}" : ($l->documento === 'opening_balance' ? 'Saldo anterior da cliente' : "Venda {$l->invoice_no}"));
        }
    }

    private function vales(int $biz, string $de, callable $por): void
    {
        $linhas = DB::table('vale_presente_movimentos as m')->join('vales_presente as v', 'v.id', '=', 'm.vale_id')->leftJoin('transactions as t', 't.id', '=', 'm.transaction_id')
            ->leftJoin('transaction_payments as p', 'p.id', '=', 'm.transaction_payment_id')->leftJoin('cash_register_transactions as x', 'x.id', '=', 'p.turno_linha_id')
            ->leftJoin('cash_registers as c', fn ($j) => $j->on('c.id', '=', 'x.cash_register_id')->where('c.business_id', $biz))
            ->where('m.business_id', $biz)->where('v.business_id', $biz)->whereNotNull('v.location_id')->where('m.created_at', '>=', $de.' 00:00:00')->orderBy('m.id')
            ->get(['m.id', 'm.tipo', 'm.valor', 'm.created_at', 'v.codigo', 'v.location_id as dona', 't.location_id as usada', 't.invoice_no', 'c.location_id as caixa']);
        foreach ($linhas as $l) {
            $noBalcao = in_array($l->tipo, ['emissao', 'cancelamento'], true);
            $outra = (int) ($noBalcao ? $l->caixa : $l->usada);
            // Emissão (+): o caixa ficou com o dinheiro e deve à loja do vale. Uso e devolução (−): a loja do vale deve a quem entregou.
            $por("vale-{$l->id}", 'vale', substr((string) $l->created_at, 0, 10), $outra, (int) $l->dona, (float) $l->valor,
                'Vale final '.substr((string) $l->codigo, -4).($noBalcao ? '' : ", venda {$l->invoice_no}"));
        }
    }

    /** O crédito que a cliente ganhou numa loja e gastou em outra, do mais antigo para o mais novo. */
    private function creditos(int $biz, string $de, callable $por): void
    {
        $dados = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->join('transactions as v', 'v.id', '=', 't.return_parent_id')
            ->leftJoin('devolucao_ocorrencias as o', fn ($j) => $j->on('o.financeiro_pagamento_id', '=', 'p.id')->where('o.business_id', $biz))
            ->where('p.business_id', $biz)->where('t.business_id', $biz)->where('t.type', 'sell_return')->where('p.method', 'advance')->whereNotNull('p.payment_for')
            ->get(['p.id', 'p.payment_for', 'p.amount', 'p.created_at', 't.location_id as da_devolucao', 'v.location_id as dona', 'v.invoice_no',
                DB::raw('(SELECT MIN(i.destino_location_id) FROM devolucao_ocorrencia_itens i WHERE i.ocorrencia_id = o.id AND i.business_id = o.business_id AND i.quantidade > 0) as recebeu')]);
        $porCliente = [];
        foreach ($dados as $c) {
            $loja = (int) ($c->recebeu ?? $c->da_devolucao);
            $por("troca-{$c->id}", 'troca', substr((string) $c->created_at, 0, 10), (int) $c->dona, $loja, (float) $c->amount, "Crédito pela troca da venda {$c->invoice_no}");
            $porCliente[(int) $c->payment_for][] = ['id' => (int) $c->id, 'loja' => $loja, 'resta' => (int) round((float) $c->amount * 100), 'quando' => (string) $c->created_at];
        }
        if ($porCliente === []) {
            return;
        }
        // Dinheiro que a cliente deixou adiantado também está na fila: gasto antes, não é crédito de troca. Sem turno, a loja é desconhecida.
        $adiantado = DB::table('transaction_payments as p')->leftJoin('cash_register_transactions as x', 'x.id', '=', 'p.turno_linha_id')->leftJoin('cash_registers as c', fn ($j) => $j->on('c.id', '=', 'x.cash_register_id')->where('c.business_id', $biz))
            ->where('p.business_id', $biz)->whereIn('p.payment_for', array_keys($porCliente))->whereNull('p.transaction_id')->whereNull('p.parent_id')->where('p.method', '<>', 'advance')->where('p.is_return', 0)
            ->where(fn ($q) => $q->whereNull('p.payment_type')->orWhere('p.payment_type', 'credit'))->where(fn ($q) => $q->whereNull('p.transaction_no')->orWhere('p.transaction_no', 'not like', 'VPV-%'))
            ->get(['p.id', 'p.payment_for', 'p.created_at', 'c.location_id as loja',
                DB::raw('p.amount - COALESCE((SELECT SUM(f.amount + COALESCE(f.acrescimo_multa, 0) + COALESCE(f.acrescimo_juros, 0)) FROM transaction_payments f WHERE f.parent_id = p.id), 0) as sobra')]);
        foreach ($adiantado as $a) {
            if ((float) $a->sobra > 0.004) {
                $porCliente[(int) $a->payment_for][] = ['id' => (int) $a->id, 'loja' => (int) $a->loja, 'resta' => (int) round((float) $a->sobra * 100), 'quando' => (string) $a->created_at];
            }
        }
        foreach ($porCliente as &$fila) {
            usort($fila, fn (array $a, array $b) => [$a['quando'], $a['id']] <=> [$b['quando'], $b['id']]);
        }
        unset($fila);
        $usos = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('p.business_id', $biz)->where('t.business_id', $biz)->where('t.type', 'sell')
            ->where('p.method', 'advance')->where('p.is_return', 0)->where(fn ($q) => $q->whereNull('p.transaction_no')->orWhere('p.transaction_no', 'not like', 'VP-%'))->whereIn('t.contact_id', array_keys($porCliente))
            ->orderBy('p.created_at')->orderBy('p.id')->get(['p.id', 'p.amount', 'p.created_at', 't.contact_id', 't.location_id', 't.invoice_no']);
        foreach ($usos as $u) {
            $falta = (int) round((float) $u->amount * 100);
            foreach ($porCliente[(int) $u->contact_id] as &$c) {
                if ($falta <= 0 || $c['quando'] > $u->created_at) {
                    break;
                }
                $parte = min($falta, $c['resta']);
                if ($parte > 0) {
                    $por("credito-{$u->id}-{$c['id']}", 'credito', substr((string) $u->created_at, 0, 10), $c['loja'], (int) $u->location_id, $parte / 100, "Crédito usado na venda {$u->invoice_no}");
                    $c['resta'] -= $parte;
                    $falta -= $parte;
                }
            }
            unset($c);
        }
    }
}
