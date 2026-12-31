<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * O que o PR tocou, para a fila testes-que-avisam rodar só isso. MUDOU é o caminho de um arquivo com os nomes que o git
 * diff deu e, dos arquivos de rota, as linhas mudadas (com + ou - na frente). Sem MUDOU, ou com o próprio teste no PR, é tudo.
 */
final class OQueMudou
{
    /** O teste, o apoio dele e a fila: mexeu neles, roda tudo. */
    private const TUDO = '#^(tests/Support/(OutraPessoaAntes|AbertasDeProposito|FotoDoBanco|OQueMudou|WithSeededTenant)\.php|tests/Feature/Architecture/RotaQueGrava|tests/TestCase\.php|\.github/workflows/testes-que-avisam)#m';

    private static function texto(): ?string
    {
        $arquivo = (string) getenv('MUDOU');

        return $arquivo === '' ? null : (string) file_get_contents($arquivo);
    }

    public static function tudo(): bool
    {
        $texto = self::texto();

        return $texto === null || preg_match(self::TUDO, $texto) === 1;
    }

    /** O PR mexeu neste controller, ou numa linha de rota que fala dele? */
    public static function tocou(string $classe): bool
    {
        if (self::tudo()) {
            return true;
        }
        $texto = (string) self::texto();
        $curto = class_basename($classe);

        return class_exists($classe) && (preg_match('#^'.preg_quote(str_replace(base_path().'/', '', (string) (new \ReflectionClass($classe))->getFileName()), '#').'$#m', $texto) === 1
            || preg_match('/^[+-].*\b'.preg_quote($curto, '/').'\b/m', $texto) === 1);
    }

    /** Arquivos de teste que o PR trouxe ou mudou: podem ser a prova de uma rota nova. @return list<string> */
    public static function testes(): array
    {
        preg_match_all('#^((?:tests/Feature|Modules/\w+/Tests)/\S+Test\.php)$#m', (string) self::texto(), $m);

        return array_values(array_filter($m[1], fn (string $a): bool => is_file(base_path($a)) && preg_match('/RefreshDatabase|DadosGravados|CorridaDeCaixas|pcntl_fork|RotaQueGrava/', (string) file_get_contents(base_path($a))) !== 1));
    }
}
