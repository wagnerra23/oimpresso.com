<?php

declare(strict_types=1);

namespace App\Services\Sells;

/** A linha montada pelo cadastro da gráfica não bate com a conta do servidor ao gravar (UC-V444). */
final class PrecoDaGraficaMudouException extends \RuntimeException
{
    public function __construct(public readonly string $produto, string $detalhe)
    {
        parent::__construct("A linha {$produto} não foi gravada: {$detalhe} Remova o item e lance de novo.");
    }
}
