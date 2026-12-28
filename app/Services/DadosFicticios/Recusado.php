<?php

declare(strict_types=1);

namespace App\Services\DadosFicticios;

/** A carga ou a limpeza parou antes de alterar qualquer coisa. */
class Recusado extends \RuntimeException
{
    /** @param list<string> $motivos */
    public function __construct(public readonly array $motivos)
    {
        parent::__construct(implode(' ', $motivos));
    }
}
