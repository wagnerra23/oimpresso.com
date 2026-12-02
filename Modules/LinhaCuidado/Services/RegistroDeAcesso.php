<?php

namespace Modules\LinhaCuidado\Services;

use App\Support\Plataforma\AcessoDaPlataforma;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Entities\Acesso;
use Modules\LinhaCuidado\Entities\Plano;

/**
 * Grava no log todo acesso ao caso (ADR 0461 D4 · US-LC-002): ver, criar e alterar plano,
 * equipe e metas. O log só guarda ids e campos alterados — nunca conteúdo clínico.
 */
class RegistroDeAcesso
{
    /** @param  array<string, mixed>|null  $detalhes */
    public function registrar(Plano $plano, ?Authenticatable $user, string $acao, ?array $detalhes = null): Acesso
    {
        return Acesso::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'user_id' => $user !== null ? (int) $user->getAuthIdentifier() : null,
            'acao' => $acao,
            'detalhes' => AcessoDaPlataforma::marcar($user, (int) $plano->business_id, $detalhes),
        ]);
    }
}
