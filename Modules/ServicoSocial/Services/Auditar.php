<?php

namespace Modules\ServicoSocial\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\ServicoSocial\Entities\Auditoria;

/** Grava a auditoria do Serviço Social (US-SS-001). Só ids e campos; nunca o texto sigiloso. */
class Auditar
{
    /** @param  array<string, mixed>|null  $detalhes */
    public function registrar(int $businessId, ?Authenticatable $user, string $acao, ?int $planoId = null, ?string $alvo = null, ?int $alvoId = null, ?array $detalhes = null): Auditoria
    {
        return Auditoria::query()->create([
            'business_id' => $businessId,
            'user_id' => $user !== null ? (int) $user->getAuthIdentifier() : null,
            'acao' => $acao,
            'plano_id' => $planoId,
            'alvo' => $alvo,
            'alvo_id' => $alvoId,
            'detalhes' => $detalhes,
        ]);
    }
}
