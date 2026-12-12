<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use App\Contracts\Atendimento\RecebeMensagemDoDono;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Facades\Log;

/**
 * O dono escreveu do celular dele para o número da empresa (US-FORJA-014): responde com um link novo
 * da tela do celular ({@see AvisoAoDonoNoCelular::responderAoDono()}).
 *
 * O texto da mensagem nem chega aqui (o contrato não o passa): responder no WhatsApp NUNCA aprova,
 * recusa ou muda nada. A decisão só acontece no cartão, pela mesma `DecisaoDoDono` com o hash do
 * texto visto. Roda com a empresa da mensagem no contexto (ADR 0453).
 */
final class RespostaDoDonoNoWhatsapp implements RecebeMensagemDoDono
{
    public function __construct(
        private readonly AvisoAoDonoNoCelular $aviso,
        private readonly ContextoEmpresa $contexto,
    ) {}

    public function mensagemDoDono(int $businessId, int $userId): void
    {
        if ($businessId <= 0 || $userId <= 0) {
            return;
        }
        $r = $this->contexto->comEmpresa($businessId, fn () => $this->aviso->responderAoDono($businessId, $userId));
        Log::info('forja.motor.aviso_celular.resposta', ['business_id' => $businessId, 'user_id' => $userId, 'status' => is_array($r) ? ($r['status'] ?? null) : null]);
    }
}
