<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Acesso;

use Modules\Whatsapp\Entities\ChannelUserAccess;
use Modules\Whatsapp\Entities\Conversation;

/**
 * Quem enxerga qual canal de atendimento (US-WA-069): a mesma regra da Caixa, para os
 * controllers que não herdam dela.
 *
 * Vê o canal quem tem acesso ativo em `channel_user_access` ou a permissão
 * `whatsapp.view-all-phones`. Conversa antiga sem canal não é bloqueada: a empresa já limita.
 */
final class AcessoAoCanal
{
    public static function veTodos(): bool
    {
        return (bool) (auth()->user()?->can('whatsapp.view-all-phones') ?? false);
    }

    /** @return list<int> canais com acesso ativo do usuário nesta empresa */
    public static function idsLiberados(int $businessId, int $userId): array
    {
        return ChannelUserAccess::query()
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->pluck('channel_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /** Aborta com 403 quando o usuário não tem acesso ao canal da conversa. */
    public static function exigirNaConversa(Conversation $conversa, int $businessId, int $userId): void
    {
        $canalId = (int) ($conversa->channel_id ?? 0);
        if ($canalId === 0 || self::veTodos() || in_array($canalId, self::idsLiberados($businessId, $userId), true)) {
            return;
        }

        abort(403, 'Sem acesso ao canal desta conversa.');
    }

    /**
     * Limita uma consulta em `conversations` às conversas que o usuário enxerga.
     *
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder<Conversation>  $consulta
     */
    public static function limitar($consulta, int $businessId, int $userId): void
    {
        if (self::veTodos()) {
            return;
        }
        $ids = self::idsLiberados($businessId, $userId);
        $consulta->where(fn ($q) => $q->whereIn('channel_id', $ids)->orWhereNull('channel_id'));
    }
}
