<?php

declare(strict_types=1);

namespace App\Contracts\Saude\Nulo;

use App\Contracts\Saude\EtapaDoLaudo;

/**
 * Sem o módulo da associação: ninguém guarda a etapa, então nada avança (E1 · ADR 0478).
 * Ligada como padrão no AppServiceProvider (`bindIf`); o AssociacoesServiceProvider troca pela real.
 */
final class SemEtapaDoLaudo implements EtapaDoLaudo
{
    public function consultaRealizada(int $businessId, int $contactId): bool
    {
        return false;
    }

    public function laudoPronto(int $businessId, int $contactId): bool
    {
        return false;
    }
}
