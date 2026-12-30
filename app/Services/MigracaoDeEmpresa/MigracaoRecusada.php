<?php

declare(strict_types=1);

namespace App\Services\MigracaoDeEmpresa;

/** Nada foi gravado: a transação voltou inteira. */
final class MigracaoRecusada extends \RuntimeException
{
    /** @param list<string> $motivos */
    public function __construct(public readonly array $motivos)
    {
        parent::__construct(implode("\n", $motivos));
    }
}
