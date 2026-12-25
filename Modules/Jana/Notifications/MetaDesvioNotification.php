<?php

namespace Modules\Jana\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;
use Modules\Jana\Events\CopilotoDesvioDetectado;

/**
 * Notificação de desvio de meta — canal database + broadcast.
 *
 * Não relê o banco: tudo vem do evento, inclusive a empresa (`business_id`), que vai no payload
 * para quem ler a notificação depois saber de qual empresa ela é (ADR 0093).
 */
class MetaDesvioNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly CopilotoDesvioDetectado $evento,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'business_id' => $this->evento->business_id,
            'meta_id'    => $this->evento->meta_id,
            'desvio_pct' => $this->evento->desvio_pct,
            'severidade' => $this->evento->severidade,
            'data_ref'   => $this->evento->data_ref,
            'mensagem'   => $this->mensagemHumana(),
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage([
            'business_id' => $this->evento->business_id,
            'meta_id'    => $this->evento->meta_id,
            'desvio_pct' => $this->evento->desvio_pct,
            'severidade' => $this->evento->severidade,
            'data_ref'   => $this->evento->data_ref,
            'mensagem'   => $this->mensagemHumana(),
        ]);
    }

    protected function mensagemHumana(): string
    {
        $dir  = $this->evento->desvio_pct < 0 ? 'abaixo' : 'acima';
        $pct  = abs(round($this->evento->desvio_pct, 1));
        $sev  = ucfirst($this->evento->severidade);

        return "[{$sev}] Meta #{$this->evento->meta_id}: desvio de {$pct}% {$dir} da projeção em {$this->evento->data_ref}.";
    }
}
