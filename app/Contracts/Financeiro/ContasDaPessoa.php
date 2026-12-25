<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

use App\User;

/** Contas bancárias reservadas a algumas pessoas (US-FIN-105). Sem ninguém registrado, ou com a função desligada, nenhuma. */
interface ContasDaPessoa
{
    /** @return list<int> `accounts.id` que esta pessoa não vê nem usa */
    public function bloqueadas(int $businessId, ?User $quem): array;
}
