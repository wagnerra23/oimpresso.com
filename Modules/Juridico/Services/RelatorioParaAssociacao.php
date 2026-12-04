<?php

namespace Modules\Juridico\Services;

use Modules\Juridico\Entities\Caso;

/**
 * Relatório dos casos para a associação (US-JURIDICO-008 · ADR 0461). Só contagens: tipo de caso × situação
 * (abertos, deferidos, negados, encerrados sem resultado) dos casos que nasceram da autorização do associado, por ano
 * de abertura.
 *
 * O que NUNCA sai daqui: nome, id, CPF, paciente, plano, advogado, data exata, CID, descrição de prazo, documento ou
 * qualquer texto que o advogado escreve no caso. A consulta lê só `tipo`, `situacao` e `resultado`; o retorno são
 * rótulos fixos do config e números.
 *
 * Supressão de célula pequena (prática das tabelas agregadas de saúde): contagem entre 1 e `minimo_publicavel - 1`
 * sai como "menos de 5". Se numa linha com total publicado só uma célula foi suprimida, a segunda menor célula
 * não-zero sai como "oculto", para a pequena não ser deduzida por subtração do total. Não há total por coluna nem
 * total geral: com eles, a célula suprimida voltaria pela outra direção.
 */
class RelatorioParaAssociacao
{
    public const MENOS_QUE_O_MINIMO = 'menos de 5';

    public const OCULTO = 'oculto';

    /** Colunas, na ordem da tela e do CSV. */
    public const COLUNAS = [
        'abertos' => 'Abertos',
        'deferidos' => 'Deferidos',
        'negados' => 'Negados',
        'sem_resultado' => 'Encerrados sem resultado',
    ];

    /**
     * @return array{ano: int, anos: list<int>, minimo: int, colunas: list<array{chave: string, rotulo: string}>, linhas: list<array{tipo: string, rotulo: string, celulas: array<string, int|string>, total: int|string}>}
     */
    public function gerar(int $businessId, int $ano): array
    {
        $minimo = max(1, (int) config('juridico.relatorio.minimo_publicavel', 5));
        $tipos = (array) config('juridico.tipos_caso');

        $brutos = [];
        foreach (array_keys($tipos) as $tipo) {
            $brutos[$tipo] = array_fill_keys(array_keys(self::COLUNAS), 0);
        }

        // Tier 0 (ADR 0093): business_id explícito além do HasBusinessScope do Model.
        $casos = $this->casos($businessId)->whereYear('created_at', $ano)->get(['tipo', 'situacao', 'resultado']);
        foreach ($casos as $c) {
            $coluna = $this->coluna((string) $c->situacao, $c->resultado);
            if (! isset($brutos[$c->tipo]) || $coluna === null) {
                continue;
            }
            $brutos[$c->tipo][$coluna]++;
        }

        $linhas = [];
        foreach ($brutos as $tipo => $celulas) {
            [$publicadas, $total] = $this->suprimir($celulas, $minimo);
            $linhas[] = ['tipo' => (string) $tipo, 'rotulo' => (string) $tipos[$tipo], 'celulas' => $publicadas, 'total' => $total];
        }

        return [
            'ano' => $ano,
            'anos' => $this->anos($businessId, $ano),
            'minimo' => $minimo,
            'colunas' => array_map(fn ($chave, $rotulo) => ['chave' => $chave, 'rotulo' => $rotulo], array_keys(self::COLUNAS), self::COLUNAS),
            'linhas' => $linhas,
        ];
    }

    /** O mesmo array em linhas de CSV: cabeçalho + uma linha por tipo de caso. @return list<list<string>> */
    public function linhasCsv(array $relatorio): array
    {
        $saida = [array_merge(['Tipo de caso'], array_column($relatorio['colunas'], 'rotulo'), ['Total'])];
        foreach ($relatorio['linhas'] as $l) {
            $linha = [$l['rotulo']];
            foreach ($relatorio['colunas'] as $col) {
                $linha[] = (string) $l['celulas'][$col['chave']];
            }
            $linha[] = (string) $l['total'];
            $saida[] = $linha;
        }

        return $saida;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Caso> */
    private function casos(int $businessId)
    {
        $query = Caso::query();

        return $query->where($query->qualifyColumn('business_id'), $businessId)
            ->where($query->qualifyColumn('origem'), Caso::ORIGEM_ASSOCIACAO);
    }

    private function coluna(string $situacao, ?string $resultado): ?string
    {
        if ($situacao !== Caso::SITUACAO_ENCERRADO) {
            return array_key_exists($situacao, (array) config('juridico.situacoes_caso')) ? 'abertos' : null;
        }

        return match ($resultado) {
            'deferido' => 'deferidos',
            'negado' => 'negados',
            default => 'sem_resultado',
        };
    }

    /**
     * Supressão primária (1..mínimo-1) e complementar (segunda menor não-zero quando só uma foi suprimida e o total
     * da linha é publicado).
     *
     * @param  array<string, int>  $celulas
     * @return array{0: array<string, int|string>, 1: int|string}
     */
    private function suprimir(array $celulas, int $minimo): array
    {
        $pequena = fn (int $n) => $n > 0 && $n < $minimo;
        $total = array_sum($celulas);
        $publicadas = [];
        $suprimidas = [];
        foreach ($celulas as $chave => $n) {
            if ($pequena($n)) {
                $publicadas[$chave] = self::MENOS_QUE_O_MINIMO;
                $suprimidas[] = $chave;
            } else {
                $publicadas[$chave] = $n;
            }
        }
        $totalPublicado = $pequena($total) ? self::MENOS_QUE_O_MINIMO : $total;

        if (count($suprimidas) === 1 && is_int($totalPublicado)) {
            $candidatas = array_filter($celulas, fn (int $n, string $chave) => $n > 0 && ! in_array($chave, $suprimidas, true), ARRAY_FILTER_USE_BOTH);
            if ($candidatas !== []) {
                asort($candidatas);
                $publicadas[array_key_first($candidatas)] = self::OCULTO;
            }
        }

        return [$publicadas, $totalPublicado];
    }

    /** Anos com caso aberto na empresa (do primeiro até o pedido ou o atual). @return list<int> */
    private function anos(int $businessId, int $ano): array
    {
        $primeiro = $this->casos($businessId)->min('created_at');
        $desde = $primeiro !== null ? (int) substr((string) $primeiro, 0, 4) : $ano;
        $ate = max($ano, (int) now()->year);

        return array_reverse(range(min($desde, $ano), $ate));
    }
}
