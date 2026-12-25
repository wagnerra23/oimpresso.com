<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * O saldo que a cliente ganhou ou deixou numa loja e gastou em outra (UC-VLOJ-671, 772 e 773). Só lê.
 *
 * O saldo é um só para a empresa inteira (`contacts.balance`) e não diz de que loja veio. Aqui ele é refeito como fila: o que entrou
 * primeiro sai primeiro.
 *
 *  - ENTRA: o crédito de uma troca (na loja que recebeu a peça) e o dinheiro sem dívida: adiantamento, sobra da ficha e sinal de reserva
 *    (na loja do caixa em que entrou).
 *  - SAI: compra paga com o saldo, sinal devolvido (no caixa que pagou), sinal retido (na loja da reserva, que fica com a receita) e
 *    crédito que venceu (some, ninguém deve).
 *
 * Quem tem a entrada deve a quem tem a saída. Sem turno aberto a loja é desconhecida (0): anda na fila, e não vira dívida.
 *
 * Tier 0: a empresa é sempre explícita.
 */
final class CreditoEntreLojas
{
    /** @param  callable(string, string, string, int, int, float, string): void  $por  de OperacoesEntreLojas; ele descarta o que é de antes do período */
    public function passar(int $biz, callable $por): void
    {
        $filas = [];
        foreach ([...$this->trocas($biz, $por), ...$this->adiantados($biz)] as $c) {
            $filas[$c['cliente']][] = $c;
        }
        $saidas = [];
        foreach ($filas === [] ? [] : [...$this->compras($biz, array_keys($filas)), ...$this->sinais($biz), ...$this->vencidos($biz)] as $s) {
            $saidas[$s['cliente']][] = $s;
        }
        foreach ($saidas as $cliente => $dela) {
            $fila = $filas[$cliente] ?? [];
            usort($fila, fn (array $a, array $b) => [$a['quando'], $a['id']] <=> [$b['quando'], $b['id']]);
            usort($dela, fn (array $a, array $b) => [$a['quando'], $a['id']] <=> [$b['quando'], $b['id']]);
            foreach ($dela as $s) {
                $falta = $s['valor'];
                foreach ($fila as &$c) {
                    if ($falta <= 0 || $c['quando'] > $s['quando']) {
                        break;
                    }
                    $parte = isset($s['so']) && $s['so'] !== $c['id'] ? 0 : min($falta, $c['resta']);
                    if ($parte > 0) {
                        $por("{$s['chave']}-{$c['id']}", $c['tipo'], substr($s['quando'], 0, 10), $c['loja'], $s['loja'], $parte / 100, $s['documento']);
                        $c['resta'] -= $parte;
                        $falta -= $parte;
                    }
                }
                unset($c);
            }
        }
    }

    /** @return list<array{cliente: int, id: int, loja: int, resta: int, quando: string, tipo: string}> */
    private function trocas(int $biz, callable $por): array
    {
        return DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->join('transactions as v', 'v.id', '=', 't.return_parent_id')
            ->leftJoin('devolucao_ocorrencias as o', fn ($j) => $j->on('o.financeiro_pagamento_id', '=', 'p.id')->where('o.business_id', $biz))
            ->where('p.business_id', $biz)->where('t.business_id', $biz)->where('t.type', 'sell_return')->where('p.method', 'advance')->whereNotNull('p.payment_for')
            ->get(['p.id', 'p.payment_for', 'p.amount', 'p.created_at', 't.location_id as da_devolucao', 'v.location_id as dona', 'v.invoice_no',
                DB::raw('(SELECT MIN(i.destino_location_id) FROM devolucao_ocorrencia_itens i WHERE i.ocorrencia_id = o.id AND i.business_id = o.business_id AND i.quantidade > 0) as recebeu')])
            ->map(function (object $c) use ($por): array {
                $loja = (int) ($c->recebeu ?? $c->da_devolucao);
                $por("troca-{$c->id}", 'troca', substr((string) $c->created_at, 0, 10), (int) $c->dona, $loja, (float) $c->amount, "Crédito pela troca da venda {$c->invoice_no}");

                return ['cliente' => (int) $c->payment_for, 'id' => (int) $c->id, 'loja' => $loja, 'resta' => self::centavos($c->amount), 'quando' => (string) $c->created_at, 'tipo' => 'credito'];
            })->values()->all();
    }

    /**
     * Dinheiro que entrou sem dívida: o pagamento menos as partes que foram para as contas. `amount` nunca traz multa nem juros.
     *
     * @return list<array{cliente: int, id: int, loja: int, resta: int, quando: string, tipo: string}>
     */
    private function adiantados(int $biz): array
    {
        return DB::table('transaction_payments as p')->leftJoin('loja_pedidos as s', fn ($j) => $j->on('s.sinal_pagamento_id', '=', 'p.id')->where('s.business_id', $biz))
            ->leftJoin('cash_register_transactions as x', 'x.id', '=', DB::raw('COALESCE(p.turno_linha_id, s.sinal_turno_id)'))
            ->leftJoin('cash_registers as c', fn ($j) => $j->on('c.id', '=', 'x.cash_register_id')->where('c.business_id', $biz))
            ->where('p.business_id', $biz)->whereNotNull('p.payment_for')->whereNull('p.transaction_id')->whereNull('p.parent_id')->where('p.method', '<>', 'advance')->where('p.is_return', 0)
            ->where(fn ($q) => $q->whereNull('p.payment_type')->orWhere('p.payment_type', 'credit'))->where(fn ($q) => $q->whereNull('p.transaction_no')->orWhere('p.transaction_no', 'not like', ValePresente::VENDA.'%'))
            ->get(['p.id', 'p.payment_for', 'p.created_at', 'c.location_id as loja', DB::raw('p.amount - COALESCE((SELECT SUM(f.amount) FROM transaction_payments f WHERE f.parent_id = p.id), 0) as sobra')])
            ->map(fn (object $a) => ['cliente' => (int) $a->payment_for, 'id' => (int) $a->id, 'loja' => (int) $a->loja, 'resta' => self::centavos($a->sobra), 'quando' => (string) $a->created_at, 'tipo' => 'adiantamento'])
            ->filter(fn (array $a) => $a['resta'] > 0)->values()->all();
    }

    /**
     * @param  list<int>  $clientes
     * @return list<array{cliente: int, id: int, chave: string, loja: int, valor: int, quando: string, documento: string}>
     */
    private function compras(int $biz, array $clientes): array
    {
        $saida = [];
        foreach (array_chunk($clientes, 1000) as $parte) {
            $usos = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('p.business_id', $biz)->where('t.business_id', $biz)->whereIn('t.type', ['sell', 'opening_balance'])
                ->where('p.method', 'advance')->where('p.is_return', 0)->where(fn ($q) => $q->whereNull('p.transaction_no')->orWhere('p.transaction_no', 'not like', ValePresente::USO.'%'))->whereIn('t.contact_id', $parte)
                ->get(['p.id', 'p.created_at', 't.contact_id', 't.location_id', 't.invoice_no', DB::raw('p.amount + COALESCE(p.acrescimo_multa, 0) + COALESCE(p.acrescimo_juros, 0) as valor')]);
            foreach ($usos as $u) {
                $saida[] = ['cliente' => (int) $u->contact_id, 'id' => (int) $u->id, 'chave' => "credito-{$u->id}", 'loja' => (int) $u->location_id, 'valor' => self::centavos($u->valor),
                    'quando' => (string) $u->created_at, 'documento' => "Saldo usado na venda {$u->invoice_no}"];
            }
        }

        return $saida;
    }

    /**
     * O sinal de reserva que não virou venda: devolvido, sai pelo caixa de quem devolveu; retido, é receita da loja da reserva.
     *
     * @return list<array{cliente: int, id: int, chave: string, loja: int, valor: int, quando: string, documento: string}>
     */
    private function sinais(int $biz): array
    {
        return DB::table('loja_pedidos as s')->join('consignacao_remessas as r', 'r.id', '=', 's.remessa_id')->leftJoin('cash_register_transactions as x', 'x.id', '=', 's.sinal_volta_turno_id')
            ->leftJoin('cash_registers as c', fn ($j) => $j->on('c.id', '=', 'x.cash_register_id')->where('c.business_id', $biz))
            ->where('s.business_id', $biz)->where('r.business_id', $biz)->whereIn('s.sinal_destino', ['devolvido', 'retido'])
            ->get(['s.sinal_pagamento_id', 's.remessa_id', 's.sinal', 's.sinal_destino', 's.updated_at', 'r.contact_id', 'r.numero', 'r.location_id', 'c.location_id as caixa'])
            ->map(fn (object $s) => ['cliente' => (int) $s->contact_id, 'id' => (int) $s->sinal_pagamento_id, 'chave' => "sinal-{$s->remessa_id}", 'loja' => (int) ($s->sinal_destino === 'retido' ? $s->location_id : $s->caixa),
                'valor' => self::centavos($s->sinal), 'quando' => (string) $s->updated_at, 'documento' => 'Sinal '.$s->sinal_destino.' da reserva '.$s->numero])->values()->all();
    }

    /** O crédito com validade que venceu sai daquele crédito, e de nenhum outro. @return list<array{cliente: int, id: int, chave: string, loja: int, valor: int, quando: string, documento: string, so: int}> */
    private function vencidos(int $biz): array
    {
        return DB::table('cliente_creditos')->where('business_id', $biz)->where('vencido', '>', 0)->whereNotNull('vencido_em')->whereNotNull('transaction_payment_id')
            ->get(['transaction_payment_id', 'contact_id', 'vencido', 'vencido_em'])
            ->map(fn (object $v) => ['cliente' => (int) $v->contact_id, 'id' => (int) $v->transaction_payment_id, 'chave' => "vencido-{$v->transaction_payment_id}", 'loja' => 0, 'valor' => self::centavos($v->vencido),
                'quando' => (string) $v->vencido_em, 'documento' => 'Crédito vencido', 'so' => (int) $v->transaction_payment_id])->values()->all();
    }

    private static function centavos(mixed $valor): int
    {
        return (int) round((float) $valor * 100);
    }
}
