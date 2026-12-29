<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Mcp;

/**
 * Quem é da equipe que faz o oimpresso, para o servidor MCP (US-COPI-154).
 *
 * Por que a empresa, e não a permissão `jana.mcp.use`: o dono de qualquer empresa passa em
 * `jana.mcp.use` pelo papel `Admin#<empresa>` (Gate::before) e pode marcá-la nos papéis dele.
 * A permissão diz que a pessoa pode conectar; não diz que ela é da equipe.
 *
 * Equipe = usuário da empresa operadora (`constants.operator_business_id`, a mesma fonte do
 * Modo Suporte, ADR 0305). Sem usuário, sem empresa ou sem operadora configurada: não é equipe.
 */
final class EquipeDaPlataforma
{
    public static function contem(mixed $user): bool
    {
        if (! is_object($user)) {
            return false;
        }

        $empresa = (int) data_get($user, 'business_id', 0);

        return $empresa > 0 && $empresa === (int) config('constants.operator_business_id', 0);
    }
}
