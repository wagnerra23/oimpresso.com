<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

/** Contrato do núcleo para a rotina da noite fechar o ciclo vencido como a tela da Equipe fecha. */
interface FechaCiclo
{
    /** @return array{entregues: int, sobraram: int} */
    public function vencido(int $ciclo): array;
}
