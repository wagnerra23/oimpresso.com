<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * O número ao lado de "Atendimento" no menu. Quem responde é o módulo do atendimento, com a mesma
 * regra da Caixa: o que a pessoa não consegue abrir lá não entra na conta aqui (UC-CXU-102).
 *
 * Sem o módulo ninguém registra a implementação e o menu mostra 0.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` é argumento explícito.
 */
interface NaoLidasDoAtendimento
{
    /** Mensagens não lidas das conversas que a pessoa enxerga na Caixa desta empresa. */
    public function daPessoa(int $businessId, int $userId, bool $veTodosOsCanais): int;
}
