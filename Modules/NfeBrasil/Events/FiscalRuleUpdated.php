<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\NfeBrasil\Models\NfeFiscalRule;

/**
 * Disparado quando uma regra fiscal é atualizada. Desde a ADR ARQ-0008 ninguém copia a regra para `tax_rates`.
 */
class FiscalRuleUpdated
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly NfeFiscalRule $rule) {}
}
