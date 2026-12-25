<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** O vencimento de uma fatura em aberto mudou (US-RB-072). Consumidor: o Financeiro leva a data para o título `recurring:{fatura}`. */
final class FaturaVencimentoMudou
{
    use Dispatchable;

    public function __construct(
        public readonly int $businessId,
        public readonly int $faturaId,
        public readonly string $vencimento,
    ) {}
}
