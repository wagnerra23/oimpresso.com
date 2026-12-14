<?php

namespace Modules\Juridico\Services\Calculo;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Datas, tempo de contribuição, carência e idade (US-JURIDICO-009). Puro (DateTimeImmutable, sem Carbon).
 *
 * Convenção (a mesma do LeitorCnis): tempo em DIAS corridos da união dos períodos, sem contar concomitância duas
 * vezes; período sem fim vai até a data de referência. Anos = dias ÷ 365 (decimal) e a/m/d na convenção 365/30.
 * Carência = número de competências (meses civis) tocadas pelos períodos. Idade decimal = anos completos + dias
 * desde o último aniversário ÷ 365.
 */
final class Tempo
{
    public static function data(string $ymd): DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($ymd, 0, 10));
        if ($d === false) {
            throw new InvalidArgumentException("Data inválida: {$ymd}");
        }

        return $d;
    }

    public static function dias(DateTimeImmutable $a, DateTimeImmutable $b): int
    {
        return (int) $a->diff($b)->format('%r%a');
    }

    public static function proximaCompetencia(string $c): string
    {
        [$a, $m] = array_map('intval', explode('-', $c));

        return $m === 12 ? sprintf('%04d-01', $a + 1) : sprintf('%04d-%02d', $a, $m + 1);
    }

    /**
     * União dos períodos, cortada em $ate.
     *
     * @param  list<array{inicio: string, fim?: string|null}>  $periodos
     * @return list<array{0: DateTimeImmutable, 1: DateTimeImmutable}>
     */
    public static function uniao(array $periodos, DateTimeImmutable $ate): array
    {
        $lista = [];
        foreach ($periodos as $p) {
            $i = self::data((string) $p['inicio']);
            $f = ! empty($p['fim']) ? self::data((string) $p['fim']) : $ate;
            if ($f > $ate) {
                $f = $ate;
            }
            if ($f >= $i) {
                $lista[] = [$i, $f];
            }
        }
        usort($lista, static fn ($x, $y) => $x[0] <=> $y[0]);
        $unidos = [];
        foreach ($lista as [$i, $f]) {
            $n = count($unidos);
            if ($n > 0 && $i <= $unidos[$n - 1][1]->modify('+1 day')) {
                if ($f > $unidos[$n - 1][1]) {
                    $unidos[$n - 1][1] = $f;
                }

                continue;
            }
            $unidos[] = [$i, $f];
        }

        return $unidos;
    }

    /** @param  list<array{inicio: string, fim?: string|null}>  $periodos */
    public static function diasDeContribuicao(array $periodos, DateTimeImmutable $ate): int
    {
        $dias = 0;
        foreach (self::uniao($periodos, $ate) as [$i, $f]) {
            $dias += self::dias($i, $f) + 1;
        }

        return $dias;
    }

    /** @param  list<array{inicio: string, fim?: string|null}>  $periodos */
    public static function carenciaMeses(array $periodos, DateTimeImmutable $ate): int
    {
        $meses = [];
        foreach (self::uniao($periodos, $ate) as [$i, $f]) {
            for ($c = $i->format('Y-m'); $c <= $f->format('Y-m'); $c = self::proximaCompetencia($c)) {
                $meses[$c] = true;
            }
        }

        return count($meses);
    }

    public static function anos(int $dias): float
    {
        return $dias / 365;
    }

    /** @return array{anos: int, meses: int, dias: int} */
    public static function amd(int $dias): array
    {
        return ['anos' => intdiv($dias, 365), 'meses' => intdiv($dias % 365, 30), 'dias' => ($dias % 365) % 30];
    }

    public static function idadeCompleta(DateTimeImmutable $nascimento, DateTimeImmutable $em): int
    {
        return $nascimento->diff($em)->y;
    }

    public static function idadeDecimal(DateTimeImmutable $nascimento, DateTimeImmutable $em): float
    {
        $anos = self::idadeCompleta($nascimento, $em);
        $aniversario = $nascimento->modify("+{$anos} years");

        return $anos + self::dias($aniversario, $em) / 365;
    }

    /** Data em que a pessoa completa $idade anos (decimal: 61,5 = 61 anos e 6 meses). */
    public static function dataDaIdade(DateTimeImmutable $nascimento, float $idade): DateTimeImmutable
    {
        $anos = (int) floor($idade);
        $meses = (int) round(($idade - $anos) * 12);

        return $nascimento->modify("+{$anos} years")->modify("+{$meses} months");
    }
}
