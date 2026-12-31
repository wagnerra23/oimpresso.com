<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prazos e notas de tudo o que o filtro da lista de vendas alcança, e não só da página aberta (UC-SIDX-43).
 * As faixas são as da linha (`SellController@inertiaList`: `sla_kind` e `fiscal_status`). Duas leituras, sem trazer venda nenhuma.
 */
final class CartoesDoFiltro
{
    /**
     * @param  Builder<Transaction>  $lista  a consulta da lista, já com empresa, lojas, pessoa e filtros; não é alterada
     * @return array{prazos: array{em_dia: int, atrasando: int, estourado: int}, por_atraso: array{ate_30: float, ate_60: float, mais_de_60: float}, notas: array{autorizadas: int, processando: int, rejeitadas: int}}
     */
    public function ler(int $businessId, Builder $lista): array
    {
        // Dias até vencer; nulo sem prazo combinado. O dia é o da empresa: o CURDATE() do banco vira às 21h de Brasília.
        $dias = "IF(COALESCE(transactions.pay_term_number, 0) <> 0 AND transactions.pay_term_type IN ('days', 'months'), DATEDIFF(IF(transactions.pay_term_type = 'days', "
            .'DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY), DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH)), ?), NULL)';
        $abertas = DB::query()->fromSub(
            (clone $lista)->whereRaw("COALESCE(transactions.payment_status, '') <> 'paid'")->whereRaw(Transaction::sqlSemBonificacao('transactions.sub_type'))
                ->select('transactions.final_total')->selectRaw("{$dias} as dias", [now()->toDateString()])->toBase(),
            'a',
        )->selectRaw('COALESCE(SUM(dias < 0), 0) as estourado, COALESCE(SUM(dias BETWEEN 0 AND 7), 0) as atrasando, COALESCE(SUM(dias IS NULL OR dias > 7), 0) as em_dia, '
            .'COALESCE(SUM(IF(dias >= -30, final_total, 0)), 0) as ate_30, COALESCE(SUM(IF(dias BETWEEN -60 AND -31, final_total, 0)), 0) as ate_60, COALESCE(SUM(IF(dias < -60, final_total, 0)), 0) as mais_de_60')->first();

        $notas = Schema::hasTable('nfe_emissoes')
            ? DB::table('nfe_emissoes')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('status', ['autorizada', 'pendente', 'rejeitada', 'denegada'])
                ->whereIn('transaction_id', (clone $lista)->select('transactions.id')->toBase())
                ->groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status')
            : collect();

        return [
            'prazos' => ['em_dia' => (int) $abertas->em_dia, 'atrasando' => (int) $abertas->atrasando, 'estourado' => (int) $abertas->estourado],
            'por_atraso' => ['ate_30' => (float) $abertas->ate_30, 'ate_60' => (float) $abertas->ate_60, 'mais_de_60' => (float) $abertas->mais_de_60],
            'notas' => ['autorizadas' => (int) ($notas['autorizada'] ?? 0), 'processando' => (int) ($notas['pendente'] ?? 0), 'rejeitadas' => (int) ($notas['rejeitada'] ?? 0) + (int) ($notas['denegada'] ?? 0)],
        ];
    }
}
