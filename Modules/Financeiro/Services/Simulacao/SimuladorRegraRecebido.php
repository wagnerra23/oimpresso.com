<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Simulacao;

use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\FluxoRealizadoService;
use Modules\Financeiro\Services\Recursos\MesDoRecebido;

/**
 * Antes → depois do "recebido/pago no período" (preparação aprovada por [W] em 2026-12-10).
 * SÓ LEITURA: só SELECT. Nada é gravado — nem cache, nem log em tabela.
 *
 * Hoje o mesmo número sai de jeitos diferentes conforme a tela. Este simulador REPLICA cada um
 * (num lugar só, com arquivo:linha de origem, no main f425abeab4) e põe ao lado o valor da regra
 * única (`FluxoRealizadoService::realizadoNoPeriodo`, a regra da aba Realizado do Fluxo de Caixa):
 *
 *   B  Relatórios › Fluxo semanal   RelatoriosController.php:164-183 (montarFluxo, realizado)
 *   C  Relatórios › Resumo          RelatoriosController.php:226-247 (montarResumo)
 *   D  Unificada › cartões          UnificadoController.php:1673-1726 (kpisCore), por data_campo
 *   E  Impostos › base do DAS       ImpostosController.php:223-230 (receitaRecebidaMes), só receber
 *
 * As réplicas NÃO chamam os controllers (são privados e leem sessão); copiam as consultas. A
 * fidelidade é provada por teste (RegraRecebidoFidelidadeTest): mesmo cenário, réplica = prop que
 * o controller devolve. Se um controller mudar, o teste quebra e a réplica tem de acompanhar.
 */
class SimuladorRegraRecebido
{
    public function __construct(private FluxoRealizadoService $realizado) {}

    /**
     * B — RelatoriosController.php:164-183. JOIN cru em fin_titulos (sem filtro de deleted_at nem
     * de status), tira a linha do estorno e a baixa que foi estornada (2026-12-24); soma valor_baixa. A
     * tela agrupa por semana dentro de [de, ate]; toda baixa do intervalo cai numa semana, então o total
     * do intervalo é a soma abaixo.
     *
     * @return array{valor: float, qtd: int}
     */
    public function calculoB(int $businessId, string $inicio, string $fim, string $tipo): array
    {
        $rows = TituloBaixa::semEstornadas(TituloBaixa::query())
            ->join('fin_titulos', 'fin_titulo_baixas.titulo_id', '=', 'fin_titulos.id')
            ->where('fin_titulo_baixas.business_id', $businessId)
            ->whereBetween('fin_titulo_baixas.data_baixa', [$inicio, $fim])
            ->select('fin_titulos.tipo as tipo', 'fin_titulo_baixas.valor_baixa as valor_baixa')
            ->get();

        // A tela manda tudo que não é 'receber' para "pagar" (RelatoriosController.php:179).
        $doTipo = $rows->filter(fn ($b) => ($b->getAttribute('tipo') === 'receber') === ($tipo === 'receber'));

        return [
            'valor' => round((float) $doTipo->sum(fn ($b) => (float) $b->valor_baixa), 2),
            'qtd' => $doTipo->count(),
        ];
    }

    /**
     * C — RelatoriosController.php:226-247. Tira a linha do estorno e a estornada; título pelo whereHas (o
     * SoftDeletes do Titulo tira o deletado, o cancelado fica); valor_baixa + juros + multa − desconto.
     *
     * @return array{valor: float, qtd: int}
     */
    public function calculoC(int $businessId, string $inicio, string $fim, string $tipo): array
    {
        $q = TituloBaixa::semEstornadas(TituloBaixa::query())
            ->where('business_id', $businessId)
            ->whereBetween('data_baixa', [$inicio, $fim])
            ->whereHas('titulo', fn ($t) => $t->where('tipo', $tipo));

        return [
            'valor' => round((float) (clone $q)
                ->selectRaw('COALESCE(SUM(valor_baixa + juros + multa - desconto), 0) as total')
                ->value('total'), 2),
            'qtd' => (clone $q)->count(),
        ];
    }

    /**
     * D — UnificadoController.php:1693-1726 (kpisCore, card Recebido/Pago). Tira a linha do estorno,
     * a baixa que foi estornada (UC-FUNI-25, 2026-12-22) e o título cancelado (status); o deletado sai pelo SoftDeletes do whereHas. Com
     * data_campo='pagamento' filtra data_baixa; com 'vencimento' (o padrão da tela) a baixa entra se
     * o VENCIMENTO do título cai no período, qualquer que seja a data da baixa
     * (aplicarFiltroData, UnificadoController.php:1582-1590).
     *
     * @param  'vencimento'|'pagamento'  $campo
     * @return array{valor: float, qtd: int}
     */
    public function calculoD(int $businessId, string $inicio, string $fim, string $tipo, string $campo): array
    {
        $q = TituloBaixa::semEstornadas(TituloBaixa::where('business_id', $businessId));
        if ($campo === 'pagamento') {
            $q->whereBetween('data_baixa', [$inicio, $fim])
              ->whereHas('titulo', fn ($t) => $t->where('tipo', $tipo)->where('status', '!=', 'cancelado'));
        } else {
            $q->whereHas('titulo', fn ($t) => $t->where('tipo', $tipo)->where('status', '!=', 'cancelado'));
            MesDoRecebido::filtrar($q, MesDoRecebido::mudaram($businessId), $inicio, $fim, fn ($t) => $t->whereBetween('vencimento', [$inicio, $fim]));
        }

        $agg = $q->selectRaw('COALESCE(SUM(valor_baixa + juros + multa - desconto), 0) as total, COUNT(*) as qtd')->first();

        return ['valor' => round((float) ($agg->total ?? 0), 2), 'qtd' => (int) ($agg->qtd ?? 0)];
    }

    /**
     * E — ImpostosController.php:223-230 (receita recebida, base do DAS). Só existe para receber;
     * mesma seleção do D com data_campo='pagamento'.
     *
     * @return array{valor: float, qtd: int}
     */
    public function calculoE(int $businessId, string $inicio, string $fim): array
    {
        $q = TituloBaixa::semEstornadas(TituloBaixa::where('business_id', $businessId))
            ->whereBetween('data_baixa', [$inicio, $fim])
            ->whereHas('titulo', fn ($t) => $t->where('tipo', 'receber')->where('status', '!=', 'cancelado'));

        return [
            'valor' => round((float) (clone $q)->selectRaw('COALESCE(SUM(valor_baixa + juros + multa - desconto), 0) as total')->value('total'), 2),
            'qtd' => (clone $q)->count(),
        ];
    }

    /**
     * Por que os números diferem: as baixas do período (por data_baixa) que cada regra trata de
     * jeito diferente. As categorias podem se sobrepor (uma baixa de compensação de título
     * cancelado conta nas duas). Valores em valor_baixa, exceto encargos.
     *
     * @return array<string, array{qtd: int, valor: float}>
     */
    public function decomposicao(int $businessId, string $inicio, string $fim, string $tipo): array
    {
        $base = DB::table('fin_titulo_baixas as b')
            ->join('fin_titulos as t', function ($j) use ($businessId) {
                $j->on('t.id', '=', 'b.titulo_id')->where('t.business_id', '=', $businessId);
            })
            ->where('b.business_id', $businessId)
            ->where('t.tipo', $tipo)
            ->whereBetween('b.data_baixa', [$inicio, $fim]);

        $temEstorno = function ($q) use ($businessId) {
            $q->select(DB::raw(1))->from('fin_titulo_baixas as e')
              ->whereColumn('e.estorno_de_id', 'b.id')->where('e.business_id', $businessId);
        };
        $conta = function ($q): array {
            $r = $q->selectRaw('COUNT(*) as qtd, COALESCE(SUM(b.valor_baixa), 0) as valor')->first();

            return ['qtd' => (int) ($r->qtd ?? 0), 'valor' => round((float) ($r->valor ?? 0), 2)];
        };
        $lancadas = fn () => (clone $base)->whereNull('b.estorno_de_id');

        $sel = $this->realizado->realizadoNoPeriodo($businessId, $inicio, $fim, $tipo);

        return [
            'linhas_de_estorno' => $conta((clone $base)->whereNotNull('b.estorno_de_id')),
            'baixas_estornadas' => $conta($lancadas()->whereExists($temEstorno)),
            'compensacao' => $conta($lancadas()->where('b.meio_pagamento', FluxoRealizadoService::MEIO_SEM_CAIXA)),
            'titulo_deletado' => $conta($lancadas()->whereNotNull('t.deleted_at')),
            'titulo_cancelado' => $conta($lancadas()->whereNull('t.deleted_at')->where('t.status', 'cancelado')),
            'cancelado_na_regra_unica' => $conta($lancadas()->whereNull('t.deleted_at')->where('t.status', 'cancelado')
                ->whereNotExists($temEstorno)
                ->where(fn ($q) => TituloBaixa::somenteComCaixa($q, 'b.meio_pagamento'))),
            'encargos_na_regra_unica' => [
                'qtd' => $sel['qtd'],
                'valor' => round($sel['juros'] + $sel['multa'] - $sel['desconto'], 2),
                'juros' => $sel['juros'],
                'multa' => $sel['multa'],
                'desconto' => $sel['desconto'],
            ],
        ];
    }

    /**
     * Uma linha do antes → depois para um tipo e um período.
     *
     * @return array<string, mixed>
     */
    public function simular(int $businessId, string $inicio, string $fim, string $tipo): array
    {
        $regra = $this->realizado->realizadoNoPeriodo($businessId, $inicio, $fim, $tipo);
        $semCancelados = $this->realizado->realizadoNoPeriodo($businessId, $inicio, $fim, $tipo, true);

        return [
            'tipo' => $tipo,
            'inicio' => $inicio,
            'fim' => $fim,
            'regra' => $regra,
            'regra_sem_cancelados' => $semCancelados,
            'atuais' => [
                'B' => $this->calculoB($businessId, $inicio, $fim, $tipo),
                'C' => $this->calculoC($businessId, $inicio, $fim, $tipo),
                'D_vencimento' => $this->calculoD($businessId, $inicio, $fim, $tipo, 'vencimento'),
                'D_pagamento' => $this->calculoD($businessId, $inicio, $fim, $tipo, 'pagamento'),
                'E' => $tipo === 'receber' ? $this->calculoE($businessId, $inicio, $fim) : null,
            ],
            'decomposicao' => $this->decomposicao($businessId, $inicio, $fim, $tipo),
        ];
    }
}
