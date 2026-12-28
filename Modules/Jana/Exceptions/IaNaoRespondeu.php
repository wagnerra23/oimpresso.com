<?php

declare(strict_types=1);

namespace Modules\Jana\Exceptions;

use RuntimeException;

/**
 * A IA atendeu a chamada, mas a resposta veio com erro no meio do fluxo ou terminou sem nada para mostrar.
 * A mensagem é só para o log: a conversa mostra `MonitorDaIa::MENSAGEM_NA_CONVERSA`.
 */
final class IaNaoRespondeu extends RuntimeException
{
    public static function noFluxo(string $tipo, string $mensagem): self
    {
        return new self("erro no fluxo [{$tipo}]: {$mensagem}");
    }

    public static function vazia(?string $motivo = null): self
    {
        return new self('resposta sem texto'.($motivo === null ? '' : " (fim: {$motivo})"));
    }
}
