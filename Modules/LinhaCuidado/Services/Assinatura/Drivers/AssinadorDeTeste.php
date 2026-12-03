<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Assinatura\Drivers;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\LinhaCuidado\Contracts\AssinadorIcpBrasil;

/**
 * Fornecedor `teste` (US-LC-018): só fora de produção, para os testes e o E2E. Aceita apenas
 * `TESTE-<sha256 do documento>` — então continua provando que a assinatura cobre o documento exato.
 */
final class AssinadorDeTeste implements AssinadorIcpBrasil
{
    public static function assinar(string $documento): string
    {
        return 'TESTE-'.hash('sha256', $documento);
    }

    public function fornecedor(): string
    {
        return 'teste';
    }

    public function verificar(string $documento, string $assinatura): array
    {
        if (app()->environment('production')) {
            throw new LogicException('O assinador de teste não roda em produção.');
        }
        // Aceita o texto cru ou o arquivo enviado pela tela (base64 do conteúdo).
        $cru = trim($assinatura);
        $decodificado = base64_decode($cru, true);
        $confere = hash_equals(self::assinar($documento), $cru)
            || ($decodificado !== false && hash_equals(self::assinar($documento), trim($decodificado)));
        if (! $confere) {
            throw ValidationException::withMessages(['assinatura' => 'A assinatura não confere com este documento. Baixe o documento de novo e assine sem alterar.']);
        }

        return [
            'titular' => 'Certificado de teste',
            'emissor' => 'AC de teste (não ICP-Brasil)',
            'serial' => substr(hash('sha256', $documento), 0, 16),
            'validade' => Carbon::now()->addYear(),
            'cadeia_verificada' => false,
        ];
    }
}