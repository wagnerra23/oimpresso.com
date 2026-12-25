<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Services\Acesso\ConviteDeAcesso;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Convite que o administrador manda para a pessoa da equipe criar a própria senha. */
final class ConviteParaCriarSenha extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $link, private readonly string $empresa) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Crie a sua senha para entrar no sistema')
            ->greeting('Olá, '.$notifiable->first_name)
            ->line("{$this->empresa} criou um acesso para você. O seu usuário é {$notifiable->username}.")
            ->action('Criar a minha senha', $this->link)
            ->line('O link vale '.ConviteDeAcesso::DIAS.' dias e funciona uma vez. Se você não esperava este convite, ignore.');
    }
}
