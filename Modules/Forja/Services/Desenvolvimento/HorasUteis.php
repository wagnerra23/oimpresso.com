<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Rh\CalendarioDaEmpresa;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Conta de prazo em hora útil: dia de semana, sem feriado, no expediente cadastrado no RH da empresa
 * de software (sem cadastro, das 8h às 18h).
 */
final class HorasUteis
{
    private string $abre = '08:00:00';

    private string $fecha = '18:00:00';

    public function __construct(private readonly PessoasDaEquipe $pessoas)
    {
        $e = app()->bound(CalendarioDaEmpresa::class) ? app(CalendarioDaEmpresa::class)->expediente(PessoasDaEquipe::empresa()) : null;
        if ($e !== null && $e['inicio'] < $e['fim']) {
            [$this->abre, $this->fecha] = [$e['inicio'], $e['fim']];
        }
    }

    public function entre(CarbonInterface $de, CarbonInterface $ate): float
    {
        $segundos = 0;
        foreach ($this->pessoas->diasUteis($de, $ate) as $dia) {
            $ini = max(CarbonImmutable::parse("{$dia} {$this->abre}")->timestamp, $de->getTimestamp());
            $fim = min(CarbonImmutable::parse("{$dia} {$this->fecha}")->timestamp, $ate->getTimestamp());
            $segundos += max(0, $fim - $ini);
        }

        return round($segundos / 3600, 2);
    }

    /** O instante em que se completam tantas horas úteis a partir de `$de`. */
    public function depois(CarbonInterface $de, float $horas): CarbonImmutable
    {
        $falta = (int) round($horas * 3600);
        $inicio = CarbonImmutable::parse($de);
        for ($semana = 0; $semana < 60; $semana++) {
            $ate = $inicio->addDays(6)->endOfDay();
            foreach ($this->pessoas->diasUteis($inicio, $ate) as $dia) {
                $ini = max(CarbonImmutable::parse("{$dia} {$this->abre}")->timestamp, $de->getTimestamp());
                $cabe = max(0, CarbonImmutable::parse("{$dia} {$this->fecha}")->timestamp - $ini);
                if ($cabe >= $falta) {
                    return CarbonImmutable::createFromTimestamp($ini + $falta, config('app.timezone'));
                }
                $falta -= $cabe;
            }
            $inicio = $ate->addSecond();
        }

        return $inicio;
    }
}
