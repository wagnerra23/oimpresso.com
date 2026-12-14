<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\Gerente\Agenda;

/**
 * O teto diário de gasto com IA do trabalhador, por empresa (US-FORJA-017).
 *
 * - O teto vem de `projectmgmt.motor.trabalho_longo_teto_dia_usd` (padrão conservador). Zero ou
 *   menos = o trabalhador não chama a IA nesse dia.
 * - Antes de cada chamada, `cabe()` confere se o gasto do dia mais a estimativa de uma chamada
 *   (`trabalho_longo_custo_estimado_usd`) ainda fica dentro do teto. Depois, `registrar()` soma o
 *   custo real no banco (incremento, sem ler e regravar: duas rodadas juntas não perdem soma).
 * - O dia é o do fuso das empresas (America/Sao_Paulo), o mesmo do resto do gerente.
 *
 * Tier 0: `business_id` explícito em toda consulta (roda na fila, sem sessão).
 */
class GastoDeIa
{
    private const TABELA = 'forja_motor_gastos_ia';

    public static function teto(): float
    {
        return max(0.0, (float) config('projectmgmt.motor.trabalho_longo_teto_dia_usd', 0.5));
    }

    public static function estimativa(): float
    {
        return max(0.0, (float) config('projectmgmt.motor.trabalho_longo_custo_estimado_usd', 0.02));
    }

    public function doDia(int $businessId, CarbonImmutable $agora): float
    {
        if ($businessId <= 0 || ! Schema::hasTable(self::TABELA)) {
            return 0.0;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (fila, sem sessão)

        return (float) DB::table(self::TABELA)->where('business_id', $businessId)->where('dia', self::dia($agora))->value('custo_usd');
    }

    /** Ainda cabe uma chamada hoje? */
    public function cabe(int $businessId, CarbonImmutable $agora): bool
    {
        $teto = self::teto();

        return $teto > 0 && $this->doDia($businessId, $agora) + self::estimativa() <= $teto + 1e-9;
    }

    public function registrar(int $businessId, CarbonImmutable $agora, float $custo): void
    {
        if ($businessId <= 0 || ! Schema::hasTable(self::TABELA)) {
            return;
        }
        $custo = max(0.0, round($custo, 6));
        $dia = self::dia($agora);
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        DB::table(self::TABELA)->insertOrIgnore(['business_id' => $businessId, 'dia' => $dia, 'custo_usd' => 0, 'chamadas' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table(self::TABELA)->where('business_id', $businessId)->where('dia', $dia)->update([
            'custo_usd'  => DB::raw('custo_usd + '.number_format($custo, 6, '.', '')),
            'chamadas'   => DB::raw('chamadas + 1'),
            'updated_at' => now(),
        ]);
    }

    private static function dia(CarbonImmutable $agora): string
    {
        return $agora->setTimezone(Agenda::FUSO)->toDateString();
    }
}
