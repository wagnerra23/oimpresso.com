<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Util\OtelHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * FluxoRealizadoService — visão histórica do fluxo de caixa realizado.
 *
 * Agrega `fin_titulo_baixas` por YYYY-MM nos últimos N meses:
 *   - entradas = SUM(valor_baixa) WHERE titulo.tipo = 'receber'
 *   - saidas   = SUM(valor_baixa) WHERE titulo.tipo = 'pagar'
 *   - saldo    = entradas - saidas
 *
 * Origem: Fase 3 deprecação legacy — absorve Cash Flow legacy do core
 * UltimatePOS (`/account/cash-flow` → `AccountController::cashFlow()`),
 * já redirecionado pra `/financeiro/fluxo` via PR #1283 (Fase 2).
 *
 * Read-only, sem mutação. Sem schema novo.
 *
 * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL):
 *   - business_id explícito em TODAS queries (defesa em profundidade)
 *   - TituloBaixa usa BusinessScope global scope; ainda assim explicitamos
 *   - Estornos ignorados (estorno_de_id IS NULL) — preserva ledger style; a baixa estornada
 *     sai junto (2026-12-09), senão o valor desfeito continuava no realizado
 *   - Baixa por compensação fica de fora (2026-12-09): não entrou nem saiu dinheiro
 *
 * Decisões Fase 3 (Wagner aprovou 2026-05-21):
 *   - Janela = 12 meses (hardcode F3; opt-in via ?meses=N range 1..36)
 *   - Granularidade = mês (não diário; Realizado é visão histórica/contábil)
 *   - Ignora estornos (consistente com FluxoCaixaService)
 *   - Inclui mês atual (mes corrente acumula até hoje)
 */
class FluxoRealizadoService
{
    /** Meio de baixa que não movimenta caixa: o encontro de contas (compensação). */
    public const MEIO_SEM_CAIXA = 'compensacao';

    /**
     * Busca movimentações realizadas agrupadas por mês.
     *
     * @return array{
     *   meta: array{
     *     meses_janela: int,
     *     primeiro_mes: string,
     *     ultimo_mes: string,
     *     business_id: int
     *   },
     *   totais: array{
     *     entradas: float,
     *     saidas: float,
     *     saldo: float,
     *     qtd_baixas: int
     *   },
     *   meses: array<int, array{
     *     mes: string,
     *     mes_label: string,
     *     ano: int,
     *     entradas: float,
     *     saidas: float,
     *     saldo: float,
     *     qtd_baixas: int,
     *     is_current: bool
     *   }>
     * }
     */
    public function buscar(int $businessId, int $meses = 12): array
    {
        return OtelHelper::spanBiz('financeiro.fluxo_realizado.buscar', function () use ($businessId, $meses): array {
            return $this->buscarInternal($businessId, $meses);
        }, [
            'business_id' => $businessId,
            'meses' => $meses,
        ]);
    }

    private function buscarInternal(int $businessId, int $meses): array
    {
        $hoje = CarbonImmutable::today();
        $inicio = $hoje->startOfMonth()->subMonths($meses - 1);
        $fim = $hoje->endOfMonth();

        // ───────────────────── Query agregada por mês × tipo ─────────────────────
        // JOIN baixa → titulo (pra ler tipo receber/pagar) com filtro business_id
        // duplicado em ambas tabelas (defesa em profundidade).
        // GROUP BY YEAR(data_baixa), MONTH(data_baixa), titulo.tipo.
        //
        // Estornos (estorno_de_id IS NOT NULL) ficam de fora — consistente com
        // FluxoCaixaService.projetar() histórico.
        // SEM ALIAS na tabela do proprio model -- e isto NAO e estilo, e o conserto de
        // um 500 em producao. O BusinessScopeImpl (Tier 0, ADR 0093) aplica
        // `$model->getTable() . '.business_id'`, ou seja, o nome REAL da tabela. Com
        // `->from('fin_titulo_baixas as b')` o MySQL nao resolve esse nome e a query
        // inteira morre com SQLSTATE 42S22 (Unknown column
        // 'fin_titulo_baixas.business_id' in 'WHERE') -- a aba Realizado do Fluxo de
        // Caixa devolvia HTTP 500. O alias do JOIN (`t`) pode ficar: a tabela do join
        // nao recebe o scope deste model.
        //
        // O filtro Tier 0 continua DUPLO, como o comentario acima ja prometia (defesa
        // em profundidade): explicito nas duas tabelas + o global scope, que agora
        // consegue casar o nome.
        $rows = TituloBaixa::query()
            ->join('fin_titulos as t', function ($join) use ($businessId) {
                $join->on('t.id', '=', 'fin_titulo_baixas.titulo_id')
                     ->where('t.business_id', '=', $businessId);
            })
            ->where('fin_titulo_baixas.business_id', $businessId)
            ->whereBetween('fin_titulo_baixas.data_baixa', [$inicio->toDateString(), $fim->toDateString()])
            ->whereNull('fin_titulo_baixas.estorno_de_id')
            // 2026-12-09 (Devolução onda 4): baixa estornada também sai — antes só o estorno saía e
            // a baixa original seguia contando, então desfazer um agrupamento não tirava o valor.
            // Some da conta junto com o seu estorno: nenhum dos dois é dinheiro que ficou.
            ->whereNotExists(function ($q) use ($businessId) {
                $q->select(DB::raw(1))
                  ->from('fin_titulo_baixas as e')
                  ->whereColumn('e.estorno_de_id', 'fin_titulo_baixas.id')
                  ->where('e.business_id', $businessId);
            })
            // Compensação (agrupamento, abatimento da devolução) é encontro de contas, sem dinheiro.
            ->where(function ($q) {
                $q->whereNull('fin_titulo_baixas.meio_pagamento')
                  ->orWhere('fin_titulo_baixas.meio_pagamento', '!=', self::MEIO_SEM_CAIXA);
            })
            ->whereNull('t.deleted_at')
            ->select([
                DB::raw('YEAR(fin_titulo_baixas.data_baixa) as ano'),
                DB::raw('MONTH(fin_titulo_baixas.data_baixa) as mes_num'),
                't.tipo as tipo',
                DB::raw('SUM(fin_titulo_baixas.valor_baixa) as total'),
                DB::raw('COUNT(*) as qtd'),
            ])
            ->groupBy('ano', 'mes_num', 't.tipo')
            ->orderBy('ano')
            ->orderBy('mes_num')
            ->get();

        // ─────────────────── Indexa rows por chave 'YYYY-MM' ───────────────────
        $idx = [];
        foreach ($rows as $row) {
            $key = sprintf('%04d-%02d', (int) $row->ano, (int) $row->mes_num);
            if (! isset($idx[$key])) {
                $idx[$key] = ['entradas' => 0.0, 'saidas' => 0.0, 'qtd' => 0];
            }
            $valor = (float) $row->total;
            $qtd = (int) $row->qtd;
            if ($row->tipo === 'receber') {
                $idx[$key]['entradas'] += $valor;
            } else {
                $idx[$key]['saidas'] += $valor;
            }
            $idx[$key]['qtd'] += $qtd;
        }

        // ─────────────────── Materializa janela completa (zera meses vazios) ───────────────────
        $mesesArray = [];
        $totaisEntradas = 0.0;
        $totaisSaidas = 0.0;
        $totaisQtd = 0;

        for ($m = $inicio; $m->lte($fim); $m = $m->addMonth()) {
            $key = $m->format('Y-m');
            $entry = $idx[$key] ?? ['entradas' => 0.0, 'saidas' => 0.0, 'qtd' => 0];
            $entradas = round((float) $entry['entradas'], 2);
            $saidas = round((float) $entry['saidas'], 2);
            $saldo = round($entradas - $saidas, 2);
            $qtdBaixas = (int) $entry['qtd'];

            $mesesArray[] = [
                'mes' => $key,
                'mes_label' => $m->locale('pt_BR')->isoFormat('MMM/YY'),
                'ano' => (int) $m->year,
                'entradas' => $entradas,
                'saidas' => $saidas,
                'saldo' => $saldo,
                'qtd_baixas' => $qtdBaixas,
                'is_current' => $m->isSameMonth($hoje),
            ];

            $totaisEntradas += $entradas;
            $totaisSaidas += $saidas;
            $totaisQtd += $qtdBaixas;
        }

        return [
            'meta' => [
                'meses_janela' => $meses,
                'primeiro_mes' => $inicio->format('Y-m'),
                'ultimo_mes' => $fim->format('Y-m'),
                'business_id' => $businessId,
            ],
            'totais' => [
                'entradas' => round($totaisEntradas, 2),
                'saidas' => round($totaisSaidas, 2),
                'saldo' => round($totaisEntradas - $totaisSaidas, 2),
                'qtd_baixas' => $totaisQtd,
            ],
            'meses' => $mesesArray,
        ];
    }

    /**
     * Recebido (tipo receber) ou pago (tipo pagar) num período, pela MESMA seleção de baixas da aba
     * Realizado do Fluxo de Caixa (`buscarInternal`, acima). É a candidata a regra única do
     * "recebido/pago no período" que [W] aprovou PREPARAR em 2026-12-10 — nenhuma tela usa este
     * método ainda: trocar o cálculo de uma tela é mudança de VALOR exibido e só acontece depois do
     * antes → depois (`financeiro:simular-regra-recebido`) e da aprovação humana.
     *
     * Por que mora aqui e não num service novo: este é o dono da regra (constante MEIO_SEM_CAIXA, o
     * par baixa estornada + estorno, título deletado). Um service paralelo seria a segunda cópia da
     * regra que esta unificação existe para acabar. `buscarInternal` NÃO foi reescrito para usar
     * `baixasRealizadas()` neste passo, de propósito: a tela não muda de comportamento enquanto [W]
     * não aprova, e a igualdade mês a mês entre os dois caminhos é provada por teste
     * (BaixasRealizadasRegraUnicaTest) — no PR que aplicar a regra, os dois passam a ser um só.
     *
     * A decomposição sai da MESMA seleção: `principal` = SUM(valor_baixa) é o número do Realizado;
     * `total_com_encargos` = principal + juros + multa − desconto é o que as telas que mostram o
     * "valor real pago" (paridade WR Comercial, Eliana 2026-06-07) continuariam podendo mostrar.
     *
     * `$excluirCancelados`: a regra do Realizado hoje tira só o título DELETADO (deleted_at), não o
     * de status `cancelado`. O parâmetro existe só para a simulação mostrar as duas leituras; o
     * padrão (false) é a regra como ela está em produção.
     *
     * Multi-tenant Tier 0: business_id explícito nas duas tabelas e no estorno (roda fora de sessão).
     *
     * @param  'receber'|'pagar'  $tipo
     * @return array{tipo: string, inicio: string, fim: string, qtd: int, principal: float, juros: float,
     *               multa: float, desconto: float, total_com_encargos: float}
     */
    public function realizadoNoPeriodo(int $businessId, string $inicio, string $fim, string $tipo, bool $excluirCancelados = false): array
    {
        if (! in_array($tipo, ['receber', 'pagar'], true)) {
            throw new \InvalidArgumentException("tipo deve ser receber ou pagar, veio {$tipo}");
        }

        $q = $this->baixasRealizadas($businessId, $inicio, $fim)->where('t.tipo', $tipo);
        if ($excluirCancelados) {
            $q->where('t.status', '!=', 'cancelado');
        }

        $agg = $q->selectRaw(
            'COUNT(*) as qtd, COALESCE(SUM(fin_titulo_baixas.valor_baixa), 0) as principal, '
            .'COALESCE(SUM(fin_titulo_baixas.juros), 0) as juros, COALESCE(SUM(fin_titulo_baixas.multa), 0) as multa, '
            .'COALESCE(SUM(fin_titulo_baixas.desconto), 0) as desconto'
        )->toBase()->first();

        $principal = (float) ($agg->principal ?? 0);
        $juros = (float) ($agg->juros ?? 0);
        $multa = (float) ($agg->multa ?? 0);
        $desconto = (float) ($agg->desconto ?? 0);

        return [
            'tipo' => $tipo,
            'inicio' => $inicio,
            'fim' => $fim,
            'qtd' => (int) ($agg->qtd ?? 0),
            'principal' => round($principal, 2),
            'juros' => round($juros, 2),
            'multa' => round($multa, 2),
            'desconto' => round($desconto, 2),
            'total_com_encargos' => round($principal + $juros + $multa - $desconto, 2),
        ];
    }

    /**
     * A seleção de baixas do Realizado, sem agregação — mesmos filtros de `buscarInternal`
     * (linhas 107-129): data_baixa no período, sem a linha do estorno, sem a baixa que foi
     * estornada, sem compensação, sem título deletado. Sem alias na tabela do model pelo mesmo
     * motivo do 500 documentado em `buscarInternal`.
     */
    private function baixasRealizadas(int $businessId, string $inicio, string $fim): \Illuminate\Database\Eloquent\Builder
    {
        return TituloBaixa::query()
            ->join('fin_titulos as t', function ($join) use ($businessId) {
                $join->on('t.id', '=', 'fin_titulo_baixas.titulo_id')
                     ->where('t.business_id', '=', $businessId);
            })
            ->where('fin_titulo_baixas.business_id', $businessId)
            ->whereBetween('fin_titulo_baixas.data_baixa', [$inicio, $fim])
            ->whereNull('fin_titulo_baixas.estorno_de_id')
            ->whereNotExists(function ($q) use ($businessId) {
                $q->select(DB::raw(1))
                  ->from('fin_titulo_baixas as e')
                  ->whereColumn('e.estorno_de_id', 'fin_titulo_baixas.id')
                  ->where('e.business_id', $businessId);
            })
            ->where(function ($q) {
                $q->whereNull('fin_titulo_baixas.meio_pagamento')
                  ->orWhere('fin_titulo_baixas.meio_pagamento', '!=', self::MEIO_SEM_CAIXA);
            })
            ->whereNull('t.deleted_at');
    }
}
