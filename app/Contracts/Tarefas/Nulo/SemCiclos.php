<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas\Nulo;

use App\Contracts\Tarefas\FechaCiclo;

/** Sem a Equipe instalada, não há ciclo para fechar. */
final class SemCiclos implements FechaCiclo
{
    public function vencido(int $ciclo): array
    {
        return ['entregues' => 0, 'sobraram' => 0];
    }
}
