<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso à própria pessoa de que entraram com a conta dela de um aparelho ou rede que ela não usava. */
final class EntradaDeLugarNovo extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $quando, public readonly string $aparelho, public readonly string $rede) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Entrada na sua conta de um lugar novo')
            ->greeting('Olá, '.$notifiable->first_name)
            ->line("Entraram com a sua conta em {$this->quando}, de {$this->aparelho}, na rede {$this->rede}.")
            ->line('Se foi você, não precisa fazer nada. Se não foi, troque a senha agora e avise o administrador da empresa.')
            ->action('Trocar a senha', url('/perfil'));
    }
}
