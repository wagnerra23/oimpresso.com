<?php

declare(strict_types=1);

namespace App\Events;

/** Um chamado foi encerrado com resposta. Não leva o texto do relato nem quem relatou. */
final class ChamadoRespondido
{
    public function __construct(public readonly int $businessId, public readonly int $chamadoId, public readonly string $numero, public readonly string $resposta) {}
}
