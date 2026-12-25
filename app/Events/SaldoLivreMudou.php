<?php

declare(strict_types=1);

namespace App\Events;

/** Reserva feita ou solta: o saldo gravado não mudou, mas o que os canais podem vender mudou. Os módulos dos canais escutam. */
final class SaldoLivreMudou
{
    /** @param  list<int>  $produtos */
    public function __construct(public readonly int $businessId, public readonly array $produtos) {}
}
