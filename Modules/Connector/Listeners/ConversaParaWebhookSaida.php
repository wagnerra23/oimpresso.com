<?php

declare(strict_types=1);

namespace Modules\Connector\Listeners;

use App\Events\ConversaMudouDeSituacao;
use Illuminate\Support\Facades\Log;
use Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida;
use Throwable;

/** Conversa mudou de situação → webhook `conversa.situacao` para quem assina. Falha aqui não derruba o atendimento. */
class ConversaParaWebhookSaida
{
    public function __construct(private DisparadorWebhookSaida $disparador) {}

    public function handle(ConversaMudouDeSituacao $event): void
    {
        try {
            $this->disparador->disparar($event->businessId, DisparadorWebhookSaida::CONVERSA_SITUACAO, $event->dados['conversa_id'], $event->dados);
        } catch (Throwable $e) {
            Log::warning('webhook de saída: falha ao enfileirar conversa.situacao', ['business_id' => $event->businessId, 'erro' => class_basename($e)]);
        }
    }
}
