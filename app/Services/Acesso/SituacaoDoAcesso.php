<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Business;
use App\User;
use Illuminate\Database\QueryException;

/**
 * A pessoa ainda pode usar o sistema? A mesma resposta do login, para quem já estava dentro.
 *
 * O login confere a situação só na entrada; sessão, "lembrar de mim", token do aplicativo e
 * redefinição de senha passam por aqui a cada pedido.
 */
final class SituacaoDoAcesso
{
    /** Mensagem para a pessoa, ou null quando o acesso está em dia. */
    public function motivoDoBloqueio(User $pessoa): ?string
    {
        // Conta recém-criada ou lida em parte não traz a situação: busca antes de decidir.
        if ($pessoa->getAttribute('status') === null || $pessoa->getAttribute('allow_login') === null) {
            // Quem autentica de verdade vem do banco com a situação; sem linha ou sem tabela, a conta só
            // existe em memória e não há o que conferir.
            try {
                $pessoa = User::query()->find($pessoa->id);
            } catch (QueryException) {
                return null;
            }
            if ($pessoa === null) {
                return null;
            }
        }
        if ($pessoa->status !== 'active') {
            return (string) __('lang_v1.user_inactive');
        }
        if (! $pessoa->allow_login) {
            return (string) __('lang_v1.login_not_allowed');
        }
        // SUPERADMIN: Business não tem escopo por empresa; a consulta é pela empresa da própria pessoa.
        if (config('acesso.encerrar_empresa_desativada')
            && ! Business::query()->whereKey($pessoa->business_id)->where('is_active', 1)->exists()) {
            return (string) __('lang_v1.business_inactive');
        }

        return null;
    }
}
