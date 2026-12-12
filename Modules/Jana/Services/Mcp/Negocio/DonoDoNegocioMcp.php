<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Mcp\Negocio;

/**
 * Quem pode usar as tools de NEGÓCIO do servidor MCP (US-COPI-152).
 *
 * A empresa vem SEMPRE do usuário dono do token MCP (`users.business_id`), nunca de
 * argumento da tool: o `McpAuthMiddleware` resolve o token → usuário e o põe no auth
 * manager; aqui só lemos esse usuário. Tier 0 (ADR 0093).
 *
 * A permissão é a MESMA da tela do motor (`MotorController::empresaDoDono`): papel
 * `Admin#<empresa>` (dono da empresa) ou o gate `superadmin`. Usuário sem empresa, ou que
 * não é dono dela, não recebe as tools de negócio (nem na lista, nem na chamada).
 *
 * O superadmin vê só a empresa do PRÓPRIO usuário, como na tela (lá é a empresa da sessão):
 * por aqui não existe troca de empresa.
 */
final class DonoDoNegocioMcp
{
    /** Empresa do dono autenticado, ou null quando o usuário não pode ver o motor. */
    public static function empresa(mixed $user): ?int
    {
        if (! is_object($user)) {
            return null;
        }

        $businessId = (int) data_get($user, 'business_id', 0);
        if ($businessId <= 0) {
            return null;
        }

        $ehDono = method_exists($user, 'hasRole') && (bool) $user->hasRole('Admin#'.$businessId);
        $ehSuperadmin = method_exists($user, 'can') && (bool) $user->can('superadmin');

        return ($ehDono || $ehSuperadmin) ? $businessId : null;
    }

    /** Id do usuário autenticado (para o limite de perguntas por hora), ou 0. */
    public static function usuario(mixed $user): int
    {
        if (! is_object($user)) {
            return 0;
        }
        if (method_exists($user, 'getAuthIdentifier')) {
            return (int) $user->getAuthIdentifier();
        }

        return (int) data_get($user, 'id', 0);
    }

    /**
     * Endereço absoluto de uma tela do motor no oimpresso (link para o dono abrir).
     *
     * @param  array<string, int|string>  $query
     */
    public static function link(string $caminho, array $query = []): string
    {
        $url = url($caminho);

        return $query === [] ? $url : $url.'?'.http_build_query($query);
    }

    /** Link do cartão: abre a tela do motor com todos os cartões à vista (`?ver=tudo`). */
    public static function linkDoCartao(int $tarefaId): string
    {
        return self::link('/forja/motor', ['ver' => 'tudo', 'cartao' => $tarefaId]);
    }
}
