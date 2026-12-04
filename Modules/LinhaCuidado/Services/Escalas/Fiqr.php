<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Escalas;

use InvalidArgumentException;

/**
 * FIQR — cálculo ÚNICO da plataforma (ADR 0485 D3 · instrumento comum da ADR 0461). Serviço PURO:
 * sem banco, sem sessão, sem config. Quem pede a escala (hoje o Fisio) valida a entrada no formato
 * da própria tela e chama aqui; nenhum módulo repete a conta.
 *
 * Regra publicada (Bennett et al. 2009, Arthritis Res Ther 11(4):R120; FIQR-Br, Lupi et al. 2017):
 * 21 itens de 0 a 10. Função = soma dos itens 1–9 ÷ 3 (0–30); impacto geral = soma 10–11 (0–20);
 * sintomas = soma 12–21 ÷ 2 (0–50); total = função + impacto + sintomas (0–100).
 *
 * Arredondamento igual ao que o Fisio fazia (PontuacaoQuestionario::fiqr até 2026-12-03): cada
 * domínio e o total com 2 casas; o total é a soma dos domínios ainda sem arredondar.
 *
 * Devolve número, nunca interpretação (gravidade, melhora, conduta): a leitura é do profissional
 * (ADR 0437 §5 · RDC 657/2022). O ACR 2016 NÃO mora aqui: somar WPI/SSS e verificar o critério é o
 * núcleo regulado do Modules/DiagnosticoFibro (ADR 0458 D7 · ADR 0460).
 */
final class Fiqr
{
    public const ITENS = 21;

    public const MAXIMO_ITEM = 10;

    /**
     * @param  array<int|string, int>  $itens  21 respostas, chave = número do item (1–21) ou lista na ordem
     * @return array{total: float, funcao: float, impacto: float, sintomas: float}
     *
     * @throws InvalidArgumentException  item faltando, a mais ou fora de 0–10
     */
    public function calcular(array $itens): array
    {
        $v = $this->normalizar($itens);

        $funcao = array_sum(array_slice($v, 0, 9)) / 3;
        $impacto = (float) array_sum(array_slice($v, 9, 2));
        $sintomas = array_sum(array_slice($v, 11, 10)) / 2;

        return [
            'total' => round($funcao + $impacto + $sintomas, 2),
            'funcao' => round($funcao, 2),
            'impacto' => round($impacto, 2),
            'sintomas' => round($sintomas, 2),
        ];
    }

    /**
     * @param  array<int|string, mixed>  $itens
     * @return list<int>  os 21 valores na ordem dos itens
     */
    private function normalizar(array $itens): array
    {
        if (array_is_list($itens)) {
            $itens = $itens === [] ? [] : array_combine(range(1, count($itens)), $itens);
        }

        $extras = array_diff(array_map('strval', array_keys($itens)), array_map('strval', range(1, self::ITENS)));
        if ($extras !== []) {
            throw new InvalidArgumentException('O FIQR tem '.self::ITENS.' itens.');
        }

        $v = [];
        for ($n = 1; $n <= self::ITENS; $n++) {
            $valor = $itens[$n] ?? $itens[(string) $n] ?? null;
            if (! is_int($valor) || $valor < 0 || $valor > self::MAXIMO_ITEM) {
                throw new InvalidArgumentException("Item {$n} do FIQR sem resposta inteira de 0 a ".self::MAXIMO_ITEM.'.');
            }
            $v[] = $valor;
        }

        return $v;
    }
}
