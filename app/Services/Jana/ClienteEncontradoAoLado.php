<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Contracts\Jana\EncontraAoLado;
use App\Services\Pessoas\PessoaEscopo;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;

/**
 * Acha o cliente pelo nome que a pessoa disse na conversa da Jana (UC-JUNICA-31): "abre o cliente
 * João", "a ficha da Padaria Central". Nome igual ao pedido vem sozinho; senão, os que contêm o nome.
 *
 * A busca já aplica "só os próprios" ({@see PessoaEscopo::viewOwn}), para a lista curta não se encher
 * de quem a pessoa não vê; a ficha ({@see ClienteAoLado}) confere de novo.
 */
final class ClienteEncontradoAoLado implements EncontraAoLado
{
    public function tipo(): string
    {
        return 'cliente';
    }

    public function comoPedir(): string
    {
        return 'cliente (pelo nome ou razão social, como "o cliente João")';
    }

    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array
    {
        if (! $usuario instanceof User || $businessId <= 0 || $limite <= 0
            || ! ($usuario->can('customer.view') || $usuario->can('customer.view_own'))) {
            return [];
        }
        $nome = trim(preg_replace('/^(?:(?:a|o)\s+)?(?:ficha\s+)?(?:d[oa]s?\s+)?(?:cliente\s+)?/iu', '', trim($pedido)) ?? '');
        if (mb_strlen($nome) < 2) {
            return [];
        }
        // Os mesmos tipos que `/cliente/{id}` abre.
        $base = fn () => PessoaEscopo::viewOwn(
            DB::table('contacts')
                ->where('contacts.business_id', $businessId)
                ->whereIn('contacts.type', ['customer', 'both'])
                ->whereNull('contacts.deleted_at'),
            'customer',
            $usuario
        )->orderByDesc('contacts.id')->limit($limite);
        $ids = fn ($q) => $q->pluck('contacts.id')->map(fn ($id) => (int) $id)->all();

        $igual = $ids($base()->where(fn ($q) => $q->where('contacts.name', $nome)->orWhere('contacts.supplier_business_name', $nome)));
        if (count($igual) === 1) {
            return $igual;
        }
        $termo = '%'.addcslashes($nome, '%_\\').'%';

        return $ids($base()->where(fn ($q) => $q->where('contacts.name', 'like', $termo)->orWhere('contacts.supplier_business_name', 'like', $termo)));
    }
}
