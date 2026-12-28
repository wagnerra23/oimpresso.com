<?php

declare(strict_types=1);

namespace App\Contracts\Ia\Nulo;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;

/** Padrão quando a Jana não está carregada: sem limite definido, a IA paga não roda. */
final class SemLimiteDeIa implements LimiteDeIa
{
    public function estado(int $businessId): array
    {
        return ['respostas' => 0, 'franquia' => null, 'parada' => true, 'conversa_parada' => false,
            'volta_em' => now()->addMonthNoOverflow()->startOfMonth()->toDateString()];
    }

    public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed
    {
        throw new LimiteDeIaAtingido($this->estado($businessId));
    }
}
