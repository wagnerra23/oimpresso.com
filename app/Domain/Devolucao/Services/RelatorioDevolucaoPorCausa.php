<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Relatório das devoluções de venda por causa (setor responsável), no período — SÓ LEITURA.
 *
 * A causa é a de cada parte da ocorrência (Produção, Arte, Comercial, Transporte, Cliente), lida
 * pela mesma regra da aba Rastro (RazaoDaDevolucao::partesPorOcorrencia): do razão quando a
 * ocorrência tem lançamentos que valem; senão, dos itens.
 *
 * Dois grupos, que não se somam:
 *  - Efetivadas: `efetivada_em` no período (a data que o resto da devolução usa: KPI do mês, razão).
 *  - Aguardando recebimento: ainda não efetivadas, registradas (`created_at`) no período. O valor
 *    é o previsto: ainda não entrou no estoque nem no Financeiro.
 * Canceladas e rascunhos ficam fora.
 *
 * Por causa: quantas ocorrências têm parte daquela causa (uma ocorrência com itens de duas causas
 * conta nas duas; o total conta cada ocorrência uma vez), o devolvido, o abatido, o valor (devolvido
 * + abatido, o que sai do cliente) e o custo do retrabalho (OS). Somas em centavos.
 *
 * Mês a mês (só efetivadas): o valor e as ocorrências de cada causa em cada mês do período.
 *
 * Tier 0 (ADR 0093): `business_id` explícito na ocorrência e no JOIN da venda; o escopo de locais
 * e o "só as minhas" vêm de quem chama (o controller, pela permissão do usuário).
 */
final class RelatorioDevolucaoPorCausa
{
    public const GRUPO_EFETIVADAS = 'efetivadas';

    public const GRUPO_AGUARDANDO = 'aguardando';

    public const GRUPOS = [
        self::GRUPO_EFETIVADAS => 'Efetivadas',
        self::GRUPO_AGUARDANDO => 'Aguardando recebimento',
    ];

    public const SEM_CAUSA = 'sem_causa';

    /** Período mais longo aceito (2 anos). */
    public const MAX_DIAS = 731;

    public function __construct(private readonly RazaoDaDevolucao $razao)
    {
    }

    /**
     * @param  'all'|array<int, int|string>  $locaisPermitidos  o `permitted_locations` do usuário
     * @param  int|null  $soDoUsuario  quem só tem access_own_sell_return: só as ocorrências dele
     * @return array{
     *   periodo: array{inicio:string, fim:string},
     *   causas: list<array{causa:string, rotulo:string}>,
     *   grupos: list<array{grupo:string, rotulo:string, linhas:list<array<string, mixed>>, total:array<string, mixed>}>,
     *   meses: list<array{mes:string, por_causa:array<string, array{ocorrencias:int, valor:float}>, total:array{ocorrencias:int, valor:float}}>
     * }
     */
    public function gerar(int $businessId, Carbon $inicio, Carbon $fim, ?int $localId, string|array $locaisPermitidos, ?int $soDoUsuario): array
    {
        $de = $inicio->copy()->startOfDay();
        $ate = $fim->copy()->endOfDay();

        $query = DB::table('devolucao_ocorrencias as o')
            ->join('transactions as v', function ($j) use ($businessId) {
                $j->on('v.id', '=', 'o.origem_transaction_id')->where('v.business_id', '=', $businessId);
            })
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_VENDA)
            ->whereNull('o.cancelada_em')
            ->where('o.estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
            ->where(function ($w) use ($de, $ate) {
                $w->where(function ($e) use ($de, $ate) {
                    $e->whereNotNull('o.efetivada_em')->whereBetween('o.efetivada_em', [$de, $ate]);
                })->orWhere(function ($a) use ($de, $ate) {
                    $a->whereNull('o.efetivada_em')
                        ->where('o.estado', DevolucaoOcorrencia::ESTADO_AGUARDANDO_RECEBIMENTO)
                        ->whereBetween('o.created_at', [$de, $ate]);
                });
            });
        if ($locaisPermitidos !== 'all') {
            $query->whereIn('v.location_id', array_map('intval', $locaisPermitidos));
        }
        if ($localId !== null) {
            $query->where('v.location_id', $localId);
        }
        if ($soDoUsuario !== null) {
            $query->where('o.created_by', $soDoUsuario);
        }
        $ids = $query->pluck('o.id')->map(fn ($id) => (int) $id)->all();

        $ocorrencias = collect();
        foreach (array_chunk($ids, 500) as $lote) {
            $ocorrencias = $ocorrencias->merge(
                DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
                    ->where('business_id', $businessId)
                    ->whereIn('id', $lote)
                    ->get()
            );
        }
        $partes = $this->razao->partesPorOcorrencia($businessId, $ocorrencias);

        // Acumuladores em centavos: [grupo][causa] e [mes][causa].
        $grupos = [self::GRUPO_EFETIVADAS => [], self::GRUPO_AGUARDANDO => []];
        $totais = [self::GRUPO_EFETIVADAS => $this->zerado(), self::GRUPO_AGUARDANDO => $this->zerado()];
        $meses = [];
        foreach ($this->mesesDoPeriodo($de, $ate) as $mes) {
            $meses[$mes] = ['por_causa' => [], 'ids' => [], 'valor' => 0];
        }
        $temSemCausa = false;

        foreach ($ocorrencias as $o) {
            $efetivada = $o->efetivada_em !== null;
            $grupo = $efetivada ? self::GRUPO_EFETIVADAS : self::GRUPO_AGUARDANDO;
            $mes = $efetivada ? Carbon::parse($o->efetivada_em)->format('Y-m') : null;
            $id = (int) $o->id;

            foreach ($partes[$id] ?? [] as $p) {
                $causa = $p['causa'] !== null && array_key_exists($p['causa'], DevolucaoOcorrenciaItem::CAUSAS) ? $p['causa'] : self::SEM_CAUSA;
                $temSemCausa = $temSemCausa || $causa === self::SEM_CAUSA;
                $devolvido = $p['efeito'] === RazaoDaDevolucao::EFEITO_DEVOLUCAO ? (int) round($p['valor'] * 100) : 0;
                $abatido = $p['efeito'] === RazaoDaDevolucao::EFEITO_ABATIMENTO ? (int) round($p['valor'] * 100) : 0;
                $custo = (int) round($p['custo'] * 100);

                $grupos[$grupo][$causa] = $this->somar($grupos[$grupo][$causa] ?? $this->zerado(), $id, $devolvido, $abatido, $custo);
                $totais[$grupo] = $this->somar($totais[$grupo], $id, $devolvido, $abatido, $custo);

                if ($mes !== null && isset($meses[$mes])) {
                    $meses[$mes]['por_causa'][$causa] ??= ['ids' => [], 'valor' => 0];
                    $meses[$mes]['por_causa'][$causa]['ids'][$id] = true;
                    $meses[$mes]['por_causa'][$causa]['valor'] += $devolvido + $abatido;
                    $meses[$mes]['ids'][$id] = true;
                    $meses[$mes]['valor'] += $devolvido + $abatido;
                }
            }
        }

        $causas = [];
        foreach (DevolucaoOcorrenciaItem::CAUSAS as $codigo => $rotulo) {
            // UC-VLOJ-719: gráfica e oficina seguem com as cinco colunas de sempre.
            if (in_array($codigo, DevolucaoOcorrenciaItem::CAUSAS_DA_LOJA, true) && ! array_filter($grupos, fn (array $g) => isset($g[$codigo]))) {
                continue;
            }
            $causas[] = ['causa' => $codigo, 'rotulo' => $rotulo];
        }
        if ($temSemCausa) {
            $causas[] = ['causa' => self::SEM_CAUSA, 'rotulo' => 'Sem causa'];
        }

        $saidaGrupos = [];
        foreach (self::GRUPOS as $grupo => $rotulo) {
            $linhas = [];
            foreach ($causas as $c) {
                $linhas[] = ['causa' => $c['causa'], 'rotulo' => $c['rotulo']] + $this->saida($grupos[$grupo][$c['causa']] ?? $this->zerado());
            }
            $saidaGrupos[] = ['grupo' => $grupo, 'rotulo' => $rotulo, 'linhas' => $linhas, 'total' => $this->saida($totais[$grupo])];
        }

        $saidaMeses = [];
        foreach ($meses as $mes => $m) {
            $porCausa = [];
            foreach ($causas as $c) {
                $x = $m['por_causa'][$c['causa']] ?? ['ids' => [], 'valor' => 0];
                $porCausa[$c['causa']] = ['ocorrencias' => count($x['ids']), 'valor' => round($x['valor'] / 100, 2)];
            }
            $saidaMeses[] = ['mes' => $mes, 'por_causa' => $porCausa, 'total' => ['ocorrencias' => count($m['ids']), 'valor' => round($m['valor'] / 100, 2)]];
        }

        return [
            'periodo' => ['inicio' => $de->toDateString(), 'fim' => $ate->toDateString()],
            'causas' => $causas,
            'grupos' => $saidaGrupos,
            'meses' => $saidaMeses,
        ];
    }

    /** @return array{ids:array<int, bool>, devolvido:int, abatido:int, retrabalho:int} */
    private function zerado(): array
    {
        return ['ids' => [], 'devolvido' => 0, 'abatido' => 0, 'retrabalho' => 0];
    }

    /**
     * @param  array{ids:array<int, bool>, devolvido:int, abatido:int, retrabalho:int}  $a
     * @return array{ids:array<int, bool>, devolvido:int, abatido:int, retrabalho:int}
     */
    private function somar(array $a, int $ocorrenciaId, int $devolvido, int $abatido, int $custo): array
    {
        $a['ids'][$ocorrenciaId] = true;
        $a['devolvido'] += $devolvido;
        $a['abatido'] += $abatido;
        $a['retrabalho'] += $custo;

        return $a;
    }

    /**
     * @param  array{ids:array<int, bool>, devolvido:int, abatido:int, retrabalho:int}  $a
     * @return array{ocorrencias:int, devolvido:float, abatido:float, valor:float, retrabalho:float}
     */
    private function saida(array $a): array
    {
        return [
            'ocorrencias' => count($a['ids']),
            'devolvido' => round($a['devolvido'] / 100, 2),
            'abatido' => round($a['abatido'] / 100, 2),
            'valor' => round(($a['devolvido'] + $a['abatido']) / 100, 2),
            'retrabalho' => round($a['retrabalho'] / 100, 2),
        ];
    }

    /** @return list<string> Y-m de cada mês do período */
    private function mesesDoPeriodo(Carbon $de, Carbon $ate): array
    {
        $meses = [];
        $m = $de->copy()->startOfMonth();
        while ($m->lte($ate) && count($meses) < 25) {
            $meses[] = $m->format('Y-m');
            $m->addMonth();
        }

        return $meses;
    }
}
