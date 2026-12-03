<?php

declare(strict_types=1);

namespace Modules\ServicoSocial\Services;

/**
 * Limpa a linguagem do rascunho da IA antes de gravar (E1-04 · ADR 0478 · RDC 657/2022).
 *
 * Mesmo com as regras no prompt, o texto da IA passa por aqui: "diagnóstico" (e família) vira
 * "avaliação registrada" (radical diagn[oó]s(e|tic|tiqu): diagnose, diagnosticar, diagnóstico…),
 * a família de "cura" vira "acompanhamento" ("curativo" fica), "atesto/certifico" sai e "pontuação/score" vira
 * "escore calculado". Função pura; o teste E1-04 prova que nada disso sobrevive.
 */
final class LinguagemDoRascunho
{
    /** Palavra inteira (letra de qualquer língua não pode encostar) => troca. */
    private const TROCAS = [
        'hip[oó]tese\s+diagn[oó]s(?:e|tic|tiqu)\p{L}*' => 'avaliação registrada',
        // Também com prefixo colado: psicodiagnóstico, radiodiagnóstico, autodiagnóstico.
        '\p{L}*diagn[oó]s(?:e|tic|tiqu)\p{L}*(?:-(?:l[oa]s?|se|me|te|nos|lhes?))?' => 'avaliação registrada',
        '(?:atesto|atestamos|certifico|certificamos)(?:\s+que)?' => 'registra-se que',
        // Família de "cura" (cura, curas, curar, curou, curam, curará, curada, curado, curável…);
        // "curativo", "curador(ia)", "curatela(do)" e "curetagem" não são promessa de cura e ficam.
        // Também com prefixo colado (autocura, recurar) e com pronome (curá-la, curá-lo, curar-se).
        '(?:auto|re)?cur(?!ativ|ador|ator|atel|eta)(?:[aáeo])\p{L}*(?:-(?:l[oa]s?|se|me|te|nos|lhes?))?' => 'acompanhamento',
        '(?:score|pontua[cç][aã]o)' => 'escore calculado',
    ];

    /** Radicais que nunca podem sobrar (texto em minúsculas, sem acento). Espelha as TROCAS. */
    private const PROIBIDOS = [
        'diagnostico' => '\p{L}*diagnos(?:e|tic|tiqu)\p{L}*(?:-(?:l[oa]s?|se|me|te|nos|lhes?))?',
        'cura' => '(?:auto|re)?cur(?!ativ|ador|ator|atel|eta)(?:[aeo])\p{L}*(?:-(?:l[oa]s?|se|me|te|nos|lhes?))?',
        'atesto' => 'atest(?:o|amos)',
        'certifico' => 'certific(?:o|amos)',
    ];

    /** NFC antes de tudo: "ó" decomposto (o + acento) não escapa do filtro. */
    private static function nfc(string $texto): string
    {
        return class_exists(\Normalizer::class) ? (string) (\Normalizer::normalize($texto, \Normalizer::FORM_C) ?: $texto) : $texto;
    }

    public static function limpar(string $texto): string
    {
        $saida = self::nfc($texto);
        foreach (self::TROCAS as $padrao => $troca) {
            $saida = (string) preg_replace('/(?<!\p{L})'.$padrao.'(?!\p{L})/iu', $troca, $saida);
        }
        // "escore" solto ganha o "calculado"; o que já diz "escore calculado" fica como está.
        $saida = (string) preg_replace('/(?<!\p{L})escore(?!\s+calculad)(?!\p{L})/iu', 'escore calculado', $saida);

        return trim((string) preg_replace('/[ \t]{2,}/u', ' ', $saida));
    }

    /** Primeiro termo proibido que sobrou, ou null. */
    public static function termoProibido(string $texto): ?string
    {
        $t = strtr(mb_strtolower(self::nfc($texto)), ['á' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
        foreach (self::PROIBIDOS as $termo => $radical) {
            if (preg_match('/(?<!\p{L})'.$radical.'(?!\p{L})/u', $t) === 1) {
                return $termo;
            }
        }

        return null;
    }
}
