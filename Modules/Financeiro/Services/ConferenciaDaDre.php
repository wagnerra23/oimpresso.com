<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Transaction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-FIN-109 · cada venda, compra e despesa do mês chegou à DRE? (ADR 0482 · D-G7)
 *
 * SÓ LEITURA. Parte da operação (`transactions`), procura o título dela em `fin_titulos` com o mesmo filtro da DRE e diz
 * o que não chegou, e por quê. Não corrige, não sincroniza e não chama service que grave.
 *
 * Irmãs: `ConferenciaDoDinheiro` compara baixa × título × caixa (o dinheiro); `SimuladorRegrasDre` mostra o efeito de
 * ligar uma regra. Esta mostra, operação por operação, o que a DRE de hoje deixa de fora ou conta a mais.
 *
 * Não acusa o que é regra de outro lugar: bonificação, rascunho e operação desfeita não são esperados na DRE.
 *
 * Tier 0 (ADR 0093): toda consulta filtra por `business_id`, recebido por parâmetro.
 */
final class ConferenciaDaDre
{
    /** Diferença até meio centavo é arredondamento, não divergência. */
    private const EPS = 0.005;

    /** Partes de partes de um recebimento parcial. */
    private const NIVEIS = 12;

    private const LOTE = 500;

    /** Status da tabela `transactions` (core), não do título. */
    private const VENDA_FINAL = 'final';

    private const COMPRA_RECEBIDA = 'received';

    /** tipo da operação => [nome na tela, origem do título, linhas da DRE em que ela deve cair] */
    public const TIPOS = [
        'sell' => ['Vendas', 'venda', ['receita_bruta']],
        'sell_return' => ['Devoluções de venda', null, ['deducoes']],
        'purchase' => ['Compras recebidas', 'compra', ['custos', 'despesas']],
        'purchase_return' => ['Devoluções de compra', null, ['custos', 'despesas']],
        'expense' => ['Despesas', 'despesa', ['despesas', 'custos', 'deducoes']],
        'expense_refund' => ['Estornos de despesa', null, ['despesas', 'custos', 'deducoes']],
        'payroll' => ['Folha de pagamento', 'folha', ['despesas', 'custos']],
        'ledger_discount' => ['Descontos no extrato do cliente ou fornecedor', null, ['deducoes', 'despesas', 'custos']],
        'stock_adjustment' => ['Perdas e ajustes de estoque', null, ['custos', 'despesas']],
    ];

    /** @var array<string, string> situação => o que significa, em português de quem usa */
    public const SITUACOES = [
        'chegou' => 'Chegou à DRE do mês',
        'pelo_caixa' => 'Chegou pelo fechamento do caixa',
        'outro_mes' => 'Está na DRE de outro mês',
        'valor_diferente' => 'Chegou com valor diferente',
        'linha_errada' => 'Chegou na linha errada da DRE',
        'fora_do_resultado' => 'Tem conta no Financeiro, mas numa conta do plano que não entra no resultado',
        'paga_cancelada' => 'Foi paga, e a conta no Financeiro foi cancelada',
        'sem_titulo' => 'Não tem conta no Financeiro',
    ];

    /** @var array<string, string> o que a DRE conta e não devia */
    public const SOBRAS = [
        'operacao_sem_valor' => 'A DRE conta uma operação desfeita, em rascunho, bonificada ou apagada',
        'compra_nao_recebida' => 'A DRE já conta uma compra que ainda não foi recebida',
        'venda_e_caixa' => 'A DRE pode contar a venda duas vezes: na conta dela e no fechamento do caixa',
    ];

    public function __construct(private readonly DreService $dre) {}

    /**
     * @return array{
     *   mes: string,
     *   operacoes: array<string, array{qtd: int, esperado: float, na_dre: float, falta: float, situacoes: array<string, array{qtd: int, valor: float, exemplos: list<array{id: int, esperado: float, encontrado: float}>}>}>,
     *   sobras: array<string, array{qtd: int, valor: float, exemplos: list<int>}>,
     *   a_classificar: array{qtd: int, receber: float, pagar: float},
     *   origens: array<string, array{qtd: int, receber: float, pagar: float}>
     * }
     */
    public function mes(int $businessId, string $mes, int $exemplos = 5): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('A empresa é obrigatória.');
        }
        $inicio = Carbon::createFromFormat('!Y-m', $mes) ?: throw new \InvalidArgumentException("Mês inválido: {$mes}");

        $operacoes = [];
        $this->esperadas($businessId, $inicio)->select(['tx.id', 'tx.type', 'tx.final_total', 'tx.payment_status', 'tx.return_parent_id'])
            ->chunkById(self::LOTE, function (Collection $lote) use ($businessId, $mes, $exemplos, &$operacoes): void {
                $titulos = $this->titulosDe($businessId, $lote);
                $caixa = $this->peloCaixa($businessId, $lote);
                foreach ($lote as $tx) {
                    $id = (int) $tx->id;
                    $this->somar($operacoes, $tx, $this->situacao($tx, $mes, $titulos[$id] ?? [], $caixa[$id] ?? 0.0), $exemplos);
                }
            }, 'tx.id', 'id');

        // Na ordem do quadro, e não na ordem em que as operações apareceram.
        $operacoes = array_replace(array_intersect_key(self::TIPOS, $operacoes), $operacoes);

        return [
            'mes' => $mes,
            'operacoes' => $operacoes,
            'sobras' => $this->sobras($businessId, $mes, $exemplos),
            ...$this->composicao($businessId, $mes),
        ];
    }

    /** O mês tem algo fora do lugar? O que chegou pelo caixa chegou. */
    public static function temDivergencia(array $quadro): bool
    {
        if ($quadro['sobras'] !== []) {
            return true;
        }
        foreach ($quadro['operacoes'] as $o) {
            if (array_diff(array_keys($o['situacoes']), ['chegou', 'pelo_caixa']) !== []) {
                return true;
            }
        }

        return false;
    }

    /** As operações que valem no mês, pela data do fato (ADR 0482 D1). */
    private function esperadas(int $biz, Carbon $inicio): Builder
    {
        return DB::table('transactions as tx')
            ->where('tx.business_id', $biz)
            ->whereNull('tx.cancelled_at')
            ->where('tx.transaction_date', '>=', $inicio->toDateTimeString())
            ->where('tx.transaction_date', '<', $inicio->copy()->addMonthNoOverflow()->toDateTimeString())
            ->where('tx.final_total', '>', 0)
            ->where(fn ($q) => $q
                ->where(fn ($s) => $s->where('tx.type', 'sell')->where('tx.status', self::VENDA_FINAL)
                    ->where(fn ($b) => Transaction::filtrarSemBonificacao($b, 'tx.sub_type')))
                ->orWhere(fn ($s) => $s->where('tx.type', 'purchase')->where('tx.status', self::COMPRA_RECEBIDA))
                ->orWhere(fn ($s) => $s->whereIn('tx.type', array_values(array_diff(array_keys(self::TIPOS), ['sell', 'purchase'])))
                    ->where(fn ($r) => $r->whereNull('tx.status')->orWhereNotIn('tx.status', ['draft', 'cancelled']))));
    }

    /**
     * Títulos de cada operação, com as parcelas e as partes que o recebimento parcial separa. A parcela nova de um
     * agrupamento fica de fora com o que vier dela: a DRE também não a lê, porque o valor já está nas contas de origem.
     *
     * @param  Collection<int, \stdClass>  $lote
     * @return array<int, list<\stdClass>>
     */
    private function titulosDe(int $biz, Collection $lote): array
    {
        $origemDe = $lote->mapWithKeys(fn ($t) => [(int) $t->id => self::TIPOS[$t->type][1]])->filter()->all();
        $donoDe = $saida = [];
        $nivel = collect();

        if ($origemDe !== []) {
            $nivel = $this->titulos($biz)->whereIn('t.origem', array_values(array_unique($origemDe)))->whereIn('t.origem_id', array_keys($origemDe))->get()
                ->filter(fn ($t) => $origemDe[(int) $t->origem_id] === $t->origem)
                ->each(function ($t) use (&$donoDe): void {
                    $donoDe[(int) $t->id] = (int) $t->origem_id;
                });
        }
        $chaves = $this->chavesDasDevolucoes($biz, $lote);
        foreach ($chaves === [] ? [] : $this->titulos($biz)->where(function ($q) use ($chaves): void {
            $q->whereIn('t.origem_chave', array_keys($chaves));
            foreach (array_keys($chaves) as $chave) {
                // O valor da devolução que cresce ou diminui ganha título novo: `..._v2`, `..._v3`.
                $q->orWhere('t.origem_chave', 'like', str_replace('_', '\\_', $chave).'\\_v%');
            }
        })->get() as $t) {
            $dono = $chaves[(string) preg_replace('/_v\d+$/', '', (string) $t->origem_chave)] ?? null;
            if ($dono !== null) {
                $donoDe[(int) $t->id] = $dono;
                $nivel->push($t);
            }
        }

        foreach ($this->importados($biz, $lote) as $t) {
            if (isset($donoDe[(int) $t->id])) {
                continue;
            }
            $donoDe[(int) $t->id] = (int) $t->transacao_importada;
            $nivel->push($t);
        }

        for ($n = 0; $n < self::NIVEIS && $nivel->isNotEmpty(); $n++) {
            foreach ($nivel as $t) {
                $saida[$donoDe[(int) $t->id]][] = $t;
            }
            $nivel = $this->titulos($biz)->whereIn('t.titulo_pai_id', $nivel->pluck('id')->all())->get()
                ->reject(fn ($t) => isset($donoDe[(int) $t->id]))
                ->each(function ($t) use (&$donoDe): void {
                    $donoDe[(int) $t->id] = $donoDe[(int) $t->titulo_pai_id];
                });
        }

        return $saida;
    }

    /**
     * Conta migrada do sistema antigo: nasce `manual`, sem `origem_id`, e guarda a venda no metadata
     * (`scripts/legacy-migration/import-financeiro.py`). Sem isto, toda venda migrada pareceria sem conta.
     *
     * @param  Collection<int, \stdClass>  $lote
     * @return Collection<int, \stdClass>
     */
    private function importados(int $biz, Collection $lote): Collection
    {
        $ids = $lote->whereIn('type', ['sell', 'purchase'])->pluck('id')->map(fn ($v) => (int) $v)->all();
        $transacao = "CAST(JSON_UNQUOTE(JSON_EXTRACT(t.metadata, '$.transaction_id_resolved')) AS UNSIGNED)";

        return $ids === [] ? collect() : $this->titulos($biz)->where('t.origem', 'manual')->whereNull('t.origem_id')
            ->whereIn(DB::raw($transacao), $ids)->selectRaw("{$transacao} as transacao_importada")->get();
    }

    private function titulos(int $biz): Builder
    {
        return DB::table('fin_titulos as t')
            ->leftJoin('fin_planos_conta as p', fn ($j) => $j->on('p.id', '=', 't.plano_conta_id')->on('p.business_id', '=', 't.business_id'))
            ->where('t.business_id', $biz)->whereNull('t.deleted_at')
            ->where(fn ($q) => $q->whereNull('t.origem_chave')->orWhere('t.origem_chave', 'not like', AgrupamentoDeTitulos::PREFIXO_CHAVE.'%'))
            ->select(['t.id', 't.tipo', 't.status', 't.origem', 't.origem_id', 't.origem_chave', 't.titulo_pai_id', 't.valor_total', 't.competencia_mes',
                'p.codigo as plano_codigo', 'p.tipo as plano_tipo', 'p.dre_linha as plano_dre_linha', 't.tipo as titulo_tipo']);
    }

    /**
     * A devolução não tem `origem_id`: ela se liga ao título pela chave, direto ou pela ocorrência.
     *
     * @param  Collection<int, \stdClass>  $lote
     * @return array<string, int> chave => id da devolução
     */
    private function chavesDasDevolucoes(int $biz, Collection $lote): array
    {
        $area = $lote->whereIn('type', ['sell_return', 'purchase_return'])
            ->mapWithKeys(fn ($t) => [(int) $t->id => $t->type === 'sell_return' ? 'venda' : 'compra'])->all();
        $chaves = [];
        foreach ($area as $id => $a) {
            if ($a === 'venda') {
                $chaves[DevolucaoSemEscolhaAPagar::chave($id)] = $id;
            }
        }
        if ($area === [] || ! Schema::hasTable('devolucao_ocorrencias')) {
            return $chaves;
        }
        foreach (DB::table('devolucao_ocorrencias')->where('business_id', $biz)->whereIn('acumulador_transaction_id', array_keys($area))
            ->get(['id', 'area', 'acumulador_transaction_id']) as $o) {
            $dono = (int) $o->acumulador_transaction_id;
            if ($area[$dono] === $o->area) {
                $chaves[$o->area === 'venda' ? ParcelaDeDevolucaoAPagar::chave((int) $o->id) : ParcelaDeDevolucaoAReceber::chave((int) $o->id)] = $dono;
            }
        }

        return $chaves;
    }

    /**
     * O que da operação entrou no título de fechamento do caixa (CX). A linha do caixa cuja venda tem conta própria viva
     * não entra nele, a mesma regra de `TituloAutoService::computeCashRegisterTotals`.
     *
     * @param  Collection<int, \stdClass>  $lote
     * @return array<int, float>
     */
    private function peloCaixa(int $biz, Collection $lote): array
    {
        return $this->linhasDoCaixa($biz)
            ->whereIn('c.transaction_id', $lote->whereIn('type', ['sell', 'sell_return', 'expense', 'expense_refund'])->pluck('id')->all())
            ->whereNotExists(fn ($q) => $this->contaViva($q, $biz))
            ->groupBy('c.transaction_id')
            ->selectRaw("c.transaction_id, ABS(SUM(CASE WHEN c.type = 'credit' THEN c.amount ELSE -c.amount END)) AS valor")
            ->pluck('valor', 'transaction_id')->map(fn ($v) => (float) $v)->all();
    }

    /** Linhas de caixa fechado cujo título CX está vivo. */
    private function linhasDoCaixa(int $biz): Builder
    {
        return DB::table('cash_register_transactions as c')
            ->join('cash_registers as r', fn ($j) => $j->on('r.id', '=', 'c.cash_register_id')->where('r.business_id', '=', $biz))
            ->join('fin_titulos as cx', fn ($j) => $j->on('cx.origem_id', '=', 'r.id')->where('cx.business_id', '=', $biz)
                ->where('cx.origem', '=', 'caixa')->where('cx.status', '<>', 'cancelado')->whereNull('cx.deleted_at'))
            ->join('transactions as v', fn ($j) => $j->on('v.id', '=', 'c.transaction_id')->where('v.business_id', '=', $biz))
            ->where(fn ($q) => $q->whereNull('c.transaction_type')->orWhere('c.transaction_type', '<>', 'initial'))
            ->when(Schema::hasColumn('cash_register_transactions', 'sem_receita'), fn ($q) => $q->whereNull('c.sem_receita'));
    }

    private function contaViva(Builder $q, int $biz): void
    {
        $q->selectRaw('1')->from('fin_titulos as f')->where('f.business_id', $biz)->whereNull('f.deleted_at')
            ->where('f.status', '<>', 'cancelado')->whereIn('f.origem', ['venda', 'despesa'])
            ->whereRaw('f.origem_id = COALESCE(v.return_parent_id, v.id)');
    }

    /**
     * @param  list<\stdClass>  $titulos
     * @return array{0: string, 1: float} situação e valor que está na DRE do mês
     */
    private function situacao(\stdClass $tx, string $mes, array $titulos, float $caixa): array
    {
        $esperado = round((float) $tx->final_total, 2);
        $vivos = array_values(array_filter($titulos, fn ($t) => $t->status !== 'cancelado'));
        $soma = fn (array $ts): float => round(array_sum(array_map(fn ($t) => (float) $t->valor_total, $ts)), 2);

        if ($vivos === []) {
            if ($caixa > self::EPS) {
                return [abs($caixa - $esperado) <= self::EPS ? 'pelo_caixa' : 'valor_diferente', round($caixa, 2)];
            }

            return [$titulos !== [] && $tx->payment_status === 'paid' ? 'paga_cancelada' : 'sem_titulo', 0.0];
        }

        $noMes = array_values(array_filter($vivos, fn ($t) => $t->competencia_mes === $mes));
        if ($noMes === []) {
            return ['outro_mes', 0.0];
        }
        $noResultado = array_values(array_filter($noMes, fn ($t) => $this->dre->linhaDaConta($t) !== null));
        $valor = $soma($noResultado);
        if (abs($valor - $esperado) > self::EPS) {
            // Uma causa só por operação: a primeira que explica a diferença.
            return [match (true) {
                abs($soma($noMes) - $esperado) <= self::EPS => 'fora_do_resultado',
                abs($soma($vivos) - $esperado) <= self::EPS => 'outro_mes',
                default => 'valor_diferente',
            }, $valor];
        }
        $certas = self::TIPOS[$tx->type][2];
        foreach ($noResultado as $t) {
            if (! in_array($this->dre->linhaDaConta($t), $certas, true)) {
                return ['linha_errada', $valor];
            }
        }

        return ['chegou', $valor];
    }

    /**
     * @param  array<string, array<string, mixed>>  $operacoes
     * @param  array{0: string, 1: float}  $achado
     */
    private function somar(array &$operacoes, \stdClass $tx, array $achado, int $exemplos): void
    {
        [$situacao, $naDre] = $achado;
        $esperado = round((float) $tx->final_total, 2);
        $tipo = (string) $tx->type;
        $o = $operacoes[$tipo] ?? ['qtd' => 0, 'esperado' => 0.0, 'na_dre' => 0.0, 'falta' => 0.0, 'situacoes' => []];
        $s = $o['situacoes'][$situacao] ?? ['qtd' => 0, 'valor' => 0.0, 'exemplos' => []];

        $s['qtd']++;
        $s['valor'] = round($s['valor'] + $esperado, 2);
        if (count($s['exemplos']) < $exemplos) {
            $s['exemplos'][] = ['id' => (int) $tx->id, 'esperado' => $esperado, 'encontrado' => $naDre];
        }
        $o['qtd']++;
        $o['esperado'] = round($o['esperado'] + $esperado, 2);
        $o['na_dre'] = round($o['na_dre'] + $naDre, 2);
        $o['falta'] = round($o['esperado'] - $o['na_dre'], 2);
        $o['situacoes'][$situacao] = $s;
        $operacoes[$tipo] = $o;
    }

    /** @return array<string, array{qtd: int, valor: float, exemplos: list<int>}> só as que existem */
    private function sobras(int $biz, string $mes, int $exemplos): array
    {
        $deOperacao = fn () => DB::table('fin_titulos as t')
            ->leftJoin('transactions as tx', fn ($j) => $j->on('tx.id', '=', 't.origem_id')->on('tx.business_id', '=', 't.business_id'))
            ->where('t.business_id', $biz)->whereNull('t.deleted_at')->where('t.status', '<>', 'cancelado')->where('t.competencia_mes', $mes)
            ->whereIn('t.origem', ['venda', 'compra', 'despesa', 'folha'])
            ->whereNotNull('t.origem_id')
            ->select(['t.id', 't.valor_total as valor'])->orderBy('t.id');

        $achados = [
            'operacao_sem_valor' => $deOperacao()->where(fn ($q) => $q->whereNull('tx.id')->orWhereNotNull('tx.cancelled_at')
                ->orWhereIn('tx.status', ['draft', 'cancelled'])->orWhere('tx.sub_type', Transaction::SUB_TYPE_BONIFICACAO))->get(),
            'compra_nao_recebida' => $deOperacao()->where('tx.type', 'purchase')->whereNull('tx.cancelled_at')
                ->whereIn('tx.status', ['ordered', 'pending'])->get(),
            'venda_e_caixa' => $this->vendaECaixa($biz, $mes),
        ];
        $saida = [];
        foreach ($achados as $chave => $linhas) {
            if ($linhas->isNotEmpty()) {
                $saida[$chave] = ['qtd' => $linhas->count(), 'valor' => round((float) $linhas->sum(fn ($l) => (float) $l->valor), 2),
                    'exemplos' => $linhas->take($exemplos)->map(fn ($l) => (int) $l->id)->values()->all()];
            }
        }

        return $saida;
    }

    /**
     * O fechamento gravado é maior do que as linhas sem conta própria: a venda ganhou conta depois de o caixa fechar. O
     * excesso só é acusado até o valor das vendas com conta, para não chamar de repetido o que veio de outro lugar (sinal).
     *
     * @return Collection<int, object{id: int, valor: float}&\stdClass>
     */
    private function vendaECaixa(int $biz, string $mes): Collection
    {
        $liquido = "CASE WHEN c.type = 'credit' THEN c.amount ELSE -c.amount END";
        $doMes = fn () => $this->linhasDoCaixa($biz)->where('cx.competencia_mes', $mes)->groupBy('cx.id', 'cx.valor_total')
            ->selectRaw("cx.id, cx.valor_total, SUM({$liquido}) AS soma");
        $semConta = $doMes()->whereNotExists(fn ($q) => $this->contaViva($q, $biz))->get()->keyBy('id');

        return $doMes()->whereExists(fn ($q) => $this->contaViva($q, $biz))->orderBy('cx.id')->get()
            ->map(fn ($l) => (object) ['id' => (int) $l->id,
                'valor' => round(min((float) $l->soma, (float) $l->valor_total - (float) ($semConta->get($l->id)->soma ?? 0)), 2)])
            ->filter(fn ($l) => $l->valor > self::EPS)->values();
    }

    /**
     * De onde vem o que a DRE do mês soma, e quanto ainda está nas contas "a classificar" (ADR 0482 D4).
     *
     * @return array{a_classificar: array{qtd: int, receber: float, pagar: float}, origens: array<string, array{qtd: int, receber: float, pagar: float}>}
     */
    private function composicao(int $biz, string $mes): array
    {
        $origens = [];
        $aClassificar = ['qtd' => 0, 'receber' => 0.0, 'pagar' => 0.0];
        foreach ($this->titulos($biz)->where('t.competencia_mes', $mes)->where('t.status', '<>', 'cancelado')->orderBy('t.id')->cursor() as $t) {
            if ($this->dre->linhaDaConta($t) === null) {
                continue;
            }
            $lado = $t->tipo === 'receber' ? 'receber' : 'pagar';
            $o = $origens[$t->origem] ?? ['qtd' => 0, 'receber' => 0.0, 'pagar' => 0.0];
            $o['qtd']++;
            $o[$lado] = round($o[$lado] + (float) $t->valor_total, 2);
            $origens[$t->origem] = $o;
            if (in_array($t->plano_codigo, array_column(Simulacao\SimuladorRegrasDre::PLANO_PADRAO, 'codigo'), true)) {
                $aClassificar['qtd']++;
                $aClassificar[$lado] = round($aClassificar[$lado] + (float) $t->valor_total, 2);
            }
        }
        ksort($origens);

        return ['a_classificar' => $aClassificar, 'origens' => $origens];
    }
}
