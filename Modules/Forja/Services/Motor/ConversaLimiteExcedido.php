<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

/** O dono passou do limite de perguntas por hora na conversa com o motor. */
final class ConversaLimiteExcedido extends \RuntimeException
{
    public function __construct(public readonly int $segundos)
    {
        parent::__construct('Limite de perguntas por hora atingido. Tente de novo em '.max(1, (int) ceil($segundos / 60)).' min.');
    }
}
