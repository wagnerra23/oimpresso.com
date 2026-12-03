<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Assinatura\Drivers;

use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Contracts\AssinadorIcpBrasil;

/**
 * Fornecedor `nuvem` enquanto não há contrato com um PSC credenciado (US-LC-018 · ADR 0472). Recusa
 * com mensagem clara em vez de fingir que assinou. O driver do fornecedor escolhido entra atrás do
 * mesmo contrato {@see AssinadorIcpBrasil} e troca esta classe na config.
 */
final class NuvemSemFornecedor implements AssinadorIcpBrasil
{
    public function fornecedor(): string
    {
        return 'nuvem';
    }

    public function verificar(string $documento, string $assinatura): array
    {
        throw ValidationException::withMessages(['assinatura' => 'A assinatura em nuvem ainda não tem fornecedor contratado. Use o seu certificado A1 ou A3.']);
    }
}