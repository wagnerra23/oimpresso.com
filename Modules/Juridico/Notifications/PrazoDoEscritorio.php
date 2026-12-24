<?php

declare(strict_types=1);

namespace Modules\Juridico\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** Aviso interno ao advogado. Leva só a data e o link do caso: nenhum nome de cliente nem o que é o prazo. */
class PrazoDoEscritorio extends Notification
{
    public function __construct(public string $chave, public int $casoId, public string $venceEm) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['chave' => $this->chave, 'caso_id' => $this->casoId, 'vence_em' => $this->venceEm];
    }

    /** @param  array<string, mixed>  $d */
    public static function texto(array $d): string
    {
        $dias = (int) today()->diffInDays(Carbon::parse((string) $d['vence_em']), false);

        return 'Prazo de um caso seu '.match (true) { $dias < 0 => 'venceu em '.Carbon::parse($d['vence_em'])->format('d/m/Y').' e ninguém marcou como cumprido', $dias === 0 => 'vence hoje', $dias === 1 => 'vence amanhã', default => 'vence em '.Carbon::parse($d['vence_em'])->format('d/m/Y') }.'.';
    }
}
