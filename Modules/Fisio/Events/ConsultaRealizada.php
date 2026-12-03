<?php

declare(strict_types=1);

namespace Modules\Fisio\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Um atendimento passou a `realizado` (com a evolução assinada — A10). Só ids: quem ouve relê pelo
 * Model, na empresa do evento (E1-07 · ADR 0478).
 */
final class ConsultaRealizada
{
    use Dispatchable;

    public function __construct(public readonly int $businessId, public readonly int $appointmentId) {}
}
