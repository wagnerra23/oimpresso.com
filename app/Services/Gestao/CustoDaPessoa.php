<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use Illuminate\Support\Facades\DB;

/**
 * Quanto cada pessoa custa para a empresa por mês e por hora.
 *
 * Salário do cadastro, mais os encargos que a empresa informou (percentual do contador dela, sem
 * padrão nosso: zero enquanto não informar) e, se ela ligar, a provisão de 13º (1/12) e de férias com
 * o terço (1/12 × 4/3). A hora divide o mês pela jornada informada (220 h de padrão, art. 58 e 64 da CLT).
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class CustoDaPessoa
{
    /** @return array{encargos_pct:float, provisao:bool, horas_mes:float} */
    public function config(int $biz): array
    {
        $s = json_decode((string) DB::table('business')->where('id', $biz)->value('common_settings'), true);
        $c = is_array($s) ? (array) ($s['gestao_custo'] ?? []) : [];

        return [
            'encargos_pct' => min(200.0, max(0.0, (float) ($c['encargos_pct'] ?? 0))),
            'provisao' => (bool) ($c['provisao'] ?? false),
            'horas_mes' => max(1.0, (float) ($c['horas_mes'] ?? 220)),
        ];
    }

    public function salvarConfig(int $biz, array $c): void
    {
        DB::transaction(function () use ($biz, $c) {
            $empresa = \App\Business::whereKey($biz)->lockForUpdate()->firstOrFail();
            $empresa->common_settings = ['gestao_custo' => $c] + (array) $empresa->common_settings;
            $empresa->save();
        });
    }

    /** Partes do custo de um salário mensal; o total é a soma delas. */
    public static function partes(float $salario, array $config): array
    {
        $decimo = $config['provisao'] ? round($salario / 12, 2) : 0.0;
        $ferias = $config['provisao'] ? round($salario / 12 * 4 / 3, 2) : 0.0;
        $encargos = round(($salario + $decimo + $ferias) * $config['encargos_pct'] / 100, 2);

        return ['salario' => round($salario, 2), 'decimo' => $decimo, 'ferias' => $ferias, 'encargos' => $encargos, 'total' => round($salario + $decimo + $ferias + $encargos, 2)];
    }

    /** Salário mensal: o cadastro pode ser por mês, semana ou dia. */
    public static function mensal(float $valor, ?string $periodo): float
    {
        return match ($periodo) {
            'week' => $valor * 52 / 12,
            'day' => $valor * 30,
            default => $valor,
        };
    }

    /** @return array<int, array<string, float>> user_id => partes do custo no mês */
    public function porMes(int $biz, ?array $ids = null): array
    {
        $config = $this->config($biz);

        return DB::table('users')->where('business_id', $biz)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->where('essentials_salary', '>', 0)
            ->get(['id', 'essentials_salary', 'essentials_pay_period'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => self::partes(self::mensal((float) $u->essentials_salary, $u->essentials_pay_period), $config)])->all();
    }

    /** @return array<int, float> user_id => custo de uma hora */
    public function porHora(int $biz, array $ids): array
    {
        $horas = $this->config($biz)['horas_mes'];

        return array_map(fn ($p) => $p['total'] / $horas, $this->porMes($biz, $ids));
    }
}
