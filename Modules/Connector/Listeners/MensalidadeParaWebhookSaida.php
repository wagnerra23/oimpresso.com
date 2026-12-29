<?php

declare(strict_types=1);

namespace Modules\Connector\Listeners;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;
use Throwable;

/**
 * US-RB-076 — contrato criado ou cancelado, fatura gerada ou paga: um aviso por vez para os destinos que a empresa
 * cadastrou e que assinam o evento. Sem destino, nada acontece. Só ids, datas e valor: quem recebe busca o resto pela API.
 *
 * Roda dentro da gravação: falha aqui é registrada e nunca derruba a fatura nem o contrato.
 */
class MensalidadeParaWebhookSaida
{
    public function __construct(private DisparadorWebhookSaida $disparador)
    {
    }

    public function handle(Model|InvoicePaid $m): void
    {
        // O aviso do banco marca a fatura paga direto no banco de dados, sem passar pelo model: aí quem avisa é o InvoicePaid.
        if ($m instanceof InvoicePaid) {
            $f = Invoice::query()->where('business_id', $m->businessId)->where('numero_documento', $m->invoiceRef)->where('status', 'paid')->first();
            if ($f !== null) {
                $this->avisar($f, [DisparadorWebhookSaida::FATURA_PAGA, $this->daFatura($f)[1]]);
            }

            return;
        }
        $this->avisar($m, $m instanceof Invoice ? $this->daFatura($m) : ($m instanceof Subscription ? $this->doContrato($m) : [null, []]));
    }

    /** @param array{0: string|null, 1: array<string, mixed>} $aviso */
    private function avisar(Model $m, array $aviso): void
    {
        [$evento, $corpo] = $aviso;
        if ($evento === null || empty($m->getAttribute('business_id'))) {
            return;
        }
        try {
            $this->disparador->disparar((int) $m->getAttribute('business_id'), $evento, (int) $m->getKey(), $corpo, umaVezPorRecurso: true);
        } catch (Throwable $e) {
            Log::warning('webhook de saída: falha ao enfileirar '.$evento, ['business_id' => (int) $m->getAttribute('business_id'), 'recurso_id' => (int) $m->getKey(), 'erro' => class_basename($e)]);
        }
    }

    private function daFatura(Invoice $f): array
    {
        $evento = match (true) {
            $f->wasRecentlyCreated && ! $f->wasChanged() => DisparadorWebhookSaida::FATURA_GERADA,
            $f->wasChanged('status') && $f->getAttribute('status') === 'paid' => DisparadorWebhookSaida::FATURA_PAGA,
            default => null,
        };

        return [$evento, ['fatura_id' => (int) $f->getKey(), 'contrato_id' => $f->getAttribute('subscription_id') === null ? null : (int) $f->getAttribute('subscription_id'),
            'numero' => $f->getAttribute('numero_documento'), 'vencimento' => substr((string) $f->getAttribute('vencimento'), 0, 10), 'total' => (string) $f->getAttribute('valor'), 'situacao' => $f->getAttribute('status')]];
    }

    private function doContrato(Subscription $s): array
    {
        $evento = match (true) {
            $s->wasRecentlyCreated && ! $s->wasChanged() => DisparadorWebhookSaida::CONTRATO_CRIADO,
            $s->wasChanged('status') && $s->getAttribute('status') === 'canceled' => DisparadorWebhookSaida::CONTRATO_CANCELADO,
            default => null,
        };

        return [$evento, ['contrato_id' => (int) $s->getKey(), 'plano_id' => $s->getAttribute('plan_id') === null ? null : (int) $s->getAttribute('plan_id'), 'situacao' => $s->getAttribute('status')]];
    }
}
