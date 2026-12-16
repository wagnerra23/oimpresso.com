<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;

/**
 * Quando um lembrete ou uma rotina do dono dispara, e como dizer isso em palavras. Puro PHP: a
 * mesma agenda e o mesmo relógio dão sempre o mesmo próximo disparo.
 *
 * O dono fala no fuso de Brasília (America/Sao_Paulo); o banco guarda o disparo em UTC.
 *
 * Formatos (`agenda`):
 * - `['tipo' => 'uma_vez', 'em' => 'Y-m-d H:i']` (hora de parede em Brasília);
 * - `['tipo' => 'diaria', 'hora' => 'HH:MM']`;
 * - `['tipo' => 'semanal', 'dias' => [1, 4], 'hora' => 'HH:MM']` (ISO: 1 = segunda);
 * - `['tipo' => 'mensal', 'dia' => 5, 'hora' => 'HH:MM']` (dia que não existe no mês = último dia).
 */
final class Agenda
{
    public const FUSO = 'America/Sao_Paulo';

    public const DIAS = [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 7 => 'domingo'];

    /**
     * Próximo disparo, em UTC, estritamente depois de `$depoisDe`. Lembrete (`uma_vez`) devolve a
     * própria data se ainda está por vir, ou null se já passou.
     *
     * @param  array<string, mixed>  $agenda
     */
    public static function proximo(array $agenda, CarbonImmutable $depoisDe): ?CarbonImmutable
    {
        $local = $depoisDe->setTimezone(self::FUSO);
        $tipo = (string) ($agenda['tipo'] ?? '');

        if ($tipo === 'uma_vez') {
            $em = self::emLocal($agenda);
            if ($em === null) {
                return null;
            }

            return $em->greaterThan($local) ? $em->utc() : null;
        }

        [$h, $m] = self::horaMinuto((string) ($agenda['hora'] ?? ''));
        if ($h === null) {
            return null;
        }

        if ($tipo === 'diaria') {
            $c = $local->setTime($h, $m);

            return ($c->greaterThan($local) ? $c : $c->addDay())->utc();
        }

        if ($tipo === 'semanal') {
            $dias = self::dias($agenda);
            if ($dias === []) {
                return null;
            }
            for ($i = 0; $i <= 7; $i++) {
                $c = $local->addDays($i)->setTime($h, $m);
                if (in_array((int) $c->dayOfWeekIso, $dias, true) && $c->greaterThan($local)) {
                    return $c->utc();
                }
            }

            return null;
        }

        if ($tipo === 'mensal') {
            $dia = (int) ($agenda['dia'] ?? 0);
            if ($dia < 1 || $dia > 31) {
                return null;
            }
            for ($i = 0; $i <= 2; $i++) {
                $mes = $local->startOfMonth()->addMonthsNoOverflow($i);
                $c = $mes->setDate((int) $mes->year, (int) $mes->month, min($dia, (int) $mes->daysInMonth))->setTime($h, $m);
                if ($c->greaterThan($local)) {
                    return $c->utc();
                }
            }
        }

        return null;
    }

    /**
     * O instante no fuso do app (`app.timezone`), para gravar e comparar colunas de data: o
     * Eloquent e o query builder gravam a hora de parede do Carbon sem converter o fuso.
     */
    public static function noFusoDoApp(CarbonImmutable $instante): CarbonImmutable
    {
        return $instante->setTimezone((string) config('app.timezone', 'UTC'));
    }

    /**
     * "toda segunda às 8h", "de segunda a sexta às 7h30", "todo dia 5 às 8h", "todo dia às 8h",
     * "sexta, 18/12 às 9h".
     *
     * @param  array<string, mixed>  $agenda
     */
    public static function descricao(array $agenda): string
    {
        $tipo = (string) ($agenda['tipo'] ?? '');
        if ($tipo === 'uma_vez') {
            $em = self::emLocal($agenda);

            return $em === null ? 'data inválida' : self::DIAS[(int) $em->dayOfWeekIso].', '.$em->format('d/m').' às '.self::hora($em->format('H:i'));
        }
        $hora = ' às '.self::hora((string) ($agenda['hora'] ?? ''));

        return match ($tipo) {
            'diaria'  => 'todo dia'.$hora,
            'mensal'  => 'todo dia '.(int) ($agenda['dia'] ?? 1).$hora,
            'semanal' => self::semana(self::dias($agenda)).$hora,
            default   => 'agenda inválida',
        };
    }

    /** "08:00" → "8h"; "07:30" → "7h30". */
    public static function hora(string $hhmm): string
    {
        [$h, $m] = self::horaMinuto($hhmm);
        if ($h === null) {
            return $hhmm;
        }

        return $h.'h'.($m > 0 ? sprintf('%02d', $m) : '');
    }

    /** @return array{0: ?int, 1: int} */
    public static function horaMinuto(string $hhmm): array
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $x) !== 1) {
            return [null, 0];
        }

        return [(int) $x[1], (int) $x[2]];
    }

    /** @param  list<int>  $dias */
    private static function semana(array $dias): string
    {
        if ($dias === [1, 2, 3, 4, 5]) {
            return 'de segunda a sexta';
        }
        if ($dias === [1, 2, 3, 4, 5, 6, 7]) {
            return 'todo dia';
        }
        $nomes = array_map(static fn (int $d): string => self::DIAS[$d], $dias);
        $ultimo = array_pop($nomes);
        $lista = $nomes === [] ? $ultimo : implode(', ', $nomes).' e '.$ultimo;
        $genero = in_array($dias[0], [6, 7], true) ? 'todo ' : 'toda ';

        return $genero.$lista;
    }

    /**
     * @param  array<string, mixed>  $agenda
     * @return list<int>
     */
    private static function dias(array $agenda): array
    {
        $dias = [];
        foreach ((array) ($agenda['dias'] ?? []) as $d) {
            $d = (int) $d;
            if ($d >= 1 && $d <= 7 && ! in_array($d, $dias, true)) {
                $dias[] = $d;
            }
        }
        sort($dias);

        return $dias;
    }

    /** @param  array<string, mixed>  $agenda */
    private static function emLocal(array $agenda): ?CarbonImmutable
    {
        $em = (string) ($agenda['em'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $em) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d H:i', $em, self::FUSO) ?: null;
    }
}
