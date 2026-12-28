<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Pagamento que o servidor não grava (valor zero, negativo ou acima do que falta, conta agrupada, já paga). A mensagem
 * é para quem está na tela (US-FIN-096).
 */
final class PagamentoNaoAceito extends \RuntimeException
{
}
