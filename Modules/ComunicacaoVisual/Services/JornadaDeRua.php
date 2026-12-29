<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Horário de trabalho da equipe na rua, para agendar muitas lojas em sequência (US-COMVIS-073). Sem isto, a loja depois da
 * última do dia caía de madrugada, e a seguinte começava no minuto em que a anterior terminava.
 *
 * O padrão é das 8h às 18h, em dia útil, com 30 minutos entre uma loja e outra. Loja que só recebe à noite pede a janela
 * dela, que pode atravessar a meia-noite (22:00 às 06:00).
 */
final class JornadaDeRua
{
    public const ABRE = '08:00';

    public const FECHA = '18:00';

    public const ENTRE_LOJAS = 30;

    private readonly int $abre;

    private readonly int $duracao;

    /** @throws \DomainException horário que não é HH:MM */
    public function __construct(string $abre = self::ABRE, string $fecha = self::FECHA, public readonly int $entreLojas = self::ENTRE_LOJAS, private readonly bool $fimDeSemana = false)
    {
        $this->abre = self::minutos($abre);
        $this->duracao = (self::minutos($fecha) - $this->abre + 1440) % 1440 ?: 1440;
    }

    /** Quem começa fora do horário comum (loja à noite) trabalha dez horas a partir dali. */
    public static function de(CarbonInterface $inicio, ?string $abre = null, ?string $fecha = null, ?int $entreLojas = null, bool $fimDeSemana = false): self
    {
        $hora = $inicio->format('H:i');
        $fora = $hora < self::ABRE || $hora >= self::FECHA;

        return new self($abre ?? ($fora ? $hora : self::ABRE), $fecha ?? ($fora ? $inicio->copy()->addHours(10)->format('H:i') : self::FECHA), $entreLojas ?? self::ENTRE_LOJAS, $fimDeSemana || $inicio->isWeekend());
    }

    /** O primeiro horário, de `$quando` em diante, em que o serviço cabe inteiro na jornada. */
    public function proxima(CarbonInterface $quando, int $minutos): Carbon
    {
        if ($minutos > $this->duracao) {
            throw new \DomainException('O serviço de cada loja não cabe num dia de trabalho: diminua o tempo ou marque esta loja à mão.');
        }
        $quando = Carbon::instance($quando->toDateTime());
        for ($dia = $quando->copy()->startOfDay()->subDay(); ; $dia->addDay()) { // a jornada de ontem pode ter passado da meia-noite
            if (! $this->fimDeSemana && $dia->isWeekend()) {
                continue;
            }
            $abre = $dia->copy()->addMinutes($this->abre);
            $comeca = $abre->max($quando);
            if ($comeca->copy()->addMinutes($minutos)->lte($abre->copy()->addMinutes($this->duracao))) {
                return $comeca->copy();
            }
        }
    }

    private static function minutos(string $hora): int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hora, $m) !== 1) {
            throw new \DomainException('Informe a hora assim: 08:00.');
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }
}
