<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Privacidade;

use App\Support\Privacy\PiiRedactor;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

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

        return self::senhas($texto);
    }

    /** O texto que pode sair para a IA: sem cartão, senha, documento, e-mail nem telefone. */
    public static function paraIa(string $texto): string
    {
        return app(PiiRedactor::class)->redact(self::semTelefone((string) self::esconder($texto)));
    }

    /** O texto como a tela mostra: escondido só na empresa que ligou a função. */
    public static function paraTela(int $businessId, ?string $texto): ?string
    {
        return $texto !== null && $texto !== '' && app(RecursosDoAtendimento::class)->ligado($businessId, 'esconder_dados') ? self::esconder($texto) : $texto;
    }

    private const PALAVRA = 'senhas?|password|passwd|pwd|pin';

    /**
     * Depois de "senha" esconde: o que vem após ":", "=" ou "é"; e, em até seis palavras, a primeira que parece
     * senha (letra com número, número de 4 ou mais, ou símbolo no meio). "Esqueci a senha do pedido 12345" não é senha.
     */
    private static function senhas(string $texto): string
    {
        $parece = '(?=\S*\d)(?!\d{1,3}(?!\S))(?!\d{1,2}[\/:h]\d{1,2})[^\s,;?!]{4,}';
        $texto = (string) preg_replace('/\b('.self::PALAVRA.')((?:\s+(?!'.self::PALAVRA.')[^\s\d:=]+){0,4}\s*[:=]\s*)(?!•)\S{3,}/iu', '$1$2••••••', $texto);
        $texto = (string) preg_replace('/\b('.self::PALAVRA.')(\s+é\s+)(?!•)(?!(?:o|a|os|as|um|uma|que|muito|essa|esta|esse|este|aquela|igual|a)\b)\S{3,}/iu', '$1$2••••••', $texto);
        $texto = (string) preg_replace('/\b('.self::PALAVRA.')((?:\s+(?!(?:pedidos?|notas?|nf\S*|boletos?|vendas?|chamados?|telefones?|cnpj|cpf|os|protocolo|cliente|c[óo]digo)\b)[^\s\d•]+){0,5}\s+)'.$parece.'/iu', '$1$2••••••', $texto);

        // "login admin senha admin": com o usuário ao lado, a palavra depois de "senha" é a senha, mesmo sem número.
        $texto = (string) preg_replace('/\b((?:login|usu[áa]rio|user)\s*[:=]?\s*(?!(?:com|sem|esqueceu|perdeu|trocou|n[ãa]o|nova)\b)[^\s:=]{3,}\s*[,\/-]?\s*(?:e\s+)?(?:'.self::PALAVRA.')\s*[:=]?\s*)(?!•)\S{3,}/iu', '$1••••••', $texto);

        return (string) preg_replace('/(?<!\S)'.$parece.'(\s+(?:é|e|eh)\s+(?:a\s+)?(?:minha\s+|nova\s+)?(?:'.self::PALAVRA.')\b)/iu', '••••••$1', $texto);
    }

    /**
     * Telefone sem DDD ("98888-7777", "9 8888 7777", "3333-4445") ou com zero antes do DDD. Fica aqui, e não no
     * redator geral, porque só na conversa com o cliente um número assim é quase sempre telefone.
     */
    public static function semTelefone(string $texto): string
    {
        return (string) preg_replace_callback('/(?<![\d.,\/-])(?:\(?0?\d{2}\)?[ .-]*)?(?:9[ .-]?\d{4}[ .-]?\d{4}|[2-5]\d{3}[ .-]\d{4})(?![\d\/]|[.,]\d)/',
            fn (array $m) => preg_match('/^(?:19|20)\d{2}[ .-](?:19|20)\d{2}$/', $m[0]) === 1 ? $m[0] : '[REDACTED:PHONE]', $texto);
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
