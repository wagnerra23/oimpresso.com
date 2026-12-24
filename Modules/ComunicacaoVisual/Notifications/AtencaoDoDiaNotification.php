<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Notifications;

use Illuminate\Notifications\Notification;

/** O resumo da manhã no sino da equipe (US-COMVIS-055). Só contagem: sem cliente e sem valor. Nunca vai a cliente. */
class AtencaoDoDiaNotification extends Notification
{
    public function __construct(public readonly string $texto) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{texto: string} */
    public function toArray(object $notifiable): array
    {
        return ['texto' => $this->texto];
    }
}
