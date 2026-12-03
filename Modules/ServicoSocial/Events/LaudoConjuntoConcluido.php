<?php

declare(strict_types=1);

namespace Modules\ServicoSocial\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A última profissão assinou a conclusão: o laudo conjunto está pronto (E1-05 · ADR 0478). Só ids. */
final class LaudoConjuntoConcluido
{
    use Dispatchable;

    public function __construct(public readonly int $businessId, public readonly int $laudoId) {}
}
