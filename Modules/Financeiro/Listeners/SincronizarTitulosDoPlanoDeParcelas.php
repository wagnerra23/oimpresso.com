<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use App\Events\PlanoDeParcelasGravado;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\TituloAutoService;

/**
 * UC-V436 — o plano de parcelas da Venda V3 foi gravado: re-sincroniza os títulos da venda, que
 * passam a ser um por parcela (`TituloAutoService::aplicarPlanoDeParcelas`).
 *
 * Síncrono de propósito: roda dentro da transação do `store`. O `business_id` vem da própria
 * venda, não da sessão.
 */
final class SincronizarTitulosDoPlanoDeParcelas
{
    public function __construct(private TituloAutoService $service)
    {
    }

    public function handle(PlanoDeParcelasGravado $event): void
    {
        if (! Schema::hasTable('fin_titulos')) {
            return;
        }

        $this->service->sincronizarDeTransacao($event->venda->fresh() ?? $event->venda);
    }
}
