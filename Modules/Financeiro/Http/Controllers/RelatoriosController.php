<?php

namespace Modules\Financeiro\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\Recursos\SoDinheiro;

/**
 * Relatórios gerenciais do Financeiro (US-FIN-014b).
 *
 * Tela "Resumo do período" (grupo Relatórios da navegação). Entrega 2 visões com abas:
 *   1) Previsto × realizado — fluxo de caixa por semana
 *   2) Posição e vencidos — KPIs do período + posição de hoje
 *
 * DRE foi extraída pra DreController + DreService (`/financeiro/dre`) em
 * 2026-05-20 (PR D wave reaplicação canon — Q8b Wagner aprovou). Ver
 * memory/requisitos/Financeiro/dre-visual-comparison.md (status approved).
 *
 * Multi-tenant: BusinessScope nos models filtra por session('user.business_id').
 *
 * Pattern: ADR 0029 (Inertia + React + UPos), espelha DashboardController.
 */
class RelatoriosController extends Controller
{
    /**
     * Maior período aceito. O filtro devolvido à tela mostra o período realmente somado, então
     * nenhuma parte do que está escrito fica de fora do total.
     */
    private const MAX_ANOS = 10;

    private const MAX_SEMANAS = self::MAX_ANOS * 53;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:financeiro.relatorios.view');
    }

    public function index(Request $request): Response|\Illuminate\Http\Response
    {

        $businessId = (int) session('user.business_id');
        $filters = $this->parseFilters($request);

        // Inertia::defer DEFAULT em props caras (RUNBOOK-inertia-defer-pattern): fluxo e
        // resumo fazem as queries de títulos/baixas do período e não seguram o 1º paint —
        // o cabeçalho, o filtro e as abas aparecem na hora, e cada painel chega no seu
        // próprio grupo (pedidos em paralelo). O filtro de período (partial reload
        // `only: ['filters','fluxo','resumo']`) pede os dois pelo nome e os recebe na
        // mesma resposta. Cálculo intocado: as closures chamam os mesmos métodos.
        return Inertia::render('Financeiro/Relatorios/Index', [
            'filters'  => $filters,
            'fluxo'    => Inertia::defer(fn () => $this->montarFluxo($businessId, $filters), 'fluxo'),
            'resumo'   => Inertia::defer(fn () => $this->montarResumo($businessId, $filters), 'resumo'),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $businessId = (int) session('user.business_id');
        $filters = $this->parseFilters($request);
        // DRE removida 2026-05-20 (PR D wave reaplicação canon).
        // DRE export agora vive em DreController::exportCsv. Default cai pra fluxo.
        $tipo = $request->get('tipo', 'fluxo');

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="relatorio_' . $tipo . '_' . now()->format('Ymd_His') . '.csv"',
        ];

        return response()->streamDownload(function () use ($businessId, $filters, $tipo) {
            $out = fopen('php://output', 'w');
            // BOM UTF-8 pra Excel BR abrir certo
            fwrite($out, "\xEF\xBB\xBF");

            switch ($tipo) {
                case 'resumo':
                    $this->csvResumo($out, $businessId, $filters);
                    break;
                case 'fluxo':
                default:
                    $this->csvFluxo($out, $businessId, $filters);
            }

            fclose($out);
        }, 'relatorio.csv', $headers);
    }

    // ───────────────────── Filters ─────────────────────

    private function parseFilters(Request $request): array
    {
        $hoje = Carbon::today();

        $de = $this->parseDate($request->get('data_de'), $hoje->copy()->subMonthsNoOverflow(3)->startOfMonth());
        $ate = $this->parseDate($request->get('data_ate'), $hoje->copy()->endOfMonth());

        if ($de->gt($ate)) {
            [$de, $ate] = [$ate, $de];
        }
        $limite = $ate->copy()->subYearsNoOverflow(self::MAX_ANOS);
        if ($de->lt($limite)) {
            $de = $limite;
        }

        return [
            'data_de'  => $de->toDateString(),
            'data_ate' => $ate->toDateString(),
        ];
    }

    private function parseDate(?string $s, Carbon $fallback): Carbon
    {
        if (! $s) {
            return $fallback;
        }
        try {
            return Carbon::parse($s);
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    // ───────────────────── DRE: removida 2026-05-20 (PR D wave reaplicação canon) ─────────────────────
    // `montarDre()` e `csvDre()` removidos. DRE agora vive em DreController + DreService
    // (`/financeiro/dre`) com hierarquia clássica (header/item/subtotal/highlight).
    // Ver: memory/requisitos/Financeiro/dre-visual-comparison.md (status approved Wagner 2026-05-20).

    // ───────────────────── Fluxo ─────────────────────

    /**
     * Fluxo de caixa: projetado (a vencer) vs realizado (baixas).
     * Granularidade: semana — agrupa por week('vencimento') e week('data_baixa').
     */
    private function montarFluxo(int $businessId, array $filters): array
    {
        $de = $filters['data_de'];
        $ate = $filters['data_ate'];

        // Lista de semanas entre de..ate (label = "DD/MM" do segundo-feira)
        $semanas = [];
        $cur = Carbon::parse($de)->startOfWeek();
        $end = Carbon::parse($ate)->endOfWeek();
        // Passou de um ano, "05/01" existe duas vezes: o rótulo leva o ano.
        $rotulo = $cur->diffInWeeks($end) > 53 ? 'd/m/y' : 'd/m';
        $guard = 0;
        while ($cur->lte($end) && $guard < self::MAX_SEMANAS) {
            $semanas[$cur->toDateString()] = [
                'semana_inicio' => $cur->toDateString(),
                'semana_label'  => $cur->format($rotulo),
                'projetado_receber' => 0.0,
                'projetado_pagar'   => 0.0,
                'realizado_receber' => 0.0,
                'realizado_pagar'   => 0.0,
            ];
            $cur->addWeek();
            $guard++;
        }

        // Projetado: titulos abertos/parciais com vencimento dentro do range
        $proj = Titulo::query()
            ->where('business_id', $businessId)
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereBetween('vencimento', [$de, $ate])
            ->get(['tipo', 'vencimento', 'valor_aberto']);

        foreach ($proj as $t) {
            $weekKey = $t->vencimento->copy()->startOfWeek()->toDateString();
            if (! isset($semanas[$weekKey])) {
                continue;
            }
            $field = $t->tipo === 'receber' ? 'projetado_receber' : 'projetado_pagar';
            $semanas[$weekKey][$field] += (float) $t->valor_aberto;
        }

        // Realizado: baixas que valem no range (sem o estorno e sem a estornada), pelo tipo do titulo
        $real = TituloBaixa::semEstornadas(TituloBaixa::query())
            ->join('fin_titulos', 'fin_titulo_baixas.titulo_id', '=', 'fin_titulos.id')
            ->where('fin_titulo_baixas.business_id', $businessId)
            ->whereBetween('fin_titulo_baixas.data_baixa', [$de, $ate])
            // A perda quita sem dinheiro: não é realizado (a compensação segue como antes).
            ->where(fn ($q) => SoDinheiro::recebidas($q, $businessId, 'fin_titulo_baixas.meio_pagamento'))
            ->select(
                'fin_titulos.tipo as tipo',
                'fin_titulo_baixas.data_baixa as data_baixa',
                'fin_titulo_baixas.valor_baixa as valor_baixa'
            )
            ->get();

        foreach ($real as $b) {
            $data = Carbon::parse($b->data_baixa);
            $weekKey = $data->copy()->startOfWeek()->toDateString();
            if (! isset($semanas[$weekKey])) {
                continue;
            }
            $field = $b->tipo === 'receber' ? 'realizado_receber' : 'realizado_pagar';
            $semanas[$weekKey][$field] += (float) $b->valor_baixa;
        }

        foreach (SoDinheiro::despesasPorDia($businessId, $de, $ate) as $dia => $valor) { // US-FIN-104
            $weekKey = Carbon::parse($dia)->startOfWeek()->toDateString();
            if (isset($semanas[$weekKey])) {
                $semanas[$weekKey]['realizado_pagar'] += $valor;
            }
        }

        $linhas = array_values($semanas);

        $totais = array_reduce($linhas, function ($acc, $s) {
            $acc['projetado_receber'] += $s['projetado_receber'];
            $acc['projetado_pagar']   += $s['projetado_pagar'];
            $acc['realizado_receber'] += $s['realizado_receber'];
            $acc['realizado_pagar']   += $s['realizado_pagar'];
            return $acc;
        }, ['projetado_receber' => 0.0, 'projetado_pagar' => 0.0, 'realizado_receber' => 0.0, 'realizado_pagar' => 0.0]);

        $totais['saldo_projetado'] = $totais['projetado_receber'] - $totais['projetado_pagar'];
        $totais['saldo_realizado'] = $totais['realizado_receber'] - $totais['realizado_pagar'];

        return [
            'semanas' => $linhas,
            'totais'  => $totais,
        ];
    }

    // ───────────────────── Resumo ─────────────────────

    private function montarResumo(int $businessId, array $filters): array
    {
        $hoje = now()->toDateString();
        $de = $filters['data_de'];
        $ate = $filters['data_ate'];

        $receber = Titulo::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial']);

        $pagar = Titulo::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'pagar')
            ->whereIn('status', ['aberto', 'parcial']);

        $vencidosReceber = (clone $receber)->where('vencimento', '<', $hoje);
        $vencidosPagar = (clone $pagar)->where('vencimento', '<', $hoje);

        $recebidoPeriodo = SoDinheiro::recebidas(TituloBaixa::semEstornadas(TituloBaixa::query())
            ->where('business_id', $businessId)
            ->whereBetween('data_baixa', [$de, $ate])
            ->whereHas('titulo', fn ($q) => $q->where('tipo', 'receber')), $businessId);

        $pagoPeriodo = SoDinheiro::recebidas(TituloBaixa::semEstornadas(TituloBaixa::query())
            ->where('business_id', $businessId)
            ->whereBetween('data_baixa', [$de, $ate])
            ->whereHas('titulo', fn ($q) => $q->where('tipo', 'pagar')), $businessId);

        $totReceberAberto = (float) (clone $receber)->sum('valor_aberto');
        $totPagarAberto = (float) (clone $pagar)->sum('valor_aberto');
        // Eliana [E] 2026-06-07: RECEBIDO/PAGO mostram valor REAL pago
        // (valor_baixa + juros + multa - desconto) — paridade WR Comercial.
        $totRecebidoPeriodo = (float) (clone $recebidoPeriodo)
            ->selectRaw('COALESCE(SUM(valor_baixa + juros + multa - desconto), 0) as total')
            ->value('total');
        $totPagoPeriodo = (float) (clone $pagoPeriodo)
            ->selectRaw('COALESCE(SUM(valor_baixa + juros + multa - desconto), 0) as total')
            ->value('total');
        $emDespesas = SoDinheiro::despesasPagas($businessId, $de, $ate); // US-FIN-104
        $totPagoPeriodo += $emDespesas['valor'];

        return [
            'periodo' => [
                'de'  => $de,
                'ate' => $ate,
            ],
            'a_receber' => [
                'valor'         => $totReceberAberto,
                'qtd'           => (clone $receber)->count(),
                'vencidos_qtd'  => (clone $vencidosReceber)->count(),
                'vencidos_valor'=> (float) (clone $vencidosReceber)->sum('valor_aberto'),
            ],
            'a_pagar' => [
                'valor'         => $totPagarAberto,
                'qtd'           => (clone $pagar)->count(),
                'vencidos_qtd'  => (clone $vencidosPagar)->count(),
                'vencidos_valor'=> (float) (clone $vencidosPagar)->sum('valor_aberto'),
            ],
            'recebido_periodo' => [
                'valor' => $totRecebidoPeriodo,
                'qtd'   => (clone $recebidoPeriodo)->count(),
            ],
            'pago_periodo' => [
                'valor' => $totPagoPeriodo,
                'qtd'   => (clone $pagoPeriodo)->count() + $emDespesas['qtd'],
            ],
            'saldo_aberto'    => $totReceberAberto - $totPagarAberto,
            'saldo_periodo'   => $totRecebidoPeriodo - $totPagoPeriodo,
        ];
    }

    // ───────────────────── CSV writers ─────────────────────
    // csvDre() removido 2026-05-20 (PR D wave reaplicação canon). Export DRE
    // agora vive em DreController::exportCsv (`/financeiro/dre/export-csv`).

    private function csvFluxo($out, int $businessId, array $filters): void
    {
        $fluxo = $this->montarFluxo($businessId, $filters);

        $this->linhaCsv($out, ['Fluxo de Caixa — ' . $filters['data_de'] . ' a ' . $filters['data_ate']]);
        $this->linhaCsv($out, []);
        $this->linhaCsv($out, ['Semana', 'Projetado Receber', 'Projetado Pagar', 'Realizado Receber', 'Realizado Pagar']);
        foreach ($fluxo['semanas'] as $s) {
            $this->linhaCsv($out, [
                $s['semana_inicio'],
                $this->numeroCsv($s['projetado_receber']),
                $this->numeroCsv($s['projetado_pagar']),
                $this->numeroCsv($s['realizado_receber']),
                $this->numeroCsv($s['realizado_pagar']),
            ]);
        }
        $t = $fluxo['totais'];
        $this->linhaCsv($out, ['TOTAL', $this->numeroCsv($t['projetado_receber']), $this->numeroCsv($t['projetado_pagar']),
            $this->numeroCsv($t['realizado_receber']), $this->numeroCsv($t['realizado_pagar'])]);
    }

    /** Ponto e vírgula entre as colunas, como a exportação da Visão unificada: é o que o Excel em português abre em colunas. */
    private function linhaCsv($out, array $campos): void
    {
        fputcsv($out, $campos, ';', '"', '\\');
    }

    /** Vírgula decimal e sem milhar: é assim que a planilha em português lê como número. */
    private function numeroCsv(float $valor): string
    {
        return number_format($valor, 2, ',', '');
    }

    private function csvResumo($out, int $businessId, array $filters): void
    {
        $r = $this->montarResumo($businessId, $filters);

        $this->linhaCsv($out, ['Resumo do Período — ' . $r['periodo']['de'] . ' a ' . $r['periodo']['ate']]);
        $this->linhaCsv($out, []);
        $this->linhaCsv($out, ['Indicador', 'Quantidade', 'Valor']);
        $this->linhaCsv($out, ['A receber (aberto)',     $r['a_receber']['qtd'], $this->numeroCsv($r['a_receber']['valor'])]);
        $this->linhaCsv($out, ['  vencidos',              $r['a_receber']['vencidos_qtd'], $this->numeroCsv($r['a_receber']['vencidos_valor'])]);
        $this->linhaCsv($out, ['A pagar (aberto)',       $r['a_pagar']['qtd'], $this->numeroCsv($r['a_pagar']['valor'])]);
        $this->linhaCsv($out, ['  vencidos',              $r['a_pagar']['vencidos_qtd'], $this->numeroCsv($r['a_pagar']['vencidos_valor'])]);
        $this->linhaCsv($out, ['Recebido no período',    $r['recebido_periodo']['qtd'], $this->numeroCsv($r['recebido_periodo']['valor'])]);
        $this->linhaCsv($out, ['Pago no período',        $r['pago_periodo']['qtd'], $this->numeroCsv($r['pago_periodo']['valor'])]);
        $this->linhaCsv($out, ['Saldo em aberto',        '', $this->numeroCsv($r['saldo_aberto'])]);
        $this->linhaCsv($out, ['Saldo do período',       '', $this->numeroCsv($r['saldo_periodo'])]);
    }
}
