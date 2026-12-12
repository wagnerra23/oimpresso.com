<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Quem é o dono da empresa, para a tela do celular e o aviso diário (motor fase 4).
 *
 * A tela do celular não usa o login do sistema: entra pelo link assinado e repete esta conferência
 * em TODO pedido. Assim, quem deixou de ser dono (papel tirado, usuário desligado, sem login) perde
 * o acesso na hora, mesmo com um link ainda dentro das 12 h.
 *
 * Dono = usuário da própria empresa, ativo, com login liberado e o papel `Admin#<empresa>`.
 * O superadmin, que entra na tela do computador, não recebe link: o aviso é só para o dono.
 * Classe aberta (não `final`) para os testes trocarem por um dublê sem as tabelas de papéis.
 */
class DonoDaEmpresa
{
    public function confere(int $businessId, int $userId): bool
    {
        if ($businessId <= 0 || $userId <= 0) {
            return false;
        }

        /** @var User|null $user */
        $user = User::query()->whereKey($userId)->where('business_id', $businessId)->first();
        if ($user === null) {
            return false;
        }
        if ((string) $user->getAttribute('status') !== 'active' || (int) $user->getAttribute('allow_login') !== 1) {
            return false;
        }

        return $user->hasRole('Admin#'.$businessId);
    }

    /** O dono cadastrado na empresa (`business.owner_id`), se ele ainda for dono. */
    public function doNegocio(int $businessId): ?int
    {
        if ($businessId <= 0) {
            return null;
        }
        $dono = (int) DB::table('business')->where('id', $businessId)->value('owner_id');

        return $dono > 0 && $this->confere($businessId, $dono) ? $dono : null;
    }
}
