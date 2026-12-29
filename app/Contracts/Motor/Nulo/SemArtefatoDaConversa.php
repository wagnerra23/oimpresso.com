<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\ArtefatoDaConversa;

/** Sem a Forja não há Artefatos: nada se guarda. */
final class SemArtefatoDaConversa implements ArtefatoDaConversa
{
    public function guardar(int $businessId, int $userId, int $mensagemId, string $pedido, string $resposta): ?int
    {
        return null;
    }
}
