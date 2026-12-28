<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Listeners;

use App\Scopes\ScopeByBusiness;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Events\OmnichannelMessageReceived;
use Modules\Whatsapp\Events\OmnichannelMessageSent;
use Modules\Whatsapp\Services\Centrifugo\CanalDeTempoReal;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoPublisher;
use Modules\Whatsapp\Services\Privacidade\DadosSensiveis;

/**
 * Publica no channel `omnichannel:business:{businessId}:channel:{channelId}` quando uma
 * `Message` inbound/outbound do schema novo é criada/atualizada.
 *
 * Handle único pros 2 eventos (received + sent) — diferencia via
 * `type` no payload (`message.received` | `message.sent`). UI no
 * `/atendimento/inbox` faz partial reload conforme `type` (US-WA-059).
 *
 * Síncrono (não-queued) — falha silenciosa em CentrifugoPublisher.
 * Channel é segregado por business_id (Tier 0 ADR 0093) e por canal de
 * atendimento (US-WA-069): o aviso leva o corpo da mensagem, e só recebe quem
 * tem o canal no token emitido pela `CaixaUnificadaController`.
 *
 * Coexiste com `PublishMessageReceivedToCentrifugo`/`PublishMessageSentToCentrifugo`
 * que publicam em `whatsapp:business:{id}` pro schema legacy. Canais
 * separados → não duplicam UI.
 *
 * @see memory/decisions/0058-reverb-substituido-por-centrifugo-frankenphp.md
 * @see memory/decisions/0135-omnichannel-inbox-arquitetura.md
 */
class PublishOmnichannelToCentrifugo
{
    public function __construct(private readonly CentrifugoPublisher $publisher)
    {
    }

    public function handle(OmnichannelMessageReceived|OmnichannelMessageSent $event): void
    {
        $message = $event->message;
        $type = $event instanceof OmnichannelMessageReceived
            ? 'message.received'
            : 'message.sent';

        // SUPERADMIN: em fila não há sessão; a empresa vai explícita na consulta.
        $canalId = $message->conversation?->channel_id ?? Conversation::query()
            ->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $message->business_id)
            ->where('id', $message->conversation_id)
            ->value('channel_id');
        if ($canalId === null) {
            return; // conversa antiga sem canal: ninguém escuta, a tela atualiza pelo polling
        }

        $this->publisher->publish(
            CanalDeTempoReal::nome((int) $message->business_id, (int) $canalId),
            [
                'type' => $type,
                'conversation_id' => $message->conversation_id,
                'channel_id' => (int) $canalId,
                'message' => [
                    'id' => $message->id,
                    'direction' => $message->direction,
                    'provider' => $message->provider,
                    'type' => $message->type,
                    'body' => $message->body !== null
                        ? mb_substr((string) DadosSensiveis::paraTela((int) $message->business_id, (string) $message->body), 0, 240)
                        : null,
                    'status' => $message->status,
                    'failed_reason' => $message->failed_reason,
                    'sender_kind' => $message->sender_kind,
                    'created_at' => $message->created_at?->toIso8601String(),
                ],
            ],
        );
    }
}
