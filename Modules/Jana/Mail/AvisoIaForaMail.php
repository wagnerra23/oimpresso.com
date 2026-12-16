<?php

declare(strict_types=1);

namespace Modules\Jana\Mail;

use Illuminate\Mail\Mailable;

/** E-mail curto do {@see \Modules\Jana\Services\IaFora\AvisoDaIaFora}: só o texto do aviso. */
class AvisoIaForaMail extends Mailable
{
    public function __construct(public string $assunto, public string $texto) {}

    public function build(): self
    {
        return $this->subject($this->assunto)->html('<p>' . nl2br(e($this->texto)) . '</p>');
    }
}
