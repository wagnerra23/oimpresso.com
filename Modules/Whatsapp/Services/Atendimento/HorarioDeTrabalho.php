<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Contracts\Rh\CalendarioDaEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * O expediente do atendimento: o da fila, senão o da empresa, senão o turno do RH, senão 24 horas.
 * Feriado vem do cadastro do RH ({@see CalendarioDaEmpresa}). Fila de plantão não para.
 */
final class HorarioDeTrabalho
{
    private const DIAS_A_FRENTE = 60;

    /** @var array<string, array<string, true>> feriados já lidos por empresa */
    private array $feriados = [];

    /** @var array<int, string> */
    private array $fusos = [];

    public function __construct(private readonly RecursosDoAtendimento $recursos) {}

    /** Agora no fuso da empresa: rotina da agenda não passa pelo middleware que acerta o relógio. */
    public function agora(int $biz): Carbon
    {
        return Carbon::now($this->fuso($biz));
    }

    /** Hora gravada no banco (sem fuso) lida no fuso da empresa. */
    public function ler(int $biz, ?string $gravado): ?Carbon
    {
        return $gravado === null || $gravado === '' ? null : Carbon::parse($gravado, $this->fuso($biz));
    }

    /** O mesmo instante com o relógio da empresa, que é o que se grava. */
    public function noFuso(int $biz, Carbon $quando): Carbon
    {
        return $quando->copy()->setTimezone($this->fuso($biz));
    }

    private function fuso(int $biz): string
    {
        return $this->fusos[$biz] ??= (string) (DB::table('business')->where('id', $biz)->value('time_zone') ?: config('app.timezone'));
    }

    public function aberto(int $biz, Carbon $quando, array $regras = []): bool
    {
        foreach ($this->faixas($biz, $quando, $regras) as [$de, $ate]) {
            if ($quando->gte($de) && $quando->lt($ate)) {
                return true;
            }
        }

        return false;
    }

    /** `$minutos` de expediente depois de `$de`. Sem expediente nos próximos 60 dias, conta corrido. */
    public function somar(int $biz, Carbon $de, int $minutos, array $regras = []): Carbon
    {
        $falta = $minutos * 60;
        for ($d = 0; $d <= self::DIAS_A_FRENTE; $d++) {
            foreach ($this->faixas($biz, $de->copy()->addDays($d), $regras) as [$inicio, $fim]) {
                $inicio = $inicio->max($de);
                if ($inicio->gte($fim)) {
                    continue;
                }
                $cabe = (int) $inicio->diffInSeconds($fim, true);
                if ($falta <= $cabe) {
                    return $inicio->copy()->addSeconds($falta);
                }
                $falta -= $cabe;
            }
        }

        return $de->copy()->addMinutes($minutos);
    }

    public function proximaAbertura(int $biz, Carbon $de, array $regras = []): ?Carbon
    {
        for ($d = 0; $d <= self::DIAS_A_FRENTE; $d++) {
            foreach ($this->faixas($biz, $de->copy()->addDays($d), $regras) as [$inicio, $fim]) {
                if ($fim->gt($de)) {
                    return $inicio->max($de)->copy();
                }
            }
        }

        return null;
    }

    /** @return list<array{0: Carbon, 1: Carbon}> as faixas de expediente do dia */
    private function faixas(int $biz, Carbon $dia, array $regras): array
    {
        $corrido = [[$dia->copy()->startOfDay(), $dia->copy()->addDay()->startOfDay()]];
        if ($regras['plantao'] ?? false) {
            return $corrido;
        }
        $horario = ($regras['horario'] ?? []) ?: ((array) $this->recursos->ajuste($biz, 'horario') ?: $this->doRh($biz));
        if ($horario === null) {
            return $corrido;
        }
        if ($this->feriado($biz, $dia)) {
            return [];
        }

        return array_values(array_map(
            fn (array $f) => [$dia->copy()->setTimeFromTimeString((string) $f[0]), $dia->copy()->setTimeFromTimeString((string) $f[1])],
            (array) ($horario[$dia->dayOfWeek] ?? []),
        ));
    }

    /** @return array<int, list<array{0: string, 1: string}>>|null */
    private function doRh(int $biz): ?array
    {
        $turno = app()->bound(CalendarioDaEmpresa::class) ? app(CalendarioDaEmpresa::class)->expediente($biz) : null;
        if ($turno === null) {
            return null;
        }

        return collect(range(0, 6))->reject(fn (int $d) => in_array($d, $turno['folgas'], true))
            ->mapWithKeys(fn (int $d) => [$d => [[$turno['inicio'], $turno['fim']]]])->all();
    }

    private function feriado(int $biz, Carbon $dia): bool
    {
        if (! app()->bound(CalendarioDaEmpresa::class)) {
            return false;
        }
        $mes = $biz.'|'.$dia->format('Y-m');
        $this->feriados[$mes] ??= array_fill_keys(app(CalendarioDaEmpresa::class)->diasNaoUteis($biz, null, $dia->copy()->startOfMonth(), $dia->copy()->endOfMonth()), true);

        return isset($this->feriados[$mes][$dia->toDateString()]);
    }
}
