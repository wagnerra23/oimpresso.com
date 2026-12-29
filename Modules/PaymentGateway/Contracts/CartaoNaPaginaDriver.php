<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Contracts;

use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;

/**
 * Driver que cobra no cartão pela página do próprio provedor (US-FIN-107): o cliente digita o cartão lá, e aqui não passa nem
 * fica número de cartão. O resultado traz a página em `boletoPdfUrl` e, em `nossoNumero`, o código do parcelamento.
 */
interface CartaoNaPaginaDriver
{
    /**
     * Pedir de novo com a mesma `idempotencyKey` devolve a cobrança que já existe no provedor. Se ela tem outro valor ou outras
     * vezes e o cliente ainda não pagou, é trocada: nunca ficam duas. `payloadGateway` traz `parcelas` e `total_centavos` reais.
     */
    public function cobrarCartaoNaPagina(EmitirCobrancaInput $input, object $cred, int $parcelas): CobrancaEmitidaResult;

    /** A cobrança que o provedor tem com esta referência, ou null. Só lê. */
    public function cobrancaNaPagina(string $referencia, object $cred): ?CobrancaEmitidaResult;
}
