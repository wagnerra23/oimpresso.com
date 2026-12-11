<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Exceptions;

/**
 * A devolução de compra foi recusada por uma regra (saldo, empresa, estado, vínculo com a nota).
 * A mensagem é para o operador: o controller responde 422 com ela, sem gravar nada.
 */
final class DevolucaoCompraRecusada extends \RuntimeException
{
}
