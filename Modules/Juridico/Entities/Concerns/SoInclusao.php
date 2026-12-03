<?php

namespace Modules\Juridico\Entities\Concerns;

use LogicException;

/** Tabela só-inclusão do Juridico: a aplicação recusa UPDATE e DELETE; no MySQL, o trigger também. */
trait SoInclusao
{
    protected static function bootSoInclusao(): void
    {
        static::updating(static fn ($m) => throw new LogicException($m->getTable().' só aceita inclusão: grave um registro novo.'));
        static::deleting(static fn ($m) => throw new LogicException($m->getTable().' não se apaga.'));
    }
}
