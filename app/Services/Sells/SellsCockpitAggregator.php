<?php

namespace App\Services\Sells;

use App\Services\Acesso\Alcance;
use App\Services\Acesso\LojasPermitidas;
use App\Services\Pessoas\LojasDaPessoa;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * SellsCockpitAggregator — fonte única dos números do cockpit "Analista IA" (Jana V2).
 *
 * Consumido por:
 *  - App\Http\Controllers\SellController@index  (Sells/Index — payload sellKpis + coworkAggregates)
 *  - Modules\Jana\Http\Controllers\IndexController@index  (/ia — payload completo do Painel)
 *
 * Multi-tenant Tier 0 IRREVOGÁVEL (ADR 0093): todo where() recebe ->where('business_id', $businessId)
 * explícito além do global scope (defesa em profundidade).
 *
 * Origem: extração do app/Http/Controllers/SellController (linhas 649-665 sellKpis + 863-972
 * buildCoworkAggregates). Sem mudança de comportamento — Pest tests devem continuar passando.
 */
class SellsCockpitAggregator
{
    /**
     * Recorte do "Churn ouro" — clientes de maior LTV que pararam de comprar.
     *
     * DIVERGÊNCIA DELIBERADA vs o protótipo (`prototipo-ui/cowork/Wagner/jana-merge.jsx`
     * :648), e ela é o ponto: lá o recorte é um PISO ABSOLUTO em reais (valor
     * literal na linha citada do protótipo — BRL não entra no git, Tier 0),
     * herdado do tenant onde o protótipo foi desenhado (mecânica pesada, ticket
     * alto). Aplicado à ROTA LIVRE (vestuário, biz=4) esse piso devolveria lista
     * vazia todo dia, e card que nunca tem linha é indistinguível de card
     * quebrado.
     *
     * Aqui o recorte é RELATIVO: os N maiores LTV ENTRE os inativos. Funciona em
     * qualquer vertical sem número mágico por tenant, e é exatamente o que o
     * Painel da Jana declarava ao usuário (a tela saiu em 2026-12-31).
     */
    private const CHURN_DIAS_INATIVO = 90;

    private const CHURN_TOP_N = 5;

    /**
     * KPIs counters da grade Sells (Total / Paga / Pendente / Parcial / Estourada).
     *
     * Origem: extraído verbatim de SellController@index linhas 649-665.
     *
     * @param  bool  $dividaDaPessoa  o que falta receber conta só a dívida que a pessoa vê (US-FIN-102); na grade de vendas conta as linhas dela
     */
    public function buildSellKpis(int $businessId, bool $dividaDaPessoa = false): array
    {
        $kpiBase = \App\Transaction::where('business_id', $businessId)
            ->tap(LojasPermitidas::limite())
            ->where('type', 'sell')
            ->where('status', 'final')
            ->whereNull('sub_type');
        $devendo = (clone $kpiBase)->when($dividaDaPessoa, fn ($q) => $q->whereRaw(LojasDaPessoa::sql()));

        return [
            'total' => (clone $kpiBase)->count(),
            'paid' => (clone $kpiBase)->where('payment_status', 'paid')->count(),
            'due' => (clone $devendo)->where('payment_status', 'due')->count(),
            'partial' => (clone $devendo)->where('payment_status', 'partial')->count(),
            'overdue' => (clone $devendo)
                ->whereIn('payment_status', ['due', 'partial'])
                ->whereNotNull('pay_term_number')
                ->whereNotNull('pay_term_type')
                ->whereRaw("IF(pay_term_type='days', DATE_ADD(transaction_date, INTERVAL pay_term_number DAY) < CURDATE(), DATE_ADD(transaction_date, INTERVAL pay_term_number MONTH) < CURDATE())")
                ->count(),
        ];
    }

    /**
     * Agregados Cowork (sparkline 30d + deltas hoje vs ontem / semana vs anterior + topSeller mês + PIX hoje).
     *
     * Origem: extraído verbatim de SellController@buildCoworkAggregates linhas 863-972.
     * O recorte é o da lista: as lojas da pessoa e, para quem só vê as próprias vendas, as dela.
     */
    public function buildCoworkAggregates(int $businessId): array
    {
        $today = now()->startOfDay();
        $yesterday = (clone $today)->subDay();
        $start30 = (clone $today)->subDays(29);
        $monthStart = (clone $today)->startOfMonth();
        $lastWeekStart = (clone $today)->subDays(13);
        $lastWeekEnd = (clone $today)->subDays(7);
        $thisWeekStart = (clone $today)->subDays(6);

        // Sparkline — 30d revenue per day.
        $sparkRowsQ = \App\Transaction::where('business_id', $businessId)
            ->tap(LojasPermitidas::limite())->tap(Alcance::vendas())
            ->where('type', 'sell')
            ->where('status', 'final')
            ->whereNull('sub_type')
            ->whereBetween('transaction_date', [$start30, (clone $today)->endOfDay()])
            ->selectRaw('DATE(transaction_date) as d, SUM(final_total) as total')
            ->groupBy('d')
            ->orderBy('d');

        $sparkByDate = $sparkRowsQ->get()->keyBy('d')->map(fn ($r) => (float) $r->total);

        $sparkline = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = (clone $today)->subDays($i)->format('Y-m-d');
            $sparkline[] = (float) ($sparkByDate[$date] ?? 0.0);
        }

        // Delta revenue hoje vs ontem.
        $doDia = \App\Transaction::where('business_id', $businessId)
            ->tap(LojasPermitidas::limite())->tap(Alcance::vendas())
            ->where('type', 'sell')
            ->where('status', 'final')
            ->whereNull('sub_type')
            ->whereDate('transaction_date', $today)
            ->selectRaw("COALESCE(source, 'balcao') as origem, payment_status, COUNT(*) as c, SUM(final_total) as s")
            ->groupBy('origem', 'payment_status')
            ->toBase()->get();
        $revToday = (float) $doDia->sum('s');
        $revYesterday = \App\Transaction::where('business_id', $businessId)
            ->tap(LojasPermitidas::limite())->tap(Alcance::vendas())
            ->where('type', 'sell')
            ->where('status', 'final')
            ->whereNull('sub_type')
            ->whereDate('transaction_date', $yesterday)
            ->sum('final_total');

        $deltaRevenueVsYesterday = $revYesterday > 0
            ? (int) round((($revToday - $revYesterday) / $revYesterday) * 100)
            : null;

        // Delta ticket médio esta semana vs semana passada.
        $thisWeekRows = \App\Transaction::where('business_id', $businessId)
            ->tap(LojasPermitidas::limite())->tap(Alcance::vendas())
            ->where('type', 'sell')
            ->where('status', 'final')
            ->whereNull('sub_type')
            ->whereBetween('transaction_date', [$thisWeekStart, (clone $today)->endOfDay()])
            ->selectRaw('COUNT(*) as c, SUM(final_total) as s')
            ->first();
        $lastWeekRows = \App\Transaction::where('business_id', $businessId)
            ->tap(LojasPermitidas::limite())->tap(Alcance::vendas())
            ->where('type', 'sell')
            ->where('status', 'final')
            ->whereNull('sub_type')
            ->whereBetween('transaction_date', [$lastWeekStart, $lastWeekEnd])
            ->selectRaw('COUNT(*) as c, SUM(final_total) as s')
            ->first();

        $thisWeekTicket = ($thisWeekRows && $thisWeekRows->c > 0) ? $thisWeekRows->s / $thisWeekRows->c : 0.0;
        $lastWeekTicket = ($lastWeekRows && $lastWeekRows->c > 0) ? $lastWeekRows->s / $lastWeekRows->c : 0.0;

        $deltaTicketVsLastWeek = $lastWeekTicket > 0
            ? (int) round((($thisWeekTicket - $lastWeekTicket) / $lastWeekTicket) * 100)
            : null;

        // Top vendedor do mês (commission_agent).
        $topSellerRow = \App\Transaction::where('transactions.business_id', $businessId)
            ->tap(LojasPermitidas::limite())->tap(Alcance::vendas())
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->whereNull('transactions.sub_type')
            ->whereBetween('transactions.transaction_date', [$monthStart, (clone $today)->endOfDay()])
            ->whereNotNull('transactions.commission_agent')
            ->join('users', 'users.id', '=', 'transactions.commission_agent')
            ->selectRaw("CONCAT(COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) as name, SUM(transactions.final_total) as total")
            ->groupBy('transactions.commission_agent', 'users.first_name', 'users.last_name')
            ->orderByDesc('total')
            ->limit(1)
            ->first();

        $topSeller = $topSellerRow && trim((string) $topSellerRow->name) !== ''
            ? ['name' => trim((string) $topSellerRow->name), 'total' => (float) $topSellerRow->total]
            : null;

        // PIX hoje — das vendas de hoje, o que entrou em PIX: pagamentos da venda (custom_pay_1, canon UPOS) e o que foi
        // recebido só pelo Financeiro (UC-SH-25). `recebimentosForaDaVenda` já tira o que está nos dois lugares.
        $vendasDeHoje = DB::table('transactions')
            ->where('transactions.business_id', $businessId)
            ->tap(LojasPermitidas::limite())->tap(Alcance::vendas())
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->whereNull('transactions.sub_type')
            ->whereDate('transactions.transaction_date', $today);
        $pixHojeTotal = (float) (clone $vendasDeHoje)
            ->join('transaction_payments', 'transactions.id', '=', 'transaction_payments.transaction_id')
            ->where('transaction_payments.method', 'custom_pay_1')
            ->sum('transaction_payments.amount');
        $ids = (clone $vendasDeHoje)->whereIn('transactions.payment_status', ['paid', 'partial'])->pluck('transactions.id')->map(fn ($id) => (int) $id)->all();
        foreach (array_chunk($ids, 500) as $lote) {
            foreach (app(PagamentoDaVendaPeloFinanceiro::class)->recebimentosForaDaVenda($businessId, $lote) as $baixas) {
                $pixHojeTotal += array_sum(array_column(array_filter($baixas, fn (array $b): bool => $b['meio'] === 'pix'), 'valor'));
            }
        }
        $pixHojeTotal = round($pixHojeTotal, 2);

        return [
            'sparkline' => $sparkline,
            'deltaRevenueVsYesterday' => $deltaRevenueVsYesterday,
            'deltaTicketVsLastWeek' => $deltaTicketVsLastWeek,
            'topSeller' => $topSeller,
            'pixHojeTotal' => $pixHojeTotal,
            'faturadoHojeTotal' => $revToday,
            // UC-SIDX-44 — os cartões do dia não dependem do filtro nem da página da lista.
            'hoje' => [
                'vendas' => (int) $doDia->sum('c'),
                'pagas' => (int) $doDia->where('payment_status', 'paid')->sum('c'),
                'pagasTotal' => (float) $doDia->where('payment_status', 'paid')->sum('s'),
                'porOrigem' => array_map(fn (string $o): float => (float) $doDia->where('origem', $o)->sum('s'), ['balcao' => 'balcao', 'oficina' => 'oficina', 'online' => 'online']),
            ],
        ];
    }

    /**
     * Pré-agregações que o antigo `JanaCockpitV2` computava no frontend a partir de `rows`
     * (componente removido em 2026-08-10; o Painel saiu em 2026-12-31 e quem consome hoje é o `AcaoHitlService`).
     *
     * Pré-computar server-side elimina dependência do componente ser embutido em uma tela
     * que já tenha os rows filtrados carregados (necessário pra `/ia/dashboard` standalone).
     *
     * Retorna:
     *   - overdueCount: int — vendas atrasadas (paid != true && days_to_due < 0)
     *   - overdueValue: float — quanto falta receber das overdue
     *   - ageingBuckets: ['0-30d','30-90d','90-365d','>365d'] => float (overdue por idade)
     *   - methodsAgg: array<{method, total}> (top 5 por payment_method_label) — método da última payment
     *   - topClientes: array<{name, total}> (top 5 customer_name pra base atual)
     *   - topDevedor: {name, total}|null — a venda overdue com mais a receber, dentro da dívida que a pessoa vê
     *   - ticketMedio: float — média final_total das vendas final
     *   - totalAReceber: float — quanto falta receber das vendas com payment_status != 'paid'
     */
    public function buildInsightsAggregates(int $businessId): array
    {
        $today = now()->startOfDay();

        // Base — vendas final do tenant. Multi-tenant Tier 0.
        // Wagner 2026-05-27 HOTFIX: colunas prefixadas com `transactions.` porque
        // mais abaixo (linha 218 + 285) há leftJoin('contacts', ...) e a tabela
        // contacts TAMBÉM tem `business_id` + `type` — sem prefix MySQL retorna
        // "Column 'business_id' in where clause is ambiguous", quebra
        // PDO->prepare() e gera 500 em /ia/dashboard (Larissa @ Rota Livre).
        $base = \App\Transaction::where('transactions.business_id', $businessId)
            ->tap(LojasPermitidas::limite())
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->whereNull('transactions.sub_type');

        // Computa due_date e days_to_due via subquery — apenas vendas com pay_term completo.
        // sla_kind='overdue' espelha lógica do SellController@getListSells (linha 1425):
        //   paid → paid; sem pay_term → fresh; days < 0 → overdue; <=7 → warning; >7 → fresh.
        //
        // Overdue = não-paga + tem pay_term + due_date < hoje.
        // Da venda paga em parte conta o que falta, como na lista de vendas (UC-SIDX-51), e não o valor cheio.
        $pagoNaVenda = '(SELECT COALESCE(SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)), 0) FROM transaction_payments as tp WHERE tp.transaction_id = transactions.id)';
        $pagamentos = app(PagamentoDaVendaPeloFinanceiro::class);
        $falta = static fn (\App\Transaction $v): float => max(0.0, round((float) $v->final_total - (float) $v->getAttribute('total_paid'), 2));
        $overdueSelect = "
            transactions.id,
            transactions.final_total,
            transactions.transaction_date,
            transactions.payment_status,
            transactions.pay_term_number,
            transactions.pay_term_type,
            CASE
                WHEN transactions.pay_term_type='days' THEN DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY)
                WHEN transactions.pay_term_type='months' THEN DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH)
                ELSE NULL
            END as due_date_calc,
            CASE
                WHEN transactions.pay_term_type='days' THEN DATEDIFF(DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY), CURDATE())
                WHEN transactions.pay_term_type='months' THEN DATEDIFF(DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH), CURDATE())
                ELSE NULL
            END as days_to_due_calc,
            COALESCE(contacts.supplier_business_name, contacts.name) as customer_label,
            {$pagoNaVenda} as total_paid
        ";

        // Devedor, vencido e total a receber: só a dívida que a pessoa vê (US-FIN-102). Quem vê tudo soma tudo.
        $dividaDaPessoa = LojasDaPessoa::sql();
        $overdueRows = (clone $base)->whereRaw($dividaDaPessoa)
            ->whereIn('transactions.payment_status', ['due', 'partial'])
            ->whereNotNull('transactions.pay_term_number')
            ->whereNotNull('transactions.pay_term_type')
            ->whereRaw("IF(transactions.pay_term_type='days', DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY) < CURDATE(), DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH) < CURDATE())")
            ->leftJoin('contacts', 'contacts.id', '=', 'transactions.contact_id')
            ->selectRaw($overdueSelect)
            ->get();
        $pagamentos->completarPago($businessId, $overdueRows);

        $overdueCount = $overdueRows->count();
        $overdueValue = round((float) $overdueRows->sum($falta), 2);

        // Ageing buckets — agrupa por abs(days_to_due) (já negativo nas overdue).
        $ageingBuckets = ['0-30d' => 0.0, '30-90d' => 0.0, '90-365d' => 0.0, '>365d' => 0.0];
        foreach ($overdueRows as $row) {
            $days = abs((int) ($row->days_to_due_calc ?? 0));
            $v = $falta($row);
            if ($days <= 30) {
                $ageingBuckets['0-30d'] += $v;
            } elseif ($days <= 90) {
                $ageingBuckets['30-90d'] += $v;
            } elseif ($days <= 365) {
                $ageingBuckets['90-365d'] += $v;
            } else {
                $ageingBuckets['>365d'] += $v;
            }
        }

        // Top devedor — a venda overdue com mais a receber.
        $topDevedor = null;
        $topRow = $overdueRows->sortByDesc($falta)->first();
        if ($topRow) {
            $name = trim((string) ($topRow->customer_label ?? '')) ?: 'Cliente padrão';
            $topDevedor = ['name' => $name, 'total' => $falta($topRow)];
        }

        // Métodos de pagamento — top 5 por SUM(amount) usando o método da ÚLTIMA payment
        // de cada venda final (espelha lógica do SellController.getListSells linha 1462).
        // Mapeia chaves curtas pra labels PT-BR.
        $methodsRaw = DB::table('transaction_payments as tp')
            ->join('transactions', 'transactions.id', '=', 'tp.transaction_id')
            ->where('transactions.business_id', $businessId)
            ->tap(LojasPermitidas::limite())
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->whereNull('transactions.sub_type')
            ->selectRaw('tp.method as method, SUM(tp.amount) as total')
            ->groupBy('tp.method')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $methodLabel = fn (string $m): string => match ($m) {
            'cash'         => 'Dinheiro',
            'card'         => 'Cartão',
            'bank_transfer'=> 'Transferência',
            'cheque'       => 'Cheque',
            'other'        => 'Outro',
            'custom_pay_1' => 'PIX',
            'custom_pay_2' => 'Boleto',
            'custom_pay_3' => 'Crediário',
            ''             => 'Outros',
            default        => ucfirst($m),
        };

        $methodsAgg = $methodsRaw->map(fn ($r) => [
            'method' => $methodLabel((string) ($r->method ?? '')),
            'total'  => (float) $r->total,
        ])->values()->all();

        // Top 5 clientes — sum final_total agrupado por contact.
        $topClientesRaw = (clone $base)
            ->leftJoin('contacts', 'contacts.id', '=', 'transactions.contact_id')
            ->selectRaw("COALESCE(NULLIF(TRIM(COALESCE(contacts.supplier_business_name, contacts.name)), ''), 'Cliente padrão') as name, SUM(transactions.final_total) as total")
            ->groupBy('name')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $topClientes = $topClientesRaw->map(fn ($r) => [
            'name'  => (string) $r->name,
            'total' => (float) $r->total,
        ])->values()->all();

        // Churn ouro — os maiores LTV entre quem parou de comprar.
        //
        // Nao reusa `$base` (Eloquent) de proposito: `DB::table` devolve stdClass e
        // evita os `property.notFound` que o selectRaw gera no PHPStan — mesma forma
        // do `methodsRaw` acima. Em troca, o recorte de tenant e REPETIDO aqui em vez
        // de herdado, e por isso ele aparece explicito nas 4 primeiras linhas.
        //
        // `join` (INNER) e não `leftJoin` de propósito: venda sem cliente
        // identificado vira "Cliente padrão" no card de concentração, onde ele
        // ainda informa. Aqui não — o card existe pra alguém LIGAR pro cliente,
        // e um balde anônimo não é acionável. Mesma razão do filtro de nome
        // vazio: linha sem nome não vira telefonema.
        $churnRaw = DB::table('transactions')
            ->where('transactions.business_id', $businessId)
            ->tap(LojasPermitidas::limite())
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->whereNull('transactions.sub_type')
            ->join('contacts', 'contacts.id', '=', 'transactions.contact_id')
            // Defesa em profundidade (cabeçalho desta classe): a venda já é do tenant,
            // mas se um `contact_id` apontasse pra contato de OUTRO business — dado
            // corrompido — o nome dele apareceria aqui. Vazar nome é pior que perder
            // linha, então o filtro exclui. Tier 0, ADR 0093.
            ->where('contacts.business_id', $businessId)
            ->whereRaw("TRIM(COALESCE(contacts.supplier_business_name, contacts.name, '')) <> ''")
            ->selectRaw(
                "contacts.id as contact_id,
                 COALESCE(NULLIF(TRIM(contacts.supplier_business_name), ''), contacts.name) as name,
                 SUM(transactions.final_total) as ltv,
                 MAX(transactions.transaction_date) as ultima_compra,
                 DATEDIFF(CURDATE(), MAX(transactions.transaction_date)) as dias_inativo"
            )
            ->groupBy('contacts.id', 'contacts.name', 'contacts.supplier_business_name')
            ->havingRaw('DATEDIFF(CURDATE(), MAX(transactions.transaction_date)) > ?', [self::CHURN_DIAS_INATIVO])
            ->orderByDesc('ltv')
            ->limit(self::CHURN_TOP_N)
            ->get();

        $churnOuro = $churnRaw->map(fn ($r) => [
            'name'         => (string) $r->name,
            'ltv'          => (float) $r->ltv,
            'diasInativo'  => (int) $r->dias_inativo,
            'ultimaCompra' => $r->ultima_compra ? Carbon::parse($r->ultima_compra)->toDateString() : null,
        ])->values()->all();

        // Ticket médio + total a receber.
        $aggregates = (clone $base)
            ->selectRaw("COUNT(*) as c, SUM(final_total) as s, SUM(CASE WHEN payment_status != 'paid' AND ({$dividaDaPessoa}) THEN GREATEST(0, final_total - {$pagoNaVenda}) ELSE 0 END) as a_receber")
            ->first();

        $ticketMedio = ($aggregates && $aggregates->c > 0) ? (float) ($aggregates->s / $aggregates->c) : 0.0;
        $totalAReceber = $aggregates ? max(0.0, round((float) $aggregates->a_receber
            - $pagamentos->recebidoSoNoFinanceiro($businessId, (clone $base)->where('transactions.payment_status', '!=', 'paid')->whereRaw($dividaDaPessoa), true), 2)) : 0.0;

        return [
            'overdueCount'   => $overdueCount,
            'overdueValue'   => $overdueValue,
            'ageingBuckets'  => $ageingBuckets,
            'methodsAgg'     => $methodsAgg,
            'topClientes'    => $topClientes,
            'topDevedor'     => $topDevedor,
            'ticketMedio'    => $ticketMedio,
            'totalAReceber'  => $totalAReceber,
            'churnOuro'      => $churnOuro,
        ];
    }
}
