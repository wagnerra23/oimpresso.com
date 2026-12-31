<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas\Nulo;

use App\Contracts\Tarefas\PedidosDoCliente;
use App\User;
use Carbon\CarbonInterface;

/** Sem o Voz do Cliente, nenhuma tarefa tem cliente esperando. */
final class SemPedidosDoCliente implements PedidosDoCliente
{
    public function porTarefa(array $tarefas): array
    {
        return [];
    }

    public function avisarPrazo(string $tarefa, ?array $empresas = null): int
    {
        return 0;
    }

    public function naEntrada(User $quem, int $quantos = 200): array
    {
        return [];
    }

    public function pediu(string $tarefa, User $pessoa): bool
    {
        return false;
    }

    public function tarefasDe(User $pessoa): array
    {
        return [];
    }

    public function abertas(array $tarefas): array
    {
        return [];
    }

    public function daEmpresa(int $businessId, CarbonInterface $de, CarbonInterface $ate): array
    {
        return [];
    }
}
