<?php

declare(strict_types=1);

namespace Modules\Financeiro\Mail;

use Illuminate\Mail\Mailable;

/** Convite para o contador criar a senha do portal (US-FIN-102). Texto simples. */
class ConviteDoContadorMail extends Mailable
{
    public function __construct(public readonly string $nome, public readonly string $empresa, public readonly string $link)
    {
    }

    public function build(): self
    {
        return $this->subject("{$this->empresa} deu a você acesso ao financeiro")
            ->html(nl2br(e("Olá, {$this->nome}.\n\n{$this->empresa} deu a você acesso, só de leitura, ao financeiro dela. Crie a sua senha neste link, que vale 48 horas:\n\n")).'<a href="'.e($this->link).'">Criar a senha</a>'
                .nl2br(e("\n\nSe você não esperava este convite, ignore este e-mail.")));
    }
}
