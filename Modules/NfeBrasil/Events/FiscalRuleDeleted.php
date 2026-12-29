<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Disparado quando uma regra fiscal é apagada. Desde a ADR ARQ-0008 ninguém copia a regra para `tax_rates`.
 */
class FiscalRuleDeleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $ruleId,
        public readonly int $businessId,
    ) {}
}
