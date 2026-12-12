<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Coletores;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vendas da empresa: vendas finalizadas e não canceladas em `transactions`.
 *
 * Fonte única da soma de vendas do motor: a fonte "vendas abaixo da meta" e a comparação
 * com a época do ano no resumo da manhã leem daqui, para os números baterem.
 *
 * Tier 0 (ADR 0093/0141): `business_id` vem do chamador e entra em TODA consulta. Lê
 * `transactions` direto (query builder) porque roda em CLI, onde o escopo global não filtra.
 */
final class VendasColetor
{
    /** Soma das vendas finalizadas e não canceladas em [de, ate). */
    public function soma(int $businessId, CarbonImmutable $de, CarbonImmutable $ate): float
    {
        if ($businessId <= 0 || ! Schema::hasTable('transactions')) {
            return 0.0;
        }

        return round((float) $this->vendasFinais($businessId)
            ->where('transaction_date', '>=', $de->startOfDay()->toDateTimeString())
            ->where('transaction_date', '<', $ate->startOfDay()->toDateTimeString())
            ->sum('final_total'), 2);
    }

    /**
     * Vendas do mês até ontem comparadas com a mesma época: os mesmos dias do mesmo mês no
     * ano passado e a média dos mesmos dias nos 3 meses anteriores.
     *
     * Null quando não dá para comparar: primeiro dia do mês (ainda não há dia completo) ou
     * nenhuma venda nos mesmos dias do ano passado. A média dos 3 meses só vem quando os 3
     * meses tiveram venda nesses dias (senão a média sairia puxada para baixo).
     *
     * @return array{dias: int, mes: float, ano_passado: float, media_3_meses: float|null}|null
     */
    public function comparacaoSazonal(int $businessId, CarbonImmutable $hoje): ?array
    {
        $hoje = $hoje->startOfDay();
        $dias = $hoje->day - 1; // dias completos do mês, até ontem (o ciclo roda de madrugada)
        if ($businessId <= 0 || $dias <= 0 || ! Schema::hasTable('transactions')) {
            return null;
        }

        $inicioMes = $hoje->startOfMonth();
        $iniAnoPassado = $inicioMes->subYearNoOverflow();
        $anoPassado = $this->soma($businessId, $iniAnoPassado, $iniAnoPassado->addDays(min($dias, $iniAnoPassado->daysInMonth)));
        if ($anoPassado <= 0) {
            return null; // sem a mesma época do ano passado não há comparação
        }

        $meses = [];
        foreach ([1, 2, 3] as $m) {
            $ini = $inicioMes->subMonthsNoOverflow($m);
            $meses[] = $this->soma($businessId, $ini, $ini->addDays(min($dias, $ini->daysInMonth)));
        }
        $media = min($meses) > 0 ? round(array_sum($meses) / 3, 2) : null;

        return [
            'dias'          => $dias,
            'mes'           => $this->soma($businessId, $inicioMes, $hoje),
            'ano_passado'   => $anoPassado,
            'media_3_meses' => $media,
        ];
    }

    private function vendasFinais(int $businessId): Builder
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'sell')
            ->where('status', 'final');
        if (Schema::hasColumn('transactions', 'cancelled_at')) {
            $q->whereNull('cancelled_at');
        }

        return $q;
    }
}
