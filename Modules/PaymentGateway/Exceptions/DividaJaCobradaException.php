<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Exceptions;

use Modules\PaymentGateway\Models\Cobranca;

/**
 * A mesma dívida já tem uma cobrança que o cliente pode pagar, emitida por outra tela (a venda, o título
 * ou a fatura da mensalidade). Emitir outra deixaria dois boletos vivos. Nada foi emitido.
 */
class DividaJaCobradaException extends IdempotencyConflictException
{
    public function __construct(public readonly Cobranca $cobranca)
    {
        $onde = match ((string) $cobranca->getAttribute('origem_type')) {
            'sale' => 'na venda',
            'invoice' => 'na fatura da mensalidade',
            default => 'no título do Financeiro',
        };
        parent::__construct("Esta dívida já tem uma cobrança em aberto (#{$cobranca->getKey()}), gerada {$onde}. Use a que existe, ou cancele em Financeiro > Cobrança antes de gerar outra.");
    }
}
