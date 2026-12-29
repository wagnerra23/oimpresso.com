<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * Aviso de COBRANÇA ao cliente por WhatsApp (texto), visto de fora do Modules/Whatsapp.
 *
 * Irmão do {@see AvisaClienteWhatsapp}: a diferença é o canal. Este sai pelo canal da empresa
 * marcado "atende cobrança" (`channels.handles_billing`), com fallback no de saída padrão — é como
 * a empresa com mais de um WhatsApp escolhe por qual número cobra (US-RB-059/061, US-FIN-033).
 * Contrato separado para não mudar a assinatura do `AvisaClienteWhatsapp`, que tem vários dublês.
 *
 * Quem implementa é o Modules/Whatsapp (WhatsappServiceProvider). Sem a ligação, quem consome
 * confere `app()->bound(AvisaClienteCobrancaWhatsapp::class)` e não manda nada.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` explícito; o contato tem de ser da mesma empresa.
 */
interface AvisaClienteCobrancaWhatsapp
{
    /**
     * Enfileira o aviso de cobrança. `enviado` = aceito para envio.
     *
     * @return array{enviado: bool, motivo: ?string, mensagem_id?: int}
     *   `mensagem_id` = a mensagem na fila; o desfecho chega em {@see \App\Events\MensagemDoSistemaResolvida}.
     */
    public function avisarCobranca(int $businessId, int $contactId, string $texto): array;
}
