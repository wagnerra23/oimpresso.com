<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Contracts\Financeiro\ClientesSemCobranca;

/** A régua do Financeiro respeita a regra do dono "não cobrar este cliente" (fase 4 do motor). */
final class ClientesSemCobrancaDoDono implements ClientesSemCobranca
{
    public function naoCobrar(int $businessId, int $contatoId): bool
    {
        return RegrasDoDono::naoCobrar($businessId, $contatoId);
    }
}
