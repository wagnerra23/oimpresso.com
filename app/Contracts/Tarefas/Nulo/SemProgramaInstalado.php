<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas\Nulo;

use App\Contracts\Tarefas\ProgramaInstalado;

/** Sem o módulo do programa instalado, nenhuma empresa tem versão a informar. */
final class SemProgramaInstalado implements ProgramaInstalado
{
    public function versoes(): array
    {
        return [];
    }

    public function usa(int $businessId): bool
    {
        return false;
    }
}
