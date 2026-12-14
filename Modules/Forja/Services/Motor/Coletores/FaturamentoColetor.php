<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Coletores;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faturamento dos últimos 30 dias (vendas finalizadas) — base do limiar de aviso.
 * Tier 0: `business_id` explícito; CLI não tem sessão.
 */
final class FaturamentoColetor
{
    public function ultimos30Dias(int $businessId, CarbonImmutable $hoje): float
    {
        if ($businessId <= 0 || ! Schema::hasTable('transactions')) {
            return 0.0;
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $soma = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'sell')
            ->where('status', 'final')
            ->where('transaction_date', '>=', $hoje->subDays(30)->startOfDay()->toDateTimeString())
            ->where('transaction_date', '<', $hoje->addDay()->startOfDay()->toDateTimeString())
            ->sum('final_total');

        return round((float) $soma, 2);
    }
}
