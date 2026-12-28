<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Http\Middleware\ConfereLeitura;
use App\User;

/**
 * Clientes e fornecedores que a pessoa vê: todos, ou só os que cadastrou e os que foram passados a ela, um lado
 * de cada vez. Só com a regra `conferir_leituras`; sem ela a consulta fica como está.
 */
final class ContatosVisiveis
{
    /** @return \Closure(mixed): void para `->tap(...)` */
    public static function limite(User $quem): \Closure
    {
        return function ($consulta) use ($quem): void {
            if (! ConfereLeitura::vale($quem)) {
                return;
            }
            $consulta->where(function ($q) use ($quem) {
                $q->whereRaw('1 = 0');
                foreach (['customer' => ['customer', 'both'], 'supplier' => ['supplier', 'both']] as $lado => $tipos) {
                    $todos = $quem->can("{$lado}.view");
                    if (! $todos && ! $quem->can("{$lado}.view_own")) {
                        continue;
                    }
                    $q->orWhere(fn ($r) => $r->whereIn('contacts.type', $tipos)->when(! $todos, fn ($s) => $s->where(fn ($t) => $t
                        ->where('contacts.created_by', $quem->id)
                        ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('user_contact_access as uca')->whereColumn('uca.contact_id', 'contacts.id')->where('uca.user_id', $quem->id)))));
                }
            });
        };
    }
}
