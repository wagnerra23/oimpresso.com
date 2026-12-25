<?php

namespace Modules\Jana\Listeners;

use App\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Events\CopilotoDesvioDetectado;
use Modules\Jana\Notifications\MetaDesvioNotification;

/**
 * Ouve CopilotoDesvioDetectado e notifica o usuário responsável pela meta.
 *
 * Tier 0 (ADR 0093): roda em fila, sem sessão, então nenhum escopo global filtra nada aqui. A
 * empresa vem do evento e entra no WHERE da meta e do usuário: se a meta não for daquela empresa,
 * ou o responsável for de outra empresa, ninguém é notificado.
 */
class NotificarDesvioListener implements ShouldQueue
{
    public function handle(CopilotoDesvioDetectado $event): void
    {
        $meta = DB::table('jana_metas')->where('id', $event->meta_id);
        $event->business_id === null
            ? $meta->whereNull('business_id')
            : $meta->where('business_id', $event->business_id);
        $row = $meta->select('criada_por_user_id')->first();

        if (! $row || ! $row->criada_por_user_id) {
            return;
        }

        $user = User::query()
            ->whereKey($row->criada_por_user_id)
            ->when($event->business_id !== null, fn ($q) => $q->where('business_id', $event->business_id))
            ->first();

        if (! $user) {
            return;
        }

        $user->notify(new MetaDesvioNotification($event));
    }
}
