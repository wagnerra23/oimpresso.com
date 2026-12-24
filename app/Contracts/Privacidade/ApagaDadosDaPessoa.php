<?php

declare(strict_types=1);

namespace App\Contracts\Privacidade;

/**
 * Cada módulo apaga o que guarda da pessoa quando ela pede (LGPD, art. 18). O núcleo não conhece as tabelas do módulo:
 * chama quem estiver marcado com `ETIQUETA`. Roda dentro da transação do pedido: exceção desfaz tudo.
 */
interface ApagaDadosDaPessoa
{
    public const ETIQUETA = 'privacidade.apaga_dados';

    /** @return array<string, int> rótulo para a pessoa => quantos registros */
    public function apagar(int $businessId, int $contactId, ?string $documento): array;
}
