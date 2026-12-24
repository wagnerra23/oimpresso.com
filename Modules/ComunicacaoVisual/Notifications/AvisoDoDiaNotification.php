<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Notifications;

use Illuminate\Notifications\Notification;

/** O resumo do dia da gráfica no sino do sistema (US-COMVIS-057). Só para a equipe; nunca vai ao cliente. */
final class AvisoDoDiaNotification extends Notification
{
    public function __construct(public readonly int $businessId, public readonly string $texto) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['business_id' => $this->businessId, 'texto' => $this->texto];
    }
}
