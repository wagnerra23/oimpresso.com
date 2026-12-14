<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\CartoesDoTrabalho;
use Illuminate\Contracts\Auth\Authenticatable;

/** Padrão quando o módulo Forja não está carregado: nenhum cartão do gerente na tela do trabalho. */
final class SemCartoesDoTrabalho implements CartoesDoTrabalho
{
    public function cartoes(int $businessId, Authenticatable $user, string $origem, int $id): array
    {
        return [];
    }
}
