<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Automacao;

use Illuminate\Support\Carbon;

/**
 * Sugere imprimir juntas as peças do mesmo material (US-COMVIS-058): menos troca de bobina, sem criar atraso.
 *
 * Percorre a fila e puxa para logo depois a próxima peça do mesmo material. Só puxa se nenhuma peça passar a terminar
 * depois do prazo dela (peça que já atrasava não pode atrasar mais). Só sugere; a ordem oficial continua a da fila.
 */
final class MenosTrocas
{
    /**
     * @param  list<array<string, mixed>>  $fila  da FilaDaProducao, na ordem dela
     * @return array{trocas_hoje: int, trocas: int, ordem: list<array{item_id: int, numero: string, descricao: string, material: string|null}>}|null nulo se não melhora
     */
    public function sugerir(array $fila, ?float $m2PorDia): ?array
    {
        if ($m2PorDia === null || $m2PorDia <= 0) {
            return null;
        }
        $fila = array_values(array_filter($fila, fn (array $p) => ! $p['parada']));
        $hoje = self::trocas($fila);
        for ($i = 0; $i < count($fila) - 1; $i++) {
            if ($fila[$i + 1]['material'] === $fila[$i]['material']) {
                continue;
            }
            for ($j = $i + 2; $j < count($fila); $j++) {
                if ($fila[$j]['material'] !== $fila[$i]['material'] || $fila[$i]['material'] === null) {
                    continue;
                }
                $nova = $fila;
                $nova = [...array_slice($nova, 0, $i + 1), $fila[$j], ...array_slice($nova, $i + 1, $j - $i - 1), ...array_slice($nova, $j + 1)];
                if (self::trocas($nova) < self::trocas($fila) && self::semAtrasoNovo($fila, $nova, $m2PorDia)) {
                    $fila = $nova;
                }
                break;
            }
        }
        $trocas = self::trocas($fila);

        return $trocas >= $hoje ? null : ['trocas_hoje' => $hoje, 'trocas' => $trocas,
            'ordem' => array_map(fn (array $p) => ['item_id' => $p['item_id'], 'numero' => $p['numero'], 'descricao' => $p['descricao'], 'material' => $p['material']], $fila)];
    }

    /** @param list<array<string, mixed>> $fila */
    private static function trocas(array $fila): int
    {
        $n = 0;
        foreach ($fila as $k => $p) {
            $n += $k > 0 && $p['material'] !== $fila[$k - 1]['material'] ? 1 : 0;
        }

        return $n;
    }

    /** @param list<array<string, mixed>> $antes @param list<array<string, mixed>> $depois */
    private static function semAtrasoNovo(array $antes, array $depois, float $m2PorDia): bool
    {
        $era = self::prontas($antes, $m2PorDia);
        foreach (self::prontas($depois, $m2PorDia) as $id => [$pronta, $prazo]) {
            if ($prazo !== null && $pronta > $prazo && $pronta > $era[$id][0]) {
                return false;
            }
        }

        return true;
    }

    /** Mesma conta da FilaDaProducao. @param list<array<string, mixed>> $fila @return array<int, array{0: string, 1: string|null}> */
    private static function prontas(array $fila, float $m2PorDia): array
    {
        $soma = 0.0;
        $r = [];
        foreach ($fila as $p) {
            $soma += $p['falta_m2'];
            $dia = Carbon::today();
            while ($dia->isWeekend()) {
                $dia->addDay();
            }
            $dia->addWeekdays(max(0, (int) ceil(round($soma / $m2PorDia, 6)) - 1))->addDays((int) ceil(($p['secagem_horas'] ?? 0) / 24));
            $r[$p['item_id']] = [$dia->toDateString(), $p['prazo']];
        }

        return $r;
    }
}
