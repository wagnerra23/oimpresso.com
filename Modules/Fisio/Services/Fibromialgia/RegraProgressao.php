<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fibromialgia;

use Carbon\CarbonImmutable;

/**
 * Regra explícita de progressão pela dor (US-FISIO-082; ADR 0461; "start low, go slow") —
 * serviço PURO: sem DB, sem sessão. Só SUGERE; quem decide é o fisioterapeuta, e a decisão fica
 * registrada em `fisio_progression_decisions` (ProgressaoDoPaciente).
 *
 * As duas regras, nesta ordem:
 *  1. reduzir_carga — a dor das últimas 24 h (check-in de hoje ou de ontem) está 2 pontos ou mais
 *     acima da MÉDIA das dores dos 7 dias anteriores (pelo menos 2 check-ins nesses 7 dias).
 *  2. aumentar_duracao — dor estável por 2 semanas: nos 14 dias que terminam no último check-in,
 *     ao menos 3 check-ins com dor em cada semana e a diferença entre a maior e a menor dor de no
 *     máximo 1 ponto. Sugere cerca de +10% de duração.
 *
 * Sem check-in nas últimas 24 h, nada é sugerido: a regra não age sobre dado velho.
 * O número sugerido não é conduta (ADR 0437 §5): a tela diz "sugestão" e pede a decisão.
 */
final class RegraProgressao
{
    public const VERSAO = 'progressao-dor-v1';

    public const SUBIDA_MINIMA = 2;

    public const DIAS_REFERENCIA = 7;

    public const DIAS_ESTAVEL = 14;

    public const MINIMO_POR_SEMANA = 3;

    public const AMPLITUDE_ESTAVEL = 1;

    public const AUMENTO_DURACAO = 0.10;

    /**
     * @param  list<array{data: string, dor: int}>  $dores  check-ins com dor (0 a 10), em qualquer ordem
     * @param  string  $hoje  Y-m-d
     * @param  ?string  $estavelDesde  Y-m-d: a janela de estabilidade só conta check-ins DEPOIS desta data
     *                                 (a última progressão aprovada), para não aumentar duas vezes seguidas
     * @return array{regra: string, versao: string, texto: string, evidencia: array<string, mixed>}|null
     */
    public function avaliar(array $dores, string $hoje, ?string $estavelDesde = null): ?array
    {
        $porDia = [];
        foreach ($dores as $d) {
            $porDia[(string) $d['data']] = (int) $d['dor'];
        }
        ksort($porDia);
        if ($porDia === []) {
            return null;
        }

        $ultimaData = (string) array_key_last($porDia);
        $ultima = $porDia[$ultimaData];
        $dHoje = CarbonImmutable::parse($hoje)->startOfDay();
        $dUltima = CarbonImmutable::parse($ultimaData)->startOfDay();
        if ($dUltima->greaterThan($dHoje) || $dUltima->diffInDays($dHoje) > 1) {
            return null;
        }

        // 1) Subiu 2 pontos ou mais sobre a média dos 7 dias anteriores.
        $inicioRef = $dUltima->subDays(self::DIAS_REFERENCIA)->toDateString();
        $referencia = array_filter($porDia, fn (int $dor, string $data) => $data >= $inicioRef && $data < $ultimaData, ARRAY_FILTER_USE_BOTH);
        if (count($referencia) >= 2) {
            $media = round(array_sum($referencia) / count($referencia), 1);
            if ($ultima - $media >= self::SUBIDA_MINIMA) {
                return [
                    'regra' => 'reduzir_carga',
                    'versao' => self::VERSAO,
                    'texto' => sprintf(
                        'A dor das últimas 24 h (%d) está %s pontos acima da média dos %d dias anteriores (%s). Sugestão: reduzir a carga do programa.',
                        $ultima, $this->num($ultima - $media), self::DIAS_REFERENCIA, $this->num($media),
                    ),
                    'evidencia' => [
                        'ate' => $ultimaData,
                        'ultima' => ['data' => $ultimaData, 'dor' => $ultima],
                        'referencia' => ['de' => $inicioRef, 'media' => $media, 'dores' => $this->lista($referencia)],
                    ],
                ];
            }
        }

        // 2) Estável por 2 semanas.
        $inicioJanela = $dUltima->subDays(self::DIAS_ESTAVEL - 1)->toDateString();
        if ($estavelDesde !== null && $inicioJanela <= $estavelDesde) {
            return null;
        }
        $meio = $dUltima->subDays(intdiv(self::DIAS_ESTAVEL, 2) - 1)->toDateString();
        $janela = array_filter($porDia, fn (string $data) => $data >= $inicioJanela && $data <= $ultimaData, ARRAY_FILTER_USE_KEY);
        $semana1 = array_filter($janela, fn (string $data) => $data < $meio, ARRAY_FILTER_USE_KEY);
        $semana2 = array_filter($janela, fn (string $data) => $data >= $meio, ARRAY_FILTER_USE_KEY);
        if (count($semana1) >= self::MINIMO_POR_SEMANA && count($semana2) >= self::MINIMO_POR_SEMANA
            && max($janela) - min($janela) <= self::AMPLITUDE_ESTAVEL) {
            return [
                'regra' => 'aumentar_duracao',
                'versao' => self::VERSAO,
                'texto' => sprintf(
                    'Dor estável (entre %d e %d) nas últimas 2 semanas, em %d check-ins. Sugestão: aumentar em cerca de %d%% a duração dos exercícios.',
                    min($janela), max($janela), count($janela), (int) round(self::AUMENTO_DURACAO * 100),
                ),
                'evidencia' => [
                    'ate' => $ultimaData,
                    'janela' => ['de' => $inicioJanela, 'dores' => $this->lista($janela)],
                    'aumento' => self::AUMENTO_DURACAO,
                ],
            ];
        }

        return null;
    }

    /**
     * @param  array<string, int>  $porDia
     * @return list<array{data: string, dor: int}>
     */
    private function lista(array $porDia): array
    {
        $saida = [];
        foreach ($porDia as $data => $dor) {
            $saida[] = ['data' => (string) $data, 'dor' => $dor];
        }

        return $saida;
    }

    private function num(float|int $n): string
    {
        return str_replace('.', ',', (string) round((float) $n, 1));
    }
}