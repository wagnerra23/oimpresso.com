<?php

declare(strict_types=1);

namespace Modules\Forja\Notifications\Motor;

use Illuminate\Notifications\Notification;

/**
 * Aviso da Jana ao dono (resumo da manhã ou decisão nova), na tabela `notifications`: a mesma do sino da
 * web e da tela de notificações do app (ADR 0428 — sem Firebase; o app mostra ao abrir).
 *
 * Gravada por {@see \Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoApp}. O texto é o do aviso, sem valor
 * em reais; o destino leva à conversa com a Jana.
 */
class AvisoDaJanaNotification extends Notification
{
    public function __construct(public readonly string $tipo, public readonly string $texto) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{tipo: string, texto: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return ['tipo' => $this->tipo, 'texto' => $this->texto, 'url' => '/jana'];
    }
}
