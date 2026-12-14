<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Exceptions;

/**
 * Pedido recusado na remessa em consignação ou no acerto (onda 8). A mensagem vai para a tela (422).
 */
final class ConsignacaoRecusada extends \RuntimeException
{
}
