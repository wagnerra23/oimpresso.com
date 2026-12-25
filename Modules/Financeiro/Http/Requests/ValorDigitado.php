<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Requests;

/**
 * Valor como a pessoa digita no Brasil: "1.234,56" vale 1234.56 (US-FIN-102, UC-FUNI-34). "1.234" pode ser mil duzentos e
 * trinta e quatro ou um e vinte e três: não se adivinha, a regra `decimal:0,2` recusa e a mensagem pede para escrever de outro jeito.
 */
final class ValorDigitado
{
    public const MENSAGEM = 'Escreva o valor com vírgula nos centavos: 1234,00 ou 1.234,00.';

    public static function ler(mixed $v): mixed
    {
        if (! is_string($v)) {
            return $v;
        }
        $v = trim($v);
        if (preg_match('/^\d{1,3}(\.\d{3})*,\d{1,2}$|^\d+,\d{1,2}$/', $v) === 1) {
            return str_replace(['.', ','], ['', '.'], $v);
        }

        return preg_replace('/^(\d+\.\d{2})00$/', '$1', $v); // "100.0000", como o banco de dados devolve
    }
}
