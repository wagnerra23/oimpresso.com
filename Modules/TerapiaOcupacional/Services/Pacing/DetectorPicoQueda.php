<?php

declare(strict_types=1);

namespace Modules\TerapiaOcupacional\Services\Pacing;

/**
 * Pico de atividade seguido de queda (US-TO-004) — serviço PURO: sem DB, sem sessão.
 *
 *  - pico:  no dia D, os blocos de atividade passam da cota combinada × `pico_fator`;
 *  - queda: no dia D+1, a energia média cai pelo menos `queda_energia` pontos OU a dor média sobe pelo
 *           menos `subida_dor` pontos, em relação ao dia D (escalas de 0 a 10).
 *
 * É o padrão "boom-bust" que o pacing tenta evitar. O resultado é um SINAL para a TO conversar com o
 * paciente; não é diagnóstico nem prescrição. Sem cota combinada, não há pico.
 */
final class DetectorPicoQueda
{
    /**
     * @param  array{blocos: int, energia: float, dor: float}|null  $diaPico
     * @param  array{blocos: int, energia: float, dor: float}|null  $diaSeguinte
     * @param  array{pico_fator: float, queda_energia: float, subida_dor: float}  $regra
     */
    public static function houve(?array $diaPico, ?array $diaSeguinte, ?int $cota, array $regra): bool
    {
        if ($diaPico === null || $diaSeguinte === null || $cota === null || $cota <= 0) {
            return false;
        }
        $pico = $diaPico['blocos'] > $cota * $regra['pico_fator'];
        $queda = ($diaPico['energia'] - $diaSeguinte['energia']) >= $regra['queda_energia']
            || ($diaSeguinte['dor'] - $diaPico['dor']) >= $regra['subida_dor'];

        return $pico && $queda;
    }

    /**
     * Lançamentos de um dia (um por período) → total de blocos e médias de energia e dor, com 1 casa.
     *
     * @param  iterable<array{energia: int, dor: int, blocos: int}>  $lancamentos
     * @return array{blocos: int, energia: float, dor: float}|null  null sem lançamento no dia
     */
    public static function agregado(iterable $lancamentos): ?array
    {
        $n = 0;
        $blocos = 0;
        $energia = 0;
        $dor = 0;
        foreach ($lancamentos as $l) {
            $n++;
            $blocos += (int) $l['blocos'];
            $energia += (int) $l['energia'];
            $dor += (int) $l['dor'];
        }

        return $n === 0 ? null : ['blocos' => $blocos, 'energia' => round($energia / $n, 1), 'dor' => round($dor / $n, 1)];
    }

    /** @return array{pico_fator: float, queda_energia: float, subida_dor: float} */
    public static function regra(): array
    {
        $c = (array) config('terapiaocupacional.pacing', []);

        return [
            'pico_fator' => (float) ($c['pico_fator'] ?? 1.5),
            'queda_energia' => (float) ($c['queda_energia'] ?? 3),
            'subida_dor' => (float) ($c['subida_dor'] ?? 3),
        ];
    }
}