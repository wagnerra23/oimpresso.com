<?php

declare(strict_types=1);

namespace Modules\Captacao\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Um aporte entrou num projeto (US-CAPT-003/005). Leva só ids: quem escuta relê o aporte pela
 * empresa dele. Sai depois do commit da gravação.
 */
final class AporteLancado
{
    use Dispatchable;

    public function __construct(
        public readonly int $businessId,
        public readonly int $aporteId,
        public readonly ?int $autorId = null,
    ) {}
}