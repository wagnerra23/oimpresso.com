<?php

declare(strict_types=1);

namespace App\Support\Plataforma;

use App\User;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Marca, no registro de acesso de um módulo clínico, que quem abriu o dado foi a PLATAFORMA
 * (superadmin de fora da empresa, em suporte) — ADR 0469.
 *
 * A plataforma é operadora LGPD de cada associação (a controladora). O superadmin só vê detalhe
 * entrando na empresa da associação (Modo Suporte, ADR 0305, que já grava a entrada em
 * `support_access_logs`); dentro dela, cada abertura de dado clínico já vai para o log do módulo
 * com o `user_id`. Esta marca deixa a linha legível sem cruzar tabelas: `suporte_plataforma` diz
 * que o acesso não foi da equipe da associação.
 *
 * Só acrescenta a chave; nunca grava conteúdo clínico.
 */
final class AcessoDaPlataforma
{
    /**
     * @param  array<string, mixed>|null  $detalhes
     * @return array<string, mixed>|null
     */
    public static function marcar(?Authenticatable $user, int $businessId, ?array $detalhes): ?array
    {
        if (! self::ehSuporteDeFora($user, $businessId)) {
            return $detalhes;
        }

        return ($detalhes ?? []) + ['suporte_plataforma' => true];
    }

    /** Superadmin cuja empresa de cadastro não é a do dado aberto. */
    public static function ehSuporteDeFora(?Authenticatable $user, int $businessId): bool
    {
        if (! $user instanceof User || $businessId <= 0 || ! $user->can('superadmin')) {
            return false;
        }

        return (int) $user->getAttribute('business_id') !== $businessId;
    }
}
