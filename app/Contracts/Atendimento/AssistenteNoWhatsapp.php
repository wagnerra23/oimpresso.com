<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * O que a tela do assistente virtual precisa saber do WhatsApp da empresa (US-WA-333): em que canais ele pode falar e o que
 * já respondeu. Quem implementa é o Modules/Whatsapp; sem ele, a lista vem vazia. Só leitura, sem telefone nem texto da
 * conversa. Tier 0 (ADR 0093): `businessId` explícito.
 */
interface AssistenteNoWhatsapp
{
    /** Ligado no servidor (`robo_whatsapp.enabled`)? A função da empresa sozinha não faz o robô falar. */
    public function ligadoNoSistema(): bool;

    /** @return list<array{id: int, nome: string}> canais de WhatsApp da empresa */
    public function canais(int $businessId): array;

    /** @return list<array{quando: string, contato: string, desfecho: string, motivo: string|null, conversa_id: int}> */
    public function ultimas(int $businessId, int $quantas = 30): array;
}
