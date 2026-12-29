<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\TelaDoDono;
use Illuminate\Http\Request;

/** Padrão do núcleo quando a Forja não está instalada: não há motor, ninguém vê a parte do dono. */
final class SemTelaDoDono implements TelaDoDono
{
    public function disponivelPara(Request $request): bool
    {
        return false;
    }

    public function esperando(Request $request): int
    {
        return 0;
    }

    public function dados(Request $request): array
    {
        return [];
    }

    public function doResponsavel(Request $request): ?array
    {
        return null;
    }

    public function trabalhos(Request $request): array
    {
        return [];
    }
}
