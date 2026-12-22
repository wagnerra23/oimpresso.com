<?php

declare(strict_types=1);

namespace Modules\Connector\Services\WebhookSaida;

use RuntimeException;

/** URL de destino que o ERP não pode chamar. A mensagem é a que o usuário lê. */
class UrlDestinoRecusada extends RuntimeException
{
    /** @param bool $podeTentarDeNovo true só quando a causa pode ser passageira (nome que não resolveu) */
    public function __construct(string $mensagem, public readonly bool $podeTentarDeNovo = false)
    {
        parent::__construct($mensagem);
    }
}
