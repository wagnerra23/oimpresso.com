<?php

namespace Modules\PaymentGateway\Exceptions;

/**
 * Gateway externo respondeu 5xx, timeout, ou conexão recusada.
 * Operação pode ser retry-safe (depende do contexto — ver listener).
 *
 * O driver que souber o status HTTP passa em `$code`: só com ele dá para separar a RECUSA (o banco leu
 * o pedido e disse não: nada foi criado) da falta de resposta (o boleto pode ter saído assim mesmo).
 */
class GatewayUnavailableException extends PaymentGatewayException
{
    /** Pedido lido e negado. 401/403/429 ficam fora: são do acesso ao banco, não do boleto. */
    private const RECUSA = [400, 422];

    /** @param ?string $motivo o que o banco disse, sem dado do pagador, para mostrar a quem corrige */
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null, public readonly ?string $motivo = null)
    {
        parent::__construct($message, $code, $previous);
    }

    public function recusado(): bool
    {
        return in_array($this->getCode(), self::RECUSA, true);
    }
}
