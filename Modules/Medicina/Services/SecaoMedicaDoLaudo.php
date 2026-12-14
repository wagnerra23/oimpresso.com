<?php

declare(strict_types=1);

namespace Modules\Medicina\Services;

use Modules\ServicoSocial\Contracts\FonteDaSecao;

/**
 * Seção do médico no laudo biopsicossocial conjunto (US-MED-004 · ADR 0461 D7). O ServicoSocial
 * lê o laudo médico por este contrato, sem tocar na tabela da Medicina (D5). Registrada pelo
 * provider da Medicina em `servicosocial.secoes.medico.fonte`, só se a seção ainda não tem fonte.
 */
class SecaoMedicaDoLaudo implements FonteDaSecao
{
    public function __construct(private readonly LaudoMedico $laudos) {}

    public function resumo(int $businessId, int $pacienteId): ?array
    {
        return $this->laudos->resumoParaSecao($businessId, $pacienteId);
    }
}
