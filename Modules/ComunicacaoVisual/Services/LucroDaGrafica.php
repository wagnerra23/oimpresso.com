<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lucro do mês por cliente, vendedor e tipo de trabalho (US-COMVIS-050). O relatório geral de lucro não serve à gráfica:
 * a venda dela sai num produto sem estoque, e lá o custo é zero.
 *
 *  OS        entregues no mês. Só entra na conta a que tem custo em todas as peças; as outras são contadas à parte
 *  custo     material e máquina previstos no orçamento + serviço de terceiro da OS
 *  lucro     valor da OS − custo
 *  por tipo  o valor e o terceiro da OS são divididos pelas peças na proporção do preço delas, em centavos, sem sobra
 *
 * Só lê, em centavos inteiros. Quem chama confere a permissão de ver custo. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class LucroDaGrafica
{
    /** @return array{total: array<string, mixed>, os: int, sem_custo: int, cliente: list<array<string, mixed>>, vendedor: list<array<string, mixed>>, tipo: list<array<string, mixed>>} */
    public function doMes(int $businessId, Carbon $mes): array
    {
        $linhas = DB::table('comvis_os as o')->join('comvis_os_itens as i', fn ($j) => $j->on('i.os_id', '=', 'o.id')->on('i.business_id', '=', 'o.business_id'))
            ->leftJoin('comvis_orcamento_itens as q', fn ($j) => $j->on('q.id', '=', 'i.orcamento_item_id')->on('q.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'o.orcamento_id')->on('orc.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'orc.contato_id')->on('c.business_id', '=', 'orc.business_id'))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'o.vendedor_id')->on('u.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)->whereNull('o.deleted_at')->where('o.status_etapa', 'concluida')
            ->whereBetween('o.data_conclusao', [$mes->copy()->startOfMonth()->toDateString(), $mes->copy()->endOfMonth()->toDateString()])
            ->orderBy('o.id')->orderBy('i.id')
            ->get(['o.id', 'o.valor_total', 'q.subtotal', 'q.valor_acabamentos', 'q.custo_previsto', 'q.custo_maquina_previsto', 'm.categoria', 'c.name as cliente',
                DB::raw("NULLIF(TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))), '') as vendedor")])->groupBy('id');

        $soma = ['cliente' => [], 'vendedor' => [], 'tipo' => []];
        $semCusto = 0;
        $total = ['valor' => 0, 'custo' => 0];
        $junta = function (string $por, string $nome, int $valor, int $custo) use (&$soma) {
            $soma[$por][$nome] = ['valor' => ($soma[$por][$nome]['valor'] ?? 0) + $valor, 'custo' => ($soma[$por][$nome]['custo'] ?? 0) + $custo];
        };
        foreach ($linhas as $osId => $pecas) {
            if ($pecas->contains(fn ($p) => $p->custo_previsto === null)) {
                $semCusto++;

                continue;
            }
            $valor = self::cent($pecas[0]->valor_total);
            $terceiros = ServicoDeTerceiro::custoEmCentavos($businessId, (int) $osId);
            $pesos = $pecas->map(fn ($p) => max(0, self::cent($p->subtotal) + self::cent($p->valor_acabamentos)))->all();
            [$valores, $foras] = [self::dividir($valor, $pesos), self::dividir($terceiros, $pesos)];
            $custoDaOs = 0;
            foreach ($pecas as $k => $p) {
                $custoDaOs += $custo = self::cent($p->custo_previsto) + self::cent($p->custo_maquina_previsto) + $foras[$k];
                $junta('tipo', (string) ($p->categoria ?? 'Sem material'), $valores[$k], $custo);
            }
            $junta('cliente', (string) ($pecas[0]->cliente ?? 'Balcão'), $valor, $custoDaOs);
            $junta('vendedor', (string) ($pecas[0]->vendedor ?? 'Sem vendedor'), $valor, $custoDaOs);
            $total = ['valor' => $total['valor'] + $valor, 'custo' => $total['custo'] + $custoDaOs];
        }
        $lista = function (array $grupos): array {
            $l = array_map(fn (string $nome, array $g) => ['nome' => $nome] + self::linha($g), array_map('strval', array_keys($grupos)), $grupos);
            usort($l, fn (array $a, array $b) => $b['lucro'] <=> $a['lucro']);

            return $l;
        };

        return ['total' => self::linha($total), 'os' => $linhas->count() - $semCusto, 'sem_custo' => $semCusto,
            'cliente' => $lista($soma['cliente']), 'vendedor' => $lista($soma['vendedor']), 'tipo' => $lista($soma['tipo'])];
    }

    /** Divide centavos pelos pesos sem criar nem perder nenhum. @param list<int> $pesos @return list<int> */
    public static function dividir(int $cent, array $pesos): array
    {
        $todo = array_sum($pesos);
        if ($todo === 0) {
            $pesos = array_fill(0, count($pesos), 1);
            $todo = count($pesos);
        }
        $ate = $antes = 0;
        $partes = [];
        foreach ($pesos as $p) {
            $ate += $p;
            $agora = intdiv($cent * $ate, $todo);
            $partes[] = $agora - $antes;
            $antes = $agora;
        }

        return $partes;
    }

    /** @param array{valor: int, custo: int} $g @return array{valor: float, custo: float, lucro: float, pct: float|null} */
    private static function linha(array $g): array
    {
        $lucro = $g['valor'] - $g['custo'];

        return ['valor' => $g['valor'] / 100, 'custo' => $g['custo'] / 100, 'lucro' => $lucro / 100, 'pct' => $g['valor'] > 0 ? round($lucro / $g['valor'] * 100, 1) : null];
    }

    private static function cent(mixed $v): int
    {
        return (int) round((float) $v * 100);
    }
}
