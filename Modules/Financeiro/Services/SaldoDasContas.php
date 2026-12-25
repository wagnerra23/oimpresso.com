<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quanto a empresa tem hoje nas contas, para a projeção do caixa (US-FIN-098).
 *
 * Conta com saldo informado pelo banco (`fin_contas_bancarias.saldo_cached`) vale esse saldo. A conta sem
 * ele vale o saldo do núcleo: crédito menos débito de `account_transactions`, sem movimento apagado, a mesma
 * soma que a tela Contas bancárias mostra (App\Services\Contas\ContasDoNucleo::consulta, que pede uma pessoa
 * porque filtra por local; aqui a conta é da empresa inteira). Nunca as duas para a mesma conta.
 *
 * Conta encerrada e conta sem nenhum movimento ficam de fora: a segunda não é saldo zero, é saldo que
 * ninguém informou.
 */
final class SaldoDasContas
{
    /** @return array{saldo: float, contas: list<int>, nomes: list<string>} contas do núcleo (`accounts.id`) que entraram */
    public function hoje(int $businessId): array
    {
        $doBanco = DB::table('fin_contas_bancarias')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->whereNotNull('saldo_cached')
            ->pluck('saldo_cached', 'account_id');

        $saldo = (float) $doBanco->sum();
        $contas = $doBanco->keys()->map(fn ($id) => (int) $id)->all();

        $doNucleo = Schema::hasTable('account_transactions')
            ? DB::table('accounts as a')
                ->join('account_transactions as m', 'm.account_id', '=', 'a.id')
                ->where('a.business_id', $businessId)
                ->whereNull('a.deleted_at')
                ->where('a.is_closed', 0)
                ->whereNull('m.deleted_at')
                ->whereNotIn('a.id', $contas)
                ->groupBy('a.id', 'a.name')
                ->orderBy('a.id')
                ->get(['a.id', 'a.name', DB::raw("SUM(CASE WHEN m.type = 'credit' THEN m.amount ELSE -m.amount END) AS saldo")])
            : collect();

        return [
            'saldo' => round($saldo + (float) $doNucleo->sum('saldo'), 2),
            'contas' => array_merge($contas, $doNucleo->map(fn (object $c) => (int) $c->id)->all()),
            'nomes' => $doNucleo->map(fn (object $c) => (string) $c->name)->values()->all(),
        ];
    }
}
