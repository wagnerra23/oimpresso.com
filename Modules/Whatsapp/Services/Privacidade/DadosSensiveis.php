<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Privacidade;

/**
 * Cartão e senha que o cliente manda pela conversa. A tela mostra escondido; a mensagem guardada não
 * muda, para não alterar registro. Cartão só conta se passar no dígito verificador (Luhn): número de
 * pedido, boleto e telefone continuam à vista.
 */
final class DadosSensiveis
{
    public static function esconder(?string $texto): ?string
    {
        if ($texto === null || $texto === '') {
            return $texto;
        }
        $texto = (string) preg_replace_callback('/(?<!\d)(?:\d[ .-]?){12,18}\d(?!\d)/', function (array $m) {
            $n = (string) preg_replace('/\D/', '', $m[0]);

            return strlen($n) >= 13 && strlen($n) <= 19 && self::luhn($n) ? '•••• •••• •••• '.substr($n, -4) : $m[0];
        }, $texto);
        $texto = (string) preg_replace('/\b(cvv|cvc|c[óo]d(?:igo)? de seguran[çc]a)(\s*(?:é|e|:|=|-)?\s*)\d{3,4}\b/iu', '$1$2•••', $texto);

        // "senha: abc123", "a senha é abc123", "senha abc123" (com número); "esqueci a senha" fica igual.
        $texto = (string) preg_replace('/\b(senha|password|pin)(\s*(?:[:=]|é)\s*)\S{3,}/iu', '$1$2••••••', $texto);

        return (string) preg_replace('/\b(senha|password|pin)(\s+)(?=\S*\d)[^\s,.;?!]{4,}/iu', '$1$2••••••', $texto);
    }

    private static function luhn(string $n): bool
    {
        $soma = 0;
        foreach (array_reverse(str_split($n)) as $i => $d) {
            $d = (int) $d * ($i % 2 + 1);
            $soma += $d > 9 ? $d - 9 : $d;
        }

        return $soma % 10 === 0 && (int) $n !== 0;
    }
}
