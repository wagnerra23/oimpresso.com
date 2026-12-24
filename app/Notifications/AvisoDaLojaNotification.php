<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Aviso interno da loja no sino (resumo do dia, tamanho acabando). Só no sistema: nada por e-mail nem a cliente. */
class AvisoDaLojaNotification extends Notification
{
    public function __construct(public readonly string $mensagem, public readonly string $url, public readonly string $dia) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{mensagem: string, url: string, dia: string} */
    public function toDatabase(object $notifiable): array
    {
        return ['mensagem' => $this->mensagem, 'url' => $this->url, 'dia' => $this->dia];
    }
}
