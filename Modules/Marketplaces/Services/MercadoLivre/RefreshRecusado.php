<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Services\MercadoLivre;

use RuntimeException;

/**
 * O Mercado Livre recusou o refresh token de vez (HTTP 400/401 com `error=invalid_grant`): o
 * vendedor removeu o app ou o refresh já foi usado. Só este caso exige a empresa conectar de novo.
 * 429, timeout e 5xx são transitórios e sobem como RuntimeException comum (US-MKT-003).
 */
class RefreshRecusado extends RuntimeException
{
}
