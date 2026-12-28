<?php

declare(strict_types=1);

namespace App\Contracts\Chamados;

/** Em quantas horas a empresa responde um chamado, pela gravidade (US-WA-335). O atendimento guarda a escolha. */
interface PrazoDoChamado
{
    /** @return array<int, int> gravidade (0 a 4) => horas; vazio = a empresa não trabalha com prazo */
    public function horas(int $businessId): array;
}
