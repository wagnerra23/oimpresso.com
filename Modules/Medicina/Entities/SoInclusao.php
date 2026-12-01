<?php

namespace Modules\Medicina\Entities;

use LogicException;

/**
 * Registro que o Model também recusa alterar e apagar (o banco recusa com trigger, na migration).
 * Prontuário médico é só inclusão: correção é adendo (CFM 1.821/2007 · ADR 0461 D4).
 */
trait SoInclusao
{
    protected static function bootSoInclusao(): void
    {
        static::updating(static fn () => throw new LogicException('Registro do prontuário não se altera: faça um adendo.'));
        static::deleting(static fn () => throw new LogicException('Registro do prontuário não se apaga.'));
    }
}
