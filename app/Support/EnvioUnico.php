<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Envio repetido da mesma tela (clique duplo, rede ruim, duas abas) — US-FIN-096.
 *
 * A tela gera uma chave ao abrir e manda junto. O primeiro envio a ocupa, numa operação só, antes de gravar; o repetido
 * não grava. Se o primeiro não gravou nada, a chave é devolvida e a pessoa pode tentar de novo na mesma tela. Sem chave
 * (chamada antiga), segue como antes: dois pagamentos iguais de verdade são possíveis.
 *
 * Fica no cache e não em coluna porque só precisa durar mais que a tela aberta. Tier 0: a chave leva a empresa.
 */
final class EnvioUnico
{
    private const HORAS = 24;

    /** @return bool false = este envio já foi recebido */
    public static function ocupar(string $tela, int $businessId, mixed $chave): bool
    {
        $nome = self::nome($tela, $businessId, $chave);

        return $nome === null || Cache::add($nome, 1, now()->addHours(self::HORAS));
    }

    public static function devolver(string $tela, int $businessId, mixed $chave): void
    {
        $nome = self::nome($tela, $businessId, $chave);
        if ($nome !== null) {
            Cache::forget($nome);
        }
    }

    private static function nome(string $tela, int $businessId, mixed $chave): ?string
    {
        return is_string($chave) && Str::isUuid($chave) ? "envio_unico:{$tela}:{$businessId}:{$chave}" : null;
    }
}
