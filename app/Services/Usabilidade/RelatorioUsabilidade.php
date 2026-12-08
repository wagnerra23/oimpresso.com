<?php

declare(strict_types=1);

namespace App\Services\Usabilidade;

use App\Models\UsabilidadeEvento;
use App\Scopes\ScopeByBusiness;
use Carbon\CarbonInterface;

/**
 * Agrega `usabilidade_eventos` de UMA empresa por tarefa, numa janela de dias.
 *
 * Métricas por tarefa:
 *  - tentativas, concluidas, abandonos, taxa_conclusao (%, 1 casa);
 *  - mediana_ms e p90_ms do tempo das tentativas CONCLUÍDAS (rank mais próximo:
 *    o valor na posição ceil(p·n) da lista ordenada — sem interpolação);
 *  - cliques_medio e campos_medio das concluídas (1 casa);
 *  - erros_validacao e erros_console por tentativa (média, 2 casas, todas as tentativas).
 *
 * Roda em CLI (sem sessão): sai do global scope de propósito e filtra pela
 * empresa passada explicitamente.
 */
class RelatorioUsabilidade
{
    /**
     * @return array<string, array<string, int|float|null>>
     */
    public function porTarefa(int $businessId, CarbonInterface $desde): array
    {
        // SUPERADMIN: CLI sem sessão — o escopo por sessão não sabe a empresa; filtro explícito abaixo.
        $eventos = UsabilidadeEvento::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('created_at', '>=', $desde)
            ->get(['tarefa', 'resultado', 'duracao_ms', 'cliques', 'campos', 'erros_validacao', 'erros_console']);

        $saida = [];
        foreach ($eventos->groupBy('tarefa') as $tarefa => $grupo) {
            $concluidas = $grupo->where('resultado', UsabilidadeEvento::CONCLUIU);
            $n = $grupo->count();
            $nc = $concluidas->count();
            $tempos = $concluidas->pluck('duracao_ms')->map(fn ($v) => (int) $v)->sort()->values()->all();

            $saida[(string) $tarefa] = [
                'tentativas'       => $n,
                'concluidas'       => $nc,
                'abandonos'        => $n - $nc,
                'taxa_conclusao'   => $n > 0 ? round($nc * 100 / $n, 1) : null,
                'mediana_ms'       => self::percentil($tempos, 0.5),
                'p90_ms'           => self::percentil($tempos, 0.9),
                'cliques_medio'    => $nc > 0 ? round($concluidas->avg('cliques'), 1) : null,
                'campos_medio'     => $nc > 0 ? round($concluidas->avg('campos'), 1) : null,
                'erros_validacao'  => $n > 0 ? round($grupo->sum('erros_validacao') / $n, 2) : null,
                'erros_console'    => $n > 0 ? round($grupo->sum('erros_console') / $n, 2) : null,
            ];
        }
        ksort($saida);

        return $saida;
    }

    /**
     * Percentil por rank mais próximo sobre lista JÁ ordenada.
     *
     * @param  list<int>  $ordenados
     */
    public static function percentil(array $ordenados, float $p): ?int
    {
        $n = count($ordenados);
        if ($n === 0) {
            return null;
        }
        $pos = max(1, (int) ceil($p * $n));

        return $ordenados[$pos - 1];
    }
}
