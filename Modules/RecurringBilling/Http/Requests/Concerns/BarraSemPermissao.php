<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Http\Requests\Concerns;

use Illuminate\Auth\Access\AuthorizationException;

/** Quem não pode recebe 403 antes de o pedido ser conferido: a resposta não ensina quais campos a ação espera. */
trait BarraSemPermissao
{
    protected function pode(string $permissao): bool
    {
        $u = $this->user();

        return $u !== null && ($u->can('superadmin') || $u->can($permissao));
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Sem permissão para esta ação da cobrança recorrente.');
    }
}
