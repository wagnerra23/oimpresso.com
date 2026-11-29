<?php

namespace Modules\DiagnosticoFibro\Entities;

use LogicException;

/** Linha que só se inclui (ADR 0458 D8): o model recusa alterar e apagar; o banco também (trigger). */
trait SoInclusao
{
    protected static function bootSoInclusao(): void
    {
        static::updating(static fn () => throw new LogicException('Registro do DiagnosticoFibro não se altera: grave um novo.'));
        static::deleting(static fn () => throw new LogicException('Registro do DiagnosticoFibro não se apaga.'));
    }
}
