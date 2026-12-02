<?php

declare(strict_types=1);

namespace Modules\TerapiaOcupacional\Services\Instrumentos;

use InvalidArgumentException;

/**
 * Resposta fora do formato do instrumento (item faltando, valor fora da faixa ou do conjunto).
 * `campo` é a chave de validação (`respostas.D3.1`), para o controller devolver 422 no campo certo.
 */
final class RespostaInvalidaException extends InvalidArgumentException
{
    public function __construct(public readonly string $campo, string $mensagem)
    {
        parent::__construct($mensagem);
    }
}