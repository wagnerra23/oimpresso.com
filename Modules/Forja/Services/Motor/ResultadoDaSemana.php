<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;

/**
 * O resultado da semana em uma linha (onda B): quanto o motor trouxe a mais que o grupo de
 * controle na última semana fechada (segunda a domingo), em quantos casos.
 *
 * Mesma base do RelatorioMensal ({@see CasosComparaveis}): tratado = todo caso que o sorteio deu ao
 * motor, aprovado ou não, medido na semana; controle = casos sorteados que ficaram sem a ação.
 * Dinheiro recebido e valor estimado saem em somas separadas ({@see NaturezaDoValor}). Uma semana tem poucos casos de controle, então a comparação usa o controle dos últimos
 * 90 dias até o fim da semana, por tipo de ação:
 *
 *     a mais = Σ por tipo (recuperado dos tratados na semana − tratados × média por caso do controle)
 *
 * Um tipo só entra quando o controle dele tem ao menos {@see RelatorioMensal::AMOSTRA_MINIMA} casos
 * medidos. Sem tratado medido na semana, ou sem controle suficiente, a linha diz isso em vez de
 * inventar número. Tudo por regra, sem IA; `business_id` explícito em toda consulta.
 */
final class ResultadoDaSemana
{
    /** Dias de controle usados como base de comparação, contados até o fim da semana. */
    public const DIAS_DE_CONTROLE = 90;

    /**
     * @return array{inicio: string, fim: string, texto: string, suficiente: bool, a_mais: ?float, a_mais_estimado: ?float, cartoes: int, cartoes_estimados: int, sem_base: int}
     */
    public function calcular(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no resultado da semana.');
        }
        [$inicio, $fim] = self::semanaFechada($hoje);

        $tratados = CasosComparaveis::porAcao(CasosComparaveis::ler($businessId, $inicio, $fim));
        $controle = CasosComparaveis::porAcao(CasosComparaveis::ler($businessId, $fim->subDays(self::DIAS_DE_CONTROLE - 1), $fim));

        $aMais = [NaturezaDoValor::RECEBIDO => null, NaturezaDoValor::ESTIMADO => null];
        $casos = [NaturezaDoValor::RECEBIDO => 0, NaturezaDoValor::ESTIMADO => 0];
        $semBase = 0;
        foreach ($tratados as $acao => $g) {
            $t = $g['tratado'];
            if ($t['n'] === 0) {
                continue;
            }
            $c = $controle[$acao]['controle'] ?? ['n' => 0, 'rs' => 0.0];
            if ($c['n'] < RelatorioMensal::AMOSTRA_MINIMA) {
                $semBase += $t['n'];

                continue;
            }
            $n = NaturezaDoValor::de($acao);
            $aMais[$n] = round(($aMais[$n] ?? 0.0) + $t['rs'] - $t['n'] * ($c['rs'] / $c['n']), 2);
            $casos[$n] += $t['n'];
        }
        $recebido = $aMais[NaturezaDoValor::RECEBIDO];
        $estimado = $aMais[NaturezaDoValor::ESTIMADO];
        $cartoes = $casos[NaturezaDoValor::RECEBIDO];
        $cartoesEstimados = $casos[NaturezaDoValor::ESTIMADO];

        return [
            'inicio'     => $inicio->toDateString(),
            'fim'        => $fim->toDateString(),
            'texto'      => self::texto($inicio, $fim, $recebido, $cartoes, $semBase, $estimado, $cartoesEstimados),
            'suficiente' => $recebido !== null || $estimado !== null,
            'a_mais'     => $recebido,
            'a_mais_estimado' => $estimado,
            'cartoes'    => $cartoes,
            'cartoes_estimados' => $cartoesEstimados,
            'sem_base'   => $semBase,
        ];
    }

    /**
     * A última semana fechada (segunda a domingo) antes do dia de hoje (a data de `$hoje`, como o
     * chamador a passou: o dia do dono).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function semanaFechada(CarbonImmutable $hoje): array
    {
        $inicio = CarbonImmutable::parse($hoje->toDateString(), 'America/Sao_Paulo')->startOfWeek(CarbonImmutable::MONDAY)->subWeek();

        return [$inicio, $inicio->addDays(6)];
    }

    /** A linha, montada por regra (pura: a mesma entrada dá o mesmo texto). */
    public static function texto(CarbonImmutable $inicio, CarbonImmutable $fim, ?float $aMais, int $casos, int $semBase, ?float $estimado = null, int $casosEstimados = 0): string
    {
        $semana = 'Na semana passada ('.$inicio->format('d/m').' a '.$fim->format('d/m').')';
        if ($aMais === null && $estimado === null) {
            if ($semBase === 0) {
                return $semana.', nenhum caso sorteado para o motor teve o resultado medido ainda: sem número para comparar com o grupo de controle.';
            }

            return sprintf(
                '%s, %d %s o resultado medido, mas o grupo de controle ainda é pequeno (menos de %d casos por tipo): sem número confiável ainda.',
                $semana, $semBase, $semBase === 1 ? 'caso do motor teve' : 'casos do motor tiveram', RelatorioMensal::AMOSTRA_MINIMA,
            );
        }

        $linha = $aMais === null
            ? $semana.', ainda sem dinheiro recebido para comparar com o grupo de controle.'
            : sprintf('%s, o motor trouxe %s o grupo de controle, em %s.', $semana, self::diferenca($aMais, ' recebidos'), self::contagem($casos));
        if ($estimado !== null) {
            $linha .= sprintf(' Em valor estimado, que não é dinheiro em caixa, trouxe %s o controle, em %s.', self::diferenca($estimado, ''), self::contagem($casosEstimados));
        }
        if ($semBase > 0) {
            $linha .= sprintf(' %d %s de fora: o grupo de controle desse tipo ainda é pequeno.', $semBase, $semBase === 1 ? 'caso ficou' : 'casos ficaram');
        }

        return $linha;
    }

    private static function diferenca(float $v, string $oQue): string
    {
        return match (true) {
            $v > 0 => self::brl($v).$oQue.' a mais que',
            $v < 0 => self::brl(abs($v)).$oQue.' a menos que',
            default => 'o mesmo que',
        };
    }

    private static function contagem(int $n): string
    {
        return $n === 1 ? '1 caso' : $n.' casos';
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
