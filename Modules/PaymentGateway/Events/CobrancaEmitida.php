<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Cobrança foi emitida no gateway (boleto gerado, PIX cob criado, etc).
 *
 * Disparado por `PaymentGatewayService::emitir()` só na emissão nova (o retorno idempotente de
 * cobrança já existente não dispara) — desde 2026-12-11 (US-RB-060). Antes era só declarado.
 *
 * Quem escuta: `Modules\Financeiro\Listeners\EnviarCobrancaEmitidaAoCliente` (manda a cobrança ao
 * cliente, se a empresa ligou). Os listeners previstos na ADR 0170 CONTRACTS.md §3
 * (MarkInvoiceCobrancaEmitida, MarkSalePaymentPending) não foram construídos.
 */
class CobrancaEmitida
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $cobrancaId,
        public readonly int $businessId,
        public readonly string $tipo,
        public readonly int $valorCentavos,
        public readonly \DateTimeImmutable $vencimento,
        public readonly \DateTimeImmutable $occurredAt,
        public readonly ?string $origemType = null,
        public readonly ?int $origemId = null,
    ) {
    }
}
