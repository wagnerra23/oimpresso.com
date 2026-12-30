<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Exceptions;

/**
 * O cancelamento foi recusado porque o cliente já pagou, segundo o banco ou o aviso de pagamento.
 * Pedir de novo não resolve: devolver o dinheiro é o estorno, outra ação e outra permissão.
 */
class CobrancaJaPagaException extends PaymentGatewayException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('O cliente já pagou esta cobrança, então ela não foi cancelada. Para devolver o dinheiro, use o estorno.', 0, $previous);
    }
}
