<?php

declare(strict_types=1);

namespace Modules\Juridico\Services;

use Illuminate\Support\Facades\DB;
use Modules\Juridico\Entities\Caso;

/**
 * Relatório do Jurídico para a associação (US-JURIDICO-008): casos abertos, deferidos e negados por tipo de caso.
 *
 * Só contagens. A consulta lê três colunas de `jr_casos` — tipo, situação e resultado — e nada mais: nem o
 * associado, nem o advogado, nem prazo, documento, CNIS ou qualquer texto escrito no caso. Contagem entre 1 e
 * `juridico.relatorio_minimo - 1` sai como `null` com `menos_de`, para que um caso raro não aponte uma pessoa.
 * O total de uma coluna também sai `null` quando alguma linha dela foi protegida: senão, total menos as outras
 * linhas devolveria o número escondido. Só os casos da associação (origem `associacao`) da empresa da sessão.
 */
class RelatorioDaAssociacao
{
    public const COLUNAS = ['abertos', 'deferidos', 'negados', 'outros'];

    /**
     * @return array{minimo: int, linhas: list<array{tipo: string, rotulo: string, abertos: int|null, deferidos: int|null, negados: int|null, outros: int|null}>, total: array{abertos: int|null, deferidos: int|null, negados: int|null, outros: int|null}}
     */
    public function gerar(int $businessId): array
    {
        $minimo = max(1, (int) config('juridico.relatorio_minimo', 5));
        $contagens = Caso::query()
            ->where('business_id', $businessId)
            ->where('origem', Caso::ORIGEM_ASSOCIACAO)
            ->select('tipo', DB::raw("CASE WHEN situacao <> 'encerrado' THEN 'abertos' WHEN resultado = 'deferido' THEN 'deferidos' WHEN resultado = 'negado' THEN 'negados' ELSE 'outros' END AS coluna"), DB::raw('COUNT(*) AS n'))
            ->groupBy('tipo', 'coluna')
            ->toBase()
            ->get();

        $brutos = [];
        $total = array_fill_keys(self::COLUNAS, 0);
        foreach ($contagens as $c) {
            $brutos[(string) $c->tipo][(string) $c->coluna] = (int) $c->n;
            $total[(string) $c->coluna] += (int) $c->n;
        }
        $linhas = [];
        $escondida = array_fill_keys(self::COLUNAS, false);
        foreach ((array) config('juridico.tipos_caso') as $tipo => $rotulo) {
            if (! isset($brutos[$tipo])) {
                continue;
            }
            $linha = ['tipo' => (string) $tipo, 'rotulo' => (string) $rotulo];
            foreach (self::COLUNAS as $col) {
                $linha[$col] = $this->protegido($brutos[$tipo][$col] ?? 0, $minimo);
                $escondida[$col] = $escondida[$col] || $linha[$col] === null;
            }
            $linhas[] = $linha;
        }

        return [
            'minimo' => $minimo,
            'linhas' => $linhas,
            'total' => collect($total)->map(fn (int $n, string $col) => $escondida[$col] ? null : $this->protegido($n, $minimo))->all(),
        ];
    }

    /** 0 ou a partir do mínimo: o número. Entre 1 e mínimo - 1: null ("menos de N"). */
    private function protegido(int $n, int $minimo): ?int
    {
        return $n === 0 || $n >= $minimo ? $n : null;
    }
}
