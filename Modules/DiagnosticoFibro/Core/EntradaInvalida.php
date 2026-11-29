<?php

declare(strict_types=1);

namespace Modules\DiagnosticoFibro\Core;

/** Entrada fora do contrato do núcleo (item faltando, extra ou fora da faixa). */
final class EntradaInvalida extends \InvalidArgumentException
{
    public function __construct(public readonly string $campo, string $mensagem)
    {
        parent::__construct($mensagem);
    }
}
