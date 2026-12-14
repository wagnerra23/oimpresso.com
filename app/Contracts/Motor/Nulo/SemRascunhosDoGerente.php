<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\RascunhosDoGerente;

/** Padrão quando o módulo Forja não está carregado: nenhum rascunho do gerente para a tela dona. */
final class SemRascunhosDoGerente implements RascunhosDoGerente
{
    public function abertos(int $businessId, string $alvoTipo, ?int $alvoId = null): array
    {
        return [];
    }
}
