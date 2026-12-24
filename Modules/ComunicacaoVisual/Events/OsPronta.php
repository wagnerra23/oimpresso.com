<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A OS chegou à etapa Entrega pela primeira vez e a empresa ligou o aviso (US-COMVIS-031).
 * Leva só ids. Ouvinte: `Modules\Whatsapp\Listeners\NotifyOsProntaCvCustomer` (opt-in LGPD).
 */
final class OsPronta
{
    use Dispatchable;

    public function __construct(
        public readonly int $businessId,
        public readonly int $osId,
    ) {}
}
