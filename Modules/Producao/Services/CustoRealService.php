<?php

namespace Modules\Producao\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Entities\Ordem;

/**
 * Custo real da OS (E02 · UC-PCV-32) — cálculo de VALOR (regra mestre, proibicoes.md):
 *
 *   custo = Σ(horas máquina × custo_hora) + Σ(horas pessoa × custo_hora) + material + terceiros
 *
 * Material (US-PCP-021 · UC-FLX-37): só na OS por item (`os_tipo = pcp_ordem`) — Σ do custo do lote
 * que saiu em cada baixa (`pcp_consumos.custo`, 4 casas, gravado na baixa). Soma em décimos de
 * milésimo inteiros e arredonda UMA vez para centavos, meio para cima.
 *
 * Conta em centavos × segundos (inteiros) e arredonda UMA vez por tipo de custo, meio para cima;
 * sem float. Só entram apontamentos FECHADOS (par inicio/fim). O custo-hora é o copiado no
 * início do apontamento. Terceiros chega por parâmetro: o lançamento de terceiro é da thread 19.
 */
class CustoRealService
{
    /** @return array{maquina: string, pessoa: string, material: string, terceiros: string, total: string} */
    public function daOs(int $businessId, string $osTipo, int $osId, string $terceiros = '0.00'): array
    {
        $centavos = array_map(fn (int $n) => intdiv($n + 1800, 3600), $this->horasEmCentavosSegundos($businessId, $osTipo, $osId));
        $centavos['material'] = intdiv($this->materialEmDezMilesimos($businessId, $osTipo, $osId) + 50, 100);
        $centavos['terceiros'] = $this->centavos($terceiros);
        $centavos['total'] = $centavos['maquina'] + $centavos['pessoa'] + $centavos['material'] + $centavos['terceiros'];

        return array_map(fn (int $c) => sprintf('%d.%02d', intdiv($c, 100), $c % 100), $centavos);
    }

    /**
     * Parte das horas da OS feita em posto do setor "Instalação" (D4 do SDD-relatorios-grafica, [W]
     * 2026-12-03): mesma conta e mesmo arredondamento do `daOs()`, só que restrita a esses postos. O
     * relatório Lucro por OS mostra essa parte numa coluna própria e a tira de máquina e de pessoa;
     * a soma das colunas continua igual ao total.
     *
     * @return array{maquina: string, pessoa: string, total: string}
     */
    public function instalacaoDaOs(int $businessId, string $osTipo, int $osId): array
    {
        $centavos = array_map(fn (int $n) => intdiv($n + 1800, 3600), $this->horasEmCentavosSegundos($businessId, $osTipo, $osId, true));
        $centavos['total'] = $centavos['maquina'] + $centavos['pessoa'];

        return array_map(fn (int $c) => sprintf('%d.%02d', intdiv($c, 100), $c % 100), $centavos);
    }

    /**
     * Σ centavos × segundos dos apontamentos FECHADOS (par inicio/fim), por tipo de custo, com o
     * custo-hora copiado no início. Com `$soInstalacao`, só os postos cujo setor é "Instalação".
     *
     * @return array{maquina: int, pessoa: int}
     */
    private function horasEmCentavosSegundos(int $businessId, string $osTipo, int $osId, bool $soInstalacao = false): array
    {
        $pares = DB::table('pcp_apontamentos as i')
            ->join('pcp_apontamentos as f', function ($j) {
                $j->on('f.inicio_id', '=', 'i.id')->on('f.business_id', '=', 'i.business_id');
            })
            ->when($soInstalacao, fn ($q) => $q->join('pcp_postos as p', function ($j) {
                $j->on('p.id', '=', 'i.posto_id')->on('p.business_id', '=', 'i.business_id');
            })->whereRaw("LOWER(TRIM(p.setor)) IN ('instalação', 'instalacao')"))
            ->where('i.business_id', $businessId)->where('i.tipo', 'inicio')
            ->where('i.os_tipo', $osTipo)->where('i.os_id', $osId)
            ->get(['i.tipo_custo', 'i.custo_hora', 'i.momento as de', 'f.momento as ate']);

        $acumulado = ['maquina' => 0, 'pessoa' => 0];
        foreach ($pares as $p) {
            $segundos = max(0, strtotime($p->ate) - strtotime($p->de));
            $acumulado[$p->tipo_custo] += $this->centavos($p->custo_hora) * $segundos;
        }

        return $acumulado;
    }

    /** Σ `pcp_consumos.custo` da OS em unidades de 0,0001, lido como texto (sem float). */
    private function materialEmDezMilesimos(int $businessId, string $osTipo, int $osId): int
    {
        if ($osTipo !== Ordem::OS_TIPO || ! Schema::hasTable('pcp_consumos')) {
            return 0;
        }

        return DB::table('pcp_consumos')->where('business_id', $businessId)->where('ordem_id', $osId)->pluck('custo')
            ->sum(function ($custo): int {
                [$inteiro, $fracao] = array_pad(explode('.', (string) $custo, 2), 2, '0');

                return (int) $inteiro * 10000 + (int) str_pad(substr($fracao, 0, 4), 4, '0');
            });
    }

    private function centavos(string|float|int $valor): int
    {
        [$inteiro, $fracao] = array_pad(explode('.', (string) $valor, 2), 2, '0');

        return (int) $inteiro * 100 + (int) str_pad(substr($fracao, 0, 2), 2, '0');
    }
}
