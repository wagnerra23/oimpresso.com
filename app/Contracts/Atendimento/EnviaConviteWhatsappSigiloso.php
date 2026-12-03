<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * Mensagem com segredo (PIN) para um NÚMERO que ainda não é contato da empresa (E1 · ADR 0478;
 * irmão do {@see EnviaConviteWhatsapp}, ADR 0474 D2).
 *
 * Primeiro consumidor: o cadastro pelo link da associação — número novo não vira contato antes da
 * confirmação com o PIN, então o link de confirmar vai para o número. O texto inteiro só vai no
 * envio; a conversa gravada guarda `$gravado` (PIN mascarado). Quem implementa é o Modules/Whatsapp;
 * sem a ligação, quem consome confere `app()->bound()` e não manda nada.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` explícito; sai pelo canal dessa empresa.
 */
interface EnviaConviteWhatsappSigiloso
{
    /** @return array{enviado: bool, motivo: ?string} */
    public function enviarSigiloso(int $businessId, string $celular, string $nome, string $texto, string $gravado): array;
}