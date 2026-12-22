<?php

declare(strict_types=1);

namespace App\Services\Sells;

use InvalidArgumentException;

/** Plano de parcelas da V3 recusado pelo servidor (UC-V436): a venda volta e a tela mostra o motivo. */
class PlanoDeParcelasInvalido extends InvalidArgumentException
{
}
