<?php

namespace Modules\Manufacturing\Services;

use App\Transaction;
use App\User;
use App\Util\OtelHelper;
use App\Variation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Entities\MfgRecipe;

/**
 * ProductionService — orquestração thin de queries de produção (Manufacturing).
 *
 * Centraliza leituras de `transactions` type=production_purchase/production_sell
 * com escopo multi-tenant Tier 0 IRREVOGÁVEL (ADR 0093). Substitui queries inline
 * em Controllers conforme migração MWART (Blade -> Inertia/React) avança.
 *
 * Wave J — Manufacturing boost 59 -> meta 70 (Capterra D4.a 2/6 -> 3/6).
 *
 * O `logProductionEvent()` (Wave 14) saiu no lote 2.8 da auditoria: 0 chamadores. O log de erro dos
 * controllers passa pelo `LogsWithPiiRedactor::logSafeEmergency`, que já redige.
 */
class ProductionService
{
    public function __construct(
        private ?RecipeBomService $bomService = null,
    ) {
        // Resolve do container se não injetado (Manufacturing legacy usa instanciação direta)
        $this->bomService = $bomService ?? app(RecipeBomService::class);
    }

    /**
     * Lista produções (production_purchase) do business com filtros opcionais.
     *
     * US-MANU-004 — o eager-load de `purchase_lines` alimenta as colunas Produto/Qtd/Custo
     * unit. do §4.5. `created_by` entra no select porque a coluna Produto mostra "quem
     * lançou" na segunda linha. O enriquecimento (nome do produto, nº de ingredientes, nome
     * do usuário) é feito em LOTE por {@see enrichProductionRows()} — nunca por linha.
     *
     * @param  int  $businessId  Tier 0 — NUNCA omitir, NUNCA usar session() em Job.
     * @param  array{location_id?: int|null, start_date?: string|null, end_date?: string|null, is_final?: bool, locais_permitidos?: 'all'|array<int, int>|null} $filters
     */
    public function listProductions(int $businessId, array $filters = [], int $perPage = 25): Collection
    {
        return OtelHelper::spanBiz('manufacturing.production.list', function () use ($businessId, $filters, $perPage) {
            return $this->ordensDoFiltro($businessId, $filters)
                ->limit($perPage)
                ->get();
        }, [
            'per_page' => $perPage,
            'has_location_filter' => ! empty($filters['location_id']),
            'is_final' => ! empty($filters['is_final']),
        ]);
    }

    /**
     * A lista da tela, em páginas (UC-OP-25). Antes ela parava nas 25 primeiras sem avisar, e o rodapé
     * chamava de "custo do período" a soma só dessas 25.
     *
     * `total_value` soma o `final_total` GRAVADO de TODAS as ordens do filtro, não só da página: a
     * mesma consulta da lista, com os mesmos filtros. Não recalcula custo.
     *
     * @param  array<string, mixed>  $filters  os mesmos de {@see listProductions()}
     * @return array{pagina: \Illuminate\Pagination\LengthAwarePaginator, total_value: float}
     */
    public function paginarProductions(int $businessId, array $filters, int $pagina, int $porPagina = 25): array
    {
        return OtelHelper::spanBiz('manufacturing.production.page', function () use ($businessId, $filters, $pagina, $porPagina) {
            // Sem eager-load nem ordem: aqui só se conta e soma.
            $contas = $this->ordensDoFiltro($businessId, $filters)->withoutEagerLoads()->reorder();
            $total = (clone $contas)->count();
            // Página que não existe mais (o filtro encolheu a lista) cai na última.
            $pagina = min(max(1, $pagina), max(1, (int) ceil($total / $porPagina)));

            return [
                'pagina' => $this->ordensDoFiltro($businessId, $filters)->paginate($porPagina, ['*'], 'page', $pagina, $total),
                'total_value' => (float) (clone $contas)->sum('final_total'),
            ];
        }, ['pagina' => $pagina, 'per_page' => $porPagina]);
    }

    /** As ordens do filtro, da mais nova para a mais velha: a única consulta da lista. */
    private function ordensDoFiltro(int $businessId, array $filters): Builder
    {
        $query = Transaction::query()
            ->where('business_id', $businessId)
            ->where('type', 'production_purchase')
            ->with([
                // A sub-unidade da linha vem no mesmo SELECT (sem query a mais, UC-OP-03): a linha grava a
                // quantidade na base e a lista fala a unidade da ordem, como o painel (UC-OP-09).
                'purchase_lines' => function ($q) {
                    $q->leftJoin('units as su', 'su.id', '=', 'purchase_lines.sub_unit_id')
                        ->select('purchase_lines.id', 'purchase_lines.transaction_id', 'purchase_lines.variation_id', 'purchase_lines.quantity', 'su.base_unit_multiplier as sub_mult', 'su.short_name as sub_un');
                },
                // Eager-load do local: sem isto, `optional($ordem->location)->name` no
                // enriquecimento dispara UMA query POR LINHA (N+1 que existia desde a
                // Wave J, quando o map vivia no Controller). UC-OP-03 trava isso.
                'location:id,name',
            ])
            ->select([
                'id',
                'ref_no',
                'transaction_date',
                'location_id',
                'final_total',
                'mfg_is_final',
                'mfg_wasted_units',
                'mfg_production_cost',
                'created_by',
                'status',
            ]);

        if (! empty($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        // UC-OP-22: `permitted_locations()` do usuário — 'all' (ou ausente) não filtra; lista filtra,
        // inclusive vazia (usuário sem local nenhum não vê ordem).
        if (array_key_exists('locais_permitidos', $filters) && $filters['locais_permitidos'] !== 'all' && $filters['locais_permitidos'] !== null) {
            $query->whereIn('location_id', (array) $filters['locais_permitidos']);
        }

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $query->whereDate('transaction_date', '>=', $filters['start_date'])
                ->whereDate('transaction_date', '<=', $filters['end_date']);
        }

        if (! empty($filters['is_final'])) {
            $query->where('mfg_is_final', 1);
        }

        // O id desempata ordens da mesma data: sem ele uma ordem podia repetir ou sumir entre páginas.
        return $query->orderByDesc('transaction_date')->orderByDesc('id');
    }

    /**
     * US-MANU-004 — enriquece as linhas de `listProductions()` com o que as 8 colunas do
     * §4.5 pedem: nome do produto, nº de ingredientes consumidos, quem lançou, quantidade
     * produzida e custo unitário.
     *
     * **Em LOTE, nunca por linha**: 3 queries no total (produtos, linhas consumidas, usuários),
     * independentemente de quantas ordens vierem.
     *
     * **O custo NÃO é recalculado aqui** (diferente do Relatório, US-MANU-002): a coluna
     * mostra `transactions.final_total`, o valor GRAVADO na criação da ordem. Para ordem
     * finalizada, ele é o custo daquela data — é o que o sufixo `fix` marca. Recalcular
     * aqui seria uma SEGUNDA fórmula de custo na base ({@see RUNBOOK-producao.md §1}).
     *
     * Tier 0 ({@see ADR 0093}): as ordens já vêm scoped por `business_id`; a cadeia até o
     * produto revalida com `products.business_id` (defesa em profundidade).
     *
     * @param  Collection<int, Transaction>  $ordens  saída de listProductions()
     * @return array<int, array<string, mixed>>
     */
    public function enrichProductionRows(Collection $ordens, int $businessId): array
    {
        return OtelHelper::spanBiz('manufacturing.production.enrich_rows', function () use ($ordens, $businessId) {
            $variationIds = $ordens->pluck('purchase_lines')->flatten()->pluck('variation_id')->filter()->unique()->values();
            $userIds = $ordens->pluck('created_by')->filter()->unique()->values();

            // (1) nome do produto + unidade, pela cadeia de tenant.
            $produtos = $variationIds->isEmpty() ? collect() : Variation::query()
                ->join('products as p', 'variations.product_id', '=', 'p.id')
                ->leftJoin('units as u', 'p.unit_id', '=', 'u.id')
                ->whereIn('variations.id', $variationIds)
                ->where('p.business_id', $businessId) // Tier 0 — defesa em profundidade
                ->select('variations.id', 'p.name as product_name', 'u.short_name as unit_name')
                ->get()
                ->keyBy('id');

            // (2) nº de ingredientes CONSUMIDOS por ordem = linhas da venda de produção filha,
            // as mesmas que o painel lista em "Ingredientes consumidos" (protótipo: o "N
            // ingredientes" da lista é `c.linhas.length`, a lista do drawer). Antes contava os
            // ingredientes da RECEITA ATUAL — que muda depois da ordem e divergia do painel
            // (ordem 2024/0002: lista "2", painel e tela antiga 1). 0 quando não há venda.
            $ordemIds = $ordens->pluck('id')->filter()->unique()->values();
            $ingredientes = $ordemIds->isEmpty() ? collect() : DB::table('transactions as ps')
                ->join('transaction_sell_lines as l', 'l.transaction_id', '=', 'ps.id')
                ->where('ps.business_id', $businessId) // Tier 0
                ->where('ps.type', 'production_sell')
                ->whereIn('ps.mfg_parent_production_purchase_id', $ordemIds)
                ->groupBy('ps.mfg_parent_production_purchase_id')
                ->select('ps.mfg_parent_production_purchase_id as ordem_id', DB::raw('COUNT(l.id) as total'))
                ->pluck('total', 'ordem_id');

            // (3) quem lançou.
            $usuarios = $userIds->isEmpty() ? collect() : User::query()
                ->whereIn('id', $userIds)
                ->select('id', 'surname', 'first_name', 'last_name')
                ->get()
                ->keyBy('id');

            return $ordens->map(function (Transaction $ordem) use ($produtos, $ingredientes, $usuarios) {
                // getRelation() em vez da propriedade mágica: a relação vem eager-loaded do
                // listProductions(), e o acesso explícito não depende de análise de magic
                // property — que o Larastan não resolve nesta Model (mesmo motivo, e mesmo
                // padrão, do RecipeBomService::presentRecipe).
                $linha = $ordem->getRelation('purchase_lines')->first();
                $variationId = $linha?->variation_id;
                $produto = $variationId ? $produtos->get($variationId) : null;
                $usuario = $ordem->created_by ? $usuarios->get($ordem->created_by) : null;

                // Mesma conta do painel (detalheOrdem) e da tela antiga: a linha grava na base; divide pelo
                // multiplicador da sub-unidade e fala a unidade da ordem. As perdidas já estão nela (UC-OP-09).
                $multiplicador = (float) ($linha?->getAttribute('sub_mult') ?? 0) > 0 ? (float) $linha->getAttribute('sub_mult') : 1.0;
                $quantidade = (float) ($linha?->quantity ?? 0) / $multiplicador;
                $total = (float) $ordem->final_total;

                return [
                    'id' => (int) $ordem->id,
                    'ref_no' => $ordem->ref_no,
                    // Carbon::parse, NÃO `?->format()`: `transaction_date` não está em
                    // `$casts` nem em `$dates` no App\Transaction — Eloquent devolve STRING,
                    // e `?->` só guarda null, não tipo. O próprio model usa Carbon::parse
                    // nele (Transaction.php:333,349). PHPStan flagrou: 'Cannot call method
                    // format() on string' — era quebra de runtime esperando página com linha.
                    'transaction_date' => $ordem->transaction_date
                        ? Carbon::parse($ordem->transaction_date)->format('d/m/Y')
                        : null,
                    // `relationLoaded` + `getRelation`, não a propriedade mágica: o Larastan
                    // não resolve `$ordem->location` (acusou property.notFound). Mesmo padrão
                    // do `RecipeBomService::presentRecipe` com `sub_unit`. O guard também
                    // protege quem chamar este método sem o eager-load do `listProductions`.
                    'location_name' => $ordem->relationLoaded('location')
                        ? optional($ordem->getRelation('location'))->name
                        : null,
                    'final_total' => $total,
                    // getAttribute: coluna real da tabela, mas o Larastan não a conhece no
                    // model (property.notFound). Acesso explícito, mesma linha das outras.
                    'mfg_is_final' => (int) $ordem->getAttribute('mfg_is_final'),
                    'produto' => $produto?->getAttribute('product_name') ?: '—',
                    'unidade' => $linha?->getAttribute('sub_un') ?: ($produto?->getAttribute('unit_name') ?: ''),
                    'n_ingredientes' => (int) ($ingredientes[$ordem->id] ?? 0),
                    'criado_por' => $usuario ? trim("{$usuario->surname} {$usuario->first_name} {$usuario->last_name}") : '',
                    // Líquida: o que entrou no estoque (o `store()` grava produzida − perdidas).
                    'quantidade' => $quantidade,
                    'perdidas' => (float) ($ordem->getAttribute('mfg_wasted_units') ?? 0),
                    // Guard de divisão por zero — quantidade 0 devolve 0.0, nunca INF/NaN.
                    'custo_unitario' => $quantidade > 0 ? $total / $quantidade : 0.0,
                ];
            })->values()->all();
        }, [
            'module' => 'Manufacturing',
        ]);
    }

    /**
     * Totais agregados (contagem + valor + finalizadas).
     *
     * Sem `$filters` conta TODAS as ordens da empresa — é o que alimenta o contador da barra de
     * abas nas 5 telas do módulo, e ele não pode mudar conforme o filtro de uma delas.
     *
     * Com `$filters` (UC-OP-10, decisão [W] 2026-10-06) os 4 indicadores da aba Ordens seguem
     * o local e o período, com as MESMAS regras de {@see listProductions()}: o período só vale
     * com as duas datas. "Só finalizadas" NÃO entra — no protótipo os indicadores não o seguem,
     * e com ele ligado "Pendentes" seria sempre zero.
     *
     * O valor é o `final_total` GRAVADO, como na lista (UC-OP-02): não é recalculado aqui.
     *
     * @param  array{location_id?: int|string|null, start_date?: string|null, end_date?: string|null}  $filters
     */
    public function summary(int $businessId, array $filters = []): array
    {
        return OtelHelper::spanBiz('manufacturing.production.summary', function () use ($businessId, $filters) {
            $base = Transaction::query()
                ->where('business_id', $businessId)
                ->where('type', 'production_purchase');

            if (! empty($filters['location_id'])) {
                $base->where('location_id', $filters['location_id']);
            }

            if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
                $base->whereDate('transaction_date', '>=', $filters['start_date'])
                    ->whereDate('transaction_date', '<=', $filters['end_date']);
            }

            return [
                'total_count' => (clone $base)->count(),
                'final_count' => (clone $base)->where('mfg_is_final', 1)->count(),
                'pending_count' => (clone $base)->where('mfg_is_final', 0)->count(),
                'total_value' => (clone $base)->sum('final_total'),
            ];
        }, [
            'module' => 'Manufacturing',
            'has_location_filter' => ! empty($filters['location_id']),
        ]);
    }

    /**
     * Contagem do MÊS CORRENTE — alimenta o KPI "Produção do mês" da tela de Fabricação
     * (§4.2 do handoff: "Conta ordens finalizadas; sublinha nº de rascunhos").
     *
     * Existe separado de `summary()` de propósito: aquele é all-time, e servir all-time sob
     * um rótulo que diz "do mês" seria número certo na etiqueta errada.
     *
     * Multi-tenant Tier 0 ({@see ADR 0093}) — caller injeta business_id.
     *
     * @return array{final_count:int, draft_count:int}
     */
    public function monthSummary(int $businessId): array
    {
        return OtelHelper::spanBiz('manufacturing.production.month_summary', function () use ($businessId) {
            $base = Transaction::query()
                ->where('business_id', $businessId)
                ->where('type', 'production_purchase')
                ->whereBetween('transaction_date', [
                    now()->startOfMonth()->startOfDay(),
                    now()->endOfMonth()->endOfDay(),
                ]);

            return [
                'final_count' => (clone $base)->where('mfg_is_final', 1)->count(),
                'draft_count' => (clone $base)->where('mfg_is_final', 0)->count(),
            ];
        }, [
            'module' => 'Manufacturing',
        ]);
    }

    /**
     * Custo médio de produção — usado em widgets dashboard Manufacturing.
     *
     * Wave 27 D9.a — span observa agregada cara (média ponderada sobre todas as
     * production_purchase do business). Zero-cost OTel quando otel.enabled=false.
     *
     * Multi-tenant Tier 0 IRREVOGÁVEIS (ADR 0093) — caller injeta business_id.
     *
     * @param  int  $businessId  Tenant — NUNCA omitir, NUNCA usar session() em Job.
     * @return float Custo médio (zero se não houver produções).
     */
    public function averageProductionCost(int $businessId): float
    {
        return OtelHelper::spanBiz('manufacturing.production.average_cost', function () use ($businessId) {
            $value = Transaction::query()
                ->where('business_id', $businessId)
                ->where('type', 'production_purchase')
                ->where('mfg_is_final', 1)
                ->avg('mfg_production_cost');

            return (float) ($value ?? 0.0);
        }, [
            'module' => 'Manufacturing',
        ]);
    }

    /**
     * Wave 26 D9 — KPIs por janela temporal (últimos N dias) pra dashboard.
     *
     * Spans observáveis pra hot-path de dashboards reagentes (Producao card).
     * Multi-tenant Tier 0: caller injeta biz_id, NUNCA session() em Job.
     *
     * @param  int  $businessId  Tenant — explícito sempre
     * @param  int  $windowDays  Janela em dias (default 30)
     * @return array{count:int, value:float, avg_value:float}
     */
    public function windowKpis(int $businessId, int $windowDays = 30): array
    {
        return OtelHelper::spanBiz('manufacturing.production.window_kpis', function () use ($businessId, $windowDays) {
            $since = now()->subDays($windowDays)->toDateTimeString();

            $base = Transaction::query()
                ->where('business_id', $businessId)
                ->where('type', 'production_purchase')
                ->where('transaction_date', '>=', $since);

            $count = (clone $base)->count();
            $value = (float) (clone $base)->sum('final_total');

            return [
                'count'     => $count,
                'value'     => $value,
                'avg_value' => $count > 0 ? round($value / $count, 2) : 0.0,
            ];
        }, [
            'module'      => 'Manufacturing',
            'window_days' => $windowDays,
        ]);
    }

    /**
     * Detalhe de UMA ordem de produção — o painel lateral da tela de Ordens.
     *
     * As contas são as do `ProductionController::show()` legado, o detalhe que a tela antiga
     * mostra, e não uma fórmula nova (UC-OP-02 "o custo é o GRAVADO, não uma segunda fórmula"):
     *  - quantidade de cada ingrediente = a GRAVADA na venda de produção (`production_sell`);
     *  - preço do ingrediente = o de HOJE (`dpp_inc_tax`), como no legado e no protótipo
     *    ("Ingredientes (preço de hoje)");
     *  - custo extra = `mfg_production_cost` da própria ordem, pela forma gravada nela:
     *    percentual sobre os ingredientes de hoje, por unidade × quantidade (com as perdidas,
     *    como o legado), fixo como está;
     *  - `custo.gravado` = `final_total`, o valor congelado quando a ordem foi lançada.
     *
     * Tier 0 (ADR 0093): a ordem e a venda de produção são buscadas pela empresa; o grupo de
     * ingredientes também. Ordem de outra empresa devolve null.
     *
     * @return array{id:int, ref_no:?string, finalizada:bool, quantidade:float, perdidas:float, unidade:string,
     *   linhas: array<int, array{nome:string, sku:string, grupo:?string, quantidade:float, unidade:string, custo_unitario:float, subtotal:float}>,
     *   custo: array{ingredientes:float, extra:float, total_hoje:float, gravado:float, por_unidade:float}}|null
     */
    public function detalheOrdem(int $businessId, int $ordemId): ?array
    {
        return OtelHelper::spanBiz('manufacturing.production.detalhe', function () use ($businessId, $ordemId) {
            $ordem = Transaction::query()
                ->where('business_id', $businessId)
                ->where('type', 'production_purchase')
                ->find($ordemId);
            if (! $ordem) {
                return null;
            }

            $venda = Transaction::query()
                ->where('business_id', $businessId)
                ->where('type', 'production_sell')
                ->where('mfg_parent_production_purchase_id', $ordem->id)
                ->first();

            // Consulta explícita em vez de `with('purchase_lines…')`: as relações do core não
            // declaram tipo de retorno e o Larastan não as resolve. O JOIN em `products` filtra
            // pela empresa (defesa em profundidade, além da ordem já ser da empresa).
            $linhaProduto = DB::table('purchase_lines as l')
                ->join('variations as v', 'v.id', '=', 'l.variation_id')
                ->join('products as p', 'p.id', '=', 'v.product_id')
                ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
                ->leftJoin('units as su', 'su.id', '=', 'l.sub_unit_id')
                ->where('l.transaction_id', $ordem->id)
                ->where('p.business_id', $businessId)
                ->orderBy('l.id')
                ->select('l.quantity', 'su.base_unit_multiplier as mult', 'su.short_name as sub_un', 'u.short_name as un')
                ->first();

            // Quantidade da linha do produto = a que ENTROU no estoque: o `store()` já subtrai as
            // perdidas antes de gravar (ProductionController:240). A tela antiga soma as perdidas
            // de volta para mostrar "Quantidade" (bruta); aqui fica líquida, com as perdidas ao
            // lado (`perdidas`), e o custo por unidade divide pelo que entrou no estoque.
            $multProduto = $linhaProduto && (float) $linhaProduto->mult > 0 ? (float) $linhaProduto->mult : 1.0;
            $produzida = $linhaProduto ? (float) $linhaProduto->quantity / $multProduto : 0.0;
            $perdidas = (float) ($ordem->getAttribute('mfg_wasted_units') ?? 0);
            $unidadeProduto = $linhaProduto ? (string) ($linhaProduto->sub_un ?? $linhaProduto->un ?? '') : '';

            $sellLines = ! $venda ? collect() : DB::table('transaction_sell_lines as l')
                ->join('variations as v', 'v.id', '=', 'l.variation_id')
                ->join('products as p', 'p.id', '=', 'v.product_id')
                ->leftJoin('product_variations as pv', 'pv.id', '=', 'v.product_variation_id')
                ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
                ->leftJoin('units as su', 'su.id', '=', 'l.sub_unit_id')
                ->leftJoin('mfg_ingredient_groups as g', function ($j) use ($businessId) {
                    $j->on('g.id', '=', 'l.mfg_ingredient_group_id')->where('g.business_id', '=', $businessId);
                })
                ->where('l.transaction_id', $venda->id)
                ->where('p.business_id', $businessId)
                ->orderBy('l.id')
                ->select(
                    'l.id', 'l.variation_id', 'l.quantity', 'v.dpp_inc_tax', 'v.sub_sku', 'v.name as var_name', 'pv.name as pv_name',
                    'p.name as product_name', 'p.type as product_type', 'u.short_name as un',
                    'su.short_name as sub_un', 'su.base_unit_multiplier as mult', 'g.name as grupo'
                )
                ->get();

            $linhas = [];
            $ingredientes = 0.0;
            foreach ($sellLines as $l) {
                $mult = (float) $l->mult > 0 ? (float) $l->mult : 1.0;
                $dpp = (float) $l->dpp_inc_tax;
                // Legado: subtotal = preço de hoje × quantidade gravada na unidade base.
                $subtotal = $dpp * (float) $l->quantity;
                $ingredientes += $subtotal;

                // Nome como o `Variation::full_name`, sem o "(sku)" do fim: o código vai em linha própria.
                $nome = (string) $l->product_name;
                if ($l->product_type === 'variable') {
                    $nome .= ' - '.$l->pv_name.' - '.$l->var_name;
                }

                $linhas[] = [
                    'id' => (int) $l->id,
                    'nome' => $nome,
                    'sku' => (string) ($l->sub_sku ?? ''),
                    'grupo' => $l->grupo,
                    'quantidade' => (float) $l->quantity / $mult,
                    'unidade' => (string) ($l->sub_un ?? $l->un ?? ''),
                    'custo_unitario' => $dpp * $mult,
                    'subtotal' => $subtotal,
                ];
            }

            $custoGravado = (float) $ordem->getAttribute('mfg_production_cost');
            $tipo = $ordem->getAttribute('mfg_production_cost_type');
            $extra = 0.0;
            if (! empty($custoGravado)) {
                $extra = $custoGravado;
                if ($tipo === 'percentage') {
                    $extra = $ingredientes * ($custoGravado / 100);
                } elseif ($tipo === 'per_unit') {
                    $extra = $custoGravado * ($produzida + $perdidas);
                }
            }

            $totalHoje = $ingredientes + $extra;

            return [
                'id' => (int) $ordem->id,
                'ref_no' => $ordem->ref_no,
                'finalizada' => (int) $ordem->getAttribute('mfg_is_final') === 1,
                'quantidade' => $produzida,
                'perdidas' => $perdidas,
                'unidade' => $unidadeProduto,
                'linhas' => $linhas,
                // US-ESTOQUE-010: o que a receita daquela data previa contra o que a ordem usou.
                'previsto' => app(VersaoDaReceita::class)->previstoRealizado($businessId, $ordem),
                'custo' => [
                    'ingredientes' => $ingredientes,
                    'extra' => $extra,
                    'total_hoje' => $totalHoje,
                    'gravado' => (float) $ordem->final_total,
                    // Guard de divisão por zero, como o custo_unitario da lista.
                    'por_unidade' => $produzida > 0 ? $totalHoje / $produzida : 0.0,
                ],
            ];
        }, [
            'module' => 'Manufacturing',
        ]);
    }

    /**
     * Relatório de produção do período, agrupado por produto — US-MANU-002 (SPEC.md).
     *
     * Custo de cada ordem = `RecipeBomService::calculateUnitCost($recipe) × quantidade
     * produzida NA ORDEM` (não a `total_quantity` canônica da receita). REUSA o método já
     * testado (UC-RECIPE-03/04) em vez de reimplementar a fórmula — prova algébrica de que
     * isso reproduz `consumoOP()` do protótipo pras 3 fórmulas de `production_cost_type` em
     * `RUNBOOK-report.md §1` (proibicoes.md §5 2026-06-05 "não deriva do código", aqui deriva
     * de um método já provado, não de leitura nova de código).
     *
     * Não há custo CONGELADO ainda — `transactions` não tem `custoSnap` (US-MANU-007 §9 é
     * quem o introduz). Todo custo aqui é live, igual à tela de Receitas.
     *
     * Tier 0 ({@see ADR 0093}): `transactions.business_id` já é direto (core scoped); a
     * cadeia até a recipe some defesa em profundidade via `products.business_id` no JOIN.
     *
     * @param  int  $businessId  Tier 0 — nunca session() em Job.
     * @param  array{start_date?:string|null,end_date?:string|null,is_final?:bool}  $filters
     * @return array{linhas: array<int, array{recipe_id:int,nome:string,unidade:string,ordens:int,quantidade:float,custo_total:float,custo_medio:float,percentual:float}>, total: float}
     */
    public function reportByProduct(int $businessId, array $filters = []): array
    {
        return OtelHelper::spanBiz('manufacturing.production.report_by_product', function () use ($businessId, $filters) {
            $query = Transaction::query()
                ->where('business_id', $businessId)
                ->where('type', 'production_purchase')
                ->with(['purchase_lines' => function ($q) {
                    $q->select('id', 'transaction_id', 'variation_id', 'quantity');
                }]);

            if (! empty($filters['is_final'])) {
                $query->where('mfg_is_final', 1);
            }

            if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
                $query->whereDate('transaction_date', '>=', $filters['start_date'])
                    ->whereDate('transaction_date', '<=', $filters['end_date']);
            }

            $orders = $query->get();

            $variationIds = $orders->pluck('purchase_lines')
                ->flatten()
                ->pluck('variation_id')
                ->filter()
                ->unique()
                ->values();

            $recipes = MfgRecipe::query()
                ->join('variations as v', 'mfg_recipes.variation_id', '=', 'v.id')
                ->join('products as p', 'v.product_id', '=', 'p.id')
                ->leftJoin('units as u', 'p.unit_id', '=', 'u.id')
                ->whereIn('mfg_recipes.variation_id', $variationIds)
                ->where('p.business_id', $businessId) // Tier 0 — defesa em profundidade
                ->with(['ingredients', 'ingredients.variation', 'ingredients.sub_unit', 'sub_unit'])
                ->select('mfg_recipes.*', 'p.name as product_name', 'u.short_name as unit_name')
                ->get()
                ->keyBy('variation_id');

            $acc = [];

            foreach ($orders as $order) {
                foreach ($order->purchase_lines as $line) {
                    $recipe = $recipes->get($line->variation_id);
                    if (! $recipe) {
                        continue; // Ordem cujo item produzido não tem receita (dado legado) — não entra no relatório.
                    }

                    $qty = (float) $line->quantity;
                    // O custo unitário da receita é por unidade DA RECEITA (`total_quantity` na sub-unidade
                    // dela); a linha grava na base. Converte antes de multiplicar (UC-REPORT-05). Receita sem
                    // multiplicador gravado (aponta a própria unidade, caso de produção) fica em 1.
                    $multReceita = $recipe->relationLoaded('sub_unit') && (float) optional($recipe->getRelation('sub_unit'))->base_unit_multiplier > 0
                        ? (float) $recipe->getRelation('sub_unit')->base_unit_multiplier
                        : 1.0;
                    $custo = $this->bomService->calculateUnitCost($recipe) / $multReceita * $qty;

                    // `??=`, não `if (!isset)` — este é acumulador (1ª ocorrência da chave
                    // inicia o balde), não fallback silencioso de input ausente. PHPStan
                    // custom rule NoSilentFallbackRule (ADR 0212) não detecta `??=` de
                    // propósito (ver docblock da rule); mesmo idioma de
                    // RecipeBomService::presentRecipe() (`$grupos[$nomeGrupo] ??= [...]`).
                    $key = (string) $recipe->variation_id;
                    $acc[$key] ??= [
                        'recipe_id'   => (int) $recipe->id,
                        'nome'        => $recipe->getAttribute('product_name') ?: '—',
                        'unidade'     => $recipe->getAttribute('unit_name') ?: '',
                        'ordens'      => 0,
                        'quantidade'  => 0.0,
                        'custo_total' => 0.0,
                    ];

                    $acc[$key]['ordens']++;
                    $acc[$key]['quantidade'] += $qty;
                    $acc[$key]['custo_total'] += $custo;
                }
            }

            // (float) explícito: `array_sum([])` devolve int(0), não float — e o contrato
            // declarado no @return desta função é `total: float`. Sem o cast, um período SEM
            // produção devolvia int e o tipo mentia (pego pela lane de CI em 2026-09-03,
            // UC-REPORT-02: "Failed asserting that 0 is identical to 0.0").
            $total = (float) array_sum(array_column($acc, 'custo_total'));

            // §7.3 — divisão por zero devolve 0, nunca NaN/Infinity (mesma defesa da tela de Receitas).
            $linhas = array_map(function ($l) use ($total) {
                $l['custo_medio'] = $l['quantidade'] > 0 ? $l['custo_total'] / $l['quantidade'] : 0.0;
                $l['percentual']  = $total > 0 ? $l['custo_total'] / $total * 100 : 0.0;

                return $l;
            }, array_values($acc));

            usort($linhas, fn ($a, $b) => $b['custo_total'] <=> $a['custo_total']);

            return ['linhas' => $linhas, 'total' => $total];
        }, [
            'module' => 'Manufacturing',
        ]);
    }
}
