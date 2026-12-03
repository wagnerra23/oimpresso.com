<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Notify;

use Illuminate\Support\Facades\Cache;

/**
 * Eco da própria conta (fromMe) de uma mensagem sigilosa (E1 · ADR 0478).
 *
 * Quando o sistema manda um texto com PIN ({@see \Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob}),
 * o canal devolve o eco "enviado por mim" com o texto inteiro. Antes do envio o job marca aqui o
 * hash do texto real e o corpo mascarado; o webhook, ao receber o eco, troca o corpo pelo mascarado
 * e não guarda o payload bruto. Só o hash fica no cache (nunca o PIN), por 15 minutos.
 */
final class EcoSigiloso
{
    private const MINUTOS = 15;

    public static function marcar(int $businessId, string $textoReal, string $gravado): void
    {
        Cache::put(self::chave($businessId, $textoReal), $gravado, now()->addMinutes(self::MINUTOS));
    }

    /** O corpo mascarado, se o eco é de uma mensagem sigilosa recente desta empresa; senão null. */
    public static function mascarar(int $businessId, ?string $body): ?string
    {
        if ($body === null || trim($body) === '') {
            return null;
        }
        $gravado = Cache::get(self::chave($businessId, $body));

        return is_string($gravado) ? $gravado : null;
    }

    private static function chave(int $businessId, string $texto): string
    {
        return 'wa-eco-sigiloso:'.$businessId.':'.hash('sha256', trim($texto));
    }
}