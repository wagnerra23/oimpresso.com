<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\ArtefatosDaConversa;

/** Padrão quando o módulo Forja não está carregado: sem Artefatos, nada é guardado. */
final class SemArtefatosDaConversa implements ArtefatosDaConversa
{
    public function guardar(int $businessId, int $userId, int $mensagemId, string $pedido, string $resposta): ?array
    {
        return null;
    }
}
