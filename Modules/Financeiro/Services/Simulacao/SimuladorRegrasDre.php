<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Simulacao;

use App\Transaction;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\DreService;
use Modules\Financeiro\Services\RegrasDreDaEmpresa;
use Throwable;

/**
 * ADR 0482 · D-G6 — simulação, por empresa e mês, do efeito das regras D4, D2 e D3 no resultado
 * operacional da DRE. SÓ LEITURA: só SELECT; nada é gravado, nenhuma conta é criada.
 *
 * Cenários CUMULATIVOS, na ordem em que as ondas ligam (cada um inclui os anteriores):
 *   hoje      a DRE de agora, recalculada aqui com os mesmos títulos que o DreService lê
 *   +D4       título sem plano de contas cai na conta "a classificar" (receber → 3.1.01.999 receita,
 *             pagar → 5.1.99.999 despesa), como o BackfillPlanoContaCommand já faz no domingo
 *   +D2       venda e compra PAGAS voltam como título quitado: (a) título cancelado cuja operação não
 *             foi desfeita; (b) operação paga que nunca ganhou título
 *   +D3       o título de fechamento de caixa (origem=caixa) sai da receita
 *
 * D2 sozinha não muda nada: título cancelado não recebe plano no backfill, então sem D4 ele ficaria
 * fora de qualquer jeito. Por isso a ordem.
 *
 * A conta da DRE NÃO é copiada: cada cenário é um conjunto de títulos passado a
 * DreService::resultadoOperacionalDe(), a mesma regra da tela. Controle: o cenário "hoje" é comparado
 * com DreService::montar() do mês; se divergir, o mês sai marcado como não confiável (a simulação está
 * lendo outros títulos). Falha ao medir DRE oficial ou Lucro e Prejuízo sai null ("não medido"), nunca 0.
 *
 * Tier 0: $businessId explícito em toda consulta. A chamada a DreService::montar() precisa da empresa
 * no contexto (ContextoEmpresa::comEmpresa), que o comando define.
 */
final class SimuladorRegrasDre
{
    public const PLANO_PADRAO = [
        'receber' => ['codigo' => '3.1.01.999', 'tipo' => 'receita'],
        'pagar' => ['codigo' => '5.1.99.999', 'tipo' => 'despesa'],
    ];

    public const MAX_MESES = 36;

    /**
     * Status da tabela `transactions` (core), não do título do Financeiro: venda efetivada e compra
     * recebida. Em constante para o guarda de domínio do Financeiro não ler como status de título.
     */
    private const VENDA_FINAL = 'final';

    private const COMPRA_RECEBIDA = 'received';

    public function __construct(
        private readonly DreService $dre,
        private readonly TransactionUtil $transactionUtil,
    ) {}

    /**
     * @return list<array{mes: string, dre_oficial: ?float, hoje: float, d4: float, d2: float, d3: float,
     *   confere: bool, lucro_prejuizo: ?float, contagem: array{sem_plano: int, pago_cancelado: int, pago_sem_titulo: int, caixa: int}}>
     */
    public function simular(int $businessId, string $de, string $ate): array
    {
        return array_map(fn (string $mes) => $this->simularMes($businessId, $mes), self::meses($de, $ate));
    }

    /** @return array<string, mixed> */
    public function simularMes(int $businessId, string $mes): array
    {
        $contagem = ['sem_plano' => 0, 'pago_cancelado' => 0, 'pago_sem_titulo' => 0, 'caixa' => 0];
        $hoje = [];
        $d4 = [];
        $caixa = [];

        foreach ($this->titulosDoMes($businessId, $mes) as $t) {
            $hoje[] = self::linha($t->tipo, (float) $t->valor_total, $t);
            if ($t->plano_conta_id === null) {
                $contagem['sem_plano']++;
            }
            $comPadrao = self::linha($t->tipo, (float) $t->valor_total, $t->plano_conta_id === null ? null : $t);
            $d4[] = $comPadrao;
            if ($t->origem === 'caixa') {
                $contagem['caixa']++;
                $caixa[] = $comPadrao;
            }
        }

        // Empresa com a D9 ligada (o padrão): a DRE oficial já abate o ICMS-ST, então os cenários também abatem.
        if (RegrasDreDaEmpresa::ativa($businessId, 'd9')) {
            foreach ($this->dre->icmsStNaReceita($businessId, [$mes]) as $st) {
                $hoje[] = $st;
                $d4[] = $st;
            }
        }

        $d2Extra = [];
        foreach ($this->pagosCancelados($businessId, $mes) as $t) {
            $contagem['pago_cancelado']++;
            $d2Extra[] = self::linha($t->tipo, (float) $t->valor_total, $t->plano_conta_id === null ? null : $t);
        }
        foreach ($this->pagosSemTitulo($businessId, $mes) as $tx) {
            $contagem['pago_sem_titulo']++;
            $d2Extra[] = self::linha($tx->type === 'sell' ? 'receber' : 'pagar', (float) $tx->final_total, null);
        }

        $vHoje = $this->resultado($hoje);
        $vD4 = $this->resultado($d4);
        $vD2 = $this->resultado([...$d4, ...$d2Extra]);
        // D3: o mesmo conjunto do D2 sem os títulos de caixa.
        $vD3 = round($vD2 - $this->resultado($caixa), 2);
        $oficial = $this->dreOficial($businessId, $mes);

        return [
            'mes' => $mes,
            'dre_oficial' => $oficial,
            'hoje' => $vHoje,
            'd4' => $vD4,
            'd2' => $vD2,
            'd3' => $vD3,
            'confere' => $oficial !== null && abs($oficial - $vHoje) < 0.005,
            'lucro_prejuizo' => $this->lucroPrejuizo($businessId, $mes),
            'contagem' => $contagem,
        ];
    }

    /** @param  list<object>  $linhas */
    private function resultado(array $linhas): float
    {
        return $this->dre->resultadoOperacionalDe(new Collection($linhas));
    }

    /** Uma linha no formato que a DRE agrupa. Sem plano ($plano null) usa a conta "a classificar". */
    private static function linha(string $tipoTitulo, float $valor, ?object $plano): object
    {
        if ($plano === null) {
            $padrao = self::PLANO_PADRAO[$tipoTitulo] ?? null;

            return (object) ['plano_codigo' => $padrao['codigo'] ?? null, 'plano_nome' => null, 'plano_tipo' => $padrao['tipo'] ?? null,
                'plano_dre_linha' => null, 'titulo_tipo' => $tipoTitulo, 'total' => $valor];
        }

        return (object) ['plano_codigo' => $plano->codigo, 'plano_nome' => null, 'plano_tipo' => $plano->plano_tipo,
            'plano_dre_linha' => $plano->dre_linha, 'titulo_tipo' => $tipoTitulo, 'total' => $valor];
    }

    /**
     * Os títulos que a DRE do mês lê (mesmo filtro do DreService::montarInternal: competência do mês, não
     * cancelado, não apagado). No cenário "hoje" o título sem plano entra com plano vazio e a regra da DRE
     * o deixa de fora, como a tela faz.
     */
    private function titulosDoMes(int $businessId, string $mes): Collection
    {
        return DB::table('fin_titulos as t')
            ->leftJoin('fin_planos_conta as p', 'p.id', '=', 't.plano_conta_id')
            ->where('t.business_id', $businessId)
            ->where('t.competencia_mes', $mes)
            ->where('t.status', '!=', 'cancelado')
            ->whereNull('t.deleted_at')
            ->select('t.tipo', 't.origem', 't.valor_total', 't.plano_conta_id', 'p.codigo', 'p.tipo as plano_tipo', 'p.dre_linha')
            ->get();
    }

    /**
     * Título de venda/compra cancelado pelo "quitado no caixa" (TituloAutoService), não por desfazer a
     * operação: a transação existe, não foi desfeita (`cancelled_at` vazio — `transactions` não tem soft delete),
     * está final (venda) ou recebida (compra) e paga.
     */
    private function pagosCancelados(int $businessId, string $mes): Collection
    {
        return DB::table('fin_titulos as t')
            ->join('transactions as tx', function ($j) use ($businessId) {
                $j->on('tx.id', '=', 't.origem_id')->where('tx.business_id', '=', $businessId);
            })
            ->leftJoin('fin_planos_conta as p', 'p.id', '=', 't.plano_conta_id')
            ->where('t.business_id', $businessId)
            ->where('t.competencia_mes', $mes)
            ->where('t.status', 'cancelado')
            ->whereIn('t.origem', ['venda', 'compra'])
            ->whereNull('t.deleted_at')
            ->whereNull('tx.cancelled_at')
            ->where('tx.payment_status', 'paid')
            ->where(fn ($q) => self::vendaOuCompraEfetiva($q))
            ->where(fn ($q) => Transaction::filtrarSemBonificacao($q, 'tx.sub_type'))
            ->select('t.tipo', 't.valor_total', 't.plano_conta_id', 'p.codigo', 'p.tipo as plano_tipo', 'p.dre_linha')
            ->get();
    }

    /** Venda/compra paga no mês que nunca ganhou título. Competência = mês da transaction_date. */
    private function pagosSemTitulo(int $businessId, string $mes): Collection
    {
        $inicio = Carbon::createFromFormat('Y-m-d', $mes.'-01')->startOfDay();

        return DB::table('transactions as tx')
            ->where('tx.business_id', $businessId)
            ->whereNull('tx.cancelled_at')
            ->where('tx.payment_status', 'paid')
            ->where('tx.transaction_date', '>=', $inicio->toDateTimeString())
            ->where('tx.transaction_date', '<', $inicio->copy()->addMonthNoOverflow()->toDateTimeString())
            ->where(fn ($q) => self::vendaOuCompraEfetiva($q))
            ->where(fn ($q) => Transaction::filtrarSemBonificacao($q, 'tx.sub_type'))
            ->whereNotExists(function ($q) use ($businessId) {
                $q->from('fin_titulos as t')
                    ->where('t.business_id', $businessId)
                    ->whereColumn('t.origem_id', 'tx.id')
                    ->whereIn('t.origem', ['venda', 'compra']);
            })
            ->select('tx.type', 'tx.final_total')
            ->get();
    }

    /**
     * As transações que a D2 traz de volta no mês: as mesmas que +D2 soma, com o id. Usado pelo
     * financeiro:aplicar-regra-d2, para que aplicar e simular leiam o MESMO conjunto.
     *
     * @return Collection<int, \stdClass> linhas com id, type, final_total e caso
     */
    public function transacoesD2(int $businessId, string $mes): Collection
    {
        $inicio = Carbon::createFromFormat('Y-m-d', $mes.'-01')->startOfDay();

        $canceladas = DB::table('fin_titulos as t')
            ->join('transactions as tx', function ($j) use ($businessId) {
                $j->on('tx.id', '=', 't.origem_id')->where('tx.business_id', '=', $businessId);
            })
            ->where('t.business_id', $businessId)
            ->where('t.competencia_mes', $mes)
            ->where('t.status', 'cancelado')
            ->whereIn('t.origem', ['venda', 'compra'])
            ->whereNull('t.deleted_at')
            ->whereNull('tx.cancelled_at')
            ->where('tx.payment_status', 'paid')
            ->where(fn ($q) => self::vendaOuCompraEfetiva($q))
            ->where(fn ($q) => Transaction::filtrarSemBonificacao($q, 'tx.sub_type'))
            ->selectRaw("tx.id, tx.type, tx.final_total, 'titulo_cancelado' as caso")
            ->get();

        $semTitulo = DB::table('transactions as tx')
            ->where('tx.business_id', $businessId)
            ->whereNull('tx.cancelled_at')
            ->where('tx.payment_status', 'paid')
            ->where('tx.transaction_date', '>=', $inicio->toDateTimeString())
            ->where('tx.transaction_date', '<', $inicio->copy()->addMonthNoOverflow()->toDateTimeString())
            ->where(fn ($q) => self::vendaOuCompraEfetiva($q))
            ->where(fn ($q) => Transaction::filtrarSemBonificacao($q, 'tx.sub_type'))
            ->whereNotExists(function ($q) use ($businessId) {
                $q->from('fin_titulos as t')
                    ->where('t.business_id', $businessId)
                    ->whereColumn('t.origem_id', 'tx.id')
                    ->whereIn('t.origem', ['venda', 'compra']);
            })
            ->selectRaw("tx.id, tx.type, tx.final_total, 'sem_titulo' as caso")
            ->get();

        return $canceladas->concat($semTitulo)->values();
    }

    private static function vendaOuCompraEfetiva($q): void
    {
        $q->where(fn ($s) => $s->where('tx.type', 'sell')->where('tx.status', self::VENDA_FINAL))
            ->orWhere(fn ($s) => $s->where('tx.type', 'purchase')->where('tx.status', self::COMPRA_RECEBIDA));
    }

    /** Resultado operacional da DRE oficial do mês. null = não conseguiu medir. */
    private function dreOficial(int $businessId, string $mes): ?float
    {
        try {
            foreach ($this->dre->montar($businessId, 'mes', $mes)['linhas'] as $l) {
                if (($l['key'] ?? null) === 'resultado_operacional') {
                    return round((float) $l['v'], 2);
                }
            }

            return null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Lucro líquido do relatório Lucro e Prejuízo no mês. null = não conseguiu medir. */
    private function lucroPrejuizo(int $businessId, string $mes): ?float
    {
        $inicio = Carbon::createFromFormat('Y-m-d', $mes.'-01');
        // O relatório filtra por local pelo usuário logado (ManufacturingUtil -> permitted_locations).
        // No console não há usuário e a conta quebrava: saía "não medido" em toda empresa (medido em
        // prod 2026-12-08). Mede como o DONO da empresa vê, e devolve a sessão como estava.
        $anterior = Auth::user();
        try {
            if ($anterior === null) {
                $dono = DB::table('business')->where('id', $businessId)->value('owner_id');
                $usuario = $dono ? User::find($dono) : null;
                if ($usuario === null) {
                    return null;
                }
                Auth::setUser($usuario);
            }
            $d = $this->transactionUtil->getProfitLossDetails($businessId, null, $inicio->toDateString(), $inicio->copy()->endOfMonth()->toDateString());

            return isset($d['net_profit']) ? round((float) $d['net_profit'], 2) : null;
        } catch (Throwable) {
            return null;
        } finally {
            if ($anterior === null) {
                Auth::forgetUser();
            }
        }
    }

    /**
     * Meses de $de a $ate (YYYY-MM), no máximo MAX_MESES.
     *
     * @return list<string>
     */
    public static function meses(string $de, string $ate): array
    {
        $c = Carbon::createFromFormat('Y-m-d', $de.'-01')->startOfDay();
        $fim = Carbon::createFromFormat('Y-m-d', $ate.'-01')->startOfDay();
        $out = [];
        while ($c->lte($fim) && count($out) < self::MAX_MESES) {
            $out[] = $c->format('Y-m');
            $c->addMonthNoOverflow();
        }

        return $out;
    }
}
