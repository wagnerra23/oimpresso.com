<?php

namespace Modules\Juridico\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;

/**
 * Grava no registro de acesso do Juridico (US-JURIDICO-002 · LGPD art. 37): quem viu ou mudou o quê, quando.
 * Só ids e nomes de campo — nunca o conteúdo do dossiê, do CNIS ou dos documentos.
 */
class RegistroDeAcesso
{
    /** @param  array<string, mixed>|null  $detalhes */
    public function doCaso(Caso $caso, ?Authenticatable $user, string $acao, ?array $detalhes = null): Acesso
    {
        return Acesso::query()->create([
            'business_id' => $caso->business_id,
            'autorizacao_id' => $caso->autorizacao_id,
            'caso_id' => $caso->id,
            'user_id' => $user !== null ? (int) $user->getAuthIdentifier() : null,
            'acao' => $acao,
            'detalhes' => $detalhes,
        ]);
    }

    /**
     * Registro que não é de um caso nem de uma autorização (ex.: exportar o relatório agregado · US-JURIDICO-008).
     *
     * @param  array<string, mixed>|null  $detalhes
     */
    public function daEmpresa(int $businessId, ?Authenticatable $user, string $acao, ?array $detalhes = null): Acesso
    {
        return Acesso::query()->create([
            'business_id' => $businessId,
            'autorizacao_id' => null,
            'caso_id' => null,
            'user_id' => $user !== null ? (int) $user->getAuthIdentifier() : null,
            'acao' => $acao,
            'detalhes' => $detalhes,
        ]);
    }

    /** @param  array<string, mixed>|null  $detalhes */
    public function daAutorizacao(Autorizacao $autorizacao, ?Authenticatable $user, string $acao, ?array $detalhes = null): Acesso
    {
        return Acesso::query()->create([
            'business_id' => $autorizacao->business_id,
            'autorizacao_id' => $autorizacao->id,
            'caso_id' => $autorizacao->caso?->id,
            'user_id' => $user !== null ? (int) $user->getAuthIdentifier() : null,
            'acao' => $acao,
            'detalhes' => $detalhes,
        ]);
    }
}
