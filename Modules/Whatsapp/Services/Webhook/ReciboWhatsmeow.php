<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Webhook;

use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Services\Canais\RecebimentoNoCanal;

/**
 * Recibo do whatsmeow (evento `ReadReceipt`) → `delivered`/`read` nas mensagens que a empresa enviou.
 *
 * Formato (asternic/wuzapi wmiau.go + tulir/whatsmeow events.Receipt):
 * {type: "ReadReceipt", state: "Delivered"|"Read"|"ReadSelf", event: {Chat, Sender, IsFromMe, MessageIDs: [...]}}.
 * Não existe `Info` nem `Info.ID`: um recibo traz vários Ids de uma vez.
 *
 * `ReadSelf` e `IsFromMe` vêm dos aparelhos da própria empresa, não do cliente: não contam.
 */
final class ReciboWhatsmeow
{
    /** @param array<string, mixed> $payload */
    public static function ehRecibo(array $payload): bool
    {
        return ($payload['type'] ?? null) === 'ReadReceipt';
    }

    /**
     * @param array<string, mixed> $payload
     * @return int mensagens que mudaram de situação
     */
    public static function registrar(int $businessId, array $payload): int
    {
        // O status só anda para a frente: "entregue" atrasado não desfaz "lida".
        [$novo, $de] = match ($payload['state'] ?? null) {
            'Delivered' => ['delivered', ['queued', 'sent']],
            'Read' => ['read', ['queued', 'sent', 'delivered']],
            default => [null, []],
        };
        $evento = (array) ($payload['event'] ?? []);
        $ids = array_values(array_filter((array) ($evento['MessageIDs'] ?? []), fn ($id) => is_string($id) && $id !== ''));
        if ($novo === null || $ids === [] || ($evento['IsFromMe'] ?? false) === true) {
            return 0;
        }

        // Id que já existia em outro canal do sistema fica gravado com o prefixo do canal.
        $canal = self::canal($businessId, (string) ($payload['instanceName'] ?? ''));
        $naCaixa = $canal === null ? $ids
            : [...$ids, ...array_map(fn (string $id) => RecebimentoNoCanal::idNoBanco($canal, $id), $ids)];

        $mudaram = 0;
        // Caixa de atendimento e envios automáticos (avisos, régua, lembretes) moram em tabelas separadas.
        foreach (['messages' => $naCaixa, 'whatsapp_messages' => $ids] as $tabela => $procurar) {
            $mudaram += DB::table($tabela)
                ->where('business_id', $businessId)
                ->where('direction', 'outbound')
                ->whereIn('provider_message_id', $procurar)
                ->whereIn('status', $de)
                ->update(['status' => $novo, 'updated_at' => now()]);
        }

        return $mudaram;
    }

    private static function canal(int $businessId, string $instancia): ?Channel
    {
        if ($instancia === '') {
            return null;
        }

        // SUPERADMIN: job de webhook sem sessão; empresa explícita (ADR 0093).
        return Channel::query()
            ->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('type', Channel::TYPE_WHATSAPP_WHATSMEOW)
            ->get()
            ->first(fn (Channel $c) => $c->whatsmeowUserName() === $instancia);
    }
}
