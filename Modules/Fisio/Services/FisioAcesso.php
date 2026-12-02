<?php

namespace Modules\Fisio\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Regra única de "o Fisio está liberado para este usuário nesta empresa?" (ADR 0437 §3.3).
 *
 * Usada pelo middleware das rotas e pelo item da sidebar, para que menu e rota nunca
 * discordem. Três camadas, como o golden do Arquivos: pacote `fisio_module` da empresa
 * → permissão `fisio.access` do papel (superadmin dispensa só a permissão, nunca o
 * pacote) → acesso.
 *
 * O ModuleUtil vem SEMPRE do container (app()), nunca `new`: os testes trocam o
 * pacote por empresa com um partial mock registrado em app()->instance().
 */
class FisioAcesso
{
    public const PACOTE = 'fisio_module';

    public const PERMISSAO = 'fisio.access';

    /**
     * US-FISIO-085: recepção. Emite e reimprime só a declaração de comparecimento, pela tela
     * /fisio/recepcao — sem ficha, prontuário nem programa (sem acesso clínico).
     */
    public const PERMISSAO_RECEPCAO = 'fisio.recepcao';

    /**
     * US-FISIO-025: pacote "plano grátis" do Superadmin. Limita os pacientes ativos e desliga o
     * lembrete automático (no grátis o link sai pelo WhatsApp do próprio profissional). Trocar de
     * plano é trocar o pacote na tela do Superadmin, sem deploy.
     */
    public const PLANO_GRATIS = 'fisio_plano_gratis';

    public function liberado(?Authenticatable $user, $businessId): bool
    {
        if ($user === null || empty($businessId)) {
            return false;
        }

        if (! $this->pacoteAtivo((int) $businessId)) {
            return false;
        }

        return $user->can(self::PERMISSAO) || $user->can('superadmin');
    }

    /**
     * Tela da recepção: pacote ativo + `fisio.recepcao` (ou quem já tem `fisio.access`, que também
     * emite a declaração pela ficha). Pacote sempre; superadmin dispensa só a permissão.
     */
    public function recepcaoLiberada(?Authenticatable $user, $businessId): bool
    {
        if ($user === null || empty($businessId) || ! $this->pacoteAtivo((int) $businessId)) {
            return false;
        }

        return $user->can(self::PERMISSAO_RECEPCAO) || $user->can(self::PERMISSAO) || $user->can('superadmin');
    }

    public function pacoteAtivo(int $businessId): bool
    {
        return (bool) app(ModuleUtil::class)
            ->hasThePermissionInSubscription($businessId, self::PACOTE, 'superadmin_package');
    }

    public function planoGratis(int $businessId): bool
    {
        return (bool) app(ModuleUtil::class)
            ->hasThePermissionInSubscription($businessId, self::PLANO_GRATIS, 'superadmin_package');
    }

    /** Pacientes ativos permitidos; null = sem limite. */
    public function limitePacientes(int $businessId): ?int
    {
        return $this->planoGratis($businessId) ? (int) config('fisio.limite_plano_gratis', 5) : null;
    }
}