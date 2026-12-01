<?php

declare(strict_types=1);

namespace Modules\Medicina\Services;

use InvalidArgumentException;

/**
 * Escore calculado dos questionários do médico: PHQ-9, GAD-7 e ISI (US-MED-003).
 *
 * Soma simples das respostas, com a validação de cada item. NÃO devolve faixa, gravidade nem
 * conclusão: a tela mostra "escore calculado X de Y" e a leitura é do médico (RDC 657/2022 ·
 * ADR 0461 D8). A única marca é `atencao` no PHQ-9 quando o item de atenção (o 9º) é pontuado,
 * para o médico revisar com o paciente — é aviso de conduta, não diagnóstico.
 *
 * WPI e SSS (ACR 2016) ficam fora de propósito: a soma deles é do núcleo regulado do
 * DiagnosticoFibro (ADR 0458 D7). Puro (sem banco); as definições vêm da config.
 */
final class Questionarios
{
    /** @var array<string, array{nome: string, periodo: string, opcoes: list<string>, itens: list<string>, item_atencao?: int}> */
    private array $definicoes;

    /** @param  array<string, mixed>|null  $definicoes  null = `config('medicina.instrumentos')` */
    public function __construct(?array $definicoes = null)
    {
        $this->definicoes = $definicoes ?? (array) config('medicina.instrumentos', []);
    }

    /** @return list<string> */
    public function codigos(): array
    {
        return array_keys($this->definicoes);
    }

    /** @return array<string, array{nome: string, periodo: string, opcoes: list<string>, itens: list<string>, maximo: int}> */
    public function paraTela(): array
    {
        $out = [];
        foreach ($this->definicoes as $codigo => $d) {
            $out[$codigo] = [
                'nome' => $d['nome'],
                'periodo' => $d['periodo'],
                'opcoes' => array_values($d['opcoes']),
                'itens' => array_values($d['itens']),
                'maximo' => $this->maximo($codigo),
            ];
        }

        return $out;
    }

    public function maximo(string $codigo): int
    {
        $d = $this->definicao($codigo);

        return count($d['itens']) * (count($d['opcoes']) - 1);
    }

    /**
     * @param  array<int|string, mixed>  $respostas  uma resposta por item, na ordem
     * @return array{escore: int, maximo: int, atencao: bool, respostas: list<int>}
     *
     * @throws InvalidArgumentException  instrumento desconhecido, item faltando ou fora da escala
     */
    public function calcular(string $codigo, array $respostas): array
    {
        $d = $this->definicao($codigo);
        $itens = count($d['itens']);
        $teto = count($d['opcoes']) - 1;
        $respostas = array_values($respostas);
        if (count($respostas) !== $itens) {
            throw new InvalidArgumentException("O {$d['nome']} tem {$itens} itens; responda todos.");
        }

        $limpas = [];
        foreach ($respostas as $i => $r) {
            if (! is_int($r) && ! (is_string($r) && ctype_digit($r))) {
                throw new InvalidArgumentException('Item '.($i + 1)." do {$d['nome']} sem resposta válida.");
            }
            $v = (int) $r;
            if ($v < 0 || $v > $teto) {
                throw new InvalidArgumentException('Item '.($i + 1)." do {$d['nome']} fora da escala 0 a {$teto}.");
            }
            $limpas[] = $v;
        }

        $atencao = isset($d['item_atencao']) && ($limpas[(int) $d['item_atencao']] ?? 0) > 0;

        return ['escore' => array_sum($limpas), 'maximo' => $itens * $teto, 'atencao' => $atencao, 'respostas' => $limpas];
    }

    /** @return array{nome: string, periodo: string, opcoes: list<string>, itens: list<string>, item_atencao?: int} */
    private function definicao(string $codigo): array
    {
        if (! isset($this->definicoes[$codigo])) {
            throw new InvalidArgumentException("Questionário desconhecido: {$codigo}.");
        }

        return $this->definicoes[$codigo];
    }
}
