<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * Convite por WhatsApp para um NÚMERO que ainda não é contato da empresa (ADR 0474 D2).
 *
 * Primeiro consumidor: o paciente que indica o seu profissional pelo portal (PR C4). O número vem
 * do próprio paciente, que conhece o profissional; ele não vira contato da associação. Quem
 * implementa é o Modules/Whatsapp (`ConviteAoNumeroPeloNotificador`), ligado pelo
 * WhatsappServiceProvider. Sem a ligação, quem consome confere `app()->bound()` e não manda nada.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` é argumento explícito; sai pelo canal dessa empresa.
 */
interface EnviaConviteWhatsapp
{
    /**
     * Enfileira a mensagem. `enviado` = aceito para envio.
     *
     * @return array{enviado: bool, motivo: ?string}  `motivo` quando não saiu (`sem_canal`, `sem_celular`).
     */
    public function enviar(int $businessId, string $celular, string $nome, string $texto): array;
}