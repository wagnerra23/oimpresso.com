<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

/**
 * Chance de dar certo com ponto de partida entre empresas (ADR 0496 item 5) — puro PHP.
 *
 * Sem linha global, é a regra de sempre: (s + 1) ÷ (t + 2).
 * Com a taxa global S ÷ T (soma de várias empresas, ver PesosEntreEmpresas), a taxa
 * global entra como k observações "emprestadas":
 *
 *     chance = (s + k · S/T + 1) ÷ (t + k + 2)
 *
 * Empresa nova (t = 0) começa perto da taxa das outras em vez de 50%; à medida que o
 * histórico dela cresce, o peso das k observações some e manda o que ela mesma mediu.
 * k = 0 desliga o empréstimo. A soma global inclui a própria empresa quando ela
 * compartilha; com ≥ 5 empresas e k pequeno o efeito disso é desprezível.
 */
final class ChanceComPrior
{
    public static function chance(int $sucessos, int $tentativas, ?int $sucessosGlobais = null, ?int $tentativasGlobais = null, int $k = 4): float
    {
        $taxa = self::taxaGlobal($sucessosGlobais, $tentativasGlobais);
        if ($taxa === null || $k <= 0) {
            return Regras::chance($sucessos, $tentativas);
        }

        $s = max(0, $sucessos);
        $t = max($s, $tentativas);

        return ($s + $k * $taxa + 1) / ($t + $k + 2);
    }

    /** S ÷ T, ou null quando não há base global utilizável. */
    public static function taxaGlobal(?int $sucessosGlobais, ?int $tentativasGlobais): ?float
    {
        if ($sucessosGlobais === null || $tentativasGlobais === null || $tentativasGlobais <= 0) {
            return null;
        }

        return min(1.0, max(0.0, $sucessosGlobais / $tentativasGlobais));
    }

    /** Texto curto para a explicação do cartão (de onde veio a chance). */
    public static function fonte(int $tentativas, ?int $sucessosGlobais, ?int $tentativasGlobais, int $k = 4): string
    {
        $taxa = self::taxaGlobal($sucessosGlobais, $tentativasGlobais);
        if ($taxa === null || $k <= 0) {
            return $tentativas === 0 ? 'sem histórico: chance neutra 50%' : 'histórico desta empresa';
        }
        $global = sprintf('taxa de outras empresas %d%% com peso de %d casos', (int) round($taxa * 100), $k);

        return $tentativas === 0 ? 'sem histórico desta empresa: '.$global : 'histórico desta empresa + '.$global;
    }
}
