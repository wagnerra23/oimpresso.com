<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Ia;

/**
 * Compara os textos que a IA leu na arte com o cadastro do cliente (US-COMVIS-078). A IA só copia; quem compara é este
 * código, sempre do mesmo jeito. O que não bate vira aviso para a pessoa olhar, nunca correção sozinha.
 */
final class ConferenciaDaArte
{
    /**
     * @param  list<string>  $textos
     * @param  array{nome: ?string, telefones: list<string>, endereco: ?string}  $cadastro
     * @return array{certos: list<string>, avisos: list<string>}
     */
    public static function comparar(array $textos, array $cadastro): array
    {
        [$certos, $avisos] = [[], []];
        $fones = array_filter(array_map(fn ($t) => (string) preg_replace('/\D/', '', $t), $cadastro['telefones']), fn ($t) => strlen($t) >= 8);
        $tudo = implode(' | ', $textos);
        preg_match_all('/(?:\+?55\s*)?(?:\(?\d{2}\)?[\s.-]*)?9?\s?\d{4}[\s.-]?\d{4}(?!\d)/', $tudo, $achados);
        foreach (array_unique($achados[0]) as $escrito) {
            $n = (string) preg_replace('/\D/', '', $escrito);
            $bate = array_filter($fones, fn ($f) => substr($f, -8) === substr($n, -8) && (strlen($n) < 10 || strlen($f) < 10 || substr(self::semPais($f), 0, 2) === substr(self::semPais($n), 0, 2)));
            if ($bate !== []) {
                $certos[] = 'Telefone '.trim($escrito);
            } else {
                $avisos[] = 'O telefone '.trim($escrito).' não é o do cadastro'.($fones === [] ? ', que está sem telefone.' : ' ('.implode(', ', $cadastro['telefones']).').');
            }
        }
        $nome = self::chave((string) $cadastro['nome']);
        if ($nome !== '') {
            $chave = self::chave($tudo);
            if (str_contains(" {$chave} ", " {$nome} ")) {
                $certos[] = 'Nome '.$cadastro['nome'];
            } elseif (($parecido = self::parecido($nome, $textos)) !== null) {
                $avisos[] = "Está escrito \"{$parecido}\", e o cadastro diz \"{$cadastro['nome']}\".";
            } else {
                $avisos[] = "O nome \"{$cadastro['nome']}\" não aparece na arte.";
            }
        }
        foreach ($textos as $t) {
            if (preg_match('/^\s*(rua|r\.|av\.?|avenida|rod\.?|rodovia|travessa|pra[çc]a|estrada)\s/iu', $t) !== 1) {
                continue;
            }
            $endereco = self::chave((string) $cadastro['endereco']);
            if ($endereco === '') {
                $avisos[] = "A arte traz o endereço \"{$t}\", e o cadastro está sem endereço.";

                continue;
            }
            $tipo = '/\b(rua|r|av|avenida|rod|rodovia|travessa|praca|estrada|n|no|numero)\b/';
            $palavras = fn (string $c) => array_values(array_filter(explode(' ', (string) preg_replace($tipo, ' ', $c)), fn ($p) => mb_strlen($p) > 2 || ctype_digit($p)));
            $faltam = array_diff($palavras(self::chave($t)), $palavras($endereco));
            $faltam === [] ? $certos[] = "Endereço {$t}" : $avisos[] = "O endereço \"{$t}\" não bate com o cadastro (\"{$cadastro['endereco']}\"): confira ".implode(', ', $faltam).'.';
        }

        return ['certos' => $certos, 'avisos' => $avisos];
    }

    /** Trecho com até duas letras trocadas em relação ao nome. @param list<string> $textos */
    private static function parecido(string $nome, array $textos): ?string
    {
        $n = count(explode(' ', $nome));
        foreach ($textos as $t) {
            $p = preg_split('/\s+/', trim($t)) ?: [];
            for ($i = 0; $i + $n <= count($p); $i++) {
                $trecho = implode(' ', array_slice($p, $i, $n));
                if (strlen($nome) < 200 && levenshtein(self::chave($trecho), $nome) <= 2) {
                    return $trecho;
                }
            }
        }

        return null;
    }

    private static function semPais(string $n): string
    {
        return strlen($n) > 11 && str_starts_with($n, '55') ? substr($n, 2) : $n;
    }

    private static function chave(string $t): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(\Illuminate\Support\Str::ascii($t))));
    }
}
