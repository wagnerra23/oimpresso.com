<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Ia;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Modules\Jana\Services\IaFora\MonitorDaIa;

/**
 * Diz à pessoa o que fazer quando a leitura com IA falha: esperar, se a IA está fora; ou trocar o arquivo, se ela recusou
 * este pedido. O número da resposta vai junto para o suporte achar a causa, e o registro guarda o código do provedor, nunca
 * o arquivo nem o texto do cliente.
 */
final class FalhaDaIa
{
    public static function explicar(\Throwable $e, string $funcao): \DomainException
    {
        report($e);
        $r = self::resposta($e);
        $status = $r?->status();
        $codigo = $r?->json('error.code') ?? $r?->json('error.type');
        Log::warning('comvis.ia.falhou', ['funcao' => $funcao, 'status' => $status, 'codigo' => is_string($codigo) ? $codigo : null, 'campo' => is_string($p = $r?->json('error.param')) ? $p : null, 'classe' => $e::class]);
        $numero = $status === null ? '' : " (código {$status})";

        return new \DomainException(MonitorDaIa::ehFalhaDoProvedor($e)
            ? "A IA está sem responder agora{$numero}. Nada foi mudado; tente de novo daqui a pouco."
            : "A IA não conseguiu fazer esta leitura{$numero}. Nada foi mudado. Exporte o arquivo de novo em JPG ou PNG, ou confira à mão.", 0, $e);
    }

    private static function resposta(\Throwable $e): ?\Illuminate\Http\Client\Response
    {
        for ($atual = $e; $atual !== null; $atual = $atual->getPrevious()) {
            if ($atual instanceof RequestException) {
                return $atual->response;
            }
        }

        return null;
    }
}
