<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Listeners;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\RecurringBilling\Events\FaturaCancelada;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\BloqueioPorAtraso;
use Modules\RecurringBilling\Services\FaturaEmAberto;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Services\ValorDaFatura;

/** US-RB-072 — o que o contrato faz quando a fatura dele é paga ou cancelada. Falha aqui não desfaz o pagamento. */
final class SeguirFaturaNoContrato
{
    public function paga(InvoicePaid $event): void
    {
        $this->tentar($event->businessId, $event->invoiceRef, function () use ($event): void {
            $f = Invoice::query()->where('business_id', $event->businessId)->where('numero_documento', $event->invoiceRef)->first();
            if ($f === null || $f->subscription_id === null) {
                return;
            }
            $encargos = app(FaturaEmAberto::class)->encargos($event->businessId, $f, Carbon::parse($event->paidAt));
            $jaCobrado = $f->metadata['encargos_na_cobranca'] ?? false;
            if ($encargos['total'] > 0 && ! $jaCobrado && app(FuncoesDaMensalidade::class)->ligada($event->businessId, 'itens')) {
                Lancamento::query()->firstOrCreate(['business_id' => $event->businessId, 'origem' => "encargos:{$f->id}"], [
                    'subscription_id' => $f->subscription_id, 'tipo' => 'unico', 'vezes' => 1, 'valor_centavos' => $encargos['total'],
                    'descricao' => sprintf('Multa e juros da fatura %s, %d dias de atraso', $f->numero_documento, $encargos['dias']),
                ]);
            }
            $bloqueio = app(BloqueioPorAtraso::class);
            if ($bloqueio->vale($event->businessId)) {
                $usuario = Subscription::query()->where('business_id', $event->businessId)->whereKey($f->subscription_id)->value('contact_id') ?? $f->contact_id;
                $bloqueio->liberarSePagou($event->businessId, (int) $usuario);
            }
        });
    }

    public function cancelada(FaturaCancelada $event): void
    {
        $this->tentar($event->businessId, (string) $event->faturaId, function () use ($event): void {
            $f = Invoice::query()->where('business_id', $event->businessId)->find($event->faturaId);
            $linhas = (array) ($f?->metadata['linhas'] ?? []);
            if ($linhas === [] || ($f->metadata['linhas_devolvidas'] ?? false)) {
                return;
            }
            app(ValorDaFatura::class)->devolver($event->businessId, $linhas);
            $f->update(['metadata' => ['linhas_devolvidas' => true] + (array) $f->metadata]);
        });
    }

    private function tentar(int $businessId, string $fatura, \Closure $fazer): void
    {
        if (! FuncoesDaMensalidade::esquemaPronto()) {
            return;
        }
        try {
            $fazer();
        } catch (\Throwable $e) {
            Log::error('rb.contrato: falha ao seguir a fatura', ['business_id' => $businessId, 'fatura' => $fatura, 'erro' => $e->getMessage()]);
        }
    }
}
