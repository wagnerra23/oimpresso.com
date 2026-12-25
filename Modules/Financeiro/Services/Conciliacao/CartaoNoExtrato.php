<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Conciliacao;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\Rotinas\TaxasDoCartao;

/**
 * O que a operadora do cartão deve depositar em cada dia, já sem a taxa, contra as linhas do extrato (US-FIN-101). Conta o
 * cartão recebido na venda e o recebido pelo Financeiro. Tudo em centavos. Só lê.
 */
final class CartaoNoExtrato
{
    /** Fim de semana e feriado empurram o depósito: até quantos dias vizinhos podem cair juntos. */
    private const VIZINHOS = 4;

    public function __construct(private readonly RecursosDoFinanceiro $recursos)
    {
    }

    /**
     * @return array{bruto: array<string, int>, liquido: array<string, int>, caiu: array<string, int>, linhas: array<string, list<array{origem: string, id: int, valor: int, livre: bool}>>}
     */
    public function doPeriodo(int $biz, int $conta, string $texto, string $de, string $ate): array
    {
        $regra = $this->recursos->opcoes($biz, 'cartao');
        $texto = trim($texto);
        match (true) {
            mb_strlen($texto) < 3 => throw new \DomainException('Escreva ao menos três letras do texto do extrato.'),
            ! isset($regra['taxa_debito']) => throw new \DomainException('Informe antes as taxas da operadora.'),
            default => null,
        };
        $bruto = $liquido = $caiu = $linhas = [];
        foreach (array_keys(TaxasDoCartao::TIPOS) as $tipo) {
            $dias = (int) $regra["dias_{$tipo}"];
            foreach ($this->vendido($biz, $tipo, CarbonImmutable::parse($de)->subDays($dias), CarbonImmutable::parse($ate)->subDays($dias)) as $v) {
                $dia = CarbonImmutable::parse($v->dia)->addDays($dias)->toDateString();
                $valor = (int) round(((float) $v->valor) * 100);
                $bruto[$dia] = ($bruto[$dia] ?? 0) + $valor;
                $liquido[$dia] = ($liquido[$dia] ?? 0) + $valor - (int) round($valor * (float) $regra["taxa_{$tipo}"] / 100); // a operadora arredonda venda a venda
            }
        }
        $parecido = '%'.addcslashes($texto, '%_\\').'%';
        $doBanco = DB::table('fin_bank_statement_lines')->where('business_id', $biz)->where('conta_bancaria_id', $conta)->whereNull('deleted_at')->where('valor', '>', 0)->whereBetween('data_movimento', [$de, $ate])->where('descricao', 'like', $parecido)
            ->orderBy('id')->get(['id', 'data_movimento as dia', 'valor', 'status'])->each(fn ($l) => $l->origem = 'ofx')
            ->concat(DB::table('fin_extrato_lancamentos')->where('business_id', $biz)->where('conta_bancaria_id', $conta)->where('tipo', '!=', 'D')->whereBetween('data', [$de, $ate])->where('descricao', 'like', $parecido)
                ->orderBy('id')->get(['id', 'data as dia', 'valor', 'status'])->each(fn ($l) => $l->origem = 'api'));
        foreach ($doBanco as $l) {
            $dia = substr((string) $l->dia, 0, 10);
            $valor = (int) round(((float) $l->valor) * 100);
            $caiu[$dia] = ($caiu[$dia] ?? 0) + $valor;
            $linhas[$dia][] = ['origem' => (string) $l->origem, 'id' => (int) $l->id, 'valor' => $valor, 'livre' => ! in_array($l->status, ['conciliado', 'ignorado'], true)];
        }

        return ['bruto' => $bruto, 'liquido' => $liquido, 'caiu' => $caiu, 'linhas' => $linhas];
    }

    /**
     * Os depósitos que fecham no centavo com o que devia cair, dia a dia ou somando dias vizinhos, e ainda sem dono.
     *
     * @param  array{bruto: array<string, int>, liquido: array<string, int>, caiu: array<string, int>, linhas: array<string, list<array{origem: string, id: int, valor: int, livre: bool}>>}  $p
     * @return list<array{de: string, ate: string, bruto: int, liquido: int, linhas: list<array{origem: string, id: int, valor: int, livre: bool}>}>
     */
    public static function queFecham(array $p): array
    {
        $dias = array_values(array_unique([...array_keys($p['liquido']), ...array_keys($p['caiu'])]));
        sort($dias);
        $saida = [];
        for ($i = 0; $i < count($dias); $i++) {
            $bruto = $deve = $caiu = 0;
            $linhas = [];
            for ($j = $i; $j < count($dias) && CarbonImmutable::parse($dias[$i])->diffInDays(CarbonImmutable::parse($dias[$j])) <= self::VIZINHOS; $j++) {
                $bruto += $p['bruto'][$dias[$j]] ?? 0;
                $deve += $p['liquido'][$dias[$j]] ?? 0;
                $caiu += $p['caiu'][$dias[$j]] ?? 0;
                $linhas = [...$linhas, ...($p['linhas'][$dias[$j]] ?? [])];
                if ($deve > 0 && $deve === $caiu) {
                    if (! in_array(false, array_column($linhas, 'livre'), true)) {
                        $saida[] = ['de' => $dias[$i], 'ate' => $dias[$j], 'bruto' => $bruto, 'liquido' => $deve, 'linhas' => $linhas];
                    }
                    $i = $j;
                    break;
                }
            }
        }

        return $saida;
    }

    /** @return \Illuminate\Support\Collection<int, \stdClass> dia e valor (a devolução no cartão abate) */
    private function vendido(int $biz, string $tipo, CarbonImmutable $de, CarbonImmutable $ate): \Illuminate\Support\Collection
    {
        return DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('t.business_id', $biz)->where('t.type', 'sell')->where('p.method', 'card')
            ->whereRaw($tipo === 'debito' ? "p.card_type = 'debit'" : "COALESCE(p.card_type, '') <> 'debit'")
            ->whereBetween('p.paid_on', [$de->toDateString().' 00:00:00', $ate->toDateString().' 23:59:59'])
            ->selectRaw('DATE(p.paid_on) AS dia, IF(p.is_return = 1, -p.amount, p.amount) AS valor')->get()
            // Recebido no cartão pela Visão unificada: a baixa não tem pagamento na venda. O estorno já é negativo.
            ->concat(DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('b.business_id', $biz)->where('t.business_id', $biz)->where('t.tipo', 'receber')
                ->whereNull('b.transaction_payment_id')->where('b.meio_pagamento', $tipo === 'debito' ? 'cartao_debito' : 'cartao_credito')->whereBetween('b.data_baixa', [$de->toDateString(), $ate->toDateString()])
                ->selectRaw('b.data_baixa AS dia, b.valor_baixa + b.juros + b.multa - b.desconto AS valor')->get());
    }
}
