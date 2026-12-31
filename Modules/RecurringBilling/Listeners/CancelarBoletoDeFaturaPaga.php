<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Listeners;

use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\RecurringBilling\Jobs\CancelarCobrancasDaFaturaPagaJob;
use Modules\RecurringBilling\Models\Invoice;

/**
 * US-FIN-103: o boleto já tinha ido no arquivo quando a mensalidade foi recebida em dinheiro ou Pix. Sem o número do banco
 * não havia como pedir a baixa; agora que ele voltou registrado, o pedido entra no próximo arquivo.
 */
final class CancelarBoletoDeFaturaPaga
{
    public function handle(CobrancaEmitida $evento): void
    {
        if ($evento->origemType !== 'invoice' || ! $evento->origemId) {
            return;
        }
        // SUPERADMIN: roda na leitura do arquivo, sem sessão; o business_id do evento filtra a busca.
        if (Invoice::withoutGlobalScopes()->where('business_id', $evento->businessId)->whereKey($evento->origemId)->where('status', 'paid')->exists()) {
            CancelarCobrancasDaFaturaPagaJob::seHouver($evento->businessId, $evento->origemId);
        }
    }
}
