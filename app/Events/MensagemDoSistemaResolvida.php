<?php

declare(strict_types=1);

namespace App\Events;

/**
 * A mensagem automática que estava na fila do WhatsApp teve desfecho: o canal aceitou, ou não saiu.
 *
 * Quem mandou o aviso só sabia que ele entrou na fila. Com o `messageId` devolvido por
 * `AvisaClienteWhatsapp::avisar()`, quem guarda o recibo (o motor da Forja) troca "na fila" por
 * "enviada" ou "não saiu". Aceito pelo canal não é o mesmo que lido pela pessoa.
 */
final class MensagemDoSistemaResolvida
{
    public function __construct(
        public readonly int $businessId,
        public readonly int $messageId,
        public readonly bool $saiu,
        /** Código do contrato (`sem_consentimento`, `trava_de_envio`, `falha_envio`…); null quando saiu. */
        public readonly ?string $motivo = null,
    ) {}
}
