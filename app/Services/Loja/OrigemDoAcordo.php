<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * De que vendas é o dinheiro de uma parcela de acordo recebida no caixa (UC-VLOJ-770 e 771). Só lê.
 *
 * O acordo (renegociação ou agrupamento) junta contas de várias vendas, talvez de lojas diferentes, em parcelas que não têm venda. Cada
 * recebimento é repartido pelo peso de cada venda no acordo. A conta é acumulada: soma o que já entrou, reparte o total e tira o que já
 * tinha sido repartido. Assim cada recebimento soma exatamente o que entrou, e no fim cada venda recebe exatamente a parte dela.
 *
 *   33,33 da A + 66,67 da B em 2 × 50,00 → 16,66 e 16,67 para a A, 33,34 e 33,33 para a B.
 *
 * Multa, juros e acréscimo seguem a mesma proporção. Conta sem venda (lançada à mão no Financeiro) não é de loja nenhuma.
 *
 * Tier 0: a empresa é sempre explícita.
 */
final class OrigemDoAcordo
{
    /** Iguais às do Financeiro (AgrupamentoDeTitulos): app/ não importa de Modules/. */
    private const GRUPO = 'agrupamento:';

    private const ACRESCIMO = 'renegociacao:';

    private const NIVEIS = 12;

    /** @var array<int, array<int, int>> acordo => venda => centavos */
    private array $pesos = [];

    /**
     * Os recebimentos de acordo que passaram por um caixa, dos acordos que receberam algo desde `$de`.
     *
     * @return list<array{id: int, dia: string, caixa: int, partes: array<int, array{loja: int, numero: string, centavos: int}>}>
     */
    public function recebidos(int $biz, string $de): array
    {
        if (! Schema::hasTable('fin_titulo_agrupamento_itens')) {
            return [];
        }
        $this->pesos = [];
        $linhas = DB::table('transaction_payments as p')->join('fin_titulo_baixas as b', 'b.transaction_payment_id', '=', 'p.id')->join('fin_titulos as f', 'f.id', '=', 'b.titulo_id')
            ->join('cash_register_transactions as m', 'm.id', '=', 'p.turno_linha_id')->join('cash_registers as c', 'c.id', '=', 'm.cash_register_id')
            ->where('p.business_id', $biz)->where('b.business_id', $biz)->where('f.business_id', $biz)->where('c.business_id', $biz)
            ->whereNull('p.transaction_id')->whereNotNull('p.parent_id')->whereNull('b.estorno_de_id')->where('f.origem_chave', 'like', self::GRUPO.'%')->orderBy('p.id')
            ->get(['p.id', 'm.amount', 'm.created_at', 'c.location_id', 'f.origem_chave'])
            ->map(fn (object $l) => ['id' => (int) $l->id, 'dia' => substr((string) $l->created_at, 0, 10), 'caixa' => (int) $l->location_id, 'valor' => self::centavos($l->amount), 'grupo' => self::grupo($l->origem_chave)]);
        $saida = [];
        foreach ($linhas->groupBy('grupo') as $grupo => $doGrupo) {
            if ($doGrupo->max('dia') < $de) {
                continue;
            }
            $pesos = $this->pesosDo($biz, (int) $grupo);
            [$entrou, $dado] = [0, []];
            foreach ($doGrupo as $l) {
                $entrou += $l['valor'];
                $partes = [];
                foreach (self::repartir($entrou, $pesos) as $venda => $ate) {
                    $partes[$venda] = $ate - ($dado[$venda] ?? 0);
                    $dado[$venda] = $ate;
                }
                $saida[] = ['id' => $l['id'], 'dia' => $l['dia'], 'caixa' => $l['caixa'], 'partes' => $partes];
            }
        }
        $vendas = DB::table('transactions')->where('business_id', $biz)->whereIn('id', array_keys($saida === [] ? [] : array_replace(...array_column($saida, 'partes'))))->get(['id', 'location_id', 'invoice_no'])->keyBy('id');

        return array_map(fn (array $r) => ['partes' => array_map(fn (int $venda, int $c) => ['loja' => (int) $vendas->get($venda)?->location_id, 'numero' => (string) $vendas->get($venda)?->invoice_no, 'centavos' => $c],
            array_combine(array_keys($r['partes']), array_keys($r['partes'])), $r['partes'])] + $r, $saida);
    }

    /** Quanto de cada venda entrou no acordo. Venda 0 = conta sem venda. @return array<int, int> */
    private function pesosDo(int $biz, int $grupo, int $nivel = 0): array
    {
        if (isset($this->pesos[$grupo])) {
            return $this->pesos[$grupo];
        }
        $pesos = [];
        foreach (DB::table('fin_titulo_agrupamento_itens')->where('business_id', $biz)->where('agrupamento_id', $grupo)->where('tipo', 'receber')->orderBy('id')->get(['titulo_id', 'valor']) as $i) {
            $t = $this->raiz($biz, (int) $i->titulo_id);
            $valor = self::centavos($i->valor);
            if (str_starts_with((string) $t?->origem_chave, self::ACRESCIMO)) {
                continue; // o acréscimo do acordo não veio de venda nenhuma: acompanha as outras contas
            }
            $partes = match (true) {
                $t?->origem === 'venda' && (int) $t->origem_id > 0 => [(int) $t->origem_id => $valor],
                str_starts_with((string) $t?->origem_chave, self::GRUPO) && $nivel < self::NIVEIS => self::repartir($valor, $this->pesosDo($biz, self::grupo($t->origem_chave), $nivel + 1)), // acordo do acordo
                default => [0 => $valor],
            };
            foreach ($partes as $venda => $v) {
                $pesos[$venda] = ($pesos[$venda] ?? 0) + $v;
            }
        }

        return $this->pesos[$grupo] = $pesos;
    }

    /** O título de onde este saiu, na baixa em partes. */
    private function raiz(int $biz, int $titulo): ?object
    {
        for ($n = 0; $n <= self::NIVEIS; $n++) {
            $t = DB::table('fin_titulos')->where('business_id', $biz)->where('id', $titulo)->first(['origem', 'origem_id', 'origem_chave', 'titulo_pai_id']);
            if ($t === null || $t->origem === 'venda' || str_starts_with((string) $t->origem_chave, self::GRUPO) || ! $t->titulo_pai_id) {
                return $t;
            }
            $titulo = (int) $t->titulo_pai_id;
        }

        return null;
    }

    /**
     * Reparte pelo peso, em centavos inteiros; a última parte fecha a soma.
     *
     * @param  array<int, int>  $pesos
     * @return array<int, int>
     */
    private static function repartir(int $valor, array $pesos): array
    {
        $soma = array_sum($pesos);
        if ($soma <= 0) {
            return [0 => $valor];
        }
        $resta = $valor;
        $partes = [];
        foreach ($pesos as $venda => $peso) {
            $partes[$venda] = $venda === array_key_last($pesos) ? $resta : intdiv($valor * $peso, $soma);
            $resta -= $partes[$venda];
        }

        return $partes;
    }

    private static function grupo(mixed $chave): int
    {
        return (int) substr((string) $chave, strlen(self::GRUPO));
    }

    private static function centavos(mixed $valor): int
    {
        return (int) round((float) $valor * 100);
    }
}
