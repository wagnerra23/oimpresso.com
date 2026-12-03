<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use Modules\Clinica\Entities\Clinica;

/**
 * A empresa é uma clínica do profissional? (PR U2 · detector do espaço `clinica` em config/espacos.php).
 * Responde só sim/não: tem a ficha em `clinica_clinicas` — que só nasce pelo cadastro da clínica
 * ({@see CriarClinica}). Nenhum id de empresa no código; nenhum dado sai daqui.
 */
final class ClinicaAcesso
{
    public function ehClinica(int $businessId): bool
    {
        if ($businessId <= 0) {
            return false;
        }

        // SUPERADMIN: pergunta de existência da ficha da PRÓPRIA empresa do contexto, antes da sessão
        // ter empresa (1º pedido depois do login) — o escopo global ainda não sabe qual é.
        return Clinica::withoutGlobalScopes()->where('business_id', $businessId)->exists();
    }
}
