<?php

declare(strict_types=1);

namespace Modules\Connector\Services;

use App\User;

/**
 * Quem pode gravar equipamento de um negócio pela API do desktop (Tier 0, ADR 0093).
 *
 * O desktop Delphi autentica com UM usuário central da WR e informa o cliente pelo CNPJ do corpo.
 * Medido em produção (licenca_log, 2026-04-23 a 2026-12-22): 27.411 chamadas de
 * processa-dados-cliente em 75 negócios, todas do usuário 1; nenhuma de oimpresso/registrar.
 * Por isso passa o dono do negócio OU um id de `connector.delphi_master_user_ids`.
 */
class DelphiVinculoService
{
    public function permite(?User $user, ?int $businessId): bool
    {
        if ($user === null) {
            return false;
        }

        $centrais = array_map('intval', (array) config('connector.delphi_master_user_ids', []));

        return in_array((int) $user->id, $centrais, true)
            || ($businessId !== null && (int) $user->business_id === $businessId);
    }
}
