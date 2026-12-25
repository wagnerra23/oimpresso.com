<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Repositories;

use App\Util\OtelHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Services\ReceitaMensal;
use Modules\RecurringBilling\Support\DocumentoDoCliente;

/**
 * Repository — agrupa intent comum de Subscription (rb_subscriptions).
 *
 * Wave 18 D4 saturação RecurringBilling (69→95) — SoC brutal (Constituição v2 §5).
 * Controllers/Services consumidores: RecurringBillingController, AssinaturaCobrancaService,
 * RecurringHealthCommand, Jobs de billing run.
 *
 * Multi-tenant Tier 0 (ADR 0093): businessId explícito + BusinessScope global.
 * Tests biz=1 (ADR 0101) — NUNCA biz=4 (ROTA LIVRE prod).
 *
 * @see Modules\RecurringBilling\Models\Subscription
 * @see Modules\RecurringBilling\Services\AssinaturaCobrancaService
 */
class SubscriptionRepository
{
    /**
     * Lista paginada de assinaturas com filtros canônicos.
     *
     * Filtros aceitos (opcionais):
     *   status: 'active'|'trialing'|'past_due'|'paused'|'canceled'
     *   contact_id: int
     *   plan_id: int
     *   vence_ate: Y-m-d (próximo vencimento)
     *   busca: numero/nome cliente
     *
     * @param  array<string, mixed>  $filtros
     */
    public function listarPaginado(int $businessId, array $filtros = [], int $perPage = 50): LengthAwarePaginator
    {
        return OtelHelper::spanBiz('rb.subscription.repo.listar', function () use ($businessId, $filtros, $perPage) {
            return $this->aplicarFiltros($this->base($businessId), $filtros)
                ->with(['plan', 'contact:id,business_id,name'])
                ->orderBy('next_due_date', 'asc')
                ->orderBy('id', 'desc')
                ->paginate($perPage);
        }, [
            'module'      => 'RecurringBilling',
            'op'          => 'subscription.repo.listar',
            'business_id' => $businessId,
        ]);
    }

    /**
     * Total ativos (active|trialing|past_due) — KPI dashboard.
     */
    public function contarAtivas(int $businessId): int
    {
        return (int) $this->base($businessId)->ativas()->count();
    }

    /**
     * MRR baseline cached — soma metadata.valor das ativas com ciclo mensal,
     * + trimestral/3, + semestral/6, + anual/12. Cache leve em runtime per request.
     */
    public function mrrBaselineCached(int $businessId): float
    {
        return OtelHelper::spanBiz('rb.subscription.repo.mrr', function () use ($businessId) {
            return (float) $this->receitaPorContrato($businessId)->sum();
        }, [
            'module'      => 'RecurringBilling',
            'op'          => 'subscription.repo.mrr',
            'business_id' => $businessId,
        ]);
    }

    /**
     * O que cada contrato ativo cobra num mês, em reais: licença, itens, descontos e o prazo trazido para um mês.
     *
     * @return \Illuminate\Support\Collection<int, float>
     */
    public function receitaPorContrato(int $businessId): \Illuminate\Support\Collection
    {
        return ReceitaMensal::porMes($this->base($businessId)
            ->ativas()
            ->where('status', '!=', 'trialing') // em teste grátis não é receita
            ->with(['plan:id,valor,ciclo,ciclo_dias,metadata'])
            ->get(array_merge(['id', 'business_id', 'plan_id', 'metadata', 'total_revenue_cached'], self::colunasDoContrato())));
    }

    /**
     * Vencendo nos próximos N dias — usado pra warm cobrança + dunning soft.
     *
     * @return Collection<int, Subscription>
     */
    public function vencendoNoIntervalo(int $businessId, int $diasFrente = 7): Collection
    {
        $hoje = now()->toDateString();
        $limite = now()->addDays($diasFrente)->toDateString();

        return $this->base($businessId)
            ->ativas()
            ->whereBetween('next_due_date', [$hoje, $limite])
            ->orderBy('next_due_date', 'asc')
            ->get();
    }

    /**
     * Acha por business + id — guard explícito (substitui ::find() ad-hoc).
     */
    public function acharPorId(int $businessId, int $id): ?Subscription
    {
        return $this->base($businessId)->whereKey($id)->first();
    }

    /**
     * Lista pra Page Cobrança Recorrente (v9,75 Ondas 3+4+5) — eager load
     * relations consumidos pelo SubscriptionIndexPresenter.
     *
     * Filtros: status_visual (em_dia/retentando/falhou/pausada/cancelada),
     * when (any/today/tomorrow/week/month), busca (nome/CNPJ).
     *
     * @param  array<string, mixed>  $filtros
     */
    public function paginatedForIndex(int $businessId, array $filtros = [], int $perPage = 50): LengthAwarePaginator
    {
        return OtelHelper::spanBiz('rb.subscription.repo.paginatedForIndex', function () use ($businessId, $filtros, $perPage) {
            $q = $this->base($businessId)
                ->withCount(['invoices as faturas_vencidas_count' => self::vencidas()])
                ->with([
                    'plan',
                    'contact:id,business_id,name,mobile,landline,email,'.implode(',', DocumentoDoCliente::colunas()),
                    'lastInvoice',
                    'pinnedNote',
                    // US-RB-011 — só bandeira e últimos 4; o token não é selecionado.
                    'cartaoSalvo:id,business_id,ultimos_4,bandeira,status',
                ]);

            // Filtro em linha (2026-12-10 [W]): status visual MULTI-SELECT (CSV ou array) — OR
            // entre os marcados, igual aos chips do Financeiro. 'all'/vazio = sem filtro.
            // Retentando × Falharam saem do mesmo `past_due`; a fronteira é a do presenter
            // (`deriveVisualStatus`): última fatura com tentativa >= 3 = falhou.
            $statusVisuais = self::listaStatusVisual($filtros['status_visual'] ?? null);
            if ($statusVisuais !== []) {
                $q->where(function (Builder $w) use ($statusVisuais) {
                    foreach ($statusVisuais as $sv) {
                        match ($sv) {
                            'em_dia'     => $w->orWhere(fn (Builder $x) => $x->whereIn('status', ['active', 'trialing'])->whereDoesntHave('invoices', self::vencidas())),
                            'atrasada'   => $w->orWhere(fn (Builder $x) => $x->whereIn('status', ['active', 'trialing'])->whereHas('invoices', self::vencidas())),
                            'retentando' => $w->orWhere(fn (Builder $x) => $x->where('status', 'past_due')->whereRaw('NOT ' . self::SQL_FALHOU)),
                            'falhou'     => $w->orWhere(fn (Builder $x) => $x->where('status', 'past_due')->whereRaw(self::SQL_FALHOU)),
                            'pausada'    => $w->orWhere('status', 'paused'),
                            'cancelada'  => $w->orWhere('status', 'canceled'),
                            // listaStatusVisual já filtrou o vocabulário; o braço só fecha o match.
                            default      => $w,
                        };
                    }
                });
            }

            // Filtro por plano (2026-12-10 [W]) — a coluna "Plano" era só exibição.
            $planId = (int) ($filtros['plan_id'] ?? 0);
            if ($planId > 0) {
                $q->where('plan_id', $planId);
            }

            if (! empty($filtros['when']) && $filtros['when'] !== 'any') {
                if ($filtros['when'] === 'custom') {
                    // F3b (2026-06-29) — preset "Personalizado": intervalo custom de
                    // próxima cobrança (open-ended: from/to vazios = sem limite naquele lado).
                    $from = trim((string) ($filtros['from'] ?? ''));
                    $to = trim((string) ($filtros['to'] ?? ''));
                    if ($from !== '') {
                        $q->whereDate('next_due_date', '>=', $from);
                    }
                    if ($to !== '') {
                        $q->whereDate('next_due_date', '<=', $to);
                    }
                } else {
                    $hoje = now()->toDateString();
                    $amanha = now()->copy()->addDay()->toDateString();
                    $semana = now()->copy()->addDays(7)->toDateString();
                    $mes = now()->copy()->addDays(30)->toDateString();

                    $q = match ($filtros['when']) {
                        'today'    => $q->whereDate('next_due_date', $hoje),
                        'tomorrow' => $q->whereDate('next_due_date', $amanha),
                        'week'     => $q->whereBetween('next_due_date', [$hoje, $semana]),
                        'month'    => $q->whereBetween('next_due_date', [$hoje, $mes]),
                        default    => $q,
                    };
                }
            }

            if (! empty($filtros['busca'])) {
                $busca = '%' . trim((string) $filtros['busca']) . '%';
                $q->whereHas('contact', function ($sub) use ($busca) {
                    $sub->where('name', 'like', $busca)
                        ->orWhereRaw(DocumentoDoCliente::sql().' LIKE ?', [$busca]);
                });
            }

            return $q->orderByRaw("FIELD(status, 'past_due', 'active', 'trialing', 'paused', 'canceled')")
                ->orderBy('next_due_date', 'asc')
                ->orderBy('id', 'desc')
                ->paginate($perPage);
        }, [
            'module'      => 'RecurringBilling',
            'op'          => 'subscription.repo.paginatedForIndex',
            'business_id' => $businessId,
        ]);
    }

    /**
     * Faturas dos últimos 12 meses (pelo vencimento) das assinaturas da página, agrupadas por
     * assinatura — UMA consulta para a página inteira (sem N+1). Só as colunas que o
     * `SubscriptionIndexPresenter::historico12Meses` lê: nenhum valor sai daqui.
     *
     * Tier 0: `business_id` explícito além do escopo global (defesa em profundidade); a
     * fatura de outra empresa não volta nem se o id da assinatura colidir.
     *
     * @param  list<int>  $subscriptionIds
     * @return \Illuminate\Support\Collection<int|string, \Illuminate\Support\Collection<int, Invoice>>
     */
    public function faturasDosUltimos12Meses(int $businessId, array $subscriptionIds, \DateTimeInterface $hoje): \Illuminate\Support\Collection
    {
        if ($subscriptionIds === []) {
            return collect();
        }
        $hojeData = \Illuminate\Support\Carbon::instance($hoje);

        return Invoice::query()
            ->where('business_id', $businessId)
            ->whereIn('subscription_id', $subscriptionIds)
            ->whereBetween('vencimento', [
                $hojeData->copy()->startOfMonth()->subMonthsNoOverflow(11)->toDateString(),
                $hojeData->copy()->endOfMonth()->toDateString(),
            ])
            ->get(['id', 'subscription_id', 'status', 'vencimento'])
            ->toBase()
            ->groupBy('subscription_id');
    }

    /**
     * Coleção plena (sem paginate) pra cálculo agregado de KPIs.
     * Otimizado: SELECT só colunas que SubscriptionIndexPresenter::computeKpis usa.
     *
     * @return Collection<int, Subscription>
     */
    public function allForKpis(int $businessId): Collection
    {
        return OtelHelper::spanBiz('rb.subscription.repo.allForKpis', function () use ($businessId) {
            return $this->base($businessId)
                ->with(['plan:id,valor,ciclo,ciclo_dias,metadata'])
                ->select(array_merge([
                    'id', 'business_id', 'plan_id', 'status', 'start_date', 'next_due_date',
                    'canceled_at', 'paused_at', 'metadata',
                    'total_revenue_cached', 'failed_count_cached', 'total_paid_cached',
                ], self::colunasDoContrato()))
                ->withCount(['invoices as faturas_vencidas_count' => self::vencidas()])
                ->get();
        }, [
            'module'      => 'RecurringBilling',
            'op'          => 'subscription.repo.allForKpis',
            'business_id' => $businessId,
        ]);
    }

    /** O que a conta da receita e a do cancelamento leem do contrato. @return list<string> */
    private static function colunasDoContrato(): array
    {
        return FuncoesDaMensalidade::esquemaPronto() ? ['preco_proprio', 'licencas_contratadas', 'preco_por_licenca_centavos', 'trial_ends_at', 'cancelar_em', 'renovacao', 'vigencia_fim', 'contrato_principal_id'] : [];
    }

    /**
     * Builder base — escopo explícito por business_id (defesa em profundidade).
     */
    /**
     * Última fatura da assinatura com tentativa de cobrança >= 3 — mesma regra do
     * `SubscriptionIndexPresenter::deriveVisualStatus` (latestOfMany = maior id).
     */
    private const SQL_FALHOU = 'EXISTS (SELECT 1 FROM rb_charge_attempts ca WHERE ca.attempt_n >= 3 AND ca.invoice_id = '
        . '(SELECT MAX(i.id) FROM rb_invoices i WHERE i.subscription_id = rb_subscriptions.id))';

    private const STATUS_VISUAIS = ['em_dia', 'atrasada', 'retentando', 'falhou', 'pausada', 'cancelada'];

    /**
     * Normaliza o filtro de status visual: aceita CSV ("retentando,falhou"), array ou
     * 'all'. Descarta valor fora do vocabulário (nunca chega ao SQL).
     *
     * @return list<string>
     */
    public static function listaStatusVisual(mixed $valor): array
    {
        $itens = is_array($valor) ? $valor : explode(',', (string) $valor);

        return array_values(array_unique(array_filter(
            array_map(fn ($v) => trim((string) $v), $itens),
            fn ($v) => in_array($v, self::STATUS_VISUAIS, true),
        )));
    }

    /** US-RB-070 — condição "tem fatura vencida" da lista, do filtro e dos números. */
    private static function vencidas(): \Closure
    {
        // `rb_invoices.business_id` igual ao da assinatura: fatura de outra empresa não conta (Tier 0).
        return fn ($q) => $q->whereColumn('rb_invoices.business_id', 'rb_subscriptions.business_id')->emAtraso();
    }

    private function base(int $businessId): Builder
    {
        return Subscription::query()->where('business_id', $businessId);
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function aplicarFiltros(Builder $q, array $filtros): Builder
    {
        if (! empty($filtros['status'])) {
            $statusValidos = ['active', 'trialing', 'past_due', 'paused', 'canceled'];
            if (in_array($filtros['status'], $statusValidos, true)) {
                $q->where('status', $filtros['status']);
            }
        }

        if (! empty($filtros['contact_id'])) {
            $q->where('contact_id', (int) $filtros['contact_id']);
        }

        if (! empty($filtros['plan_id'])) {
            $q->where('plan_id', (int) $filtros['plan_id']);
        }

        if (! empty($filtros['vence_ate'])) {
            $q->whereDate('next_due_date', '<=', $filtros['vence_ate']);
        }

        if (! empty($filtros['busca'])) {
            $busca = '%' . trim((string) $filtros['busca']) . '%';
            $q->whereHas('contact', function ($sub) use ($busca) {
                $sub->where('name', 'like', $busca);
                foreach (DocumentoDoCliente::colunas() as $coluna) {
                    $sub->orWhere($coluna, 'like', $busca);
                }
            });
        }

        return $q;
    }
}
