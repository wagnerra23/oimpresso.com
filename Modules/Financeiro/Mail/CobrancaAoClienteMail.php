<?php

declare(strict_types=1);

namespace Modules\Financeiro\Mail;

use Illuminate\Mail\Mailable;

/** Cobrança emitida (boleto ou Pix) enviada ao cliente — US-RB-060. Texto simples, igual ao do WhatsApp. */
class CobrancaAoClienteMail extends Mailable
{
    public function __construct(
        public readonly int $businessId,
        public readonly int $cobrancaId,
        public readonly string $assunto,
        public readonly string $corpo,
    ) {}

    public function build(): self
    {
        return $this->subject($this->assunto)->html(nl2br(e($this->corpo)));
    }
}
