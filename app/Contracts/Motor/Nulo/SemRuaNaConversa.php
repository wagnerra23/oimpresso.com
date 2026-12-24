<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\RuaNaConversa;

/** Padrão quando a Comunicação Visual não está carregada: ninguém pergunta. */
final class SemRuaNaConversa implements RuaNaConversa
{
    public function disponivelPara(int $businessId, int $userId): bool
    {
        return false;
    }

    public function doDia(int $businessId, int $userId, string $dia): array
    {
        return ['ok' => false];
    }

    public function atencao(int $businessId, int $userId): array
    {
        return ['ok' => false];
    }

    public function pedido(int $businessId, int $userId, string $busca): array
    {
        return ['ok' => false];
    }
}
