<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Modules\Forja\Services\Motor\ResumoDaManha;

/**
 * O resultado do trabalho longo que fica no cartão da tarefa: uma frase com a resposta primeiro,
 * depois as tabelas (cada uma vinda de uma ferramenta de leitura) e de onde veio cada número.
 * Puro PHP.
 *
 * A conferência de números é a mesma do resumo da manhã ({@see ResumoDaManha::numerosConferem}):
 * todo número da frase da IA precisa aparecer, igual, no que as ferramentas devolveram. Um número a
 * mais derruba a frase da IA e fica a frase da regra (os resumos das ferramentas).
 *
 * Coleta: `ferramenta`, `argumentos`, `passo`, `resumo`, `colunas`, `linhas`, `chaves`, `de_onde`.
 */
final class RelatorioDoTrabalho
{
    /** Tamanho máximo da frase no cartão. */
    public const MAX_FRASE = 400;

    /**
     * @param  list<array<string, mixed>>  $coletas
     */
    public static function fraseDaRegra(array $coletas): string
    {
        $resumos = array_values(array_filter(array_map(static fn (array $c): string => trim((string) ($c['resumo'] ?? '')), $coletas)));

        return $resumos === [] ? 'Não cheguei a ler nenhum dado.' : implode(' ', $resumos);
    }

    /**
     * Tudo o que as ferramentas devolveram, como texto: a fonte dos números permitidos.
     *
     * @param  list<array<string, mixed>>  $coletas
     */
    public static function textoDosDados(array $coletas): string
    {
        $partes = [];
        foreach ($coletas as $c) {
            $partes[] = self::textoDaColeta($c);
        }

        return implode("\n", $partes);
    }

    /**
     * @param  list<array<string, mixed>>  $coletas
     */
    public static function numerosConferem(string $frase, array $coletas): bool
    {
        return ResumoDaManha::numerosConferem($frase, self::textoDosDados($coletas));
    }

    /**
     * @param  list<array<string, mixed>>  $coletas
     * @param  array<string, mixed>  $extra  `redigido_por`, `barrado`, `parcial`, `tabela_de`, `propostas`
     * @return array<string, mixed>
     */
    public static function montar(array $coletas, string $frase, array $extra = []): array
    {
        $frase = mb_substr(trim($frase), 0, self::MAX_FRASE);
        $tabelaDe = $extra['tabela_de'] ?? null;
        $ordenadas = $coletas;
        usort($ordenadas, static fn (array $a, array $b): int => (int) (($b['ferramenta'] ?? '') === $tabelaDe) <=> (int) (($a['ferramenta'] ?? '') === $tabelaDe));

        $tabelas = [];
        foreach ($ordenadas as $c) {
            if ((array) ($c['linhas'] ?? []) === []) {
                continue;
            }
            $tabelas[] = ['titulo' => (string) ($c['passo'] ?? ''), 'colunas' => array_values((array) ($c['colunas'] ?? [])), 'linhas' => array_values((array) ($c['linhas'] ?? []))];
        }

        $origens = [];
        foreach ($coletas as $c) {
            $origens[] = [
                'passo'      => (string) ($c['passo'] ?? ''),
                'ferramenta' => (string) ($c['ferramenta'] ?? ''),
                'de_onde'    => (string) ($c['de_onde'] ?? ''),
                'resumo'     => (string) ($c['resumo'] ?? ''),
                'parametros' => self::parametros((array) ($c['argumentos'] ?? [])),
            ];
        }

        $numeros = [];
        foreach (ResumoDaManha::numerosDe($frase) as $n) {
            foreach ($coletas as $c) {
                if (in_array($n, ResumoDaManha::numerosDe(self::textoDaColeta($c)), true)) {
                    $numeros[] = ['numero' => $n, 'de' => (string) ($c['passo'] ?? '')];
                    break;
                }
            }
        }

        return [
            'frase'        => $frase,
            'tabelas'      => $tabelas,
            'origens'      => $origens,
            'numeros'      => $numeros,
            'redigido_por' => (string) ($extra['redigido_por'] ?? 'regra'),
            'barrado'      => (bool) ($extra['barrado'] ?? false),
            'parcial'      => (bool) ($extra['parcial'] ?? false),
            'propostas'    => $extra['propostas'] ?? null,
        ];
    }

    /** @param  array<string, mixed>  $c */
    private static function textoDaColeta(array $c): string
    {
        $linhas = [];
        foreach ((array) ($c['linhas'] ?? []) as $l) {
            $linhas[] = implode(' | ', array_map('strval', (array) $l));
        }

        return trim((string) ($c['resumo'] ?? '')."\n".implode("\n", $linhas));
    }

    /** @param  array<string, mixed>  $args */
    private static function parametros(array $args): string
    {
        $partes = [];
        foreach ($args as $k => $v) {
            if ($v === '' || $v === null) {
                continue;
            }
            $partes[] = str_replace('_', ' ', (string) $k).': '.(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE));
        }

        return implode(', ', $partes);
    }
}
