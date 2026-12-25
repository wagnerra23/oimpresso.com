<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Contracts;

use Modules\PaymentGateway\Models\Cobranca;

/** Driver que pede a negativação de uma cobrança vencida e a retirada dela (US-FIN-107). */
interface NegativacaoDriver
{
    /**
     * Pede a negativação; se a cobrança já tem uma em andamento, devolve a que existe.
     *
     * @param  array<string, string>  $devedor  nome, documento, telefone, cep, rua, numero, bairro, complemento
     * @return string o código do pedido no provedor
     */
    public function negativar(Cobranca $cobranca, object $cred, array $devedor): string;

    /** O código da negativação que vale para esta cobrança no provedor, ou null. Só lê. */
    public function negativacaoViva(Cobranca $cobranca, object $cred): ?string;

    /** Pede a retirada. A que já não vale mais (paga, recusada ou cancelada) conta como retirada. */
    public function retirarNegativacao(string $codigo, object $cred): void;
}
