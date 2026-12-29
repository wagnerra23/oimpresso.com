<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Events;

/**
 * O banco recebeu o pagamento de uma cobrança que já estava CANCELADA aqui.
 *
 * Sai no lugar do `CobrancaPaga`, nunca junto: quem escuta `CobrancaPaga` quita título, venda,
 * fatura e licença, e cobrança cancelada não pode quitar nada sozinha (decisão [W] 2026-12-23).
 * O Financeiro escuta e abre a pendência "pagamento sem destino" (US-FIN-089).
 *
 * É disparado DENTRO da transação que marca a cobrança: se a pendência não puder ser gravada, a
 * marcação volta junto e o aviso do banco pode ser tentado de novo.
 */
final class CobrancaCanceladaPaga
{
    public function __construct(
        public readonly int $cobrancaId,
        public readonly int $businessId,
        public readonly int $valorPagoCentavos,
        public readonly \DateTimeImmutable $pagaEm,
    ) {
    }
}
