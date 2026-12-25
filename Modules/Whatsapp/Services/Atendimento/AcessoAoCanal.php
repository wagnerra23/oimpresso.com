<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\User;
use Illuminate\Support\Facades\DB;

/** Quem enxerga o canal: a mesma regra da caixa (US-WA-069), para qualquer pessoa e não só a da sessão. */
final class AcessoAoCanal
{
    public static function enxerga(User $pessoa, int $biz, int $canalId): bool
    {
        if ((int) $pessoa->business_id !== $biz) {
            return false;
        }

        return $canalId === 0
            || DB::table('channel_user_access')->where('business_id', $biz)->where('user_id', (int) $pessoa->id)
                ->where('channel_id', $canalId)->whereNull('revoked_at')->exists()
            || $pessoa->can('whatsapp.view-all-phones');
    }
}
