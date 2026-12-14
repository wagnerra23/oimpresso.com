<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * O dono da empresa escreveu, do celular dele, para o número de WhatsApp da empresa (o mesmo que
 * manda os avisos do motor). Quem implementa responde com um link novo para os cartões.
 *
 * O texto da mensagem NÃO é passado de propósito: uma resposta no WhatsApp nunca aprova nem recusa
 * nada, a decisão só acontece no cartão. Sem implementação registrada, o Whatsapp não faz nada.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` e o dono vêm do número reservado na empresa.
 */
interface RecebeMensagemDoDono
{
    public function mensagemDoDono(int $businessId, int $userId): void;
}
