<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\Titulo;
use Modules\RecurringBilling\Events\FaturaVencimentoMudou;

/**
 * A fatura recorrente em aberto mudou de vencimento: o título `recurring:{fatura}` acompanha (US-RB-072).
 * Título quitado ou cancelado não muda; fatura sem título é ignorada. Não mexe em valor nem na competência.
 */
final class MudarVencimentoDoTituloRecorrente
{
    public function handle(FaturaVencimentoMudou $event): void
    {
        try {
            // SUPERADMIN: roda sem sessão garantida; o business_id vem do evento e filtra.
            $titulo = Titulo::withoutGlobalScopes()->where('business_id', $event->businessId)->where('tipo', 'receber')
                ->where('origem', 'recurring')->where('origem_id', $event->faturaId)->first();
            if ($titulo !== null && ! in_array($titulo->status, ['quitado', 'cancelado'], true)) {
                $titulo->fill(['vencimento' => $event->vencimento])->save();
            }
        } catch (\Throwable $e) {
            Log::error('[rb-fatura][financeiro] falha ao mudar o vencimento do título', [
                'business_id' => $event->businessId, 'fatura_id' => $event->faturaId, 'erro' => $e->getMessage(),
            ]);
        }
    }
}
