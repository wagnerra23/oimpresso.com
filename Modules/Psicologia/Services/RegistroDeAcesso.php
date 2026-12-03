<?php

namespace Modules\Psicologia\Services;

use App\Support\Plataforma\AcessoDaPlataforma;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Psicologia\Entities\Acesso;

/**
 * Grava no log todo acesso ao prontuário psicológico (US-PSI-001): ver, gravar, exportar,
 * autorizar, publicar e tentativa negada. Só ids — nunca conteúdo.
 */
class RegistroDeAcesso
{
    /** @param  array<string, mixed>|null  $detalhes */
    public function registrar(int $businessId, ?Authenticatable $user, string $acao, ?int $pacienteId = null, ?array $detalhes = null): Acesso
    {
        return Acesso::query()->create([
            'business_id' => $businessId,
            'user_id' => $user !== null ? (int) $user->getAuthIdentifier() : null,
            'paciente_id' => $pacienteId,
            'acao' => $acao,
            'detalhes' => AcessoDaPlataforma::marcar($user, $businessId, $detalhes),
        ]);
    }
}