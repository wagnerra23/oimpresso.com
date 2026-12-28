<?php

namespace Modules\Juridico\Services;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Vencimento de prazo (US-JURIDICO-005). Puro.
 *
 *  - dias úteis (processual, CPC art. 219): exclui o dia do começo e inclui o do vencimento (art. 224);
 *    sábado, domingo, feriado nacional e o recesso de 20 de dezembro a 20 de janeiro (art. 220) não contam;
 *  - expediente (tarefa interna do escritório, não é prazo): dias úteis sem a pausa do recesso;
 *  - dias corridos (administrativo, Lei 9.784/99 art. 66): conta todo dia; se vencer em dia sem expediente,
 *    passa para o próximo dia útil (art. 66 §1º);
 *  - penais (CPP art. 798): dias corridos, a contagem começa no primeiro dia útil depois da intimação (Súmula 310
 *    do STF) e, vencendo sem expediente, passa para o próximo dia útil; de 20/12 a 20/01 não corre (art. 798-A);
 *  - penais_ja: a mesma conta sem a pausa, para réu preso, Lei Maria da Penha e medida urgente (art. 798-A).
 *
 * Feriados: os nacionais fixos da config e a Sexta-feira Santa (móvel). Feriado local, ponto facultativo e
 * suspensão determinada pelo tribunal ou pelo órgão o advogado confere — a tela avisa.
 */
final class CalculadoraDePrazo
{
    /** @param  list<string>  $feriadosExtras  datas Y-m-d a mais (ex.: feriado municipal informado). */
    public function vencimento(CarbonImmutable $inicio, int $dias, string $contagem, array $feriadosExtras = []): CarbonImmutable
    {
        if ($dias < 1 || $dias > 3650) {
            throw new InvalidArgumentException('O prazo precisa ter de 1 a 3650 dias.');
        }
        $data = $inicio->startOfDay();

        if ($contagem === 'uteis' || $contagem === 'expediente') {
            $contados = 0;
            while ($contados < $dias) {
                $data = $data->addDay();
                if ($this->util($data, $feriadosExtras) && ($contagem === 'expediente' || ! $this->recesso($data))) {
                    $contados++;
                }
            }

            return $data;
        }

        if ($contagem === 'corridos') {
            $data = $data->addDays($dias);
            while (! $this->util($data, $feriadosExtras)) {
                $data = $data->addDay();
            }

            return $data;
        }

        if ($contagem === 'penais' || $contagem === 'penais_ja') {
            $para = fn (CarbonImmutable $d) => $contagem === 'penais' && $this->recesso($d);
            do {
                $data = $data->addDay();
            } while (! $this->util($data, $feriadosExtras) || $para($data));
            for ($contados = 1; $contados < $dias;) {
                $data = $data->addDay();
                $contados += $para($data) ? 0 : 1;
            }
            while (! $this->util($data, $feriadosExtras) || $para($data)) {
                $data = $data->addDay();
            }

            return $data;
        }

        throw new InvalidArgumentException("Contagem desconhecida: {$contagem}.");
    }

    /** @param  list<string>  $feriadosExtras */
    public function util(CarbonImmutable $data, array $feriadosExtras = []): bool
    {
        if ($data->isWeekend()) {
            return false;
        }
        if (in_array($data->format('m-d'), (array) config('juridico.feriados_nacionais', []), true)) {
            return false;
        }
        if ($data->isSameDay($this->pascoa($data->year)->subDays(2))) {
            return false; // Sexta-feira Santa
        }

        return ! in_array($data->toDateString(), $feriadosExtras, true);
    }

    /** Recesso forense: prazos processuais suspensos de 20 de dezembro a 20 de janeiro (CPC art. 220). */
    public function recesso(CarbonImmutable $data): bool
    {
        $md = $data->format('m-d');

        return $md >= '12-20' || $md <= '01-20';
    }

    /** Domingo de Páscoa (algoritmo de Meeus/Jones/Butcher, calendário gregoriano). */
    private function pascoa(int $ano): CarbonImmutable
    {
        $a = $ano % 19;
        $b = intdiv($ano, 100);
        $c = $ano % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::parse(sprintf('%04d-%02d-%02d', $ano, $mes, $dia))->startOfDay();
    }
}
