<?php

declare(strict_types=1);

namespace Modules\TerapiaOcupacional\Services;

use Modules\TerapiaOcupacional\Services\Instrumentos\CatalogoFuncional;
use Modules\TerapiaOcupacional\Services\Instrumentos\PontuacaoFuncional;

/**
 * Mapa CIF da seção funcional do laudo conjunto (US-TO-003 · ADR 0461 · Lei 15.176/2025) — serviço PURO.
 *
 * Liga as aplicações dos instrumentos aos três domínios que a lei pede comprovar, com a SÉRIE HISTÓRICA
 * (todas as aplicações em ordem de data) e os códigos CIF dos itens que as sustentam:
 *  - autocuidado: Barthel (todos os itens) e WHODAS D3;
 *  - trabalho:    WHODAS D5 e Lawton (a ergonomia do posto entra com a US-TO-007);
 *  - locomoção:   WHODAS D2.
 *
 * A TO fornece EVIDÊNCIA: nenhum qualificador CIF, grau, limiar ou conclusão sai daqui. Quem conclui é a
 * equipe no laudo conjunto, e quem certifica a deficiência é o órgão competente (SCOPE · not_contains).
 */
final class MapaCif
{
    /** domínio do laudo => [rótulo, fontes: instrumento => domínio WHODAS ou null (= instrumento inteiro)]. */
    public const DOMINIOS = [
        'autocuidado' => ['rotulo' => 'Autocuidado', 'fontes' => ['barthel' => null, 'whodas36' => 'D3', 'whodas12' => 'D3']],
        'trabalho' => ['rotulo' => 'Trabalho', 'fontes' => ['whodas36' => 'D5', 'whodas12' => 'D5', 'lawton' => null]],
        'locomocao' => ['rotulo' => 'Locomoção', 'fontes' => ['whodas36' => 'D2', 'whodas12' => 'D2']],
    ];

    /**
     * @param  list<array{id: int, instrumento: string, aplicado_em: string, momento: string|null, respostas: array<string, int>}>  $aplicacoes
     * @return list<array{dominio: string, rotulo: string, serie: list<array{aplicacao_id: int, data: string, momento: string|null, instrumento: string, recorte: string, soma: int, minimo: int, maximo: int, percentual: float, maior_e_pior: bool}>, cif: list<array{codigo: string, titulo: string, itens: list<string>, ultima: array{data: string, valor: int, instrumento: string}|null}>}>
     */
    public static function dominios(array $aplicacoes): array
    {
        usort($aplicacoes, static fn (array $a, array $b) => [$a['aplicado_em'], $a['id']] <=> [$b['aplicado_em'], $b['id']]);
        $saida = [];
        foreach (self::DOMINIOS as $dominio => $def) {
            $serie = [];
            $cif = [];
            foreach ($aplicacoes as $ap) {
                if (! array_key_exists($ap['instrumento'], $def['fontes'])) {
                    continue;
                }
                $recorte = $def['fontes'][$ap['instrumento']];
                $itens = array_filter(
                    CatalogoFuncional::itens($ap['instrumento']),
                    static fn (array $i) => array_key_exists($i['codigo'], $ap['respostas']) && ($recorte === null || $i['dominio'] === $recorte),
                );
                if ($itens === []) {
                    continue;
                }
                $soma = 0;
                $minimo = 0;
                $maximo = 0;
                foreach ($itens as $i) {
                    $valor = (int) $ap['respostas'][$i['codigo']];
                    $soma += $valor;
                    $minimo += min($i['valores']);
                    $maximo += max($i['valores']);
                    $cif[$i['cif']] ??= ['codigo' => $i['cif'], 'titulo' => CatalogoFuncional::CIF[$i['cif']] ?? $i['cif'], 'itens' => [], 'ultima' => null];
                    $nome = self::nomeItem($ap['instrumento'], $i['codigo']);
                    if (! in_array($nome, $cif[$i['cif']]['itens'], true)) {
                        $cif[$i['cif']]['itens'][] = $nome;
                    }
                    // Aplicações em ordem de data: a última sobrescreve.
                    $cif[$i['cif']]['ultima'] = ['data' => $ap['aplicado_em'], 'valor' => $valor, 'instrumento' => $ap['instrumento']];
                }
                $maiorEPior = CatalogoFuncional::maiorEPior($ap['instrumento']);
                $serie[] = [
                    'aplicacao_id' => (int) $ap['id'],
                    'data' => $ap['aplicado_em'],
                    'momento' => $ap['momento'],
                    'instrumento' => $ap['instrumento'],
                    'recorte' => $recorte ?? 'total',
                    'soma' => $soma,
                    'minimo' => $minimo,
                    'maximo' => $maximo,
                    'percentual' => $maiorEPior
                        ? PontuacaoFuncional::percentualWhodas($soma, count($itens))
                        : ($maximo > 0 ? round($soma / $maximo * 100, 1) : 0.0),
                    'maior_e_pior' => $maiorEPior,
                ];
            }
            ksort($cif);
            $saida[] = ['dominio' => $dominio, 'rotulo' => $def['rotulo'], 'serie' => $serie, 'cif' => array_values($cif)];
        }

        return $saida;
    }

    public static function nomeItem(string $instrumento, string $codigo): string
    {
        return match ($instrumento) {
            'whodas36' => "WHODAS 36 {$codigo}",
            'whodas12' => "WHODAS 12 {$codigo}",
            'barthel' => 'Barthel · '.(CatalogoFuncional::BARTHEL[$codigo][0] ?? $codigo),
            'lawton' => 'Lawton · '.(CatalogoFuncional::LAWTON[$codigo][0] ?? $codigo),
            default => $codigo,
        };
    }
}