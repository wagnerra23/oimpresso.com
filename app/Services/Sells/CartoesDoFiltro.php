<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prazos, notas e abas de tudo o que o filtro da lista de vendas alcança, e não só da página aberta (UC-SIDX-45 e 46).
 * As faixas são as da linha (`SellController@inertiaList`: `sla_kind` e `fiscal_status`). Uma leitura agrupada, sem trazer
 * venda nenhuma; com uma aba aberta, mais uma, só das vendas dela.
 */
final class CartoesDoFiltro
{
    /**
     * @param  Builder<Transaction>  $lista  a consulta da lista, já com empresa, lojas, pessoa e filtros; não é alterada
     * @param  Builder<Transaction>  $semAba  a mesma, antes do filtro da aba (Paga, Pendente, Faturada, Cancelada); não é alterada
     * @param  array<int, float>  $soNoFinanceiro  venda => o que entrou só pelo Financeiro, das vendas de `$lista`
     * @return array{abas: array{todas: int, paga: int, pendente: int, faturada: int, cancelada: int}, prazos: array{em_dia: int, atrasando: int, estourado: int}, por_atraso: array{ate_30: float, ate_60: float, mais_de_60: float}, notas: array{autorizadas: int, processando: int, rejeitadas: int}}
     */
    public function ler(int $businessId, Builder $lista, Builder $semAba, array $soNoFinanceiro = []): array
    {
        $todas = $this->grupos($businessId, $semAba);
        $grupos = $lista->toRawSql() === $semAba->toRawSql() ? $todas : $this->grupos($businessId, $lista);
        $abertas = $grupos->where('aberta', 1);
        $vendas = static fn (Collection $g, string $campo, array $valores): int => (int) $g->whereIn($campo, $valores)->sum('n');
        $recebido = $this->porFaixa($businessId, $lista, $soNoFinanceiro);
        $valor = static fn (array $faixas): float => round(max(0.0, (float) $abertas->whereIn('faixa', $faixas)->sum('valor') - array_sum(array_intersect_key($recebido, array_flip($faixas)))), 2);

        return [
            // Cada aba diz quantas vendas ela mostra ao ser aberta: os critérios dos filtros `payment_status` (`open`, na Pendente) e `fiscal_status`.
            'abas' => ['todas' => (int) $todas->sum('n'), 'paga' => $vendas($todas, 'pago', ['paid']), 'pendente' => (int) $todas->where('aberta', 1)->sum('n'),
                'faturada' => $vendas($todas, 'nota', ['autorizada']), 'cancelada' => $vendas($todas, 'nota', ['cancelada'])],
            'prazos' => ['em_dia' => $vendas($abertas, 'faixa', ['sem_prazo', 'em_dia']), 'atrasando' => $vendas($abertas, 'faixa', ['atrasando']), 'estourado' => $vendas($abertas, 'faixa', ['ate_30', 'ate_60', 'mais_de_60'])],
            'por_atraso' => ['ate_30' => $valor(['em_dia', 'atrasando', 'ate_30']), 'ate_60' => $valor(['ate_60']), 'mais_de_60' => $valor(['mais_de_60'])],
            'notas' => ['autorizadas' => $vendas($grupos, 'nota', ['autorizada']), 'processando' => $vendas($grupos, 'nota', ['pendente']), 'rejeitadas' => $vendas($grupos, 'nota', ['rejeitada', 'denegada'])],
        ];
    }

    /**
     * Quantas vendas e quanto falta receber, por situação do pagamento, situação da nota e faixa de prazo. O que entrou
     * só pelo Financeiro sai depois, em `porFaixa()`.
     *
     * @param  Builder<Transaction>  $vendas
     * @return Collection<int, \stdClass>  pago, nota, faixa, aberta, n e valor
     */
    private function grupos(int $businessId, Builder $vendas): Collection
    {
        return $this->linhas($businessId, $vendas)
            ->selectRaw('pago, nota, aberta, '.self::FAIXA.' as faixa, COUNT(*) as n, SUM(falta) as valor')
            ->groupBy('pago', 'nota', 'aberta', 'faixa')->get();
    }

    /**
     * O recebido só pelo Financeiro das vendas ainda em aberto, somado por faixa.
     *
     * @param  Builder<Transaction>  $vendas
     * @param  array<int, float>  $soNoFinanceiro
     * @return array<string, float>
     */
    private function porFaixa(int $businessId, Builder $vendas, array $soNoFinanceiro): array
    {
        $soma = [];
        foreach (array_chunk(array_keys($soNoFinanceiro), 1000) as $ids) {
            foreach ($this->linhas($businessId, (clone $vendas)->whereIn('transactions.id', $ids))->where('aberta', 1)->selectRaw('id, '.self::FAIXA.' as faixa')->get() as $v) {
                $soma[$v->faixa] = ($soma[$v->faixa] ?? 0.0) + $soNoFinanceiro[(int) $v->id];
            }
        }

        return $soma;
    }

    private const FAIXA = "CASE WHEN dias IS NULL THEN 'sem_prazo' WHEN dias > 7 THEN 'em_dia' WHEN dias >= 0 THEN 'atrasando' WHEN dias >= -30 THEN 'ate_30' WHEN dias >= -60 THEN 'ate_60' ELSE 'mais_de_60' END";

    /** @param  Builder<Transaction>  $vendas */
    private function linhas(int $businessId, Builder $vendas): \Illuminate\Database\Query\Builder
    {
        // Dias até vencer; nulo sem prazo combinado. O dia é o da empresa: o CURDATE() do banco vira às 21h de Brasília.
        $dias = "IF(COALESCE(transactions.pay_term_number, 0) <> 0 AND transactions.pay_term_type IN ('days', 'months'), DATEDIFF(IF(transactions.pay_term_type = 'days', "
            .'DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY), DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH)), ?), NULL)';
        $temNota = Schema::hasTable('nfe_emissoes');
        $aberta = "COALESCE(transactions.payment_status, '') <> 'paid' AND ".Transaction::sqlSemBonificacao('transactions.sub_type');
        $linhas = (clone $vendas)
            // Uma emissão por venda (`nfe_emissoes_biz_tx_unique`): a junção não repete a venda.
            ->when($temNota, fn (Builder $q) => $q->leftJoin('nfe_emissoes as ne_c', fn ($j) => $j->on('ne_c.transaction_id', '=', 'transactions.id')->where('ne_c.business_id', $businessId)->whereNull('ne_c.deleted_at')))
            ->select('transactions.id')
            ->selectRaw("COALESCE(transactions.payment_status, '') as pago, ".($temNota ? "COALESCE(ne_c.status, '')" : "''").' as nota')
            ->selectRaw("{$aberta} as aberta")
            // O mesmo "falta" da linha e do rodapé: o total menos o que foi pago na venda, já sem o troco.
            ->selectRaw("IF({$aberta}, GREATEST(0, transactions.final_total - (SELECT COALESCE(SUM(IF(tp_c.is_return = 1, -1 * tp_c.amount, tp_c.amount)), 0) FROM transaction_payments as tp_c WHERE tp_c.transaction_id = transactions.id)), 0) as falta")
            ->selectRaw("{$dias} as dias", [now()->toDateString()]);

        return DB::query()->fromSub($linhas->toBase(), 'v');
    }
}
