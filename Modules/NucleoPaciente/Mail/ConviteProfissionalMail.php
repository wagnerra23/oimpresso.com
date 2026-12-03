<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * E-mail do convite do paciente ao profissional (ADR 0474 D2). Só o primeiro nome do paciente, o
 * link e a validade: nada de saúde no corpo do e-mail.
 */
class ConviteProfissionalMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $primeiroNome,
        public readonly string $link,
        public readonly string $validoAte,
    ) {}

    public function build(): self
    {
        $nome = e($this->primeiroNome);
        $link = e($this->link);

        return $this->subject($this->primeiroNome.' convidou você para a VivaFibro')
            ->html('<p>Olá!</p>'
                ."<p>{$nome} indicou você na VivaFibro para acompanhar o cuidado dele(a) junto com a equipe.</p>"
                .'<p>A conta do profissional é grátis. Pelo link abaixo você cria a sua clínica e vê só o que '.$nome.' liberou.</p>'
                ."<p><a href=\"{$link}\">Aceitar o convite</a></p>"
                .'<p>O link funciona uma vez e vale até '.e($this->validoAte).'.</p>');
    }
}