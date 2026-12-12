<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Listeners;

use App\Contracts\Atendimento\RecebeMensagemDoDono;
use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\Log;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Events\OmnichannelMessageReceived;
use Modules\Whatsapp\Services\Notify\NumerosInternos;

/**
 * O dono escreveu do celular dele para o número da empresa (US-FORJA-014): quem implementa
 * `RecebeMensagemDoDono` (a Forja) responde com um link novo para os cartões do motor.
 *
 * O texto não vai adiante: responder no WhatsApp nunca aprova nem recusa nada; a decisão é só no
 * cartão. Mensagem antiga, de histórico ou de número que não é o do dono: nada acontece.
 * Tier 0 (ADR 0093): empresa da mensagem; o dono vem do número reservado nessa empresa.
 */
class ResponderAoDonoComLink
{
    public function handle(OmnichannelMessageReceived $event): void
    {
        $m = $event->message;
        if ($m->direction !== Message::DIRECTION_INBOUND
            || ($m->payload['is_history_sync'] ?? false)
            || ($m->getRawOriginal('created_at') !== null && $m->created_at->lt(now()->subMinutes(10)))
            || ! app()->bound(RecebeMensagemDoDono::class)
            || ! NumerosInternos::tabelaExiste()) {
            return;
        }
        $biz = (int) $m->business_id;

        // SUPERADMIN: listener fora de sessão; filtro explícito por business_id (ADR 0093).
        $conversa = Conversation::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $biz)->where('id', (int) $m->conversation_id)
            ->first();
        if ($conversa === null) {
            return;
        }
        $dono = NumerosInternos::usuarioDoNumero($biz, (string) $conversa->customer_external_id)
            ?? NumerosInternos::usuarioDoNumero($biz, $conversa->getAttribute('phone_e164'));
        if ($dono === null) {
            return;
        }

        try {
            app(RecebeMensagemDoDono::class)->mensagemDoDono($biz, $dono);
        } catch (\Throwable $e) {
            Log::warning('[whatsapp.aviso_dono] resposta ao dono falhou', ['business_id' => $biz, 'user_id' => $dono, 'erro' => $e->getMessage()]);
        }
    }
}
