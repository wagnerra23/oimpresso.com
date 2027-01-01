<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Contracts\Atendimento\NaoLidasDoAtendimento;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Services\Notify\NumerosInternos;

/**
 * Não lidas do menu com a regra da Caixa (`CaixaUnificadaController::applyChannelAclFilter`): só a
 * empresa, sem a conversa do celular do dono e só os canais liberados para a pessoa. O UC-CXU-102
 * compara este número com o da Caixa: se uma das regras mudar sozinha, o teste cai.
 */
final class NaoLidasDaCaixa implements NaoLidasDoAtendimento
{
    public function daPessoa(int $businessId, int $userId, bool $veTodosOsCanais): int
    {
        $conversas = DB::table('conversations')->where('conversations.business_id', $businessId);
        NumerosInternos::excluirDaConsulta($conversas, $businessId);
        if (! $veTodosOsCanais) {
            $conversas->whereIn('conversations.channel_id', DB::table('channel_user_access')
                ->where('business_id', $businessId)
                ->where('user_id', $userId)
                ->whereNull('revoked_at')
                ->select('channel_id'));
        }

        return (int) $conversas->sum('conversations.unread_count');
    }
}
