<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Contact;
use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Por onde a cobrança chega ao cliente — regra única da régua (lembretes, US-FIN-033) e do envio ao
 * emitir a cobrança (US-RB-060). US-RB-059/061.
 *
 * - `contacts.canal_cobranca` = whatsapp | email | ambos; NULL = ambos.
 * - Sem WhatsApp ligado pela empresa, ou sem contato, ou preferência e-mail: só e-mail.
 * - Preferência só WhatsApp: WhatsApp e, se ele não sair, o e-mail ({@see self::EMAIL_SE_WHATSAPP_FALHAR}).
 * - O WhatsApp sai pelo contrato do núcleo `AvisaClienteCobrancaWhatsapp` (canal "atende cobrança");
 *   opt-out, celular, canal e cliente da mesma empresa (Tier 0) são conferidos por quem implementa.
 */
final class CanaisDeCobranca
{
    /** Marca do e-mail de reserva: só sai se o WhatsApp de quem prefere só WhatsApp não saiu. */
    public const EMAIL_SE_WHATSAPP_FALHAR = 'email_se_whatsapp_falhar';

    /** Motivo gravado no e-mail que saiu como reserva do WhatsApp. */
    public const MOTIVO_FALLBACK = 'fallback_whatsapp';

    /** @return list<string> canais na ordem de envio */
    public function para(?Contact $contato, bool $whatsappLigado): array
    {
        $preferencia = $contato !== null && Schema::hasColumn('contacts', 'canal_cobranca')
            ? (string) ($contato->getAttribute('canal_cobranca') ?? '')
            : '';

        if (! $whatsappLigado || $contato === null || $preferencia === 'email') {
            return ['email'];
        }

        return $preferencia === 'whatsapp' ? ['whatsapp', self::EMAIL_SE_WHATSAPP_FALHAR] : ['email', 'whatsapp'];
    }

    /** @return array{0: string, 1: ?string} [status, motivo] — status `enviado` | `nao_enviado` */
    public function whatsapp(int $businessId, ?Contact $contato, string $texto): array
    {
        if ($contato === null) {
            return ['nao_enviado', 'sem_contato'];
        }
        if (! app()->bound(AvisaClienteCobrancaWhatsapp::class)) {
            return ['nao_enviado', 'sem_whatsapp'];
        }

        try {
            $r = app(AvisaClienteCobrancaWhatsapp::class)->avisarCobranca($businessId, (int) $contato->getKey(), $texto);
        } catch (\Throwable $e) {
            Log::error('[financeiro.canais_cobranca] falha no WhatsApp', [
                'business_id' => $businessId, 'contact_id' => $contato->getKey(), 'error' => $e->getMessage(),
            ]);

            return ['nao_enviado', 'falha_envio'];
        }

        return $r['enviado'] ? ['enviado', null] : ['nao_enviado', (string) ($r['motivo'] ?? 'falha_envio')];
    }
}
