<?php

declare(strict_types=1);

namespace App\Services\Fila;

use Illuminate\Queue\Connectors\DatabaseConnector;

/** O conector `database` do Laravel, entregando a fila que sabe revezar as empresas. */
final class ConectorDaFila extends DatabaseConnector
{
    /** @param array<string, mixed> $config */
    public function connect(array $config)
    {
        /** @var \Illuminate\Database\Connection $banco */
        $banco = $this->connections->connection($config['connection'] ?? null);

        return new FilaEmRodizio($banco, $config['table'], $config['queue'], $config['retry_after'] ?? 60, $config['after_commit'] ?? null);
    }
}
