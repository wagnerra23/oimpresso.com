<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Modules\Financeiro\Models\Advisor;

/**
 * Primeira senha do contador convidado (US-FIN-102). Contador não é de uma empresa: a tabela dele é global, e o acesso a
 * cada empresa está em AdvisorBusinessAccess.
 */
final class SenhaDoContador
{
    /** Contador convidado que ainda não criou a senha. */
    public static function semSenha(int $id): ?Advisor
    {
        return Advisor::query()->where('ativo', true)->whereNull('password_hash')->whereKey($id)->first();
    }

    /** Cria a senha uma vez só. Quem já tem senha não troca por aqui. */
    public static function criar(int $id, string $hash): bool
    {
        return Advisor::query()->where('ativo', true)->whereNull('password_hash')->whereKey($id)->update(['password_hash' => $hash]) === 1;
    }
}
