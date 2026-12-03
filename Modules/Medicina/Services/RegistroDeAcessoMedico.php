<?php

namespace Modules\Medicina\Services;

use App\Support\Plataforma\AcessoDaPlataforma;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Medicina\Entities\Acesso;

/**
 * Grava no log todo acesso ao prontuário médico (ADR 0461 D4 · US-MED-005): ver, registrar,
 * adendo, alergia, medicamento, escore e perfil de médico. Só ids e campos — nunca conteúdo clínico.
 */
class RegistroDeAcessoMedico
{
    /** @param  array<string, mixed>|null  $detalhes */
    public function registrar(int $businessId, ?int $planoId, ?int $pacienteId, ?Authenticatable $user, string $acao, ?array $detalhes = null): Acesso
    {
        return Acesso::query()->create([
            'business_id' => $businessId,
            'plano_id' => $planoId,
            'paciente_id' => $pacienteId,
            'user_id' => $user !== null ? (int) $user->getAuthIdentifier() : null,
            'acao' => $acao,
            'detalhes' => AcessoDaPlataforma::marcar($user, $businessId, $detalhes),
        ]);
    }
}
