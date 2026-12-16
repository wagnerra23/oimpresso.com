<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use RuntimeException;

/**
 * Recusa de negócio ao resolver um pagamento sem título (US-FIN-089). A mensagem vai pronta ao usuário.
 */
final class PagamentoSemDestinoRecusado extends RuntimeException
{
}
