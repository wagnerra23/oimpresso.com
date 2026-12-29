<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro\Nulo;

use App\Contracts\Financeiro\CobrancaDasVendas;
use Illuminate\Contracts\Auth\Access\Authorizable;

/** Padrão quando o módulo Financeiro não está carregado: a venda existe, título não. */
final class SemCobrancaDasVendas implements CobrancaDasVendas
{
    public function das(?Authorizable $usuario, int $businessId, iterable $vendas): array
    {
        return ['situacao' => collect($vendas)->filter()->isEmpty() ? 'sem_venda' : 'sem_titulo'];
    }
}
