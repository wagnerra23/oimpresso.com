<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas\Nulo;

use App\Contracts\Tarefas\EsqueceQuemPediu;
use Closure;

/** Sem a Equipe instalada, nada além do chamado guarda o que a pessoa escreveu. */
final class NadaAEsquecer implements EsqueceQuemPediu
{
    public function daTarefa(string $tarefa, ?int $pessoa, Closure $limpar): void {}
}
