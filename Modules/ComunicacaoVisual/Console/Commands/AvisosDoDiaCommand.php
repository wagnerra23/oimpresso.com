<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Console\Commands;

use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\ComunicacaoVisual\Notifications\AvisoDoDiaNotification;
use Modules\ComunicacaoVisual\Services\Automacao\AvisosDoDia;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * Todo dia útil cedo: um aviso no sino para quem cuida da gráfica, na empresa que ligou `automacao` (US-COMVIS-057).
 * Sem nada para avisar, não avisa. Rodar duas vezes no dia não repete.
 */
class AvisosDoDiaCommand extends Command
{
    protected $signature = 'comunicacao-visual:avisos-do-dia';

    protected $description = 'Põe no sino o que pede atenção na gráfica hoje.';

    public function handle(AvisosDoDia $avisos): int
    {
        foreach (DB::table('comvis_recursos')->where('recurso', 'automacao')->where('ligado', true)->pluck('business_id')->map(fn ($b) => (int) $b) as $biz) {
            if (! ComunicacaoVisualLiberado::pacoteAtivo($biz) || ($texto = $avisos->resumo($biz)) === null) {
                continue;
            }
            $ja = DB::table('notifications')->where('type', AvisoDoDiaNotification::class)->where('created_at', '>=', now()->startOfDay())->where('data->business_id', $biz)->pluck('notifiable_id')->all();
            $quem = User::query()->where('business_id', $biz)->where('user_type', 'user')->where('allow_login', 1)->whereNotIn('id', $ja)->get()
                ->filter(fn (User $u) => $u->can('comvis.material.manage') || $u->hasRole('Admin#'.$biz));
            Notification::send($quem, new AvisoDoDiaNotification($biz, $texto));
        }

        return self::SUCCESS;
    }
}
