<?php

declare(strict_types=1);

namespace Modules\Financeiro\Notifications;

use Illuminate\Notifications\Notification;

/** Aviso da manhã no sino da pessoa que a empresa escolheu (US-FIN-102). Só dentro do sistema: nunca por e-mail nem WhatsApp. */
class AvisoDoDiaNotification extends Notification
{
    public function __construct(public readonly string $texto, public readonly string $dia) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{texto: string, dia: string} */
    public function toArray(object $notifiable): array
    {
        return ['texto' => $this->texto, 'dia' => $this->dia];
    }
}
