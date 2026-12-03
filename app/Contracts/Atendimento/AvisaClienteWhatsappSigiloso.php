<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * Aviso por WhatsApp que leva um segredo (PIN de acesso), visto de fora do Modules/Whatsapp
 * (E1 · ADR 0478 — acesso do cadastro pelo link da associação).
 *
 * Igual ao {@see AvisaClienteWhatsapp}, com uma diferença: o texto inteiro só vai para o envio; o que
 * fica gravado na conversa (Caixa Unificada, histórico) é `$gravado`, com o segredo mascarado
 * (ex.: "PIN ••••"). Quem implementa é o Modules/Whatsapp; sem a ligação, quem consome confere
 * `app()->bound(AvisaClienteWhatsappSigiloso::class)` e não manda nada.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` explícito; o contato é da mesma empresa.
 */
interface AvisaClienteWhatsappSigiloso
{
    /**
     * Enfileira o aviso. `enviado` = aceito para envio.
     *
     * @return array{enviado: bool, motivo: ?string}
     */
    public function avisarSigiloso(int $businessId, int $contactId, string $texto, string $gravado): array;
}