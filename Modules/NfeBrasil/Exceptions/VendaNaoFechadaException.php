<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Exceptions;

use App\Transaction;
use RuntimeException;

/**
 * Nota fiscal sai só de venda fechada (`status = final`). Orçamento, rascunho, pedido e venda
 * cancelada não têm operação a declarar.
 */
final class VendaNaoFechadaException extends RuntimeException
{
    public const ERRO = 'venda_nao_fechada';

    public static function exigirFechada(Transaction $tx): void
    {
        // Comparado em string: o Larastan tipa `status` pelo enum da migration original, sem 'cancelled'.
        $status = (string) ($tx->getAttribute('status') ?? '');
        if ($status === '' || $status === 'final') {
            return; // vazio = venda montada em memória, sem status carregado
        }

        throw new self($status === 'cancelled'
            ? 'Esta venda está cancelada: não dá para emitir nota dela.'
            : 'Esta venda ainda não foi fechada. Feche a venda para emitir a nota.');
    }
}
