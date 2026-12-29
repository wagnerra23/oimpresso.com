<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Um arquivo de retorno do banco foi lido até o fim: os pagamentos do dia estão no sistema.
 *
 * Quem escuta: `Modules\Financeiro\Listeners\RefazerReguaAposRetorno` (o lembrete que esperava o arquivo).
 */
class RetornoCnabAplicado
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $businessId,
        public readonly int $credentialId,
    ) {}
}
