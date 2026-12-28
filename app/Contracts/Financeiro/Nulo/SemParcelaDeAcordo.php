<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro\Nulo;

use App\Contracts\Financeiro\RecebeParcelaDoAcordo;
use App\Services\Loja\LojaException;
use App\TransactionPayment;

/** Sem o módulo Financeiro não há acordo: recusar é melhor que receber dinheiro sem baixar a parcela. */
final class SemParcelaDeAcordo implements RecebeParcelaDoAcordo
{
    public function receber(TransactionPayment $pagamento, int $tituloId): void
    {
        throw new LojaException('O Financeiro não está disponível para receber a parcela do acordo.');
    }
}
