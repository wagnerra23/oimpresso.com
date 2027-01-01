<?php

declare(strict_types=1);

namespace App\Contracts\Producao\Nulo;

use App\Contracts\Producao\OrdensDaVendaEditada;

/** Padrão quando o módulo Producao não está carregado: não há OS para acompanhar a edição. */
final class SemOrdensDaVendaEditada implements OrdensDaVendaEditada
{
    public function retrato(int $businessId, int $transactionId): array
    {
        return [];
    }

    public function acompanhar(int $businessId, int $transactionId, array $antes, ?int $userId): void {}
}
