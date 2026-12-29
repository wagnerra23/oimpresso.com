<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Notify;

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsappSigiloso;

/**
 * Liga o contrato do núcleo `AvisaClienteWhatsapp` ao `NotificadorClienteWhatsapp` (US-WA-319).
 *
 * Quem consome de fora do módulo (lembrete de revisão da oficina, link da prova da arte) só conhece o
 * contrato; até esta ligação, `app()->bound()` dava falso e nada saía. Usa o canal de saída padrão
 * (`outbound_default`). Canal, cliente da mesma empresa (Tier 0), opt-out LGPD e celular são conferidos
 * pelo notificador; aqui só se traduz o desfecho para os motivos que o contrato documenta.
 *
 * `AvisaClienteCobrancaWhatsapp` usa o evento `billing`: canal marcado "atende cobrança", com fallback
 * no de saída padrão (US-FIN-033 · US-RB-059/061).
 */
final class AvisoAoClientePeloNotificador implements AvisaClienteCobrancaWhatsapp, AvisaClienteWhatsapp, AvisaClienteWhatsappSigiloso
{
    private const MOTIVO = [
        'sem_numero_configurado' => 'sem_canal',
        'contato_nao_encontrado' => 'contato_de_outra_empresa',
        'recusou_whatsapp' => 'sem_consentimento',
        'sem_celular' => 'sem_celular',
    ];

    public function __construct(private readonly NotificadorClienteWhatsapp $notificador) {}

    public function avisar(int $businessId, int $contactId, string $texto): array
    {
        return $this->comRecibo($this->notificador->notificar($businessId, $contactId, 'outbound_default', $texto));
    }

    public function avisarCobranca(int $businessId, int $contactId, string $texto): array
    {
        return $this->comRecibo($this->notificador->notificar($businessId, $contactId, 'billing', $texto));
    }

    /** O segredo (PIN) só vai no envio; a conversa guarda `$gravado`, mascarado (E1 · ADR 0478). */
    public function avisarSigiloso(int $businessId, int $contactId, string $texto, string $gravado): array
    {
        return $this->traduzir($this->notificador->notificarSigiloso($businessId, $contactId, 'outbound_default', $texto, $gravado));
    }

    /** @return array{enviado: bool, motivo: ?string, mensagem_id?: int} */
    private function comRecibo(ResultadoNotificacao $r): array
    {
        $id = $this->notificador->ultimaMensagemId;

        return $this->traduzir($r) + ($r->enviado() && $id !== null ? ['mensagem_id' => $id] : []);
    }

    /** @return array{enviado: bool, motivo: ?string} */
    private function traduzir(ResultadoNotificacao $r): array
    {
        return ['enviado' => $r->enviado(), 'motivo' => $r->enviado() ? null : (self::MOTIVO[$r->value] ?? $r->value)];
    }
}
