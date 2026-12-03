<?php

declare(strict_types=1);

namespace Modules\TerapiaOcupacional\Services\Instrumentos;

/**
 * Pontuação dos instrumentos funcionais da TO (US-TO-002) — serviço PURO: sem DB, sem sessão.
 *
 *  - WHODAS 2.0: pontuação SIMPLES do manual da OMS (soma dos itens de 1 a 5), por domínio e no total.
 *    O `percentual` é uma transformação linear da faixa ((soma − n) ÷ 4n × 100: 0 = nenhuma dificuldade,
 *    100 = extrema) só para pôr as aplicações no mesmo gráfico — NÃO é o escore complexo (IRT) da OMS.
 *  - Barthel: soma de 0 a 100. Lawton: soma de 0 a 8; `percentual` = soma ÷ 8 × 100.
 *
 * Exige TODOS os itens (sem rateio de item faltante): melhor recusar do que calcular um escore que o manual
 * não reconhece. O resultado é número, nunca interpretação nem grau de deficiência (ADR 0437 §5 · SCOPE).
 */
final class PontuacaoFuncional
{
    /**
     * @param  array<string, mixed>  $respostas  código do item => valor
     * @return array{escore: float, minimo: float, maximo: float, percentual: float, detalhe: array<string, array{soma: int, n: int, percentual: float}>, respostas: array<string, int>}
     *
     * @throws RespostaInvalidaException
     */
    public function pontuar(string $instrumento, array $respostas, ?bool $trabalha = null): array
    {
        if (! in_array($instrumento, CatalogoFuncional::INSTRUMENTOS, true)) {
            throw new RespostaInvalidaException('instrumento', 'Instrumento desconhecido.');
        }
        $itens = CatalogoFuncional::itens($instrumento);
        if ($instrumento === 'whodas36') {
            if ($trabalha === null) {
                throw new RespostaInvalidaException('trabalha', 'Informe se a pessoa trabalha ou estuda (define se D5.5 a D5.8 entram).');
            }
            if (! $trabalha) {
                $itens = array_values(array_filter($itens, static fn (array $i) => ! $i['so_quem_trabalha']));
            }
        }

        $limpas = [];
        foreach ($itens as $item) {
            $valor = $respostas[$item['codigo']] ?? null;
            $ok = is_int($valor) || (is_string($valor) && preg_match('/^\d+$/', $valor) === 1) || (is_float($valor) && floor($valor) === $valor);
            if (! $ok || ! in_array((int) $valor, $item['valores'], true)) {
                throw new RespostaInvalidaException("respostas.{$item['codigo']}", "Item {$item['codigo']}: use um destes valores: ".implode(', ', $item['valores']).'.');
            }
            $limpas[$item['codigo']] = (int) $valor;
        }
        $extras = array_diff(array_map('strval', array_keys($respostas)), array_keys($limpas));
        if ($extras !== []) {
            throw new RespostaInvalidaException('respostas', 'Item fora do instrumento: '.implode(', ', $extras).'.');
        }

        $soma = (float) array_sum($limpas);
        $n = count($limpas);

        if (CatalogoFuncional::maiorEPior($instrumento)) {
            $detalhe = [];
            foreach ($itens as $item) {
                $d = $item['dominio'];
                $detalhe[$d] ??= ['soma' => 0, 'n' => 0, 'percentual' => 0.0];
                $detalhe[$d]['soma'] += $limpas[$item['codigo']];
                $detalhe[$d]['n']++;
            }
            foreach ($detalhe as $d => $v) {
                $detalhe[$d]['percentual'] = self::percentualWhodas($v['soma'], $v['n']);
            }
            ksort($detalhe);

            return ['escore' => $soma, 'minimo' => (float) $n, 'maximo' => (float) (5 * $n), 'percentual' => self::percentualWhodas((int) $soma, $n), 'detalhe' => $detalhe, 'respostas' => $limpas];
        }

        $maximo = (float) array_sum(array_map(static fn (array $i) => max($i['valores']), $itens));

        return ['escore' => $soma, 'minimo' => 0.0, 'maximo' => $maximo, 'percentual' => round($soma / $maximo * 100, 1), 'detalhe' => [], 'respostas' => $limpas];
    }

    /** (soma − n) ÷ 4n × 100, com 1 casa: 0 = nenhuma dificuldade, 100 = extrema. */
    public static function percentualWhodas(int $soma, int $n): float
    {
        return $n > 0 ? round(($soma - $n) / (4 * $n) * 100, 1) : 0.0;
    }
}