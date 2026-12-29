<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro\Nulo;

use App\Contracts\Financeiro\ClientesSemCobranca;

/** Padrão quando a Forja não está carregada: não há regra "não cobrar", ninguém fica de fora. */
final class CobraTodosOsClientes implements ClientesSemCobranca
{
    public function naoCobrar(int $businessId, int $contatoId): bool
    {
        return false;
    }
}
