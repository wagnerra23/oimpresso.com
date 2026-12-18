<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fatura recorrente cancelada (status `canceled`). Sai do `AssinaturaCobrancaService::cancelInvoice`
 * depois de gravado, uma vez por cancelamento (já cancelada não dispara de novo).
 *
 * Consumidor: o Financeiro cancela o título `recurring:{fatura}` (US-RB-058).
 */
final class FaturaCancelada
{
    use Dispatchable;

    public function __construct(
        public readonly int $businessId,
        public readonly int $faturaId,
        public readonly string $motivo,
    ) {}
}
