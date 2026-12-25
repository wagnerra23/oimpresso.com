<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas\Nulo;

use App\Contracts\Tarefas\LiberacaoPorEtapas;

/** Sem a Equipe instalada não há versão registrada: o que espera a versão continua esperando. */
final class NadaLiberado implements LiberacaoPorEtapas
{
    public function chegou(string $tarefa, int $empresa): bool
    {
        return false;
    }
}
