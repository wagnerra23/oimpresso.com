<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Events;

/**
 * O banco devolveu ao cliente o dinheiro de uma cobrança que já estava paga: estorno ou contestação do cartão (US-FIN-103).
 * Nada volta sozinho. O Financeiro escuta e abre uma pendência para alguém decidir.
 */
final class CobrancaPagaDevolvida
{
    public function __construct(
        public readonly int $cobrancaId,
        public readonly int $businessId,
        public readonly int $valorCentavos,
        public readonly \DateTimeImmutable $devolvidaEm,
        /** true: o valor é só o que voltou agora, e pode haver outro depois (cartão em várias vezes). */
        public readonly bool $emPartes = false,
    ) {
    }
}
