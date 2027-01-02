<?php

namespace App\Http\Controllers;

use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\CustomerGroup;
use App\Http\Middleware\ConfereLeitura;
use App\NotificationTemplate;
use App\Notifications\CustomerNotification;
use App\PurchaseLine;
use App\Services\Pessoas\LojasDaPessoa;
use App\Transaction;
use App\TransactionPayment;
use App\User;
use App\Utils\ContactUtil;
use App\Utils\ModuleUtil;
use App\Utils\NotificationUtil;
use App\Utils\TransactionUtil;
use App\Utils\Util;
use DB;
use Excel;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;
use Yajra\DataTables\Facades\DataTables;
use App\Events\ContactCreatedOrModified;
use App\Http\Requests\Cliente\StoreContactRequest;
use App\Http\Requests\Cliente\UpdateContactRequest;
use App\Support\BR\EnderecoDoContato;
use App\Support\BR\Uf;
use App\Support\MesmaVersao;
use Inertia\Inertia;

class ContactController extends Controller
{
    /** Anexos do cliente: documentos e imagens. Fora de propósito: html, svg, xml, js (abrem como página). */
    private const ANEXO_EXTENSOES = 'pdf,jpg,jpeg,png,gif,webp,heic,doc,docx,xls,xlsx,odt,ods,rtf,txt,csv,zip';

    /**
     * W1-B3 — Helper MWART pra checar feature flag `cliente_*` por business.
     * Vazia em business_ids = todos os businesses; lista = só os listados.
     * Ver `config/mwart.php` + ADR 0104.
     */
    private function shouldRenderInertiaCliente(string $flag, int $business_id): bool
    {
        if (! config("mwart.{$flag}.enabled")) {
            return false;
        }
        $allowedBizIds = config("mwart.{$flag}.business_ids", []);
        if (empty($allowedBizIds)) {
            return true;
        }
        return in_array($business_id, $allowedBizIds, true);
    }

    /**
     * Detecta XHR LEGACY (DataTable Yajra, jQuery AJAX, autocomplete) — exclui
     * Inertia partial reload que ALSO seta X-Requested-With: XMLHttpRequest.
     *
     * Bug pré-existente 2026-05-21: ativar MWART_CLIENTE_INDEX=true expôs collision —
     * Inertia partial reload pra carregar Inertia::defer caía nos branches
     * `if (request()->ajax())` retornando DataTable JSON cru → Inertia client erra
     * "All Inertia requests must receive a valid Inertia response".
     *
     * Fix: usar este helper em vez de `request()->ajax()` direto em TODOS os
     * branches que retornam JSON (DataTable/autocomplete/contact lookup). Inertia
     * envia header `X-Inertia: true` que diferencia das XHR legacy.
     *
     * Ver: PR #1299 fix/contact-controller-inertia-ajax-collision (2026-05-21).
     */
    private function isLegacyAjax(): bool
    {
        return request()->ajax() && ! request()->hasHeader('X-Inertia');
    }

    /**
     * Wave C US-CRM-065 — Paginador de vendas do contato pra SalesTab React.
     * Multi-tenant Tier 0 (ADR 0093): business_id scope obrigatório em TODO query.
     * Espelha shape esperado pelo `SalesPaginator` em resources/js/Pages/Cliente/_show/SalesTab.tsx.
     */
    private function buildClienteSalesPaginator(int $contactId, int $businessId, Request $req): array
    {
        $startDate = $req->query('customer_sales_start');
        $endDate = $req->query('customer_sales_end');
        $status = $req->query('customer_sales_status');
        $q = trim((string) $req->query('customer_sales_q', ''));
        $page = max(1, (int) $req->query('customer_sales_page', 1));

        // FIX 2026-05-21: `transactions.total_paid` NÃO existe no schema UltimatePOS.
        // Pagamentos vivem em `transaction_payments.amount` (1:N). Subquery scalar inline.
        $totalPaidExpr = '(SELECT COALESCE(SUM(IF(is_return = 1, -amount, amount)), 0) FROM transaction_payments WHERE transaction_payments.transaction_id = transactions.id)';
        $query = Transaction::where('transactions.business_id', $businessId)
            ->where('contact_id', $contactId)
            ->where('type', 'sell')
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereRaw(LojasDaPessoa::sql())
            ->leftJoin('business_locations as bl', 'transactions.location_id', '=', 'bl.id')
            ->select(
                'transactions.id',
                'transactions.invoice_no',
                'transactions.ref_no',
                'transactions.transaction_date',
                'transactions.final_total',
                DB::raw("{$totalPaidExpr} AS total_paid"),
                'transactions.payment_status',
                'transactions.status',
                'bl.name as location_name',
            );

        if ($startDate) {
            $query->whereDate('transactions.transaction_date', '>=', $startDate);
        }
        if ($endDate) {
            $query->whereDate('transactions.transaction_date', '<=', $endDate);
        }
        if ($status && in_array($status, ['paid', 'due', 'partial', 'overdue'], true)) {
            $query->where('transactions.payment_status', $status);
        }
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('transactions.invoice_no', 'like', "%{$q}%")
                    ->orWhere('transactions.ref_no', 'like', "%{$q}%");
            });
        }

        $paginator = $query->orderByDesc('transactions.transaction_date')
            ->paginate(20, ['*'], 'customer_sales_page', $page);
        // O que o Financeiro recebeu também conta como pago, como na lista de vendas (UC-SH-21).
        app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->completarPago($businessId, $paginator->getCollection());

        return [
            'data' => $paginator->getCollection()->map(fn ($tx) => [
                'id' => (int) $tx->id,
                'invoice_no' => (string) $tx->invoice_no,
                'ref_no' => $tx->ref_no,
                'transaction_date' => optional($tx->transaction_date)->toIso8601String(),
                'final_total' => (float) $tx->final_total,
                'total_paid' => (float) $tx->total_paid,
                'total_due' => (float) (((float) $tx->final_total) - ((float) $tx->total_paid)),
                'payment_status' => (string) $tx->payment_status,
                'status' => (string) $tx->status,
                'location_name' => $tx->location_name,
            ])->all(),
            'total' => $paginator->total(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
            'links' => collect($paginator->linkCollection() ?? $paginator->toArray()['links'] ?? [])->map(fn ($l) => [
                'url' => $l['url'] ?? null,
                'label' => (string) ($l['label'] ?? ''),
                'active' => (bool) ($l['active'] ?? false),
            ])->all(),
        ];
    }

    /**
     * Fix 2026-06-08 — Endpoint JSON das vendas do contato pro SalesTab self-fetch.
     *
     * Bug: no paradigma drawer 760px (ADR 0179, MWART_CLIENTE_INDEX) o SalesTab
     * dentro de OssTab recebia `sales=undefined` e NÃO tinha carga inicial — só
     * buscava ao filtrar/paginar. Resultado: skeleton infinito, "as vendas não
     * aparecem no cadastro de cliente". No Show.tsx full-page funcionava porque o
     * `<Deferred data="sales">` dispara o Inertia::defer; o drawer não tem esse
     * wrapper. Este endpoint dá ao SalesTab uma fonte AJAX (espelha o padrão
     * self-fetch de PaymentsTab `/contacts/payments/{id}` e anexos).
     *
     * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): contato resolvido DENTRO do
     * business (404 cross-tenant) + buildClienteSalesPaginator já força
     * business_id em todo query.
     *
     * GET /cliente/{id}/sales-json  (?customer_sales_start/_end/_status/_q/_page)
     */
    public function salesJson($id)
    {
        if (! auth()->user()->can('customer.view') && ! auth()->user()->can('customer.view_own')
            && ! auth()->user()->can('supplier.view') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // 404 cross-tenant: o contato precisa existir DENTRO do business.
        $this->exigirAcessoAoContato(\App\Contact::where('business_id', $business_id)->findOrFail($id));

        // UC-VLOJ-590 — o botão "Receber pagamento" da gaveta só existe com a cobrança de atraso ligada.
        $receber = auth()->user()->can('sell.payments') && app(\App\Services\Loja\CobrancaDoAtraso::class)->ligada((int) $business_id);

        return response()->json(
            $this->buildClienteSalesPaginator((int) $id, (int) $business_id, request()) + ($receber ? ['pode_receber' => true] : [])
        );
    }

    /**
     * Fix 2026-06-08 — Endpoint JSON dos pagamentos do contato pro PaymentsTab self-fetch.
     *
     * O legado GET /contacts/payments/{id} devolve Blade HTML (modal DataTable),
     * deixando a aba "Pagamentos" do drawer presa em "Aguardando wiring". Este
     * entrega JSON limpo no shape do `PaymentRow` (PaymentsTab.tsx).
     *
     * Multi-tenant Tier 0 (ADR 0093): contato resolvido DENTRO do business +
     * scope business_id em transaction_payments. PII §LGPD: bank_account_number
     * mascarado (nunca em claro).
     *
     * GET /cliente/{id}/payments-json
     */
    public function paymentsJson($id)
    {
        if (! auth()->user()->can('customer.view') && ! auth()->user()->can('customer.view_own')
            && ! auth()->user()->can('supplier.view') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $this->exigirAcessoAoContato(\App\Contact::where('business_id', $business_id)->findOrFail($id));

        // A mesma porta do detalhe da compra (PurchaseController::show).
        $abreCompra = auth()->user()->can('purchase.view') || auth()->user()->can('view_own_purchase');
        $payments = TransactionPayment::leftJoin('transactions as t', 'transaction_payments.transaction_id', '=', 't.id')
            ->leftJoin('transaction_payments as parent_payment', 'transaction_payments.parent_id', '=', 'parent_payment.id')
            ->where('transaction_payments.business_id', $business_id)
            ->whereNull('transaction_payments.parent_id')
            ->where('transaction_payments.payment_for', $id)
            // Compra paga de uma vez: o pagamento é o total dela.
            ->when(! app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veTotal((int) $business_id), fn ($q) => $q->where(fn ($w) => $w->whereNull('t.type')->orWhereNotIn('t.type', \App\Services\Estoque\CustoSoParaQuemVe::DOCUMENTOS)))
            ->tap(\App\Services\Acesso\LojasPermitidas::limite('t.location_id'))
            ->select(
                'transaction_payments.id',
                'transaction_payments.amount',
                'transaction_payments.is_return',
                'transaction_payments.method',
                'transaction_payments.paid_on',
                'transaction_payments.payment_ref_no',
                'transaction_payments.parent_id',
                't.invoice_no',
                't.ref_no',
                't.type as transaction_type',
                't.id as transaction_id',
                'transaction_payments.cheque_number',
                'transaction_payments.card_transaction_number',
                'transaction_payments.bank_account_number',
                'parent_payment.payment_ref_no as parent_payment_ref_no',
            )
            ->groupBy('transaction_payments.id')
            ->orderByDesc('transaction_payments.paid_on')
            ->get()
            ->map(fn ($p) => [
                'id' => (int) $p->id,
                'paid_on' => $p->paid_on ? \Illuminate\Support\Carbon::parse($p->paid_on)->toIso8601String() : null,
                'payment_ref_no' => (string) ($p->payment_ref_no ?? ''),
                'parent_payment_ref_no' => $p->parent_payment_ref_no,
                'amount' => (float) $p->amount,
                'is_return' => (int) $p->is_return,
                'method' => (string) ($p->method ?? ''),
                'invoice_no' => $p->invoice_no,
                'ref_no' => $p->ref_no,
                'transaction_id' => $p->transaction_id !== null ? (int) $p->transaction_id : null,
                'transaction_type' => $p->transaction_type,
                'abre_compra' => $abreCompra && $p->getAttribute('transaction_type') === 'purchase',
                'cheque_number' => $p->cheque_number,
                'card_transaction_number' => $p->card_transaction_number,
                // PII (ADR 0093 §LGPD): nunca devolver número de conta em claro.
                'bank_account_number' => $p->bank_account_number
                    ? '****' . substr((string) $p->bank_account_number, -4)
                    : null,
                'parent_id' => $p->parent_id !== null ? (int) $p->parent_id : null,
            ])
            ->all();

        return response()->json(['payments' => $payments]);
    }

    /**
     * Fix 2026-06-08 — Endpoint JSON dos pontos (reward points) pro RewardPointsTab
     * self-fetch. Espelha o defer 'reward_points' do show() (mesmo shape/limite).
     * Tier 0: contato DENTRO do business + scope business_id no histórico.
     *
     * GET /cliente/{id}/rewards-json
     */
    public function rewardsJson($id)
    {
        if (! auth()->user()->can('customer.view') && ! auth()->user()->can('customer.view_own')
            && ! auth()->user()->can('supplier.view') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $this->exigirAcessoAoContato(\App\Contact::where('business_id', $business_id)->findOrFail($id));
        $contact = $this->contactUtil->getContactInfo($business_id, $id);
        // Não acontece depois do findOrFail acima, mas getContactInfo devolve Contact|null.
        if ($contact === null) {
            abort(404);
        }

        $enabled = request()->session()->get('business.enable_rp') == 1
            && in_array($contact->type, ['customer', 'both'], true);

        if (! $enabled) {
            return response()->json(['enabled' => false, 'rp_name' => '', 'summary' => null, 'history' => []]);
        }

        return response()->json([
            'enabled' => true,
            'rp_name' => (string) (request()->session()->get('business.rp_name') ?? 'Pontos'),
            'summary' => [
                'total_earned' => (int) ($contact->total_rp ?? 0),
                'total_used' => (int) ($contact->total_rp_used ?? 0),
                'total_expired' => (int) ($contact->total_rp_expired ?? 0),
                'balance' => (int) (((int) ($contact->total_rp ?? 0)) - ((int) ($contact->total_rp_used ?? 0)) - ((int) ($contact->total_rp_expired ?? 0))),
            ],
            'history' => Transaction::where('transactions.business_id', $business_id)
                ->where('transactions.contact_id', $id)
                ->whereRaw(LojasDaPessoa::sql())
                ->where(function ($q) {
                    $q->where('transactions.rp_earned', '>', 0)
                      ->orWhere('transactions.rp_redeemed', '>', 0);
                })
                ->orderByDesc('transactions.transaction_date')
                ->limit(100)
                ->get(['id', 'invoice_no', 'transaction_date', 'final_total', 'rp_earned', 'rp_redeemed', 'rp_redeemed_amount'])
                ->map(fn ($tx) => [
                    'id' => (int) $tx->id,
                    'invoice_no' => (string) ($tx->invoice_no ?? ''),
                    'transaction_date' => optional($tx->transaction_date)->toIso8601String(),
                    'final_total' => (float) $tx->final_total,
                    'rp_earned' => (int) ($tx->rp_earned ?? 0),
                    'rp_redeemed' => (int) ($tx->rp_redeemed ?? 0),
                    'rp_redeemed_amount' => (float) ($tx->rp_redeemed_amount ?? 0),
                ])
                ->all(),
        ]);
    }

    /**
     * Fix 2026-06-08 — Endpoint JSON das assinaturas pro SubscriptionsTab self-fetch.
     * Espelha o defer 'subscriptions' do show() (recur is_recurring=1, pai da série).
     * Tier 0: contato DENTRO do business + scope business_id.
     *
     * GET /cliente/{id}/subscriptions-json
     */
    public function subscriptionsJson($id)
    {
        if (! auth()->user()->can('customer.view') && ! auth()->user()->can('customer.view_own')
            && ! auth()->user()->can('supplier.view') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $this->exigirAcessoAoContato(\App\Contact::where('business_id', $business_id)->findOrFail($id));

        return response()->json(
            Transaction::where('transactions.business_id', $business_id)
                ->where('transactions.contact_id', $id)
                ->whereRaw(LojasDaPessoa::sql())
                ->where('transactions.is_recurring', 1)
                ->whereNull('transactions.recur_parent_id')
                ->leftJoin('business_locations as bl_sub', 'transactions.location_id', '=', 'bl_sub.id')
                ->orderByDesc('transactions.transaction_date')
                ->limit(100)
                ->get([
                    'transactions.id',
                    'transactions.subscription_no',
                    'transactions.transaction_date',
                    'transactions.recur_interval',
                    'transactions.recur_interval_type',
                    'transactions.recur_repetitions',
                    'transactions.recur_stopped_on',
                    'bl_sub.name as location_name',
                ])
                ->map(fn ($s) => [
                    'id' => (int) $s->id,
                    'subscription_no' => (string) ($s->subscription_no ?? ''),
                    'transaction_date' => optional($s->transaction_date)->toIso8601String(),
                    'recur_interval' => (int) ($s->recur_interval ?? 0),
                    'recur_interval_type' => (string) ($s->recur_interval_type ?? ''),
                    'recur_repetitions' => (int) ($s->recur_repetitions ?? 0),
                    'recur_stopped_on' => optional($s->recur_stopped_on)->toIso8601String(),
                    'location_name' => $s->location_name,
                    'generated_count' => (int) Transaction::where('business_id', $business_id)
                        ->where('recur_parent_id', $s->id)
                        ->count(),
                ])
                ->all()
        );
    }

    /**
     * As mensalidades da Cobrança Recorrente do cliente (rb_subscriptions + últimas faturas +
     * NFS-e de cada uma), para a aba Assinaturas do drawer. Ao lado da recorrência antiga
     * (`subscriptionsJson`), que segue igual.
     *
     * Sem o pacote `recurringbilling_module` ou sem `recurringbilling.access`, responde
     * `{disponivel: false}` e a aba não mostra o bloco (UC-CIDX-51).
     * Tier 0: contato DENTRO do business + `business_id` explícito em toda consulta.
     *
     * GET /cliente/{id}/mensalidades-json
     */
    public function mensalidadesJson($id)
    {
        if (! auth()->user()->can('customer.view') && ! auth()->user()->can('customer.view_own')
            && ! auth()->user()->can('supplier.view') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) request()->session()->get('user.business_id');
        $contato = \App\Contact::where('business_id', $business_id)->findOrFail($id);
        $this->exigirAcessoAoContato($contato);

        if (! class_exists(\Modules\RecurringBilling\Services\AssinaturasDoContato::class)
            || ! \Modules\RecurringBilling\Services\AssinaturasDoContato::podeVer($business_id)) {
            return response()->json(['disponivel' => false, 'assinaturas' => []]);
        }

        return response()->json([
            'disponivel' => true,
            'assinaturas' => \Modules\RecurringBilling\Services\AssinaturasDoContato::listar($business_id, (int) $contato->id),
            // Filtro da lista da Recorrência pelo nome do cliente: a primeira assinatura abre no
            // drawer. Nome, não CPF/CNPJ: documento não vai em URL.
            'busca' => (string) $contato->name,
        ]);
    }

    /**
     * Pessoas de contato do cliente (usuários CRM com `crm_contact_id`), para a sub-aba
     * Operações › Pessoas da gaveta. Espelha o defer `contact_persons` do show(). Antes a gaveta
     * passava `undefined` e a aba ficava em "Carregando pessoas de contato…" para sempre, sem
     * nenhuma requisição (medição 2026-11-25, A-02).
     * Tier 0: contato DENTRO do business + mesmo escopo "só os próprios" das outras abas.
     *
     * GET /cliente/{id}/pessoas-json
     */
    public function pessoasJson($id)
    {
        if (! auth()->user()->can('customer.view') && ! auth()->user()->can('customer.view_own')
            && ! auth()->user()->can('supplier.view') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $this->exigirAcessoAoContato(\App\Contact::where('business_id', $business_id)->findOrFail($id));

        return response()->json($this->pessoasDeContato((int) $business_id, (int) $id));
    }

    /**
     * Pessoas de contato (usuários CRM com `crm_contact_id`) de um contato, só da empresa.
     * Uma fonte para a ficha cheia (`show()`, defer `contact_persons`) e para a gaveta
     * (`pessoasJson`). Multi-tenant Tier 0: `business_id` explícito.
     */
    private function pessoasDeContato(int $businessId, int $contactId): array
    {
        return User::where('business_id', $businessId)
            ->where('crm_contact_id', $contactId)
            ->orderBy('first_name')
            ->limit(200)
            ->get(['id', 'username', 'email', 'surname', 'first_name', 'last_name', 'crm_department', 'crm_designation'])
            ->map(fn ($u) => [
                'id' => (int) $u->id,
                'username' => (string) ($u->username ?? ''),
                'email' => $u->email,
                'full_name' => trim(($u->surname ?? '') . ' ' . ($u->first_name ?? '') . ' ' . ($u->last_name ?? '')),
                'department' => $u->crm_department,
                'designation' => $u->crm_designation,
            ])
            ->all();
    }

    /**
     * Wave Onda 1 PR D 2026-05-26 — Paginador de veículos do contato (frota Martinho).
     *
     * Multi-tenant Tier 0 (ADR 0093): business_id scope obrigatório.
     * Reutiliza schema `vehicles` do Modules/OficinaAuto (ADR 0137) — coluna
     * `contact_id` já liga veículo ao cliente. Sem migration nova.
     *
     * Caller (show()) é responsável por gate `oficinaauto_enabled` —
     * este helper NÃO checa o módulo (pra facilitar reuso futuro em outros contextos).
     *
     * Query string: `vehicles_q` (LIKE placa/secondary_plate/chassis), `vehicles_page`.
     */
    private function buildClienteVehiclesPaginator(int $contactId, int $businessId, Request $req): array
    {
        $q = trim((string) $req->query('vehicles_q', ''));
        $page = max(1, (int) $req->query('vehicles_page', 1));

        $query = \Modules\OficinaAuto\Entities\Vehicle::where('business_id', $businessId)
            ->where('contact_id', $contactId);

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('plate', 'like', "%{$q}%")
                    ->orWhere('secondary_plate', 'like', "%{$q}%")
                    ->orWhere('chassis', 'like', "%{$q}%");
            });
        }

        $paginator = $query->orderByDesc('id')->paginate(20, ['*'], 'vehicles_page', $page);

        return [
            'data' => $paginator->getCollection()->map(fn ($v) => [
                'id' => (int) $v->id,
                'plate' => (string) $v->plate,
                'secondary_plate' => $v->secondary_plate,
                'chassis' => $v->chassis,
                'manufacture_year' => $v->manufacture_year,
                'model_year' => $v->model_year,
                'renavam' => $v->renavam,
                'vehicle_type' => (string) ($v->vehicle_type ?? ''),
                'current_status' => (string) ($v->current_status ?? ''),
                'color' => $v->color,
                'fuel_type' => $v->fuel_type,
                'mileage_at_entry' => $v->mileage_at_entry,
                'notes' => $v->notes,
            ])->all(),
            'total' => $paginator->total(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }

    /**
     * W1-B3 — Mascara CNPJ/CPF pra display client-side.
     * NUNCA enviar plain digits — ADR 0093 PII §LGPD Art.7.
     */
    private function maskTaxNumber(?string $taxNumber): ?string
    {
        if (empty($taxNumber)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $taxNumber);
        if (strlen($digits) === 11) {
            return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $digits);
        }
        if (strlen($digits) === 14) {
            return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $digits);
        }
        return $taxNumber;
    }

    protected $commonUtil;

    protected $contactUtil;

    protected $transactionUtil;

    protected $moduleUtil;

    protected $notificationUtil;

    /**
     * Constructor
     *
     * @param  Util  $commonUtil
     * @return void
     */
    public function __construct(
        Util $commonUtil,
        ModuleUtil $moduleUtil,
        TransactionUtil $transactionUtil,
        NotificationUtil $notificationUtil,
        ContactUtil $contactUtil
    ) {
        $this->commonUtil = $commonUtil;
        $this->contactUtil = $contactUtil;
        $this->moduleUtil = $moduleUtil;
        $this->transactionUtil = $transactionUtil;
        $this->notificationUtil = $notificationUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $business_id = request()->session()->get('user.business_id');

        $type = request()->get('type');

        // ADR 0188 (multi-type 2026-05-24) + ADR 0246 (Outros 2026-06-03) + Wagner 2026-05-25:
        // whitelist canon alinhada com $inertiaTypes abaixo. Antes era ['supplier', 'customer']
        // UPOS legacy → /contacts?type=all/employee/representative caía em redirect()->back()
        // (bug: usuário em /sells clicava em "Contatos" sidebar → voltava pra /sells).
        // ADR 0246: adicionado 'other' — sem isso, ?type=other rejeitado e cai default 'customer'
        // (bug Wagner reportou 2026-06-04 pós-deploy PR #2205: aba Outros mostrava Clientes).
        $types = ['supplier', 'customer', 'employee', 'representative', 'other', 'all'];

        if (empty($type) || ! in_array($type, $types)) {
            return redirect()->back();
        }

        // Gate de leitura de contato — vale para TODOS os caminhos do index (React, casca Blade e
        // AJAX), com a mesma regra de indexCustomer/indexSupplier. Antes ficava só dentro do ramo
        // React: com a flag `cliente_index` desligada, a casca Blade abria 200 para quem não tem
        // permissão, expondo os nomes dos usuários (User::forDropdown) e os grupos de cliente
        // (achado 2026-10-01, DEMO-03 do #8428 — ContatosListaExigePermissaoTest).
        // Fornecedor usa supplier.*; os demais papéis seguem mapeados em customer.* (ADR 0188);
        // 'all' passa com qualquer um dos dois.
        $u = auth()->user();
        $veCliente = $u->can('customer.view') || $u->can('customer.view_own');
        $veFornecedor = $u->can('supplier.view') || $u->can('supplier.view_own');
        $podeVer = match ($type) {
            'supplier' => $veFornecedor,
            'all' => $veCliente || $veFornecedor,
            default => $veCliente,
        };
        if (! $podeVer) {
            abort(403, 'Unauthorized action.');
        }

        if ($this->isLegacyAjax()) {
            ConfereLeitura::exigir($u, 'devido'); // a lista antiga traz saldo e devolução em toda linha
            if ($type == 'supplier') {
                return $this->indexSupplier();
            } elseif ($type == 'customer') {
                return $this->indexCustomer();
            } else {
                // ADR 0188 — papéis novos (employee/representative/all) caem no branch
                // Inertia abaixo. AJAX legacy não suporta esses tipos.
                exit('Not Found');
            }
        }

        // Thread cliente/04 ([W] 2026-10-14): a lista é só React. A casca Blade (`contact.index`) foi
        // apagada e a lista deixou de ler `mwart.cliente_index`, que já valia para todas as empresas.
        // ADR 0188 + ADR 0246 — os 6 tipos de $types acima. Permissões Spatie seguem mapeadas pra
        // 'customer.*' (UPOS legacy), com 'supplier.*' só onde o gate acima já distingue.
        return Inertia::render('Cliente/Index', [
            'activeType' => $type,
            // Três grupos de defer, buscados em paralelo. No grupo único eles vinham numa só requisição
            // e a tabela esperava KPIs e contadores: medido em produção em 2026-11-25 (empresa 1), a
            // aba Todos levava 2,35 s nos três juntos contra 1,20 s só a tabela (A-13). O piso de
            // ~0,9 s por requisição é do servidor e vale até para os 392 bytes dos KPIs.
            'kpis' => Inertia::defer(fn () => $this->buildClienteIndexKpis((int) $business_id, $type), 'kpis'),
            // ADR 0189 v3.1 + LEARNINGS AP18 (2026-05-25): counters por papel canon
            // pro PageHeader Zona C subnav. Backend devolve count(*) por tipo;
            // frontend NUNCA recalcula via rows.filter (rows traz só tipo ativo,
            // server-side filtered → outros tipos retornariam 0 — bug visível).
            'tab_counts' => Inertia::defer(fn () => $this->buildClienteIndexTabCounts((int) $business_id), 'tab_counts'),
            'customers' => Inertia::defer(fn () => $this->buildClienteIndexCustomers((int) $business_id, $type)),
            // UC-CIDX-54 — `/cliente/{id}` redireciona para `?contact_id={id}`: a ficha pedida no link
            // vem à parte, porque pode não estar na página atual nem na aba ativa.
            'contatoDoLink' => request()->integer('contact_id') > 0
                ? Inertia::defer(fn () => $this->contatoDoLink((int) $business_id, request()->integer('contact_id')), 'contato_do_link')
                : null,
            'permissions' => [
                'create' => auth()->user()->can('customer.create'),
                'view' => auth()->user()->can('customer.view') || auth()->user()->can('customer.view_own'),
                'import' => auth()->user()->can('customer.create'),
                // Exclusão (soft delete) — destroy() já valida o mesmo can()
                // + bloqueia se houver transação + escopo business_id (Tier 0).
                // OR supplier.delete cobre a aba Fornecedores. Wagner 2026-06-08.
                'delete' => auth()->user()->can('customer.delete') || auth()->user()->can('supplier.delete'),
                // Ativar/Desativar cadastro no ⋮ da linha — updateStatus() valida o mesmo can().
                'update' => auth()->user()->can('customer.update') || auth()->user()->can('supplier.update'),
                // Grupos de clientes (/customer-group) e Mapa de clientes (/contacts/map) exigem
                // customer.view; quem só tem customer.view_own recebia 403 ao clicar.
                'view_all' => auth()->user()->can('customer.view'),
                // UC-SEGU-41 — sem isto a lista vem sem saldo e a gaveta sem as abas de venda e pagamento.
                'ver_valores' => ConfereLeitura::le(auth()->user(), 'devido'),
            ],
            // Tabela de preço REAL pro drawer Comercial (ADR 0093 scope).
            // [{id,name}] das customer_groups do business — substitui o
            // dropdown fake hardcoded (padrao/varejo/atacado/parceiro).
            // biz=164 Martinho: MECÂNICA / FABRICANTE / FINAL.
            'priceGroups' => CustomerGroup::where('business_id', $business_id)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($g) => ['id' => (int) $g->id, 'name' => (string) $g->name])
                ->all(),
            // P-087 — tabelas de preço (selling_price_groups) do business, para a tabela
            // própria do cliente no drawer Comercial. Tier 0: só as da empresa da sessão.
            'sellingPriceGroups' => DB::table('selling_price_groups')
                ->where('business_id', $business_id)
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($g) => ['id' => (int) $g->id, 'name' => (string) $g->name])
                ->all(),
            // Wagner 2026-05-27 — gate sub-tab "Placas" do OssTab drawer.
            // Daniela @ Martinho: ve placas no drawer apenas se OficinaAuto
            // ativo. biz=4 Larissa vestuario nao ve (graceful default false).
            'oficinaauto_enabled' => (bool) $this->moduleUtil->isModuleInstalled('OficinaAuto'),
            // UC-VLOJ-806: a loja que usa os tamanhos os vê também na cliente gravada como pessoa jurídica (a venda não grava o tipo).
            'tamanhosDaCliente' => app(\App\Services\Loja\RegrasDaLoja::class)->ligada((int) $business_id, 'tamanho_da_cliente')
                || app(\App\Services\Loja\RegrasDaLoja::class)->ligada((int) $business_id, 'campanhas_da_loja'),
        ]);
    }

    /**
     * Restringe a lista a "só os próprios" para quem tem `X.view_own` sem `X.view` — a MESMA regra
     * do caminho antigo (Contact::scopeOnlyCustomers / scopeOnlySuppliers / scopeOnlyOwnContact):
     * `contacts.created_by = usuário` OU contato compartilhado em `user_contact_access`.
     * Antes os builders do React não aplicavam: quem tinha só view_own via a lista inteira da
     * empresa (achado 2026-10-01 — ContatosViewOwnTest). Fornecedor usa supplier.*, os demais
     * papéis customer.* (ADR 0188); 'all' restringe se qualquer um dos dois for só-próprios.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $q
     * @return mixed
     */
    private function applyViewOwnFilter($q, string $type)
    {
        // Regra única com a API do app das lojas (#8469): ver App\Services\Pessoas\PessoaEscopo.
        return \App\Services\Pessoas\PessoaEscopo::viewOwn($q, $type, auth()->user());
    }

    /**
     * ADR 0188 — Aplica filtro por papel canônico em Builder · prefere flags `is_X`
     * aditivas (migration 2026_05_24_200000) com fallback `type` enum UPOS legacy
     * pra ambientes pré-migration ou se a coluna for dropada por rollback.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $q
     * @return mixed Builder com filter aplicado (encadeável).
     */
    private function applyContactTypeFilter($q, string $type)
    {
        return \App\Services\Pessoas\PessoaEscopo::papel($q, $type);
    }

    /**
     * W1-B3 — Constrói KPIs da listagem de clientes pra Inertia/React.
     * Multi-tenant: scoped por `business_id` ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
     */
    private function buildClienteIndexKpis(int $business_id, string $type = 'customer'): array
    {
        $base = Contact::where('contacts.business_id', $business_id);
        // ADR 0188 — filtra via flag aditiva `is_X` se a coluna existir (migration
        // rodou). Fallback `type` enum legacy UPOS pra ambientes pré-migration.
        $base = $this->applyContactTypeFilter($base, $type);
        $base = $this->applyViewOwnFilter($base, $type);

        $total = (clone $base)->count();
        $com_os_aberta = (clone $base)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                  ->from('transactions')
                  ->whereColumn('transactions.contact_id', 'contacts.id')
                  ->where('transactions.type', 'sell')
                  ->whereRaw(LojasDaPessoa::sql())->whereIn('transactions.payment_status', ['due', 'partial'])
                  ->where(fn ($w) => Transaction::filtrarSemBonificacao($w, 'transactions.sub_type'));
            })
            ->count();
        $com_atraso = (clone $base)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                  ->from('transactions')
                  ->whereColumn('transactions.contact_id', 'contacts.id')
                  ->where('transactions.type', 'sell')
                  ->whereRaw(LojasDaPessoa::sql())->whereIn('transactions.payment_status', ['due', 'partial'])
                  ->where(fn ($w) => Transaction::filtrarSemBonificacao($w, 'transactions.sub_type'))
                  ->whereNotNull('transactions.due_date')
                  ->where('transactions.due_date', '<', now());
            })
            ->count();
        // A-15 (2026-11-26) — "Com saldo" do protótipo (`clientes-page.jsx`: `comSaldo` = clientes
        // com saldo > 0, vencido ou não) não é `com_atraso` (só os vencidos). Conta contatos com
        // venda a receber (due/partial, sem bonificação). Só contagem — nenhum valor é calculado.
        // UC-CIDX-28. Nota: hoje `com_os_aberta` usa o mesmo predicado de pagamento; é outro defeito.
        $com_saldo = (clone $base)
            ->whereExists(function ($q) use ($business_id) {
                $q->select(DB::raw(1))
                  ->from('transactions')
                  ->whereColumn('transactions.contact_id', 'contacts.id')
                  ->where('transactions.business_id', $business_id)
                  ->where('transactions.type', 'sell')
                  ->whereRaw(LojasDaPessoa::sql())->whereIn('transactions.payment_status', ['due', 'partial'])
                  ->where(fn ($w) => Transaction::filtrarSemBonificacao($w, 'transactions.sub_type'));
            })
            ->count();
        // FIX 2026-05-21: `transactions.total_paid` NÃO existe no schema UltimatePOS.
        // Pagamentos estão em `transaction_payments.amount` (1:N). Subquery scalar.
        $totalPaidSub = '(SELECT COALESCE(SUM(IF(is_return = 1, -amount, amount)), 0) FROM transaction_payments WHERE transaction_payments.transaction_id = transactions.id)';
        $em_aberto = Transaction::where('transactions.business_id', $business_id)
            ->where('transactions.type', 'sell')
            ->whereRaw(LojasDaPessoa::sql())->whereIn('transactions.payment_status', ['due', 'partial'])
            ->where(fn ($w) => Transaction::filtrarSemBonificacao($w, 'transactions.sub_type'));
        // Menos o que já entrou pelo Financeiro, a mesma conta da lista de vendas (UC-SH-21).
        $valor_total_aberto = round((float) (clone $em_aberto)->sum(DB::raw("final_total - {$totalPaidSub}"))
            - app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebidoSoNoFinanceiro((int) $business_id, $em_aberto, true), 2);

        // Onda 3 (2026-06-12) — counts reais server-side dos 3 KPIs que vinham
        // estimados client-side sobre a página (50 rows): VIPs · Sem compra 90d · Novos.
        // Fecha o "número sem prova" do placar (charter Goal "Onda 3 plug backend").
        $vips = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'vip')
            ? (clone $base)->where('contacts.vip', 1)->count()
            : 0;

        $novos_mes = (clone $base)
            ->where('contacts.created_at', '>=', now()->startOfMonth())
            ->count();

        // "Sem compra 90d" (risco churn) = JÁ comprou (venda não-draft) mas NADA nos
        // últimos 90d. Alinha com a FrescorPill (last_purchase_at = MAX(transaction_date
        // WHERE status NOT IN ('draft','cancelled'))) — não conta nunca-comprou (esses são "sem histórico",
        // não churn). Subquery scoped por business_id (Tier 0 explícito · ADR 0093).
        $sem_compra_90d = (clone $base)
            ->whereExists(function ($q) use ($business_id) {
                $q->select(DB::raw(1))->from('transactions')
                  ->whereColumn('transactions.contact_id', 'contacts.id')
                  ->where('transactions.business_id', $business_id)
                  ->where('transactions.type', 'sell')
                  ->whereNotIn('transactions.status', ['draft', 'cancelled']);
            })
            ->whereNotExists(function ($q) use ($business_id) {
                $q->select(DB::raw(1))->from('transactions')
                  ->whereColumn('transactions.contact_id', 'contacts.id')
                  ->where('transactions.business_id', $business_id)
                  ->where('transactions.type', 'sell')
                  ->whereNotIn('transactions.status', ['draft', 'cancelled'])
                  ->where('transactions.transaction_date', '>=', now()->subDays(90));
            })
            ->count();

        return [
            'total' => (int) $total,
            'com_os_aberta' => (int) $com_os_aberta,
            'com_atraso' => (int) $com_atraso,
            'com_saldo' => (int) $com_saldo,
            'valor_total_aberto' => ConfereLeitura::le(auth()->user(), 'devido') ? $valor_total_aberto : null,
            'vips' => (int) $vips,
            'sem_compra_90d' => (int) $sem_compra_90d,
            'novos_mes' => (int) $novos_mes,
        ];
    }

    /**
     * ADR 0189 PageHeader canon v3.1 + LEARNINGS AP18 (2026-05-25):
     * counters por papel pro Zona C subnav. Backend devolve 5 counts canônicos
     * (all + 4 papeis ADR 0188), frontend NUNCA recalcula via rows.filter
     * — rows traz só tipo ativo (server-side filtered) → outros retornariam 0.
     *
     * Multi-tenant Tier 0: scoped por `business_id` ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
     * Perf: 5 queries COUNT — OK com índice `(business_id, is_X)` ou `(business_id, type)`.
     *
     * @return array{all:int,customer:int,supplier:int,employee:int,representative:int}
     */
    private function buildClienteIndexTabCounts(int $business_id): array
    {
        $base = Contact::where('contacts.business_id', $business_id);

        $counts = [
            'all' => (int) $this->applyViewOwnFilter(clone $base, 'all')->count(),
        ];

        // ADR 0246 — inclui 'other' (5º papel) nos counters da subnav.
        foreach (['customer', 'supplier', 'employee', 'representative', 'other'] as $tipo) {
            $q = clone $base;
            $counts[$tipo] = (int) $this->applyViewOwnFilter($this->applyContactTypeFilter($q, $tipo), $tipo)->count();
        }

        return $counts;
    }

    /**
     * UC-CIDX-54 — a linha do contato pedido em `?contact_id=`, no mesmo formato da lista, ou null
     * se ele não é desta empresa (Tier 0, ADR 0093) ou o usuário não pode vê-lo. As travas são as
     * mesmas das abas da ficha: papel do contato (UC-CIDX-39) e "só os próprios".
     */
    private function contatoDoLink(int $business_id, int $id): ?array
    {
        $contato = Contact::where('contacts.business_id', $business_id)->find($id);
        $user = auth()->user();
        if ($contato === null
            || ! \App\Services\Pessoas\PessoaEscopo::temPermissaoNoPapel($contato, $user, 'view')
            || ! \App\Services\Pessoas\PessoaEscopo::podeVerContato($contato, $user)) {
            return null;
        }

        return $this->buildClienteIndexCustomers($business_id, 'all', $id)['data'][0] ?? null;
    }

    /**
     * W1-B3 — Constrói lista paginada de clientes pra Inertia/React.
     * Multi-tenant scope obrigatório ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
     */
    private function buildClienteIndexCustomers(int $business_id, string $type = 'customer', ?int $soContato = null): array
    {
        $perPage = (int) request()->input('per_page', 50);
        $perPage = max(10, min($perPage, 100));

        // Wave G (ADR 0179) — payload expandido com campos cadastrais p/ tabela turbinada.
        // SELECT defensivo: usa hasColumn pra cada campo Wave B (migration aditiva
        // idempotente — em ambientes onde migration ainda não rodou, evita SQL error).
        // Campos canon UPOS (sempre presentes): id, name, tax_number, contact_id, mobile,
        // city, state, address_line_1, balance. Campos Wave B adicionados via migration
        // 2026_05_22_000000: tipo, fantasia, tags, segmento, vip, favorito_users, etc.
        $hasWaveBCols = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'tipo');
        $selectCols = [
            'contacts.id',
            'contacts.name',
            'contacts.tax_number',
            'contacts.contact_id',
            'contacts.mobile',
            'contacts.landline',
            'contacts.alternate_number',
            'contacts.email',
            'contacts.city',
            'contacts.state',
            'contacts.country',
            'contacts.balance',
            'contacts.credit_limit',
            'contacts.pay_term_number',
            // Tabela de preço REAL (FK customer_groups) — canon UPOS, sempre presente.
            // Drawer ComercialTab lê pra popular o dropdown de tabela de preço.
            'contacts.customer_group_id',
            'contacts.contact_status',
            // is_default = consumidor final / fornecedor padrão (walk-in). Canon
            // UPOS sempre presente. Front esconde "Excluir" pra ele (destroy()
            // protege server-side, mas evita o no-op confuso). Wagner 2026-06-08.
            'contacts.is_default',
            'contacts.created_at',
            // Filtro "Excluídos" (UC-CIDX-16): data em que o cadastro foi excluído; null nos demais.
            'contacts.deleted_at',
            // Endereço completo — sem isso, router.reload({only:['rows']}) pós lookup
            // CNPJ/CEP zera campos no EnderecoTab (undefined → setState('')) e a UI
            // some apesar do DB ter os dados. Wagner 2026-05-27.
            'contacts.zip_code',
            'contacts.address_line_1',
            'contacts.address_line_2',
            // Endereço de entrega (shipping_address) — coluna UPOS desde 2020.
            // Sem isso, o drawer EnderecoTab reabre com o campo vazio mesmo salvo
            // (mesma classe de bug do zip_code/address_line acima). Wagner 2026-06-02.
            'contacts.shipping_address',
        ];
        // `neighborhood` e `numero` (BR canon) — migrations aditivas recentes
        // (2026_05_22_120000 e 2026_05_22_180000). hasColumn graceful pra
        // ambientes pré-migration.
        if (\Illuminate\Support\Facades\Schema::hasColumn('contacts', 'neighborhood')) {
            $selectCols[] = 'contacts.neighborhood';
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('contacts', 'numero')) {
            $selectCols[] = 'contacts.numero';
        }
        // As colunas da carga do Delphi: quando valem, quem diz é o EnderecoDoContato.
        foreach (EnderecoDoContato::ANTIGA as $antiga) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('contacts', $antiga)) {
                $selectCols[] = "contacts.{$antiga}";
            }
        }
        // Wave 2026-05-21 (canon BR restaurado pós-regressão UPOS 6.7 — ADR 0178).
        // Sem isso, drawer IdentificacaoTab (Index Cliente) abre com CNPJ/IE/RG
        // vazios mesmo com dado no banco — payload rows não enviava as chaves
        // `cpf_cnpj_masked`/`ie`/`rg` que o drawer espera (Wagner 2026-05-27).
        $hasCanonBrCols = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'cpf_cnpj');
        if ($hasCanonBrCols) {
            $selectCols[] = 'contacts.cpf_cnpj';
            $selectCols[] = 'contacts.inscricao_estadual';
            $selectCols[] = 'contacts.inscricao_municipal';
            $selectCols[] = 'contacts.rg';
        }
        // Wave drawer 2026-05-22 — campos cadastrais drawer (nascimento + cargo +
        // tel2 + site_url + canal_preferido + tabela_preco_padrao + pgto_padrao +
        // obs_comercial). Sem isso, ContatoTab/ComercialTab/IdentificacaoTab abrem
        // com placeholders. Wagner 2026-05-27 reportou "drawer não traz dados".
        $hasDrawerCols = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'cargo');
        if ($hasDrawerCols) {
            $selectCols[] = 'contacts.nascimento';
            $selectCols[] = 'contacts.cargo';
            // `ie` (Wave drawer 2026-05-22) — alias Cowork de `inscricao_estadual`
            // (Wave canon BR 2026-05-21). DUAS colunas coexistem (intencional —
            // Wave C decide canon). ClienteAutosaveController PATCH grava SÓ em
            // `ie`, então é a fonte de verdade pro drawer. Fallback `inscricao_estadual`
            // cobre cadastros pre-drawer Wave (Wave 2026-05-21).
            $selectCols[] = 'contacts.ie';
            $selectCols[] = 'contacts.tel2';
            $selectCols[] = 'contacts.site_url';
            $selectCols[] = 'contacts.canal_preferido';
            $selectCols[] = 'contacts.tabela_preco_padrao';
            $selectCols[] = 'contacts.pgto_padrao';
            $selectCols[] = 'contacts.obs_comercial';
        }
        // UC-VLOJ-238 — tamanhos que a cliente veste (aba Identificação).
        if (\Illuminate\Support\Facades\Schema::hasColumn('contacts', 'tamanho_calcado')) {
            array_push($selectCols, 'contacts.tamanho_blusa', 'contacts.tamanho_calca', 'contacts.tamanho_calcado');
        }
        // Wave emails extras 2026-05-26 (Onda 1 PR B' Daniela) — emails
        // diferenciados (comercial / NF-e). ContatoTab espera.
        $hasEmailsExtras = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'email_billing');
        if ($hasEmailsExtras) {
            $selectCols[] = 'contacts.email_billing';
            $selectCols[] = 'contacts.email_nfe';
        }
        // US-RB-059 — por onde a cobrança chega (aba Contato). Coluna da migration do Financeiro.
        $hasCanalCobranca = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'canal_cobranca');
        if ($hasCanalCobranca) {
            $selectCols[] = 'contacts.canal_cobranca';
        }
        $hasConsent = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'email_consent');
        if ($hasConsent) {
            array_push($selectCols, 'contacts.whatsapp_consent', 'contacts.email_consent');
        }
        // Wave SEFAZ 2026-05-23 — campos derivados ConsultaCadastro (badge alertas
        // IdentificacaoTab). Graceful pra ambiente pré-Wave.
        $hasSefazCols = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'sefaz_cad_sit');
        if ($hasSefazCols) {
            $selectCols[] = 'contacts.ind_ie_dest';
            $selectCols[] = 'contacts.sefaz_cad_sit';
            $selectCols[] = 'contacts.sefaz_cad_ind_cred_nfe';
            $selectCols[] = 'contacts.sefaz_cad_consultado_em';
        }
        // ADR 0195 Bucket A — `bloqueado` (bool) flag separada de contact_status.
        // Migration 2026_05_27_120000_extend_contacts_bucket_a_legacy_absorption.
        $hasBucketACols = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'bloqueado');
        if ($hasBucketACols) {
            $selectCols[] = 'contacts.bloqueado';
            // P-086 — mesma migration; ComercialTab mostra e edita.
            $selectCols[] = 'contacts.boleto_desconto_pontualidade_pct';
        }
        // P-087 — tabela de preço própria do cliente (migration 2026_10_29_150000).
        $hasTabelaPropria = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'selling_price_group_id');
        if ($hasTabelaPropria) {
            $selectCols[] = 'contacts.selling_price_group_id';
        }
        // P-025 — sinal mínimo do cliente (migration 2026_10_29_160000).
        if (\Illuminate\Support\Facades\Schema::hasColumn('contacts', 'sinal_minimo_pct')) {
            $selectCols[] = 'contacts.sinal_minimo_pct';
        }
        // Daniela 2026-05-27 — `contato` (nome do responsavel principal PJ).
        // Migration 2026_05_27_180000_add_contato_to_contacts.
        $hasContatoCol = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'contato');
        if ($hasContatoCol) {
            $selectCols[] = 'contacts.contato';
        }
        // `mensagem_venda` (TEXT) — migrado de PESSOAS.MENSAGEM_PARA_VENDA Delphi.
        // Exibido como alerta ao vendedor no POS + editavel no drawer Comercial.
        // Migration 2026_05_29_120000_add_mensagem_venda_to_contacts.
        $hasMensagemVendaCol = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'mensagem_venda');
        if ($hasMensagemVendaCol) {
            $selectCols[] = 'contacts.mensagem_venda';
        }
        if ($hasWaveBCols) {
            $selectCols = array_merge($selectCols, [
                'contacts.tipo',
                'contacts.fantasia',
                'contacts.tags',
                'contacts.segmento',
                'contacts.vip',
            ]);
        }

        // ADR 0188 Onda 4 + ADR 0246 — incluir flags multi-papel se a migration rodou.
        // Graceful degradation: hasColumn check evita erro SQL em ambiente
        // pre-migration. Front recebe null/false → Drawer trata como unchecked.
        $hasOnda4Cols = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'is_customer');
        if ($hasOnda4Cols) {
            $selectCols = array_merge($selectCols, [
                'contacts.is_customer',
                'contacts.is_supplier',
                'contacts.is_employee',
                'contacts.is_representative',
            ]);
            // ADR 0246 — flag is_other adicionada em migration separada (2026_06_03).
            if (\Illuminate\Support\Facades\Schema::hasColumn('contacts', 'is_other')) {
                $selectCols[] = 'contacts.is_other';
            }
        }

        // ADR 0188 — filtra por papel (`is_X`) se a coluna existir, fallback `type` enum.
        // UC-CIDX-16 — filtro "Excluídos": só os cadastros excluídos (deleted_at), para consulta e
        // restauração. Excluir nunca apaga a linha (soft delete); sem o filtro eles ficam fora da lista.
        $contactsQuery = $soContato === null && request()->boolean('excluidos')
            ? Contact::onlyTrashed()->where('contacts.business_id', $business_id)
            : Contact::where('contacts.business_id', $business_id);
        if ($soContato !== null) {
            // Uma ficha só (contatoDoLink, que já conferiu a permissão): sem aba nem busca.
            $contactsQuery->where('contacts.id', $soContato);
        } else {
            $contactsQuery = $this->applyContactTypeFilter($contactsQuery, $type);
            $contactsQuery = $this->applyViewOwnFilter($contactsQuery, $type);
        }

        // Fix 2026-05-26 — search server-side. Antes o frontend filtrava `rows`
        // em memória sobre a página paginada (default 50) — busca por nome só
        // encontrava clientes da página atual. Agora `q` bate no banco via LIKE
        // em colunas indexáveis (name/tax_number/mobile/fantasia). Multi-tenant
        // Tier 0 OK — scope `business_id` já aplicado acima ([ADR 0093]).
        // Cada palavra casa em separado (E entre palavras, OU entre as colunas), como a
        // busca de cliente da venda (#10719): o texto inteiro num LIKE só não achava
        // "NOME SOBRENOME" quando o cadastro tinha nome do meio ou espaço duplo.
        $q = $soContato === null ? trim((string) request()->input('q', '')) : '';
        if ($q !== '') {
            $hasFantasia = $hasWaveBCols; // fantasia veio na Wave B junto com tipo.
            $palavras = preg_split('/[\s\p{Z}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [$q];
            foreach ($palavras as $palavra) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $palavra).'%';
                $contactsQuery->where(function ($w) use ($like, $hasFantasia) {
                    $w->where('contacts.name', 'like', $like)
                        ->orWhere('contacts.tax_number', 'like', $like)
                        ->orWhere('contacts.mobile', 'like', $like)
                        ->orWhere('contacts.contact_id', 'like', $like);
                    if ($hasFantasia) {
                        $w->orWhere('contacts.fantasia', 'like', $like);
                    }
                });
            }
        }

        // Sort server-side (ligado 2026-06-12 · bug Wagner "alfabético → lixo de
        // símbolo primeiro"). Default job-aligned = RECENTES (id desc) em vez de
        // alfabético (que jogava ".COM"/"@"/"&"/"+" no topo). Whitelist anti-injeção;
        // colunas agregadas (count/sum/max de transactions) via leftJoinSub 1:1.
        $sortInput = (string) request()->input('sort', 'recent');
        $veValores = ConfereLeitura::le(auth()->user(), 'devido');
        if ($sortInput === 'valor_aberto' && ! $veValores) {
            $sortInput = 'recent'; // a ordem já contaria quem deve mais
        }
        $hasDir = request()->filled('dir');
        $dir = strtolower((string) request()->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $AGG = ['total_os', 'valor_aberto', 'last_os_at'];
        $DIRECT = ['recent' => 'contacts.id', 'name' => 'contacts.name'];

        if (in_array($sortInput, $AGG, true)) {
            $totalPaidSub = '(SELECT COALESCE(SUM(tp.amount), 0) FROM transaction_payments tp WHERE tp.transaction_id = transactions.id)';
            $aggSub = Transaction::query()
                ->where('business_id', $business_id)
                ->where('type', 'sell')
                ->whereRaw(LojasDaPessoa::sql())
                ->groupBy('contact_id')
                ->select(
                    'contact_id',
                    DB::raw('COUNT(*) AS total_os'),
                    DB::raw('MAX(transaction_date) AS last_os_at'),
                    DB::raw("SUM(CASE WHEN payment_status IN ('due','partial') AND ".Transaction::sqlSemBonificacao()." THEN (final_total - {$totalPaidSub}) ELSE 0 END) AS valor_aberto"),
                );
            // $sortInput é whitelisted (in_array $AGG) → seguro no orderByRaw.
            $contactsQuery->leftJoinSub($aggSub, 'cli_agg', 'cli_agg.contact_id', '=', 'contacts.id')
                ->orderByRaw("cli_agg.{$sortInput} IS NULL")   // sem histórico por último
                ->orderBy("cli_agg.{$sortInput}", $dir);
        } else {
            $col = $DIRECT[$sortInput] ?? $DIRECT['recent'];
            // Default dir: recent=desc (mais novo), name=asc (alfabético natural) salvo dir explícito.
            if (! $hasDir) {
                $dir = $col === 'contacts.name' ? 'asc' : 'desc';
            }
            $contactsQuery->orderBy($col, $dir);
        }

        $contactsQuery
            ->orderBy('contacts.id', 'desc')   // tie-breaker determinístico (paginação estável)
            ->select($selectCols);
        // A ficha do link é sempre a página 1: o `page` do endereço é o da lista.
        $contacts = $soContato !== null
            ? $contactsQuery->paginate(1, ['*'], 'page', 1)
            : $contactsQuery->paginate($perPage)->withQueryString();

        $contactIds = $contacts->pluck('id')->all();

        // Wagner 2026-05-27 — header drawer botao contador "X placas". Lazy: so
        // count se tabela vehicles existe (gate OficinaAuto). Map contact_id => count.
        $vehiclesCountMap = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('vehicles') && ! empty($contactIds)) {
            $vehiclesCountMap = \Modules\OficinaAuto\Entities\Vehicle::where('business_id', $business_id)
                ->whereIn('contact_id', $contactIds)
                ->selectRaw('contact_id, COUNT(*) as cnt')
                ->groupBy('contact_id')
                ->pluck('cnt', 'contact_id')
                ->toArray();
        }

        // Wagner 2026-06-01 — header drawer botao contador "📎 N anexos". Conta
        // arquivos (media) anexados aos document-notes do contato. business_id
        // scope (Tier 0 ADR 0093) nas DUAS queries. 2 passos (sem has()/relacao,
        // larastan-clean igual vehiclesCountMap): mapa note=>contato, depois media
        // por nota. model_type guarda a classe cheia (sem morphMap no projeto).
        $documentsCountMap = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('document_and_notes') && ! empty($contactIds)) {
            $noteToContact = \App\DocumentAndNote::where('business_id', $business_id)
                ->where('notable_type', \App\Contact::class)
                ->whereIn('notable_id', $contactIds)
                ->pluck('notable_id', 'id');

            if ($noteToContact->isNotEmpty()) {
                $mediaPerNote = \App\Media::where('business_id', $business_id)
                    ->where('model_type', \App\DocumentAndNote::class)
                    ->whereIn('model_id', $noteToContact->keys())
                    ->selectRaw('model_id, COUNT(*) as cnt')
                    ->groupBy('model_id')
                    ->pluck('cnt', 'model_id');

                foreach ($mediaPerNote as $noteId => $cnt) {
                    $cid = $noteToContact[$noteId] ?? null;
                    if ($cid !== null) {
                        $documentsCountMap[$cid] = ($documentsCountMap[$cid] ?? 0) + (int) $cnt;
                    }
                }
            }
        }

        $stats = Transaction::where('transactions.business_id', $business_id)
            ->whereIn('transactions.contact_id', $contactIds)
            ->where('transactions.type', 'sell')
            ->whereRaw(LojasDaPessoa::sql())
            ->select(
                'contact_id',
                DB::raw('COUNT(*) AS total_os'),
                DB::raw('SUM(CASE WHEN payment_status IN (\'due\',\'partial\') AND '.Transaction::sqlSemBonificacao().' THEN 1 ELSE 0 END) AS os_abertas'),
                DB::raw('SUM(CASE WHEN payment_status IN (\'due\',\'partial\') AND '.Transaction::sqlSemBonificacao().' AND due_date IS NOT NULL AND due_date < NOW() THEN 1 ELSE 0 END) AS os_atrasadas'),
                // FIX 2026-05-21: subquery em transaction_payments (total_paid NÃO existe no schema).
                DB::raw('SUM(CASE WHEN payment_status IN (\'due\',\'partial\') AND '.Transaction::sqlSemBonificacao().' THEN (final_total - (SELECT COALESCE(SUM(tp.amount), 0) FROM transaction_payments tp WHERE tp.transaction_id = transactions.id)) ELSE 0 END) AS valor_aberto'),
                // G-17 (2026-12-16) — "Valor total" do resumo do Extrato na gaveta: soma das vendas
                // sem rascunho nem cancelada (o recorte da aba Vendas, buildClienteSalesPaginator) e
                // sem bonificação, como o valor_aberto (UC-SBON-09). Só leitura.
                DB::raw("SUM(CASE WHEN status NOT IN ('draft','cancelled') AND ".Transaction::sqlSemBonificacao()." THEN final_total ELSE 0 END) AS valor_total"),
                DB::raw('MAX(transaction_date) AS last_os_at'),
                // Wave G — última compra real (qualquer status, não só due/partial) pra FrescorPill.
                // Distingue de last_os_at que é última OS aberta. Wave G FrescorPill calcula
                // dias desde last_purchase pra classificar fresc/recente/distante/frio.
                DB::raw('MAX(CASE WHEN status != \'draft\' THEN transaction_date ELSE NULL END) AS last_purchase_at'),
            )
            ->groupBy('contact_id')
            ->get()
            ->keyBy('contact_id');

        // Thread cliente/02 ([W] 2026-10-14) — coluna "Última OS" do protótipo: a venda mais recente
        // de cada contato da página (mesmo critério de last_os_at: type=sell, maior transaction_date,
        // desempate por id). Escopo business_id explícito (Tier 0, ADR 0093). Uma query por página.
        $lastOsMap = collect();
        if (! empty($contactIds)) {
            $ranked = Transaction::query()
                ->where('business_id', $business_id)
                ->whereIn('contact_id', $contactIds)
                ->where('type', 'sell')
                ->whereRaw(LojasDaPessoa::sql())
                ->select('id', 'contact_id', 'invoice_no', DB::raw('ROW_NUMBER() OVER (PARTITION BY contact_id ORDER BY transaction_date DESC, id DESC) AS rn'));
            $lastOsMap = DB::query()->fromSub($ranked, 'ult')
                ->where('rn', 1)
                ->get(['id', 'contact_id', 'invoice_no'])
                ->keyBy('contact_id');
        }

        // Venda recebida em parte na tela do Financeiro: o que entrou lá sai do "em aberto" (UC-SH-21).
        $jaRecebido = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebidoSoNoFinanceiroPorContato((int) $business_id,
            Transaction::query()->where('transactions.business_id', $business_id)->whereIn('transactions.contact_id', $contactIds)
                ->whereRaw(LojasDaPessoa::sql())->where('transactions.type', 'sell')->where('transactions.payment_status', 'partial')->whereRaw(Transaction::sqlSemBonificacao()), true);

        $rows = $contacts->getCollection()->map(function ($contact) use ($veValores, $stats, $jaRecebido, $lastOsMap, $hasWaveBCols, $hasCanonBrCols, $hasDrawerCols, $hasEmailsExtras, $hasCanalCobranca, $hasConsent, $hasSefazCols, $hasBucketACols, $hasContatoCol, $hasMensagemVendaCol, $vehiclesCountMap, $documentsCountMap) {
            $row = $stats->get($contact->id);
            $totalOs = $row ? (int) $row->total_os : 0;
            $abertas = $row ? (int) $row->os_abertas : 0;
            $atrasadas = $row ? (int) $row->os_atrasadas : 0;
            $valorAberto = $row ? round((float) $row->valor_aberto - ($jaRecebido[(int) $contact->id] ?? 0.0), 2) : 0.0;
            // Coluna calculada na consulta (SUM … AS valor_total), lida pelo getAttribute.
            $valorTotal = $row ? (float) $row->getAttribute('valor_total') : 0.0;
            // UC-VLOJ-802: com o fuso da empresa (o da requisição). Sem ele o navegador lia a hora como a da máquina, e a
            // compra de 2 minutos aparecia "há 3h" em computador com outro fuso.
            $comFuso = fn (?string $data) => $data === null ? null : \Illuminate\Support\Carbon::parse($data)->toIso8601String();
            $lastOsAt = $comFuso($row?->last_os_at);
            $lastPurchaseAt = $comFuso($row?->last_purchase_at);
            $status = $atrasadas > 0 ? 'late' : ($abertas > 0 ? 'active' : 'idle');

            // Wave G — saldo devedor convenção CRM (positivo = cliente nos deve).
            // Combina valor_aberto (OS due/partial) - contacts.balance (adiantamento +).
            // UPOS: contacts.balance >0 = cliente tem crédito conosco (positivo p/
            // ele). Convertendo p/ frame "devedor do CRM": subtraímos.
            $balance = (float) ($contact->balance ?? 0);
            $saldoDevedor = $valorAberto - $balance;

            // Wave G — payload base sempre presente.
            $payload = [
                'id' => (int) $contact->id,
                'name' => (string) $contact->name,
                'tax_number_masked' => $this->maskTaxNumber($contact->tax_number),
                'contact_id' => $contact->contact_id,
                'mobile' => $contact->mobile,
                'total_os' => $totalOs,
                'os_abertas' => $abertas,
                'os_atrasadas' => $atrasadas,
                'valor_aberto' => $valorAberto,
                // G-17 — resumo do Extrato na gaveta: soma das vendas válidas e o saldo a favor do
                // cliente (contacts.balance > 0 = adiantamento), que já entra no saldo_devedor.
                'valor_total' => round($valorTotal, 2),
                'credito_a_favor' => round(max(0.0, $balance), 2),
                'status' => $status,
                'last_os_at' => $lastOsAt,
                // Thread cliente/02 — nº da última OS (link /sells/{id} na lista). null sem venda.
                'last_os' => ($ult = $lastOsMap->get($contact->id))
                    ? ['id' => (int) $ult->id, 'invoice_no' => (string) $ult->invoice_no]
                    : null,
                // Consumidor/fornecedor padrão (walk-in) — front esconde "Excluir".
                'is_default' => (bool) $contact->is_default,
                // UC-CIDX-16 — data da exclusão (só no filtro "Excluídos").
                'excluido_em' => $contact->deleted_at ? $contact->deleted_at->format('Y-m-d H:i') : null,
                // Wave G novos campos cadastrais.
                // avatar_hash_seed = name (HSL hash determinístico Pages/Cliente/_components/Avatar.tsx).
                // Frontend usa name por default mas seed explícito permite estabilidade
                // mesmo se name mudar futuramente.
                'avatar_hash_seed' => (string) $contact->name,
                'cidade' => $contact->city,
                'uf' => $contact->state,
                'saldo_devedor' => round($saldoDevedor, 2),
                'last_purchase_at' => $lastPurchaseAt,
                // Z-2.1: subtitle drawer "Pessoa jurídica · cadastrado há Xd".
                'created_at' => optional($contact->created_at)->toIso8601String(),
                // Endereço canon EN — sem esses campos no payload, EnderecoTab
                // useEffect reseta state local pra '' quando router.reload({only:['rows']})
                // dispara pós lookup CNPJ/CEP (`contact.zip_code ?? ''` com undefined → '').
                // city/state já presentes acima como cidade/uf alias PT-BR — mas
                // EnderecoTab prefere canon EN. Wagner 2026-05-27.
                // Cadastro que veio do Delphi tem rua, bairro e CEP em outras colunas; a nota também lê de lá.
                'zip_code' => EnderecoDoContato::ler($contact, 'zip_code') ?: null,
                'address_line_1' => EnderecoDoContato::rua($contact) ?: null,
                'address_line_2' => $contact->address_line_2,
                'neighborhood' => EnderecoDoContato::bairro($contact) ?: null,
                'numero' => EnderecoDoContato::numero($contact) ?: null,
                'city' => $contact->city,
                'state' => $contact->state,
                'country' => $contact->country,
                'shipping_address' => $contact->shipping_address,
            ];
            if (! $veValores) {
                $payload = array_merge($payload, array_fill_keys(['valor_aberto', 'valor_total', 'credito_a_favor', 'saldo_devedor'], null));
            }

            // Wave G — campos opcionais quando migration Wave B rodou.
            // Compatibilidade: ambientes em produção podem ter rodado migration
            // Wave B ainda não (graceful — null em vez de erro SQL no select).
            if ($hasWaveBCols) {
                $payload['tipo'] = $contact->tipo;
                $payload['fantasia'] = $contact->fantasia;
                $payload['tags'] = is_array($contact->tags) ? $contact->tags : [];
                $payload['segmento'] = $contact->segmento;
                $payload['vip'] = (bool) $contact->vip;
            } else {
                $payload['tipo'] = null;
                $payload['fantasia'] = null;
                $payload['tags'] = [];
                $payload['segmento'] = null;
                $payload['vip'] = false;
            }

            // ADR 0188 Onda 4 + ADR 0246 — 5 flags multi-papel pro Drawer 760 seção "Papéis".
            // Bool no payload (front cast direto · MySQL int 0/1 → React bool).
            $payload['is_customer'] = (bool) ($contact->is_customer ?? false);
            $payload['is_supplier'] = (bool) ($contact->is_supplier ?? false);
            $payload['is_employee'] = (bool) ($contact->is_employee ?? false);
            $payload['is_representative'] = (bool) ($contact->is_representative ?? false);
            // ADR 0246 — 5ª flag "Outros" (categoria default pra cadastros sem papel comercial).
            $payload['is_other'] = (bool) ($contact->is_other ?? false);

            // Canon BR (Wave 2026-05-21 ADR 0178) — campos que IdentificacaoTab
            // do drawer espera. Fallback `cpf_cnpj` → `tax_number` cobre legacy
            // UPOS (cadastros pré-restauração BR). PII mascarado, NUNCA plain.
            $cpfCnpjRaw = $hasCanonBrCols ? ($contact->cpf_cnpj ?? null) : null;
            $payload['cpf_cnpj_masked'] = $this->maskTaxNumber($cpfCnpjRaw ?? $contact->tax_number);
            // IE: prioriza `contacts.ie` (Wave drawer — onde autosave grava) com
            // fallback `inscricao_estadual` (Wave canon BR — cadastros pre-drawer).
            $payload['ie'] = ($hasDrawerCols ? ($contact->ie ?? null) : null)
                ?? ($hasCanonBrCols ? ($contact->inscricao_estadual ?? null) : null);
            $payload['rg'] = $hasCanonBrCols ? ($contact->rg ?? null) : null;
            // G-09 (2026-12-02) — Inscrição municipal (PJ), editável na aba Identificação.
            $payload['inscricao_municipal'] = $hasCanonBrCols ? ($contact->inscricao_municipal ?? null) : null;

            // Wave drawer 2026-05-22 — campos cadastrais drawer.
            $payload['nascimento'] = $hasDrawerCols ? ($contact->nascimento ?? null) : null;
            $payload['cargo'] = $hasDrawerCols ? ($contact->cargo ?? null) : null;
            foreach (['tamanho_blusa', 'tamanho_calca', 'tamanho_calcado'] as $tamanho) {
                $payload[$tamanho] = $contact->{$tamanho} ?? null;
            }

            // ── ContatoTab: telefones + emails + site + canal ────────────────
            // UPOS canon (sempre presentes).
            $payload['landline'] = $contact->landline ?? null;
            $payload['alternate_number'] = $contact->alternate_number ?? null;
            $payload['email'] = $contact->email ?? null;
            // Wave drawer + Wave emails extras. Aliases PT-BR (`site`/`canal`)
            // pra ContatoTab que declara essas chaves diretamente; canon EN
            // (`site_url`/`canal_preferido`) preservados pra compat shapeContactResponse.
            $payload['tel2'] = $hasDrawerCols ? ($contact->tel2 ?? null) : null;
            $payload['site_url'] = $hasDrawerCols ? ($contact->site_url ?? null) : null;
            $payload['site'] = $payload['site_url'];
            $payload['canal_preferido'] = $hasDrawerCols ? ($contact->canal_preferido ?? null) : null;
            $payload['canal'] = $payload['canal_preferido'];
            $payload['email_billing'] = $hasEmailsExtras ? ($contact->email_billing ?? null) : null;
            $payload['email_nfe'] = $hasEmailsExtras ? ($contact->email_nfe ?? null) : null;
            $payload['canal_cobranca'] = $hasCanalCobranca ? ($contact->canal_cobranca ?? null) : null;
            $payload['recebe'] = $hasConsent ? $contact->oQueRecebe() : null;

            // ── ComercialTab: limite, prazo, tabela, pgto, obs ───────────────
            // UPOS canon + Wave drawer enums. Aliases PT-BR pro tab que declara
            // `limite_credito`/`prazo_padrao_dias` em vez de `credit_limit`/`pay_term_number`.
            $payload['credit_limit'] = $contact->credit_limit !== null ? (float) $contact->credit_limit : null;
            $payload['limite_credito'] = $payload['credit_limit'];
            $payload['pay_term_number'] = $contact->pay_term_number !== null ? (int) $contact->pay_term_number : null;
            $payload['prazo_padrao_dias'] = $payload['pay_term_number'];
            // Tabela de preço REAL (FK customer_groups) — canon UPOS. Drawer
            // ComercialTab popula o dropdown com priceGroups e grava aqui.
            $payload['customer_group_id'] = $contact->customer_group_id !== null
                ? (int) $contact->customer_group_id : null;
            $payload['tabela_preco_padrao'] = $hasDrawerCols ? ($contact->tabela_preco_padrao ?? null) : null;
            $payload['pgto_padrao'] = $hasDrawerCols ? ($contact->pgto_padrao ?? null) : null;
            // mensagem_venda (alerta ao vendedor no POS · editavel no drawer).
            $payload['mensagem_venda'] = $hasMensagemVendaCol ? ($contact->mensagem_venda ?? null) : null;
            $payload['obs_comercial'] = $hasDrawerCols ? ($contact->obs_comercial ?? null) : null;
            // P-086 — desconto de pontualidade no boleto (coluna da migration 2026_05_27_120000).
            $payload['boleto_desconto_pontualidade_pct'] = ($contact->boleto_desconto_pontualidade_pct ?? null) !== null
                ? (float) $contact->boleto_desconto_pontualidade_pct : null;
            // P-087 — tabela própria do cliente; null = vale a do grupo.
            $payload['selling_price_group_id'] = ($contact->selling_price_group_id ?? null) !== null
                ? (int) $contact->selling_price_group_id : null;
            // P-025 — sinal mínimo do cliente; null = segue a empresa.
            $payload['sinal_minimo_pct'] = ($contact->sinal_minimo_pct ?? null) !== null
                ? (float) $contact->sinal_minimo_pct : null;

            // ── ClassificacaoTab: contact_status enum UPOS ───────────────────
            // NOTA: `status` (linha ~559) é DERIVADO do payment_status das OS
            // (late/active/idle pra FrescorPill) — NÃO renomear pra evitar
            // regressão visual. `contact_status` (ativo/inativo/bloqueado) é
            // separado e o tab pode escolher entre os 2 ao migrar.
            $payload['contact_status'] = $contact->contact_status ?? null;

            // ── IdentificacaoTab: SEFAZ ConsultaCadastro (Wave 2026-05-23) ───
            // Badge alertas NFe (rejeicao 478/487/770) — IdentificacaoTab lê via
            // shapeContactResponse pos lookup; ler no payload inicial mantem
            // consistencia (drawer abre com warning sem precisar re-lookup).
            $payload['ind_ie_dest'] = $hasSefazCols && $contact->ind_ie_dest !== null
                ? (int) $contact->ind_ie_dest : null;
            $payload['sefaz_cad_sit'] = $hasSefazCols ? ($contact->sefaz_cad_sit ?? null) : null;
            $payload['sefaz_cad_ind_cred_nfe'] = $hasSefazCols && $contact->sefaz_cad_ind_cred_nfe !== null
                ? (int) $contact->sefaz_cad_ind_cred_nfe : null;
            $payload['sefaz_cad_consultado_em'] = $hasSefazCols ? ($contact->sefaz_cad_consultado_em ?? null) : null;

            // ── Bucket A: bloqueado (ADR 0195) ───────────────────────────────
            $payload['bloqueado'] = $hasBucketACols ? (bool) ($contact->bloqueado ?? false) : false;

            // ── Daniela 2026-05-27: contato (nome do responsavel principal PJ)
            $payload['contato'] = $hasContatoCol ? ($contact->contato ?? null) : null;

            // ── Wagner 2026-05-27: contador de veiculos pro header drawer (botao "🚛 N placas")
            $payload['vehicles_count'] = (int) ($vehiclesCountMap[$contact->id] ?? 0);

            // ── Wagner 2026-06-01: contador de anexos pro header drawer (botao "📎 N anexos")
            $payload['documents_count'] = (int) ($documentsCountMap[$contact->id] ?? 0);

            return $payload;
        })->all();

        return [
            'data' => $rows,
            'meta' => [
                'current_page' => $contacts->currentPage(),
                'last_page' => $contacts->lastPage(),
                'per_page' => $contacts->perPage(),
                'total' => $contacts->total(),
                'from' => $contacts->firstItem(),
                'to' => $contacts->lastItem(),
                'sort' => 'name',
                'dir' => 'asc',
            ],
        ];
    }

    /**
     * Wave G (ADR 0179) — Export CSV da listagem de clientes.
     *
     * Endpoint: GET /cliente/export
     *
     * - Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): scope business_id obrigatório.
     * - PII LGPD: tax_number sai mascarado no CSV (CPF.***.***.000-XX), nunca plain.
     * - BOM UTF-8 \xEF\xBB\xBF p/ Excel-BR abrir acentuação OK.
     * - Streamed via chunk(500) — evita memory blow em biz=4 Larissa (30+ clientes/dia
     *   ROTA LIVRE, exports periódicos contábeis).
     * - Permission: customer.view (lista) — sem permission de export separada porque
     *   listar = ver = exportar (mesmo recorte de dados).
     *
     * Não acopla com BizzImport/BizzExport — esse é um CSV simples PT-BR p/ Excel/
     * Sheets, sem header machine-readable.
     */
    public function clienteExport(Request $request)
    {
        if (! auth()->user()->can('customer.view') && ! auth()->user()->can('customer.view_own')) {
            abort(403, 'Sem permissão pra exportar clientes.');
        }
        $user = auth()->user();

        $businessId = (int) $request->session()->get('user.business_id');
        if (! $businessId) {
            abort(403, 'Sessão sem business_id.');
        }

        $filename = 'clientes-' . now()->format('Y-m-d-His') . '.csv';

        // Checa colunas Wave B (graceful — em ambiente onde migration não rodou,
        // colunas ficam vazias no CSV em vez de erro SQL).
        $hasWaveBCols = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'tipo');

        return response()->stream(function () use ($businessId, $hasWaveBCols, $user) {
            $out = fopen('php://output', 'w');
            // BOM UTF-8 — Excel-BR abre acentuação OK (Larissa biz=4 usa Excel local).
            fwrite($out, "\xEF\xBB\xBF");

            // Cabeçalho PT-BR. Separador ; (CSV Brasil padrão), não vírgula.
            fputcsv($out, [
                'Nome',
                'Tipo',
                'Documento',
                'Email',
                'Telefone',
                'Cidade',
                'UF',
                'Segmento',
                'Tags',
                'VIP',
            ], ';');

            // "Só os próprios" igual à lista: antes quem via só os próprios exportava todos.
            \App\Services\Pessoas\PessoaEscopo::viewOwn(
                Contact::where('contacts.business_id', $businessId)
                    ->whereIn('contacts.type', ['customer', 'both']),
                'customer',
                $user
            )
                ->orderBy('name', 'asc')
                ->chunk(500, function ($contacts) use ($out, $hasWaveBCols) {
                    foreach ($contacts as $c) {
                        $tags = $hasWaveBCols && is_array($c->tags ?? null) ? implode(',', $c->tags) : '';
                        fputcsv($out, [
                            $c->name ?? '',
                            $hasWaveBCols ? ($c->tipo ?? '') : '',
                            // PII LGPD — documento mascarado, NUNCA plain.
                            $this->maskTaxNumber($c->tax_number) ?? '',
                            $c->email ?? '',
                            $c->mobile ?? '',
                            $c->city ?? '',
                            $c->state ?? '',
                            $hasWaveBCols ? ($c->segmento ?? '') : '',
                            $tags,
                            $hasWaveBCols && $c->vip ? 'Sim' : 'Não',
                        ], ';');
                    }
                });

            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Returns the database object for supplier
     *
     * @return \Illuminate\Http\Response
     */
    private function indexSupplier()
    {
        if (! auth()->user()->can('supplier.view') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $contact = $this->contactUtil->getContactQuery($business_id, 'supplier');

        if (request()->has('has_purchase_due')) {
            $contact->havingRaw('(total_purchase - purchase_paid) > 0');
        }

        if (request()->has('has_purchase_return')) {
            $contact->havingRaw('total_purchase_return > 0');
        }

        if (request()->has('has_advance_balance')) {
            $contact->where('balance', '>', 0);
        }

        if (request()->has('has_opening_balance')) {
            $contact->havingRaw('opening_balance > 0');
        }

        if (! empty(request()->input('contact_status'))) {
            $contact->where('contacts.contact_status', request()->input('contact_status'));
        }

        if (! empty(request()->input('assigned_to'))) {
            $contact->join('user_contact_access AS uc', 'contacts.id', 'uc.contact_id')
                ->where('uc.user_id', request()->input('assigned_to'));
        }

        return Datatables::of($contact->afterQuery(fn ($linhas) => $this->contactUtil->completarComOFinanceiro((int) $business_id, $linhas)))
            ->addColumn('address', '{{implode(", ", array_filter([$address_line_1, $address_line_2, $city, $state, $country, $zip_code]))}}')
            ->addColumn(
                'due',
                function ($row) {
                    $due = $row->total_purchase - $row->purchase_paid - $row->total_ledger_discount;

                    return '<span class="contact_due" data-orig-value="'.$due.'" data-highlight=false>'.$this->transactionUtil->num_f($due, true).'</span>';
                }
            )
            ->addColumn(
                'return_due',
                '<span class="return_due" data-orig-value="{{$total_purchase_return - $purchase_return_paid}}" data-highlight=false>@format_currency($total_purchase_return - $purchase_return_paid)'
            )
            ->addColumn(
                'action',
                function ($row) {
                    $html = '<div class="btn-group">
                    <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max  dropdown-toggle" 
                        data-toggle="dropdown" aria-expanded="false">'.
                        __('messages.actions').
                        '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-left" role="menu">';

                    $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'getPayContactDue'], [$row->id]).'?type=purchase" class="pay_purchase_due"><i class="fas fa-money-bill-alt" aria-hidden="true"></i>'.__('lang_v1.pay').'</a></li>';

                    $return_due = $row->total_purchase_return - $row->purchase_return_paid;
                    if ($return_due > 0) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'getPayContactDue'], [$row->id]).'?type=purchase_return" class="pay_purchase_due"><i class="fas fa-money-bill-alt" aria-hidden="true"></i>'.__('lang_v1.receive_purchase_return_due').'</a></li>';
                    }

                    if (auth()->user()->can('supplier.view') || auth()->user()->can('supplier.view_own')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'"><i class="fas fa-eye" aria-hidden="true"></i>'.__('messages.view').'</a></li>';
                    }
                    if (auth()->user()->can('supplier.update')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ContactController::class, 'edit'], [$row->id]).'" class="edit_contact_button"><i class="glyphicon glyphicon-edit"></i>'.__('messages.edit').'</a></li>';
                    }
                    if (auth()->user()->can('supplier.delete')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ContactController::class, 'destroy'], [$row->id]).'" class="delete_contact_button"><i class="glyphicon glyphicon-trash"></i>'.__('messages.delete').'</a></li>';
                    }

                    if (auth()->user()->can('customer.update')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ContactController::class, 'updateStatus'], [$row->id]).'"class="update_contact_status"><i class="fas fa-power-off"></i>';

                        if ($row->contact_status == 'active') {
                            $html .= __('messages.deactivate');
                        } else {
                            $html .= __('messages.activate');
                        }

                        $html .= '</a></li>';
                    }

                    $html .= '<li class="divider"></li>';
                    if (auth()->user()->can('supplier.view')) {
                        $html .= '
                                <li>
                                    <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=ledger">
                                        <i class="fas fa-scroll" aria-hidden="true"></i>
                                        '.__('lang_v1.ledger').'
                                    </a>
                                </li>';

                        if (in_array($row->type, ['both', 'supplier'])) {
                            $html .= '<li>
                                <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=purchase">
                                    <i class="fas fa-arrow-circle-down" aria-hidden="true"></i>
                                    '.__('purchase.purchases').'
                                </a>
                            </li>
                            <li>
                                <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=stock_report">
                                    <i class="fas fa-hourglass-half" aria-hidden="true"></i>
                                    '.__('report.stock_report').'
                                </a>
                            </li>';
                        }

                        if (in_array($row->type, ['both', 'customer'])) {
                            $html .= '<li>
                                <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=sales">
                                    <i class="fas fa-arrow-circle-up" aria-hidden="true"></i>
                                    '.__('sale.sells').'
                                </a>
                            </li>';
                        }

                        $html .= '<li>
                                <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=documents_and_notes">
                                    <i class="fas fa-paperclip" aria-hidden="true"></i>
                                     '.__('lang_v1.documents_and_notes').'
                                </a>
                            </li>';
                    }
                    $html .= '</ul></div>';

                    return $html;
                }
            )
            ->editColumn('opening_balance', function ($row) {
                $html = '<span data-orig-value="'.$row->opening_balance.'">'.$this->transactionUtil->num_f($row->opening_balance, true).'</span>';

                return $html;
            })
            ->editColumn('balance', function ($row) {
                $html = '<span data-orig-value="'.$row->balance.'">'.$this->transactionUtil->num_f($row->balance, true).'</span>';

                return $html;
            })
            ->editColumn('pay_term', '
                @if(!empty($pay_term_type) && !empty($pay_term_number))
                    {{$pay_term_number}}
                    @lang("lang_v1.".$pay_term_type)
                @endif
            ')
            ->editColumn('name', function ($row) {
                if ($row->contact_status == 'inactive') {
                    return $row->name.' <small class="label pull-right bg-red no-print">'.__('lang_v1.inactive').'</small>';
                } else {
                    return $row->name;
                }
            })
            ->editColumn('created_at', '{{@format_date($created_at)}}')
            ->removeColumn('opening_balance_paid')
            ->removeColumn('type')
            ->removeColumn('id')
            ->removeColumn('total_purchase')
            ->removeColumn('purchase_paid')
            ->removeColumn('total_purchase_return')
            ->removeColumn('purchase_return_paid')
            ->filterColumn('address', function ($query, $keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('address_line_1', 'like', "%{$keyword}%")
                    ->orWhere('address_line_2', 'like', "%{$keyword}%")
                    ->orWhere('city', 'like', "%{$keyword}%")
                    ->orWhere('state', 'like', "%{$keyword}%")
                    ->orWhere('country', 'like', "%{$keyword}%")
                    ->orWhere('zip_code', 'like', "%{$keyword}%")
                    ->orWhereRaw("CONCAT(COALESCE(address_line_1, ''), ', ', COALESCE(address_line_2, ''), ', ', COALESCE(city, ''), ', ', COALESCE(state, ''), ', ', COALESCE(country, '') ) like ?", ["%{$keyword}%"]);
                });
            })
            ->rawColumns(['action', 'opening_balance', 'pay_term', 'due', 'return_due', 'name', 'balance'])
            ->make(true);
    }

    /**
     * Returns the database object for customer
     *
     * @return \Illuminate\Http\Response
     */
    private function indexCustomer()
    {
        if (! auth()->user()->can('customer.view') && ! auth()->user()->can('customer.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $is_admin = $this->contactUtil->is_admin(auth()->user());

        $query = $this->contactUtil->getContactQuery($business_id, 'customer');

        if (request()->has('has_sell_due')) {
            $query->havingRaw('(total_invoice - invoice_received) > 0');
        }

        if (request()->has('has_sell_return')) {
            $query->havingRaw('total_sell_return > 0');
        }

        if (request()->has('has_advance_balance')) {
            $query->where('balance', '>', 0);
        }

        if (request()->has('has_opening_balance')) {
            $query->havingRaw('opening_balance > 0');
        }

        if (! empty(request()->input('assigned_to'))) {
            $query->join('user_contact_access AS uc', 'contacts.id', 'uc.contact_id')
                ->where('uc.user_id', request()->input('assigned_to'));
        }

        $has_no_sell_from = request()->input('has_no_sell_from', null);

        if (
            (! $is_admin && auth()->user()->can('customer_with_no_sell_one_month')) ||
            ($has_no_sell_from == 'one_month' && (auth()->user()->can('customer_with_no_sell_one_month') || auth()->user()->can('customer_irrespective_of_sell')))
            ) {
            $from_transaction_date = \Carbon::now()->subDays(30)->format('Y-m-d');
            $query->havingRaw("max_transaction_date < '{$from_transaction_date}'")
                     ->orHavingRaw('transaction_date IS NULL');
        }

        if (
            (! $is_admin && auth()->user()->can('customer_with_no_sell_three_month')) ||
            ($has_no_sell_from == 'three_months' && (auth()->user()->can('customer_with_no_sell_three_month') || auth()->user()->can('customer_irrespective_of_sell')))
        ) {
            $from_transaction_date = \Carbon::now()->subMonths(3)->format('Y-m-d');
            $query->havingRaw("max_transaction_date < '{$from_transaction_date}'")
                     ->orHavingRaw('transaction_date IS NULL');
        }

        if (
            (! $is_admin && auth()->user()->can('customer_with_no_sell_six_month')) ||
            ($has_no_sell_from == 'six_months' && (auth()->user()->can('customer_with_no_sell_six_month') || auth()->user()->can('customer_irrespective_of_sell')))
        ) {
            $from_transaction_date = \Carbon::now()->subMonths(6)->format('Y-m-d');
            $query->havingRaw("max_transaction_date < '{$from_transaction_date}'")
                     ->orHavingRaw('transaction_date IS NULL');
        }

        if ((! $is_admin && auth()->user()->can('customer_with_no_sell_one_year')) ||
            ($has_no_sell_from == 'one_year' && (auth()->user()->can('customer_with_no_sell_one_year') || auth()->user()->can('customer_irrespective_of_sell')))
        ) {
            $from_transaction_date = \Carbon::now()->subYear()->format('Y-m-d');
            $query->havingRaw("max_transaction_date < '{$from_transaction_date}'")
                     ->orHavingRaw('transaction_date IS NULL');
        }

        if (! empty(request()->input('customer_group_id'))) {
            $query->where('contacts.customer_group_id', request()->input('customer_group_id'));
        }

        if (! empty(request()->input('contact_status'))) {
            $query->where('contacts.contact_status', request()->input('contact_status'));
        }

        $contacts = Datatables::of($query->afterQuery(fn ($linhas) => $this->contactUtil->completarComOFinanceiro((int) $business_id, $linhas)))
            ->addColumn('address', '{{implode(", ", array_filter([$address_line_1, $address_line_2, $city, $state, $country, $zip_code]))}}')
            ->addColumn(
                'due',
                function ($row) {
                    $due = $row->total_invoice - $row->invoice_received - $row->total_ledger_discount;

                    return '<span class="contact_due" data-orig-value="'.$due.'" data-highlight=true>'.$this->transactionUtil->num_f($due, true).'</span>';
                }
            )
            ->addColumn(
                'return_due',
                '<span class="return_due" data-orig-value="{{$total_sell_return - $sell_return_paid}}" data-highlight=false>@format_currency($total_sell_return - $sell_return_paid)</span>'
            )
            ->addColumn(
                'action',
                function ($row) {
                    $html = '<div class="btn-group">
                    <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max dropdown-toggle" 
                        data-toggle="dropdown" aria-expanded="false">'.
                        __('messages.actions').
                        '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-left" role="menu">';

                    $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'getPayContactDue'], [$row->id]).'?type=sell" class="pay_sale_due"><i class="fas fa-money-bill-alt" aria-hidden="true"></i>'.__('lang_v1.pay').'</a></li>';
                    $return_due = $row->total_sell_return - $row->sell_return_paid;
                    if ($return_due > 0) {
                        // Devolução V3.2, onda 3: o reembolso da devolução saiu do modal antigo e é feito
                        // na gaveta de Vendas › Devoluções (a busca já traz as devoluções do cliente).
                        $html .= '<li><a href="'.url('/vendas/devolucoes').'?q='.urlencode((string) ($row->supplier_business_name ?: $row->name)).'"><i class="fas fa-money-bill-alt" aria-hidden="true"></i>'.__('lang_v1.pay_sell_return_due').'</a></li>';
                    }

                    if (auth()->user()->can('customer.view') || auth()->user()->can('customer.view_own')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'"><i class="fas fa-eye" aria-hidden="true"></i>'.__('messages.view').'</a></li>';
                    }
                    if (auth()->user()->can('customer.update')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ContactController::class, 'edit'], [$row->id]).'" class="edit_contact_button"><i class="glyphicon glyphicon-edit"></i>'.__('messages.edit').'</a></li>';
                    }
                    if (! $row->is_default && auth()->user()->can('customer.delete')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ContactController::class, 'destroy'], [$row->id]).'" class="delete_contact_button"><i class="glyphicon glyphicon-trash"></i>'.__('messages.delete').'</a></li>';
                    }

                    if (auth()->user()->can('customer.update')) {
                    if(!$row->is_default){
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ContactController::class, 'updateStatus'], [$row->id]).'"class="update_contact_status"><i class="fas fa-power-off"></i>';

                        if ($row->contact_status == 'active') {
                            $html .= __('messages.deactivate');
                        } else {
                            $html .= __('messages.activate');
                        }
                        $html .= '</a></li>';
                    }
                       
                    }

                    $html .= '<li class="divider"></li>';
                    if (auth()->user()->can('customer.view')) {
                        $html .= '
                                <li>
                                    <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=ledger">
                                        <i class="fas fa-scroll" aria-hidden="true"></i>
                                        '.__('lang_v1.ledger').'
                                    </a>
                                </li>';

                        if (in_array($row->type, ['both', 'supplier'])) {
                            $html .= '<li>
                                <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=purchase">
                                    <i class="fas fa-arrow-circle-down" aria-hidden="true"></i>
                                    '.__('purchase.purchases').'
                                </a>
                            </li>
                            <li>
                                <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=stock_report">
                                    <i class="fas fa-hourglass-half" aria-hidden="true"></i>
                                    '.__('report.stock_report').'
                                </a>
                            </li>';
                        }

                        if (in_array($row->type, ['both', 'customer'])) {
                            $html .= '<li>
                                <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=sales">
                                    <i class="fas fa-arrow-circle-up" aria-hidden="true"></i>
                                    '.__('sale.sells').'
                                </a>
                            </li>';
                        }

                        $html .= '<li>
                                <a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'?view=documents_and_notes">
                                    <i class="fas fa-paperclip" aria-hidden="true"></i>
                                     '.__('lang_v1.documents_and_notes').'
                                </a>
                            </li>';
                    }
                    $html .= '</ul></div>';

                    return $html;
                }
            )
            ->editColumn('opening_balance', function ($row) {
                $html = '<span data-orig-value="'.$row->opening_balance.'">'.$this->transactionUtil->num_f($row->opening_balance, true).'</span>';

                return $html;
            })
            ->editColumn('balance', function ($row) {
                $html = '<span data-orig-value="'.$row->balance.'">'.$this->transactionUtil->num_f($row->balance, true).'</span>';

                return $html;
            })
            ->editColumn('credit_limit', function ($row) {
                $html = __('lang_v1.no_limit');
                if (! is_null($row->credit_limit)) {
                    $html = '<span data-orig-value="'.$row->credit_limit.'">'.$this->transactionUtil->num_f($row->credit_limit, true).'</span>';
                }

                return $html;
            })
            ->editColumn('pay_term', '
                @if(!empty($pay_term_type) && !empty($pay_term_number))
                    {{$pay_term_number}}
                    @lang("lang_v1.".$pay_term_type)
                @endif
            ')
            ->editColumn('name', function ($row) {
                $name = $row->name;
                if ($row->contact_status == 'inactive') {
                    $name = $row->name.' <small class="label pull-right bg-red no-print">'.__('lang_v1.inactive').'</small>';
                }

                if (! empty($row->converted_by)) {
                    $name .= '<span class="label bg-info label-round no-print" data-toggle="tooltip" title="Converted from leads"><i class="fas fa-sync-alt"></i></span>';
                }

                return $name;
            })
            ->editColumn('total_rp', '{{$total_rp ?? 0}}')
            ->editColumn('created_at', '{{@format_date($created_at)}}')
            ->removeColumn('total_invoice')
            ->removeColumn('opening_balance_paid')
            ->removeColumn('invoice_received')
            ->removeColumn('state')
            ->removeColumn('country')
            ->removeColumn('city')
            ->removeColumn('type')
            ->removeColumn('id')
            ->removeColumn('is_default')
            ->removeColumn('total_sell_return')
            ->removeColumn('sell_return_paid')
            ->filterColumn('address', function ($query, $keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('address_line_1', 'like', "%{$keyword}%")
                    ->orWhere('address_line_2', 'like', "%{$keyword}%")
                    ->orWhere('city', 'like', "%{$keyword}%")
                    ->orWhere('state', 'like', "%{$keyword}%")
                    ->orWhere('country', 'like', "%{$keyword}%")
                    ->orWhere('zip_code', 'like', "%{$keyword}%")
                    ->orWhereRaw("CONCAT(COALESCE(address_line_1, ''), ', ', COALESCE(address_line_2, ''), ', ', COALESCE(city, ''), ', ', COALESCE(state, ''), ', ', COALESCE(country, '') ) like ?", ["%{$keyword}%"]);
                });
            });
        $reward_enabled = (request()->session()->get('business.enable_rp') == 1) ? true : false;
        if (! $reward_enabled) {
            $contacts->removeColumn('total_rp');
        }

        return $contacts->rawColumns(['action', 'opening_balance', 'credit_limit', 'pay_term', 'due', 'return_due', 'name', 'balance'])
                        ->make(true);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (! auth()->user()->can('supplier.create') && ! auth()->user()->can('customer.create') && ! auth()->user()->can('customer.view_own') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        //Check if subscribed or not
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse();
        }

        $types = [];
        if (auth()->user()->can('supplier.create') || auth()->user()->can('supplier.view_own')) {
            $types['supplier'] = __('report.supplier');
        }
        if (auth()->user()->can('customer.create') || auth()->user()->can('customer.view_own')) {
            $types['customer'] = __('report.customer');
        }
        if (auth()->user()->can('supplier.create') && auth()->user()->can('customer.create') || auth()->user()->can('supplier.view_own') || auth()->user()->can('customer.view_own')) {
            $types['both'] = __('lang_v1.both_supplier_customer');
        }

        $customer_groups = CustomerGroup::forDropdown($business_id);
        $selected_type = request()->type;

        // Pre-fill via query param: vem do cadastro inline em Sells/Create
        // (CustomerSearchAutocomplete "Cadastrar 'NOME'"). Pedido Wagner 2026-05-10.
        // Sanitiza pra evitar XSS — view escapa com {{ }} também (dupla camada).
        $prefill_name = trim((string) request()->query('prefill_name', ''));
        if (mb_strlen($prefill_name) > 100) {
            $prefill_name = mb_substr($prefill_name, 0, 100);
        }

        // Cutover F5 (2026-10-27): só React. A chave cliente_create estava ligada para todas
        // as empresas em produção desde 2026-08-26; o ramo Blade era fallback morto. A view
        // contact.create continua existindo — é incluída pelos modais Blade de POS, Compras e Repair.
        return Inertia::render('Cliente/Create', [
            'types' => $types,
            'customer_groups' => $customer_groups instanceof \Illuminate\Support\Collection
                ? $customer_groups->map(fn ($v, $k) => ['id' => $k, 'name' => $v])->values()->all()
                : (is_array($customer_groups) ? array_map(fn ($v, $k) => ['id' => $k, 'name' => $v], $customer_groups, array_keys($customer_groups)) : []),
            'selected_type' => $selected_type,
            'prefill_name' => $prefill_name,
            'permissions' => [
                'create_customer' => auth()->user()->can('customer.create'),
                'create_supplier' => auth()->user()->can('supplier.create'),
            ],
        ]);
    }

    /**
     * Página standalone de cadastro de contato com layout completo (CSS/JS inclusos).
     * Usada pelo link "Cadastrar como novo cliente" da tela Sells/Create.tsx (v2 Inertia).
     * contact/create.blade.php é fragmento de modal — sem layout próprio não tem CSS.
     */
    public function createPage()
    {
        if (! auth()->user()->can('supplier.create') && ! auth()->user()->can('customer.create') && ! auth()->user()->can('customer.view_own') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse();
        }

        $types = [];
        if (auth()->user()->can('supplier.create') || auth()->user()->can('supplier.view_own')) {
            $types['supplier'] = __('report.supplier');
        }
        if (auth()->user()->can('customer.create') || auth()->user()->can('customer.view_own')) {
            $types['customer'] = __('report.customer');
        }
        if (auth()->user()->can('supplier.create') && auth()->user()->can('customer.create') || auth()->user()->can('supplier.view_own') || auth()->user()->can('customer.view_own')) {
            $types['both'] = __('lang_v1.both_supplier_customer');
        }

        $customer_groups = CustomerGroup::forDropdown($business_id);
        $selected_type = request()->type;
        $module_form_parts = $this->moduleUtil->getModuleData('contact_form_part');
        $users = config('constants.enable_contact_assign') ? User::forDropdown($business_id, false, false, false, true) : [];

        $prefill_name = trim((string) request()->query('prefill_name', ''));
        if (mb_strlen($prefill_name) > 100) {
            $prefill_name = mb_substr($prefill_name, 0, 100);
        }

        return view('contact.create-page')
            ->with(compact('types', 'customer_groups', 'selected_type', 'module_form_parts', 'users', 'prefill_name'));
    }

    /**
     * Wagner 2026-06-01 — anexos do cliente pro drawer (Operações → Documentos).
     * Lista os arquivos (media) anexados aos document-notes do contato como JSON,
     * fechando o gap Wave D (o painel não carregava os anexos existentes — só
     * mostrava "Anexos (0)" até subir um arquivo na sessão). Mesma fonte do
     * contador `documents_count` do header (media via document_and_notes).
     *
     * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): scope business_id em TODAS as
     * queries (contato, notas e media). Sem relação/has() — larastan-clean igual
     * documentsCountMap: 2 queries simples + accessors do Media pro download.
     *
     * GET /cliente/{id}/anexos → { documents: DocumentItem[] }
     */
    public function anexos($id)
    {
        $this->exigirPermissaoDeVerContato();

        $business_id = request()->session()->get('user.business_id');

        // 404 cross-tenant: o contato precisa existir DENTRO do business.
        $this->exigirAcessoAoContato(\App\Contact::where('business_id', $business_id)->findOrFail($id));

        $noteIds = \App\DocumentAndNote::where('business_id', $business_id)
            ->where('notable_type', \App\Contact::class)
            ->where('notable_id', $id)
            ->pluck('id');

        if ($noteIds->isEmpty()) {
            return response()->json(['documents' => []]);
        }

        $media = \App\Media::where('business_id', $business_id)
            ->where('model_type', \App\DocumentAndNote::class)
            ->whereIn('model_id', $noteIds)
            ->orderByDesc('id')
            ->get();

        $documents = $media->map(function ($m) {
            return [
                'id' => (int) $m->id,
                'file_name' => $m->file_name,
                'display_name' => $m->display_name,
                'description' => $m->description,
                'file_size' => null,
                'mime_type' => null,
                'uploaded_by_name' => null,
                'created_at' => optional($m->created_at)->toISOString(),
                'download_url' => $m->display_url,
            ];
        })->all();

        return response()->json(['documents' => $documents]);
    }

    /**
     * Wagner 2026-06-01 — upload de anexo do cliente (drawer Operações → Documentos).
     * Cria 1 document-note + anexa o arquivo (media) ao contato. Habilita o
     * "anexar" que estava read-only (botão oculto + endpoint legado /post-document-upload
     * não persistia o vínculo). Pareado com GET (listar) e DELETE (excluir).
     *
     * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): contato resolvido DENTRO do
     * business; o document-note herda business_id; Media::uploadMedia grava com
     * o mesmo scope.
     *
     * POST /cliente/{id}/anexos  (campo `file`)
     */
    public function storeAnexo(Request $request, $id)
    {
        $this->exigirPermissaoDeVerContato();

        $request->validate([
            // Só documento e imagem. O arquivo vai para public/uploads e é servido sem login:
            // .html/.svg/.js abririam como página do próprio sistema e rodariam script com a
            // sessão de quem clicasse no link. Vale a extensão do nome, porque é por ela que o
            // servidor escolhe o Content-Type ao servir o arquivo.
            'file' => 'required|file|max:25600|extensions:'.self::ANEXO_EXTENSOES, // 25 MB
        ], [
            'file.extensions' => 'Tipo de arquivo não aceito. Envie PDF, imagem, planilha, texto ou documento do Office.',
        ]);

        $business_id = request()->session()->get('user.business_id');
        $user_id = request()->session()->get('user.id');

        $contact = \App\Contact::where('business_id', $business_id)->findOrFail($id);
        $this->exigirAcessoAoContato($contact);

        $file = $request->file('file');
        $heading = $file instanceof \Illuminate\Http\UploadedFile
            ? $file->getClientOriginalName()
            : 'anexo';

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $note = $contact->documentsAndnote()->create([
                'business_id' => $business_id,
                'created_by' => $user_id,
                'heading' => $heading,
            ]);

            \App\Media::uploadMedia($business_id, $note, $request, 'file', true);

            \Illuminate\Support\Facades\DB::commit();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            \Log::error('storeAnexo cliente '.$id.': '.$e->getMessage());

            return response()->json(['message' => __('messages.something_went_wrong')], 500);
        }

        $media = \App\Media::where('business_id', $business_id)
            ->where('model_type', \App\DocumentAndNote::class)
            ->where('model_id', $note->id)
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'success' => true,
            'document' => $media ? [
                'id' => (int) $media->id,
                'file_name' => $media->file_name,
                'display_name' => $media->display_name,
                'description' => $media->description,
                'file_size' => null,
                'mime_type' => null,
                'uploaded_by_name' => null,
                'created_at' => optional($media->created_at)->toISOString(),
                'download_url' => $media->display_url,
            ] : null,
        ], 201);
    }

    /**
     * Wagner 2026-06-01 — exclui um anexo (media) do cliente. Valida que o media
     * pertence a um document-note DESTE contato (Tier 0 business_id scope) antes
     * de excluir. Remove o document-note se ficar órfão (sem media e sem texto).
     *
     * DELETE /cliente/{id}/anexos/{mediaId}
     */
    public function destroyAnexo($id, $mediaId)
    {
        $this->exigirPermissaoDeVerContato();

        $business_id = request()->session()->get('user.business_id');

        $this->exigirAcessoAoContato(\App\Contact::where('business_id', $business_id)->findOrFail($id));

        $noteIds = \App\DocumentAndNote::where('business_id', $business_id)
            ->where('notable_type', \App\Contact::class)
            ->where('notable_id', $id)
            ->pluck('id');

        $media = \App\Media::where('business_id', $business_id)
            ->where('model_type', \App\DocumentAndNote::class)
            ->whereIn('model_id', $noteIds)
            ->where('id', $mediaId)
            ->firstOrFail();

        $noteId = $media->model_id;
        $media->delete();

        // Remove o document-note se ficou órfão (sem outras medias e sem texto).
        $remaining = \App\Media::where('business_id', $business_id)
            ->where('model_type', \App\DocumentAndNote::class)
            ->where('model_id', $noteId)
            ->count();
        if ($remaining === 0) {
            \App\DocumentAndNote::where('business_id', $business_id)
                ->where('id', $noteId)
                ->whereNull('description')
                ->delete();
        }

        return response()->json(['success' => true]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * Slice 7 — type-hint StoreContactRequest wira App\Rules\BR\CpfCnpj +
     * regras canon BR (indicador_ie 1/2/9, regime simples/presumido/real/mei).
     * Authorize já roda no FormRequest; abort(403) abaixo é defensividade legacy.
     *
     * @param  \App\Http\Requests\Cliente\StoreContactRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreContactRequest $request)
    {
        if (! auth()->user()->can('supplier.create') && ! auth()->user()->can('customer.create') && ! auth()->user()->can('customer.view_own') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse();
            }

            $input = $request->only(['type', 'supplier_business_name',
                'prefix', 'first_name', 'middle_name', 'last_name', 'tax_number', 'pay_term_number', 'pay_term_type', 'mobile', 'landline', 'alternate_number', 'city', 'state', 'country', 'address_line_1', 'address_line_2', 'neighborhood', 'customer_group_id', 'zip_code', 'contact_id', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4', 'custom_field5', 'custom_field6', 'custom_field7', 'custom_field8', 'custom_field9', 'custom_field10', 'email', 'shipping_address', 'position', 'dob', 'shipping_custom_field_details', 'assigned_to_users',
                // Campos BR restaurados — migration 2026_05_21_140000 (regressão UPOS 6.7).
                'cpf_cnpj', 'rg', 'inscricao_estadual', 'inscricao_municipal', 'indicador_ie', 'nome_fantasia', 'consumidor_final', 'contribuinte', 'regime', 'suframa',
                // Onda 1 PR B' (Daniela @ Martinho) — emails extras (migration 2026_05_26_140000).
                'email_billing', 'email_nfe',
            ]);

            $name_array = [];

            if (! empty($input['prefix'])) {
                $name_array[] = $input['prefix'];
            }
            if (! empty($input['first_name'])) {
                $name_array[] = $input['first_name'];
            }
            if (! empty($input['middle_name'])) {
                $name_array[] = $input['middle_name'];
            }
            if (! empty($input['last_name'])) {
                $name_array[] = $input['last_name'];
            }

            $input['contact_type'] = $request->input('contact_type_radio');

            $input['name'] = trim(implode(' ', $name_array));

            unset($input['prefix'], $input['first_name'], $input['middle_name'], $input['last_name']);

            if (! empty($request->input('is_export'))) {
                $input['is_export'] = true;
                $input['export_custom_field_1'] = $request->input('export_custom_field_1');
                $input['export_custom_field_2'] = $request->input('export_custom_field_2');
                $input['export_custom_field_3'] = $request->input('export_custom_field_3');
                $input['export_custom_field_4'] = $request->input('export_custom_field_4');
                $input['export_custom_field_5'] = $request->input('export_custom_field_5');
                $input['export_custom_field_6'] = $request->input('export_custom_field_6');
            }

            if (! empty($input['dob'])) {
                $input['dob'] = $this->commonUtil->uf_date($input['dob']);
            }

            // `contacts.mobile` é NOT NULL no schema UltimatePOS, e ConvertEmptyStringsToNull
            // transforma o Celular vazio do formulário em null: o INSERT caía (1048) e o catch
            // abaixo mostrava só "Algo deu errado". Sem celular grava vazio, como a API do app
            // (PessoasController::store). Decisão [W] 2026-10-02.
            $input['mobile'] = $input['mobile'] ?? '';

            $input['business_id'] = $business_id;
            $input['created_by'] = $request->session()->get('user.id');

            $input['credit_limit'] = $request->input('credit_limit') != '' ? $this->commonUtil->num_uf($request->input('credit_limit')) : null;
            $input['opening_balance'] = $this->commonUtil->num_uf($request->input('opening_balance'));

            DB::beginTransaction();
            $output = $this->contactUtil->createNewContact($input);

            event(new ContactCreatedOrModified($input, 'added'));

            $this->moduleUtil->getModuleData('after_contact_saved', ['contact' => $output['data'], 'input' => $request->input()]);

            $this->contactUtil->activityLog($output['data'], 'added');

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        // Inertia-aware response (bug fix 2026-05-25 -- Wagner reportou modal
        // "All Inertia requests must receive a valid Inertia response, however
        // a plain JSON response was received" ao salvar cliente novo via
        // /contacts/create). Tela Inertia espera redirect com headers proprios;
        // retornar array vira JSON puro e Inertia client lanca modal de erro.
        //
        // Detecta via X-Inertia header e converte pra Inertia-friendly:
        //   sucesso -> redirect()->route('contacts.index') com flash
        //   erro    -> back()->withInput()->withErrors([...])
        //
        // Legacy AJAX/cURL sem header X-Inertia mantem JSON UPOS pra
        // back-compat com integracoes externas.
        if ($request->header('X-Inertia')) {
            if (! empty($output['success'])) {
                return redirect()
                    ->route('contacts.index')
                    ->with('status', $output['msg'] ?? __('contact.added_success'));
            }

            return back()
                ->withInput()
                ->withErrors(['msg' => $output['msg'] ?? __('messages.something_went_wrong')]);
        }

        return $output;
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('supplier.view') && ! auth()->user()->can('customer.view') && ! auth()->user()->can('customer.view_own') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $contact = $this->contactUtil->getContactInfo($business_id, $id);
        // Contato de outra empresa (ou inexistente): 404, mesma resposta nos dois casos
        // para não revelar se o id existe em outro tenant (Tier 0, ADR 0093).
        if ($contact === null) {
            abort(404);
        }

        $is_selected_contacts = User::isSelectedContacts(auth()->user()->id);
        $user_contacts = [];
        if ($is_selected_contacts) {
            $user_contacts = auth()->user()->contactAccess->pluck('id')->toArray();
        }

        if (! auth()->user()->can('supplier.view') && auth()->user()->can('supplier.view_own')) {
            if ($contact->created_by != auth()->user()->id & ! in_array($contact->id, $user_contacts)) {
                abort(403, 'Unauthorized action.');
            }
        }
        if (! auth()->user()->can('customer.view') && auth()->user()->can('customer.view_own')) {
            if ($contact->created_by != auth()->user()->id & ! in_array($contact->id, $user_contacts)) {
                abort(403, 'Unauthorized action.');
            }
        }

        $reward_enabled = (request()->session()->get('business.enable_rp') == 1 && in_array($contact->type, ['customer', 'both'])) ? true : false;

        $contact_dropdown = Contact::contactDropdown($business_id, false, false);

        $business_locations = BusinessLocation::forDropdown($business_id, true);

        //get contact view type : ledger, notes etc.
        $view_type = request()->get('view');
        if (is_null($view_type)) {
            $view_type = 'ledger';
        }

        $contact_view_tabs = $this->moduleUtil->getModuleData('get_contact_view_tabs');

        $activities = Activity::forSubject($contact)
           ->with(['causer', 'subject'])
           ->latest()
           ->get();

        // Wave B ADR 0179 — paradigma drawer 760px substitui Show.tsx full-page.
        // Quando cliente_index liga, redireciona 302 -> Index com deeplink
        // ?contact_id={id}&tab=identificacao. Tem prioridade sobre cliente_show
        // branch abaixo (cliente_show vira fallback legacy emergencial).
        // Multi-tenant: $contact ja foi resolvido com Contact::find($id) acima
        // sob session('user.business_id') -- chegou aqui = cross-tenant safe.
        // UC-SEGU-41: a página cheia é feita de extrato e totais; quem não os lê fica na lista, que abre a mesma ficha.
        if (config('mwart.cliente_index.enabled') || ! ConfereLeitura::le(auth()->user(), 'devido')) {
            $tab = (string) (request()->query('tab') ?: 'identificacao');
            // `campo`: o que falta para a nota sair; a aba Endereço abre com ele em foco (UC-CIDX-57).
            $campo = request()->query('campo');

            return redirect()->to("/cliente?contact_id={$contact->id}&tab={$tab}".(in_array($campo, ['endereco', 'numero', 'bairro', 'cidade', 'uf', 'cep'], true) ? "&campo={$campo}" : ''));
        }

        // W1-B3 MWART branch — Inertia render quando flag cliente_show liga.
        if ($this->shouldRenderInertiaCliente('cliente_show', (int) $business_id)) {
            $req = request();
            $tab = (string) ($req->query('tab') ?? 'ledger');
            $contact_type = (string) ($contact->type ?? 'customer');
            $user = auth()->user();
            $can_customer_update = $user->can('customer.update');
            $can_supplier_update = $user->can('supplier.update');

            return Inertia::render('Cliente/Show', [
                'contact' => [
                    'id' => (int) $contact->id,
                    'name' => (string) $contact->name,
                    'supplier_business_name' => $contact->supplier_business_name ?? null,
                    'type' => $contact_type,
                    'is_active' => (bool) ($contact->contact_status === 'active'),
                    'tax_number_masked' => $this->maskTaxNumber($contact->tax_number ?? null),
                    'mobile' => $contact->mobile ?? null,
                    'landline' => $contact->landline ?? null,
                    'email' => $contact->email ?? null,
                    'city' => $contact->city ?? null,
                    'state' => $contact->state ?? null,
                    'address_line_1' => $contact->address_line_1 ?? null,
                    // Dados Fiscais BR (migration 2026_05_21_140000). cpf_cnpj formatado
                    // via maskTaxNumber (canon Show.charter Automation Anti-hook) — NAO
                    // entrega plain pro frontend.
                    'cpf_cnpj_masked' => $this->maskTaxNumber($contact->cpf_cnpj ?? null),
                    'inscricao_estadual' => $contact->inscricao_estadual ?? null,
                    'inscricao_municipal' => $contact->inscricao_municipal ?? null,
                    'indicador_ie' => $contact->indicador_ie ?? null,
                    'nome_fantasia' => $contact->nome_fantasia ?? null,
                    'consumidor_final' => (bool) ($contact->consumidor_final ?? false),
                    'contribuinte' => (bool) ($contact->contribuinte ?? true),
                    'regime' => $contact->regime ?? null,
                    'suframa' => $contact->suframa ?? null,
                ],
                'initialTab' => in_array($tab, ['ledger', 'sales', 'payments', 'documents', 'activities', 'persons', 'subscriptions', 'rewards', 'vehicles'], true) ? $tab : 'ledger',
                'modules' => [
                    // Onda 1 PR D 2026-05-26 — frontend gate pra tab Veículos.
                    // Daniela (Martinho cliente piloto) precisa enxergar frota do cliente
                    // direto do cadastro. Schema `vehicles` (ADR 0137) já tem contact_id.
                    'oficinaauto_enabled' => (bool) $this->moduleUtil->isModuleInstalled('OficinaAuto'),
                ],
                // Defer só quando módulo instalado pra evitar referenciar Modules\OficinaAuto\Entities\Vehicle
                // em business que não tem o módulo (autoload do nWidart só registra Modules ativos).
                'vehicles' => $this->moduleUtil->isModuleInstalled('OficinaAuto')
                    ? Inertia::defer(fn () => $this->buildClienteVehiclesPaginator((int) $contact->id, (int) $business_id, request()))
                    : null,
                'stats' => Inertia::defer(fn () => [
                    'total_invoice' => (float) ($contact->total_invoice ?? 0),
                    'invoice_due' => (float) (($contact->total_invoice ?? 0) - ($contact->invoice_received ?? 0)),
                    'total_purchase' => (float) ($contact->total_purchase ?? 0),
                    'purchase_due' => (float) (($contact->total_purchase ?? 0) - ($contact->purchase_paid ?? 0)),
                    'opening_balance' => (float) ($contact->opening_balance ?? 0),
                ]),
                'transactions' => Inertia::defer(fn () => Transaction::where('business_id', $business_id)
                    ->where('contact_id', $contact->id)
                    ->whereRaw(LojasDaPessoa::sql())
                    ->whereIn('type', ['sell', 'purchase'])
                    ->orderByDesc('transaction_date')
                    ->limit(20)
                    ->get(['id', 'invoice_no', 'transaction_date', 'final_total', 'payment_status'])
                    ->map(fn ($tx) => [
                        'id' => (int) $tx->id,
                        'invoice_no' => (string) $tx->invoice_no,
                        'transaction_date' => optional($tx->transaction_date)->toIso8601String(),
                        'final_total' => (float) $tx->final_total,
                        'payment_status' => (string) $tx->payment_status,
                    ])
                    ->all()),
                // Inertia::defer roda em request separado (partial reload only:['sales']) — usa request() corrente, NÃO $req capturado.
                'sales' => Inertia::defer(fn () => $this->buildClienteSalesPaginator((int) $contact->id, (int) $business_id, request())),
                'locations' => $business_locations->map(fn ($name, $id) => ['id' => (int) $id, 'name' => (string) $name])->values()->all(),
                // Onda Final.A — Contact picker header: lista clientes (customer+both) ativos do biz pro dropdown trocar contato sem voltar.
                // Defer porque pode ser custoso em business com muitos contatos. Multi-tenant Tier 0 (ADR 0093).
                'contact_dropdown' => Inertia::defer(fn () => Contact::where('contacts.business_id', $business_id)
                    ->whereIn('contacts.type', ['customer', 'both'])
                    ->where('contacts.contact_status', 'active')
                    ->orderBy('name')
                    ->limit(500)
                    ->get(['id', 'name', 'contact_id', 'supplier_business_name'])
                    ->map(fn ($c) => [
                        'id' => (int) $c->id,
                        'name' => (string) $c->name,
                        'contact_id' => $c->contact_id,
                        'supplier_business_name' => $c->supplier_business_name,
                    ])
                    ->all()),
                // Onda Final.B — Tab Atividades: activity log Spatie\Activitylog do contact.
                // Multi-tenant Tier 0 (ADR 0093): Activity::forSubject já scope por subject_id.
                'activities' => Inertia::defer(fn () => Activity::forSubject($contact)
                    ->with(['causer'])
                    ->latest()
                    ->limit(100)
                    ->get()
                    ->map(fn ($a) => [
                        'id' => (int) $a->id,
                        'created_at' => optional($a->created_at)->toIso8601String(),
                        'description' => (string) ($a->description ?? ''),
                        'description_label' => (string) __('lang_v1.' . ($a->description ?? '')),
                        'causer_name' => $a->causer->user_full_name ?? null,
                        'from_api' => $a->getExtraProperty('from_api') ?? null,
                        'is_automatic' => (bool) $a->getExtraProperty('is_automatic'),
                        'update_note' => is_string($a->getExtraProperty('update_note')) ? $a->getExtraProperty('update_note') : null,
                    ])
                    ->all()),
                // Onda Final.C — Tab Pessoas de contato: usuários CRM com crm_contact_id = $contact->id.
                // Feature do Modules/Crm — fica vazio se CRM module não habilitado pra biz. Multi-tenant Tier 0.
                'contact_persons' => Inertia::defer(fn () => $this->pessoasDeContato((int) $business_id, (int) $contact->id)),
                // Onda Final.E — Tab Reward Points: pontos fidelidade do contact.
                // Condicional business.enable_rp (passa null se desligado).
                'reward_points' => Inertia::defer(fn () => ($req->session()->get('business.enable_rp') == 1 && in_array($contact->type, ['customer', 'both'], true))
                    ? [
                        'enabled' => true,
                        'rp_name' => (string) ($req->session()->get('business.rp_name') ?? 'Pontos'),
                        'summary' => [
                            'total_earned' => (int) ($contact->total_rp ?? 0),
                            'total_used' => (int) ($contact->total_rp_used ?? 0),
                            'total_expired' => (int) ($contact->total_rp_expired ?? 0),
                            'balance' => (int) (((int) ($contact->total_rp ?? 0)) - ((int) ($contact->total_rp_used ?? 0)) - ((int) ($contact->total_rp_expired ?? 0))),
                        ],
                        'history' => Transaction::where('transactions.business_id', $business_id)
                            ->where('transactions.contact_id', $contact->id)
                            ->whereRaw(LojasDaPessoa::sql())
                            ->where(function ($q) {
                                $q->where('transactions.rp_earned', '>', 0)
                                  ->orWhere('transactions.rp_redeemed', '>', 0);
                            })
                            ->orderByDesc('transactions.transaction_date')
                            ->limit(100)
                            ->get(['id', 'invoice_no', 'transaction_date', 'final_total', 'rp_earned', 'rp_redeemed', 'rp_redeemed_amount'])
                            ->map(fn ($tx) => [
                                'id' => (int) $tx->id,
                                'invoice_no' => (string) ($tx->invoice_no ?? ''),
                                'transaction_date' => optional($tx->transaction_date)->toIso8601String(),
                                'final_total' => (float) $tx->final_total,
                                'rp_earned' => (int) ($tx->rp_earned ?? 0),
                                'rp_redeemed' => (int) ($tx->rp_redeemed ?? 0),
                                'rp_redeemed_amount' => (float) ($tx->rp_redeemed_amount ?? 0),
                            ])
                            ->all(),
                    ]
                    : ['enabled' => false, 'rp_name' => '', 'summary' => null, 'history' => []]),
                // Onda Final.D — Tab Assinaturas: transactions is_recurring=1 do contact (recur_parent_id NULL = pai da série).
                // Multi-tenant Tier 0 (ADR 0093): business_id + contact_id scope obrigatório.
                'subscriptions' => Inertia::defer(fn () => Transaction::where('transactions.business_id', $business_id)
                    ->where('transactions.contact_id', $contact->id)
                    ->whereRaw(LojasDaPessoa::sql())
                    ->where('transactions.is_recurring', 1)
                    ->whereNull('transactions.recur_parent_id')
                    ->leftJoin('business_locations as bl_sub', 'transactions.location_id', '=', 'bl_sub.id')
                    ->orderByDesc('transactions.transaction_date')
                    ->limit(100)
                    ->get([
                        'transactions.id',
                        'transactions.subscription_no',
                        'transactions.transaction_date',
                        'transactions.recur_interval',
                        'transactions.recur_interval_type',
                        'transactions.recur_repetitions',
                        'transactions.recur_stopped_on',
                        'bl_sub.name as location_name',
                    ])
                    ->map(fn ($s) => [
                        'id' => (int) $s->id,
                        'subscription_no' => (string) ($s->subscription_no ?? ''),
                        'transaction_date' => optional($s->transaction_date)->toIso8601String(),
                        'recur_interval' => (int) ($s->recur_interval ?? 0),
                        'recur_interval_type' => (string) ($s->recur_interval_type ?? ''),
                        'recur_repetitions' => (int) ($s->recur_repetitions ?? 0),
                        'recur_stopped_on' => optional($s->recur_stopped_on)->toIso8601String(),
                        'location_name' => $s->location_name,
                        'generated_count' => (int) Transaction::where('business_id', $business_id)
                            ->where('recur_parent_id', $s->id)
                            ->count(),
                    ])
                    ->all()),
                'permissions' => [
                    'update' => $can_customer_update || $can_supplier_update,
                    'pay_due' => $user->can('purchase.payments') || $user->can('sell.payments'),
                    'delete' => $user->can('customer.delete') || $user->can('supplier.delete'),
                    'toggle_status' => $can_customer_update || $can_supplier_update,
                    // discount.access saiu da tela de papéis (D1 [W] 2026-10-02); a escrita de desconto agora é discount.manage.
                    'add_discount' => $user->can('discount.manage'),
                    'upload' => $can_customer_update || $can_supplier_update,
                    'delete_document' => $can_customer_update || $can_supplier_update,
                    'edit_note' => $can_customer_update || $can_supplier_update,
                    'view_sell' => $user->can('view_own_sell_only') || $user->can('sell.view') || $user->can('direct_sell.view'),
                ],
            ]);
        }

        return view('contact.show')
             ->with(compact('contact', 'reward_enabled', 'contact_dropdown', 'business_locations', 'view_type', 'contact_view_tabs', 'activities'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (! auth()->user()->can('supplier.update') && ! auth()->user()->can('customer.update')) {
            abort(403, 'Unauthorized action.');
        }

        // Cutover F5 (2026-10-27): só React. O modal Blade (contact.edit via AJAX) não tinha
        // mais quem o abrisse, e a chave cliente_edit estava ligada para todas as empresas.
        $business_id = request()->session()->get('user.business_id');
        $contact = Contact::where('business_id', $business_id)->findOrFail($id);
        $this->exigirAcaoNoContato($contact, 'update');

        $types = [];
        if (auth()->user()->can('supplier.create')) {
            $types['supplier'] = __('report.supplier');
        }
        if (auth()->user()->can('customer.create')) {
            $types['customer'] = __('report.customer');
        }
        if (auth()->user()->can('supplier.create') && auth()->user()->can('customer.create')) {
            $types['both'] = __('lang_v1.both_supplier_customer');
        }
        $customer_groups = CustomerGroup::forDropdown($business_id);

        $ob_transaction = Transaction::where('contact_id', $id)
            ->where('type', 'opening_balance')
            ->first();
        $opening_balance = ! empty($ob_transaction->final_total) ? $ob_transaction->final_total : 0;
        if (! empty($opening_balance)) {
            $opening_balance_paid = $this->transactionUtil->getTotalAmountPaid($ob_transaction->id);
            if (! empty($opening_balance_paid)) {
                $opening_balance = $opening_balance - $opening_balance_paid;
            }
            $opening_balance = $this->commonUtil->num_f($opening_balance);
        }

        return Inertia::render('Cliente/Edit', [
            'versao' => MesmaVersao::de($contact),
            'contact' => [
                'id' => (int) $contact->id,
                'type' => (string) ($contact->type ?? 'customer'),
                'contact_type' => $contact->contact_type ?? null,
                'name' => (string) $contact->name,
                'prefix' => $contact->prefix ?? null,
                'first_name' => (string) ($contact->first_name ?? $contact->name),
                'middle_name' => $contact->middle_name ?? null,
                'last_name' => $contact->last_name ?? null,
                'supplier_business_name' => $contact->supplier_business_name ?? null,
                'tax_number' => $contact->tax_number ?? null,
                'mobile' => $contact->mobile ?? null,
                'landline' => $contact->landline ?? null,
                'email' => $contact->email ?? null,
                // Cadastro que veio do Delphi tem rua, bairro e CEP em outras colunas; a nota também lê de lá.
                'address_line_1' => EnderecoDoContato::rua($contact) ?: null,
                'neighborhood' => EnderecoDoContato::bairro($contact) ?: null,
                'numero' => EnderecoDoContato::numero($contact) ?: null, // só para dizer: muda na aba Endereço da ficha
                'city' => $contact->city ?? null,
                'state' => $contact->state ?? null,
                'country' => $contact->country ?? null, // de fora do Brasil, o estado é digitado
                'zip_code' => EnderecoDoContato::ler($contact, 'zip_code') ?: null,
                'shipping_address' => $contact->shipping_address ?? null,
                'customer_group_id' => $contact->customer_group_id ?? null,
                'credit_limit' => $contact->credit_limit ?? null,
                // Dados Fiscais BR (migration 2026_05_21_140000). Diferente do Show()
                // que entrega cpf_cnpj MASCARADO, Edit precisa do valor PLAIN pra
                // permitir edição. Exposição PII gated por can('customer.update') /
                // can('supplier.update') no início do método.
                'cpf_cnpj' => $contact->cpf_cnpj ?? null,
                'rg' => $contact->rg ?? null,
                'inscricao_estadual' => $contact->inscricao_estadual ?? null,
                'inscricao_municipal' => $contact->inscricao_municipal ?? null,
                'indicador_ie' => $contact->indicador_ie ?? null,
                'nome_fantasia' => $contact->nome_fantasia ?? null,
                'consumidor_final' => $contact->consumidor_final !== null ? (bool) $contact->consumidor_final : null,
                'contribuinte' => $contact->contribuinte !== null ? (bool) $contact->contribuinte : null,
                'regime' => $contact->regime ?? null,
                'suframa' => $contact->suframa ?? null,
            ],
            'types' => $types,
            'customer_groups' => $customer_groups instanceof \Illuminate\Support\Collection
                ? $customer_groups->map(fn ($v, $k) => ['id' => $k, 'name' => $v])->values()->all()
                : [],
            'opening_balance' => (string) $opening_balance,
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * Slice 7 — type-hint UpdateContactRequest wira App\Rules\BR\CpfCnpj.
     * Cobre o path legacy (isLegacyAjax) e o futuro Inertia — validação roda
     * antes da action, antes do branch isLegacyAjax. Authorize duplo (FormRequest
     * + abort manual) por defensividade durante migração Wave 1.
     *
     * @param  \App\Http\Requests\Cliente\UpdateContactRequest  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateContactRequest $request, $id)
    {
        if (! auth()->user()->can('supplier.update') && ! auth()->user()->can('customer.update')) {
            abort(403, 'Unauthorized action.');
        }

        // UC-CEDI-08: a permissão tem de ser do papel do contato, e quem vê só os próprios não
        // grava no cadastro de outro pelo número. Outra empresa (ou id inexistente) é 404.
        $contact = Contact::where('business_id', $request->session()->get('user.business_id'))->findOrFail($id);
        $this->exigirAcaoNoContato($contact, 'update');

        // Bug fix 2026-05-26 — pré-fix, TODO o corpo do update() vivia dentro de
        // `if ($this->isLegacyAjax()) { ... }`. Quando o Edit.tsx mandava PUT via
        // Inertia (X-Inertia header presente, isLegacyAjax() = false), o método caía
        // fora do bloco e retornava void → Inertia client lançava "All Inertia requests
        // must receive a valid Inertia response". Mesma classe de bug que store() ganhou
        // fix 2026-05-25.
        //
        // Solução: extrair processamento pra helper `processContactUpdate()` + 2 branches
        // explícitos (legacy AJAX retorna JSON UPOS; Inertia redireciona com flash,
        // espelhando o pattern de store() linhas 1291-1301).
        if ($request->filled('_versao')) {
            // UC-CEDI-07: outra pessoa pode ter mudado o cadastro com esta tela aberta.
            MesmaVersao::conferir($request, $contact);
        }
        if ($this->isLegacyAjax()) {
            return $this->processContactUpdate($request, $id);
        }

        $result = $this->processContactUpdate($request, $id);

        // expiredResponse() do moduleUtil já é Response — devolve direto sem mexer.
        if ($result instanceof \Symfony\Component\HttpFoundation\Response) {
            return $result;
        }

        if (! empty($result['success'])) {
            return redirect()
                ->route('contacts.show', $id)
                ->with('status', $result['msg'] ?? __('contact.updated_success'));
        }

        return back()
            ->withInput()
            ->withErrors(['msg' => $result['msg'] ?? __('messages.something_went_wrong')]);
    }

    /**
     * Helper extraído do update() pra desacoplar processamento da response.
     *
     * Retorna ['success' => bool, 'msg' => string, 'data' => Contact|null] (UPOS canon)
     * OU Response (caso `moduleUtil->expiredResponse()` em business sem subscription).
     *
     * Caller é responsável por interpretar e responder Inertia/JSON conforme contexto.
     *
     * @return array|\Symfony\Component\HttpFoundation\Response
     */
    private function processContactUpdate(UpdateContactRequest $request, int $id)
    {
        try {
            $input = $request->only(['type', 'supplier_business_name', 'prefix', 'first_name', 'middle_name', 'last_name', 'tax_number', 'pay_term_number', 'pay_term_type', 'mobile', 'address_line_1', 'address_line_2', 'neighborhood', 'zip_code', 'dob', 'alternate_number', 'city', 'state', 'country', 'landline', 'customer_group_id', 'contact_id', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4', 'custom_field5', 'custom_field6', 'custom_field7', 'custom_field8', 'custom_field9', 'custom_field10', 'email', 'shipping_address', 'position', 'shipping_custom_field_details', 'export_custom_field_1', 'export_custom_field_2', 'export_custom_field_3', 'export_custom_field_4', 'export_custom_field_5',
                'export_custom_field_6', 'assigned_to_users',
                // Campos BR restaurados — migration 2026_05_21_140000 (regressão UPOS 6.7).
                'cpf_cnpj', 'rg', 'inscricao_estadual', 'inscricao_municipal', 'indicador_ie', 'nome_fantasia', 'consumidor_final', 'contribuinte', 'regime', 'suframa',
            ]);

            $name_array = [];

            if (! empty($input['prefix'])) {
                $name_array[] = $input['prefix'];
            }
            if (! empty($input['first_name'])) {
                $name_array[] = $input['first_name'];
            }
            if (! empty($input['middle_name'])) {
                $name_array[] = $input['middle_name'];
            }
            if (! empty($input['last_name'])) {
                $name_array[] = $input['last_name'];
            }

            $input['contact_type'] = $request->input('contact_type_radio');

            $input['name'] = trim(implode(' ', $name_array));

            unset($input['prefix'], $input['first_name'], $input['middle_name'], $input['last_name']);

            $input['is_export'] = ! empty($request->input('is_export')) ? 1 : 0;

            if (! $input['is_export']) {
                unset($input['export_custom_field_1'], $input['export_custom_field_2'], $input['export_custom_field_3'], $input['export_custom_field_4'], $input['export_custom_field_5'], $input['export_custom_field_6']);
            }
            // UC-CEDI-06: a tela não mostra "exportação". Sem a chave, o cadastro fica como está em vez de virar "não".
            if ($request->header('X-Inertia') && ! $request->has('is_export')) {
                unset($input['is_export']);
            }

            if (! empty($input['dob'])) {
                $input['dob'] = $this->commonUtil->uf_date($input['dob']);
            }

            $input['credit_limit'] = $request->input('credit_limit') != '' ? $this->commonUtil->num_uf($request->input('credit_limit')) : null;

            $business_id = $request->session()->get('user.business_id');

            $input['opening_balance'] = $this->commonUtil->num_uf($request->input('opening_balance'));

            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse();
            }

            $output = $this->contactUtil->updateContact($input, $id, $business_id);

            event(new ContactCreatedOrModified($output['data'], 'updated'));

            $this->contactUtil->activityLog($output['data'], 'edited');
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return array<string, mixed>|null JSON {success, msg} no pedido AJAX; nada fora dele.
     */
    public function destroy($id)
    {
        // Só quem tem "Remover cliente/fornecedor". Antes, "Ver os próprios" também passava aqui,
        // embora a tela só mostrasse o botão com a permissão de remover.
        if (! auth()->user()->can('supplier.delete') && ! auth()->user()->can('customer.delete')) {
            abort(403, 'Unauthorized action.');
        }

        if ($this->isLegacyAjax()) {
            $business_id = request()->user()->business_id;
            // Tier 0 (ADR 0093): fora do try, para outra empresa responder 404 e não "algo deu errado".
            $contact = Contact::where('business_id', $business_id)->findOrFail($id);
            $this->exigirAcaoNoContato($contact, 'delete');

            if ($contact->is_default) {
                return ['success' => false, 'msg' => 'O cliente padrão não pode ser excluído.'];
            }

            // Excluir não apaga a linha: marca o cadastro como excluído (deleted_at), e ele pode ser
            // consultado e restaurado. Mesmo assim, cadastro com histórico não sai das telas.
            $vinculos = $this->vinculosDoContato((int) $business_id, (int) $contact->id);
            if (! empty($vinculos)) {
                return ['success' => false,
                    'msg' => 'Este cadastro não pode ser excluído porque tem '.implode(', ', $vinculos).'. Se não vai mais usar, inative-o.',
                ];
            }

            try {
                $log_properities = [
                    'id' => $contact->id,
                    'name' => $contact->name,
                    'supplier_business_name' => $contact->supplier_business_name,
                ];
                $this->contactUtil->activityLog($contact, 'contact_deleted', $log_properities);

                //Disable login for associated users
                User::where('crm_contact_id', $contact->id)
                    ->update(['allow_login' => 0]);

                $contact->delete();

                event(new ContactCreatedOrModified($contact, 'deleted'));

                $output = ['success' => true,
                    'msg' => __('contact.deleted_success'),
                ];
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }

        return null;
    }

    /**
     * UC-CIDX-16 — restaura um cadastro excluído (o filtro "Excluídos" da lista de clientes).
     * Mesma permissão de excluir; só cadastro da empresa da sessão (Tier 0, ADR 0093).
     */
    public function restore($id)
    {
        if (! auth()->user()->can('supplier.delete') && ! auth()->user()->can('customer.delete')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->user()->business_id;
        $contact = Contact::onlyTrashed()->where('business_id', $business_id)->findOrFail($id);
        $this->exigirAcaoNoContato($contact, 'delete');

        $contact->restore();
        $this->contactUtil->activityLog($contact, 'contact_restored', [
            'id' => $contact->id,
            'name' => $contact->name,
        ]);
        event(new ContactCreatedOrModified($contact, 'updated'));

        return ['success' => true, 'msg' => 'Cadastro restaurado.'];
    }

    /** O extrato do fornecedor traz o total de cada compra (regra `custo_so_para_quem_ve`, UC-EST-94). */
    private function exigirVerTotalDaCompra(Contact $contact): void
    {
        abort_if($contact->type !== 'customer' && ! app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veTotal((int) $contact->business_id), 403,
            'O extrato do fornecedor mostra o valor de cada compra, e o seu acesso não mostra esse valor.');
    }

    /**
     * Ver cliente ou fornecedor (todos ou só os próprios) — a mesma regra do getLedger e das
     * abas JSON da ficha. Anexos e anotações do contato seguem quem o vê (legado:
     * DocumentAndNoteController::__getPermission dá view/create/delete para App\Contact).
     */
    private function exigirPermissaoDeVerContato(): void
    {
        $user = auth()->user();
        if (! $user->can('customer.view') && ! $user->can('customer.view_own')
            && ! $user->can('supplier.view') && ! $user->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Quem só pode ver os próprios contatos (X.view_own sem X.view) não abre o contato de
     * outro pelo número: a mesma regra da lista (PessoaEscopo). 403, como o show() antigo.
     */
    private function exigirAcessoAoContato(Contact $contact): void
    {
        $user = auth()->user();
        // A permissão tem de ser do papel do contato: quem só vê fornecedores não abre cliente.
        if (! \App\Services\Pessoas\PessoaEscopo::temPermissaoNoPapel($contact, $user, 'view')
            || ! \App\Services\Pessoas\PessoaEscopo::podeVerContato($contact, $user)) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Editar, excluir, restaurar e ativar/desativar: a permissão tem de ser do papel do contato
     * (`customer.update` não mexe em fornecedor) e quem vê só os próprios não age no
     * cadastro de outro vendedor pelo número.
     */
    private function exigirAcaoNoContato(Contact $contact, string $acao): void
    {
        $user = auth()->user();
        if (! \App\Services\Pessoas\PessoaEscopo::temPermissaoNoPapel($contact, $user, $acao)
            || ! \App\Services\Pessoas\PessoaEscopo::podeVerContato($contact, $user)) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * O que impede excluir o cadastro: registros de negócio ou financeiros que apontam para ele.
     * Antes só se contavam os lançamentos (`transactions`); OS, assinatura, cobrança, veículo e
     * crédito do cliente ficavam apontando para um cadastro excluído. Tabela de módulo que não
     * existe nesta instalação é pulada; linhas já excluídas (deleted_at) não contam.
     *
     * @return list<string> rótulos do que existe, na ordem da tabela abaixo
     */
    private function vinculosDoContato(int $business_id, int $contact_id): array
    {
        $tabelas = [
            'transactions' => 'vendas, compras, orçamentos ou pagamentos',
            'repair_job_sheets' => 'ordens de serviço de reparo',
            'service_orders' => 'ordens de serviço da oficina',
            'rb_subscriptions' => 'assinaturas',
            'rb_invoices' => 'faturas de assinatura',
            'cobrancas' => 'cobranças',
            'vehicles' => 'veículos',
            'vestuario_creditos_cliente' => 'crédito do cliente',
            'devolucaos' => 'devoluções',
            'bookings' => 'reservas',
            'crm_proposals' => 'propostas',
            'crm_deals' => 'negócios do CRM',
            'journal_entries' => 'lançamentos contábeis',
        ];

        $vinculos = [];
        foreach ($tabelas as $tabela => $rotulo) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($tabela) || ! \Illuminate\Support\Facades\Schema::hasColumn($tabela, 'contact_id')) {
                continue;
            }
            $consulta = DB::table($tabela)->where('contact_id', $contact_id);
            if (\Illuminate\Support\Facades\Schema::hasColumn($tabela, 'business_id')) {
                $consulta->where('business_id', $business_id);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn($tabela, 'deleted_at')) {
                $consulta->whereNull('deleted_at');
            }
            if ($consulta->exists()) {
                $vinculos[] = $rotulo;
            }
        }

        return $vinculos;
    }

    /**
     * Retrieves list of customers, if filter is passed then filter it accordingly.
     *
     * @param  string  $q
     * @return JSON
     */
    /**
     * Quem pode usar a busca de cliente (`/contacts/customers`): quem vê clientes ou quem precisa escolher um
     * cliente para vender, consertar ou ligar a um usuário (venda/POS, pedido, OS de reparo, cadastro de
     * usuário). Vazamento herdado apontado nas refutações do U2 e do E1: a rota devolvia celular inteiro
     * e endereço de todo cliente a QUALQUER usuário logado (ex.: só `associacoes.access`).
     */
    private const PODE_BUSCAR_CLIENTE = [
        'customer.view', 'customer.view_own', 'sell.create', 'sell.update', 'direct_sell.access',
        'so.create', 'so.update', 'repair.create', 'job_sheet.create', 'job_sheet.edit', 'user.create', 'user.update',
    ];

    public function getCustomers()
    {
        $usuario = auth()->user();
        abort_unless($usuario !== null && collect(self::PODE_BUSCAR_CLIENTE)->contains(fn (string $p) => $usuario->can($p)), 403);

        if ($this->isLegacyAjax()) {
            $term = request()->input('q', '');

            $business_id = request()->session()->get('user.business_id');
            $user_id = request()->session()->get('user.id');

            $contacts = Contact::where('contacts.business_id', $business_id)
                            ->leftjoin('customer_groups as cg', 'cg.id', '=', 'contacts.customer_group_id')
                            ->active();

            // P-087 — a tabela própria do cliente vale no lugar da do grupo. O join exige a
            // mesma empresa (Tier 0): um id de outro tenant gravado por fora não vira preço.
            $tabelaPropria = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'selling_price_group_id');
            $sinalDoCliente = \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'sinal_minimo_pct');
            if ($tabelaPropria) {
                $contacts->leftJoin('selling_price_groups as spg_cli', function ($j) {
                    $j->on('spg_cli.id', '=', 'contacts.selling_price_group_id')
                        ->on('spg_cli.business_id', '=', 'contacts.business_id')
                        ->whereNull('spg_cli.deleted_at');
                });
            }

            // Só "ver os próprios" (sem customer.view): só os clientes que ele cadastrou ou que lhe foram dados.
            // O onlyCustomers() já faz esse recorte; com all_contact (sem ele), o recorte vem do onlyOwnContact().
            if (! request()->has('all_contact')) {
                $contacts->onlyCustomers();
            } elseif (! $usuario->can('customer.view') && $usuario->can('customer.view_own')) {
                $contacts->onlyOwnContact();
            }

            // Cada palavra digitada casa em separado (E entre palavras, OU entre colunas).
            // Com o termo inteiro num LIKE só, "NOME SOBRE" não achava o cadastro gravado
            // com espaço duplo, nome do meio ou espaço não-separável vindo de importação —
            // e o cliente que aparecia com "NOME" sumia ao digitar o começo do sobrenome
            // (ROTA LIVRE, 2026-11-10). O resultado é sempre um superconjunto do anterior:
            // quem casava o termo inteiro casa cada palavra dele.
            // Texto só de espaços não vira "sem filtro" (devolveria tudo): segue como veio.
            $palavras = preg_split('/[\s\p{Z}]+/u', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY) ?: [(string) $term];
            // UC-V479: a consulta da venda nova mostra e procura o documento e a cidade, como o campo dela diz. Só para quem
            // vende, que já lê esses dados ao escolher o cliente; as outras buscas seguem iguais. O documento segue UC-SEGU-38.
            $daVendaNova = request()->boolean('documento') && ($usuario->can('superadmin') || $usuario->can('sell.create'));
            $comDocumento = $daVendaNova && ! in_array('documento', app(\App\Services\Acesso\CamposSensiveis::class)->de($usuario, (int) $business_id), true);
            foreach ($palavras as $palavra) {
                $contacts->where(function ($query) use ($palavra, $daVendaNova, $comDocumento) {
                    $query->where('contacts.name', 'like', '%'.$palavra.'%')
                            ->orWhere('supplier_business_name', 'like', '%'.$palavra.'%')
                            ->orWhere('mobile', 'like', '%'.$palavra.'%')
                            ->orWhere('contacts.contact_id', 'like', '%'.$palavra.'%');
                    if ($daVendaNova) {
                        $query->orWhere('contacts.city', 'like', '%'.$palavra.'%');
                    }
                    if ($comDocumento) {
                        $digitos = preg_replace('/\D/', '', $palavra);
                        if (strlen($digitos) >= 3) {
                            $query->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(contacts.cpf_cnpj, ''), contacts.tax_number, ''), '.', ''), '-', ''), '/', ''), ' ', '') LIKE ?", ['%'.$digitos.'%']);
                        }
                    }
                });
            }

            $contacts->select(
                'contacts.id',
                DB::raw("IF(contacts.contact_id IS NULL OR contacts.contact_id='', contacts.name, CONCAT(contacts.name, ' (', contacts.contact_id, ')')) AS text"),
                'mobile',
                'address_line_1',
                'address_line_2',
                'city',
                'state',
                'country',
                'zip_code',
                'shipping_address',
                'pay_term_number',
                'pay_term_type',
                ConfereLeitura::le(auth()->user(), 'devido') ? 'balance' : DB::raw('NULL as balance'),
                'supplier_business_name',
                // mensagem_venda — alerta ao vendedor no POS quando o cliente é
                // selecionado (migrado de PESSOAS.MENSAGEM_PARA_VENDA Delphi).
                'contacts.mensagem_venda',
                // P-026 — sinal do cliente (P-025): a venda mostra e o vendedor pode trocar.
                $sinalDoCliente ? 'contacts.sinal_minimo_pct' : DB::raw('NULL as sinal_minimo_pct'),
                'cg.amount as discount_percent',
                'cg.price_calculation_type',
                $tabelaPropria
                    ? DB::raw('COALESCE(spg_cli.id, cg.selling_price_group_id) AS selling_price_group_id')
                    : 'cg.selling_price_group_id',
                'shipping_custom_field_details',
                'is_export',
                'export_custom_field_1',
                'export_custom_field_2',
                'export_custom_field_3',
                'export_custom_field_4',
                'export_custom_field_5',
                'export_custom_field_6'
            );

            if ($comDocumento) {
                $contacts->addSelect(DB::raw("COALESCE(NULLIF(contacts.cpf_cnpj, ''), contacts.tax_number) AS cpf_cnpj"));
            }
            if (request()->session()->get('business.enable_rp') == 1) {
                $contacts->addSelect('total_rp');
            }
            $contacts = $contacts->get();

            // ADR 0251 — catálogo de veículos do cliente p/ o seletor de veículo na
            // venda direta de oficina (Sells/Create). Query separada + map (mesmo
            // padrão do vehiclesCountMap) porque o select() acima é custom + leftjoin.
            //
            // BLINDAGEM: este endpoint é COMPARTILHADO com o Blade legado. Guard
            // Schema::hasTable degrada gracioso quando OficinaAuto não está instalado
            // (sem catálogo, o seletor some) em vez de quebrar a busca de cliente.
            // Vehicle tem global scope por business_id (ADR 0093) — Tier 0 automático.
            $vehiclesByContact = collect();
            if (\Illuminate\Support\Facades\Schema::hasTable('vehicles') && $contacts->isNotEmpty()) {
                $contactIds = $contacts->pluck('id')->all();
                $vehiclesByContact = \Modules\OficinaAuto\Entities\Vehicle::query()
                    ->whereIn('contact_id', $contactIds)
                    ->orderByDesc('id')
                    ->get(['id', 'contact_id', 'plate', 'secondary_plate', 'vehicle_type'])
                    ->groupBy('contact_id');
            }

            // Mapeia pra array (em vez de setar propriedade dinâmica no Model — Larastan
            // acusaria App\Contact::$vehicles undefined) anexando vehicles[] por contato.
            $payload = $contacts->map(function ($c) use ($vehiclesByContact) {
                $arr = $c->toArray();
                $arr['vehicles'] = collect($vehiclesByContact->get($c->id) ?? [])
                    ->map(fn ($v) => [
                        'id'              => (int) $v->id,
                        'plate'           => $v->plate,
                        'secondary_plate' => $v->secondary_plate,
                        'vehicle_type'    => $v->vehicle_type,
                    ])
                    ->values()
                    ->all();

                return $arr;
            });

            return json_encode($payload);
        }
    }

    /**
     * Checks if the given contact id already exist for the current business.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function checkContactId(Request $request)
    {
        $contact_id = $request->input('contact_id');

        $valid = 'true';
        if (! empty($contact_id)) {
            $business_id = $request->session()->get('user.business_id');
            $hidden_id = $request->input('hidden_id');

            $query = Contact::where('business_id', $business_id)
                            ->where('contact_id', $contact_id);
            if (! empty($hidden_id)) {
                $query->where('id', '!=', $hidden_id);
            }
            $count = $query->count();
            if ($count > 0) {
                $valid = 'false';
            }
        }
        echo $valid;
        exit;
    }

    /**
     * Shows import option for contacts
     *
     * @param  \Illuminate\Http\Request
     * @return \Illuminate\Http\Response
     */
    public function getImportContacts()
    {
        if (! auth()->user()->can('supplier.create') && ! auth()->user()->can('customer.create')) {
            abort(403, 'Unauthorized action.');
        }

        $zip_loaded = extension_loaded('zip') ? true : false;
        $business_id = request()->session()->get('user.business_id');

        // Cutover F5 (2026-10-27): só React (chave cliente_import ligada para todas as empresas desde 2026-08-26).
        // O motivo da planilha recusada vem do envio, guardado na sessão por postImportContacts.
        $notification = session('notification');
        if ($zip_loaded === false) {
            $notification = [
                'success' => 0,
                'msg' => 'Please install/enable PHP Zip archive for import',
            ];
        }

        return Inertia::render('Cliente/Import', [
            'zip_available' => $zip_loaded,
            'notification' => $notification,
        ]);
    }

    /**
     * Imports contacts
     *
     * @param  \Illuminate\Http\Request
     * @return \Illuminate\Http\Response
     */
    public function postImportContacts(Request $request)
    {
        if (! auth()->user()->can('supplier.create') && ! auth()->user()->can('customer.create')) {
            abort(403, 'Unauthorized action.');
        }

        $nivel = DB::transactionLevel(); // recusa antes de abrir a transação não desfaz nada de fora
        try {
            $notAllowed = $this->commonUtil->notAllowedInDemo();
            if (! empty($notAllowed)) {
                return $notAllowed;
            }

            //Set maximum php execution time
            ini_set('max_execution_time', 0);

            if ($request->hasFile('contacts_csv')) {
                $file = $request->file('contacts_csv');
                try {
                    $parsed_array = Excel::toArray([], $file);
                } catch (\Throwable $e) {
                    \Log::warning('Planilha de clientes que não abriu: '.$e->getMessage());
                    throw new \DomainException('Não consegui abrir o arquivo. Salve de novo em .xlsx ou .csv e envie outra vez.');
                }
                //Remove header row
                $linhas = $parsed_array[0] ?? [];
                $imported_data = array_splice($linhas, 1);
                if ($imported_data === []) {
                    throw new \DomainException('A planilha não tem nenhum cliente. Preencha a partir da segunda linha do modelo e envie outra vez.');
                }

                $business_id = $request->session()->get('user.business_id');
                $user_id = $request->session()->get('user.id');

                $formated_data = [];
                $importados = 0;
                $pulados = 0;

                $is_valid = true;
                $error_msg = '';

                // Todos os estados errados de uma vez: com um por tentativa, a pessoa sobe a planilha uma vez para cada linha.
                $estadosErrados = [];
                foreach ($imported_data as $key => $value) {
                    if (count($value) >= 27 && Uf::doCadastro((string) $value[17], (string) $value[18]) === null) {
                        $estadosErrados[trim((string) $value[17])][] = $key + 1;
                    }
                }

                DB::beginTransaction();
                if ($estadosErrados !== []) {
                    $lista = array_map(fn ($texto, array $linhas): string => '"'.$texto.'" '.(count($linhas) === 1 ? 'na linha ' : 'nas linhas ').implode(', ', $linhas), array_keys($estadosErrados), $estadosErrados);
                    throw new \DomainException('Nada foi importado. Não reconheci o estado: '.implode('; ', $lista).'. Use a sigla, como SC.');
                }
                foreach ($imported_data as $key => $value) {
                    // 28 colunas desde 2027-01-01, com o bairro na última; a planilha antiga, de 27, continua entrando.
                    if (! in_array(count($value), [27, 28], true)) {
                        $is_valid = false;
                        $error_msg = 'A planilha precisa ter as 28 colunas do modelo. Baixe o modelo e preencha nele.';
                        break;
                    }

                    $row_no = $key + 1;
                    $contact_array = [];

                    //Check contact type
                    $contact_type = '';
                    $contact_types = [
                        1 => 'customer',
                        2 => 'supplier',
                        3 => 'both',
                    ];
                    if (! empty($value[0])) {
                        $contact_type = strtolower(trim($value[0]));
                        if (in_array($contact_type, [1, 2, 3])) {
                            $contact_array['type'] = $contact_types[$contact_type];
                            $contact_type = $contact_types[$contact_type];
                        } else {
                            $is_valid = false;
                            $error_msg = "Linha $row_no: tipo de contato \"$contact_type\" não existe. Use 1 (cliente), 2 (fornecedor) ou 3 (os dois).";
                            break;
                        }
                    } else {
                        $is_valid = false;
                        $error_msg = "Linha $row_no: falta o tipo de contato.";
                        break;
                    }

                    $contact_array['prefix'] = $value[1];
                    //Check contact name
                    if (! empty($value[2])) {
                        $contact_array['first_name'] = $value[2];
                    } else {
                        $is_valid = false;
                        $error_msg = "Linha $row_no: falta o nome.";
                        break;
                    }
                    $contact_array['middle_name'] = $value[3];
                    $contact_array['last_name'] = $value[4];
                    $contact_array['name'] = implode(' ', [$contact_array['prefix'], $contact_array['first_name'], $contact_array['middle_name'], $contact_array['last_name']]);

                    //Check business name
                    if (! empty(trim($value[5]))) {
                        $contact_array['supplier_business_name'] = $value[5];
                    }

                    //Check supplier fields
                    if (in_array($contact_type, ['supplier', 'both'])) {
                        //Check pay term
                        if (trim($value[9]) != '') {
                            $contact_array['pay_term_number'] = trim($value[9]);
                        } else {
                            $is_valid = false;
                            $error_msg = "Linha $row_no: falta o prazo de pagamento do fornecedor.";
                            break;
                        }

                        //Check pay period
                        $pay_term_type = strtolower(trim($value[10]));
                        if (in_array($pay_term_type, ['days', 'months'])) {
                            $contact_array['pay_term_type'] = $pay_term_type;
                        } else {
                            $is_valid = false;
                            $error_msg = "Linha $row_no: o período do prazo é \"days\" (dias) ou \"months\" (meses).";
                            break;
                        }
                    }

                    //Check contact ID
                    if (! empty(trim($value[6]))) {
                        $count = Contact::where('business_id', $business_id)
                                    ->where('contact_id', $value[6])
                                    ->count();

                        if ($count == 0) {
                            $contact_array['contact_id'] = $value[6];
                        } else {
                            $is_valid = false;
                            $error_msg = "Linha $row_no: o código {$value[6]} já é de outro contato.";
                            break;
                        }
                    }

                    //Tax number
                    if (! empty(trim($value[7]))) {
                        $contact_array['tax_number'] = $value[7];
                    }

                    //Check opening balance
                    if (! empty(trim($value[8])) && $value[8] != 0) {
                        $contact_array['opening_balance'] = trim($value[8]);
                    }

                    //Check credit limit
                    if (trim($value[11]) != '' && in_array($contact_type, ['customer', 'both'])) {
                        $contact_array['credit_limit'] = trim($value[11]);
                    }

                    //Check email
                    if (! empty(trim($value[12]))) {
                        if (filter_var(trim($value[12]), FILTER_VALIDATE_EMAIL)) {
                            $contact_array['email'] = $value[12];
                        } else {
                            $is_valid = false;
                            $error_msg = "Linha $row_no: e-mail inválido.";
                            break;
                        }
                    }

                    //Mobile number
                    if (! empty(trim($value[13]))) {
                        $contact_array['mobile'] = $value[13];
                    } else {
                        $is_valid = false;
                        $error_msg = "Linha $row_no: falta o celular.";
                        break;
                    }

                    //Alt contact number
                    $contact_array['alternate_number'] = $value[14];

                    //Landline
                    $contact_array['landline'] = $value[15];

                    //City
                    $contact_array['city'] = $value[16];

                    //State
                    $contact_array['state'] = Uf::doCadastro((string) $value[17], (string) $value[18]);

                    //Country
                    $contact_array['country'] = $value[18];

                    //address_line_1
                    $contact_array['address_line_1'] = $value[19];
                    //address_line_2
                    $contact_array['address_line_2'] = $value[20];
                    $contact_array['zip_code'] = $value[21];
                    $contact_array['dob'] = $value[22];

                    //Cust fields
                    $contact_array['custom_field1'] = $value[23];
                    $contact_array['custom_field2'] = $value[24];
                    $contact_array['custom_field3'] = $value[25];
                    $contact_array['custom_field4'] = $value[26];

                    $bairro = trim((string) ($value[27] ?? ''));
                    if (mb_strlen($bairro) > 120) {
                        $is_valid = false;
                        $error_msg = "Linha $row_no: o bairro tem mais de 120 letras.";
                        break;
                    }
                    if ($bairro !== '') {
                        $contact_array['neighborhood'] = $bairro;
                    }

                    $formated_data[] = $contact_array;
                }
                if (! $is_valid) {
                    throw new \DomainException($error_msg);
                }

                if (! empty($formated_data)) {
                    $repetidos = app(\Modules\Crm\Services\ContatoRepetido::class);
                    foreach ($formated_data as $contact_data) {
                        // Importar a mesma planilha de novo não repete ninguém: quem já está na empresa,
                        // pelo documento, e-mail ou telefone com o mesmo nome, é pulado e contado.
                        if ($repetidos->jaImportado((int) $business_id, $contact_data)) {
                            $pulados++;

                            continue;
                        }
                        $importados++;
                        $ref_count = $this->transactionUtil->setAndGetReferenceCount('contacts');
                        //Set contact id if empty
                        if (empty($contact_data['contact_id'])) {
                            $contact_data['contact_id'] = $this->commonUtil->generateReferenceNumber('contacts', $ref_count);
                        }

                        $opening_balance = 0;
                        if (isset($contact_data['opening_balance'])) {
                            $opening_balance = $contact_data['opening_balance'];
                            unset($contact_data['opening_balance']);
                        }

                        $contact_data['business_id'] = $business_id;
                        $contact_data['created_by'] = $user_id;

                        $contact = Contact::create($contact_data);

                        if (! empty($opening_balance)) {
                            $this->transactionUtil->createOpeningBalanceTransaction($business_id, $contact->id, $opening_balance, $user_id, false);
                        }

                        $this->transactionUtil->activityLog($contact, 'imported');
                    }
                }

                $output = ['success' => 1,
                    'msg' => __('product.file_imported_successfully')." Entraram {$importados}".($pulados > 0 ? "; {$pulados} já existiam e foram pulados." : '.'),
                ];

                DB::commit();
            } else {
                throw new \DomainException('O arquivo não chegou. Escolha a planilha de novo, com até 10 MB.');
            }
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > $nivel) {
                DB::rollBack();
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            // Só a frase escrita aqui (DomainException) vai para a tela; a do programa ou do banco traz pasta do servidor, SQL e dados da linha.
            $output = ['success' => 0,
                'msg' => match (true) {
                    get_class($e) === \DomainException::class => $e->getMessage(),
                    $e instanceof \PDOException => 'Não foi possível gravar a planilha, e nada foi importado. Confira se há documento ou código repetido no arquivo.',
                    default => 'Não consegui importar a planilha, e nada foi importado. Confira se ela segue o modelo e envie outra vez. Se continuar, fale com o suporte.',
                },
            ];

            return redirect()->route('contacts.import')->with('notification', $output);
        }
        $type = ! empty($contact->type) && $contact->type != 'both' ? $contact->type : 'supplier';

        return redirect()->action([\App\Http\Controllers\ContactController::class, 'index'], ['type' => $type])->with('status', $output);
    }

    /**
     * Shows ledger for contacts
     *
     * @param  \Illuminate\Http\Request
     * @return \Illuminate\Http\Response
     */
    public function getLedger()
    {
        if (! auth()->user()->can('supplier.view') && ! auth()->user()->can('customer.view') && ! auth()->user()->can('supplier.view_own') && ! auth()->user()->can('customer.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $contact_id = request()->input('contact_id');

        $is_admin = $this->contactUtil->is_admin(auth()->user());

        $start_date = request()->start_date;
        $end_date = request()->end_date;
        $format = request()->format;
        $location_id = request()->location_id;

        // Contato de outra empresa (ou inexistente): 404. Sem o business_id o extrato
        // devolvia nome, celular e e-mail do contato de outro tenant (Tier 0, ADR 0093).
        $contact = Contact::where('business_id', $business_id)->find($contact_id);
        if ($contact === null) {
            abort(404);
        }

        $is_selected_contacts = User::isSelectedContacts(auth()->user()->id);
        $user_contacts = [];
        if ($is_selected_contacts) {
            $user_contacts = auth()->user()->contactAccess->pluck('id')->toArray();
        }

        if (! auth()->user()->can('supplier.view') && auth()->user()->can('supplier.view_own')) {
            if ($contact->created_by != auth()->user()->id & ! in_array($contact->id, $user_contacts)) {
                abort(403, 'Unauthorized action.');
            }
        }
        if (! auth()->user()->can('customer.view') && auth()->user()->can('customer.view_own')) {
            if ($contact->created_by != auth()->user()->id & ! in_array($contact->id, $user_contacts)) {
                abort(403, 'Unauthorized action.');
            }
        }

        $this->exigirVerTotalDaCompra($contact);
        // O extrato com itens traz o preço de cada um: para quem não vê o custo do fornecedor, sai sem eles.
        if ($format == 'format_3' && $contact->type !== 'customer' && ! app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve((int) $business_id)) {
            $format = 'format_1';
        }
        $line_details = $format == 'format_3' ? true : false;

        $ledger_details = $this->transactionUtil->getLedgerDetails($contact_id, $start_date, $end_date, $format, $location_id, $line_details);

        $location = null;
        if (! empty($location_id)) {
            $location = BusinessLocation::where('business_id', $business_id)->find($location_id);
        }
        if (request()->input('action') == 'pdf') {
            $output_file_name = 'Ledger-'.str_replace(' ', '-', $contact->name).'-'.$start_date.'-'.$end_date.'.pdf';
            $for_pdf = true;
            if ($format == 'format_2') {
                $html = view('contact.ledger_format_2')
                        ->with(compact('ledger_details', 'contact', 'for_pdf', 'location'))->render();
            } elseif ($format == 'format_3') {
                $html = view('contact.ledger_format_3')
                    ->with(compact('ledger_details', 'contact', 'location', 'is_admin', 'for_pdf'))->render();
            } else {
                $html = view('contact.ledger')
                    ->with(compact('ledger_details', 'contact', 'for_pdf', 'location'))->render();
            }

            $mpdf = $this->getMpdf();
            $mpdf->WriteHTML($html);
            $mpdf->Output($output_file_name, 'I');

            // O mPDF já escreveu o PDF; antes o Blade do extrato era anexado depois dele.
            return response('');
        }

        // Cutover F5 (2026-10-27): só React fora do PDF (chave cliente_ledger ligada para todas as
        // empresas desde 2026-08-26). As views contact.ledger* seguem para o PDF e o envio por e-mail.
        $lines = collect($ledger_details['ledger'] ?? [])->map(function ($line) {
            return [
                'date' => $line['date'] ?? null,
                'ref_no' => $line['ref_no'] ?? '',
                'description' => $line['type'] ?? $line['description'] ?? '',
                'debit' => (float) ($line['debit'] ?? 0),
                'credit' => (float) ($line['credit'] ?? 0),
                // Número, não o texto formatado: UC-CLED-08.
                'balance' => (float) ($line['balance_value'] ?? 0),
                'location' => (string) ($line['location'] ?? ''),
                'payment_method' => $line['payment_method'] ?? null,
                'doc_type' => (string) ($line['doc_type'] ?? 'invoice'),
            ];
        })->all();

        return Inertia::render('Cliente/Ledger', [
            'contact' => [
                'id' => (int) $contact->id,
                'name' => (string) $contact->name,
                'tax_number_masked' => $this->maskTaxNumber($contact->tax_number ?? null),
                'mobile' => $contact->mobile ?? null,
                'email' => $contact->email ?? null,
                'type' => (string) $contact->type,
                'opening_balance' => (float) ($contact->opening_balance ?? 0),
                'current_balance' => (float) ($ledger_details['balance_due'] ?? 0),
            ],
            'ledger' => [
                'lines' => $lines,
                'total_debit' => (float) ($ledger_details['total_debit'] ?? array_sum(array_column($lines, 'debit'))),
                'total_credit' => (float) ($ledger_details['total_credit'] ?? array_sum(array_column($lines, 'credit'))),
                'balance' => (float) ($ledger_details['balance_due'] ?? 0),
            ],
            'filters' => [
                'start_date' => $start_date,
                'end_date' => $end_date,
                'format' => $format,
                'location_id' => $location_id ? (int) $location_id : null,
            ],
            'locations' => BusinessLocation::where('business_id', $business_id)
                ->get(['id', 'name'])
                ->map(fn ($l) => ['id' => (int) $l->id, 'name' => (string) $l->name])
                ->all(),
        ]);
    }

    public function postCustomersApi(Request $request)
    {
        try {
            $api_token = $request->header('API-TOKEN');

            $api_settings = $this->moduleUtil->getApiSettings($api_token);

            $business = Business::find($api_settings->business_id);

            $data = $request->only(['name', 'email']);

            $customer = Contact::where('business_id', $api_settings->business_id)
                                ->where('email', $data['email'])
                                ->whereIn('type', ['customer', 'both'])
                                ->first();

            if (empty($customer)) {
                $data['type'] = 'customer';
                $data['business_id'] = $api_settings->business_id;
                $data['created_by'] = $business->owner_id;
                $data['mobile'] = 0;

                $ref_count = $this->commonUtil->setAndGetReferenceCount('contacts', $business->id);

                $data['contact_id'] = $this->commonUtil->generateReferenceNumber('contacts', $ref_count, $business->id);

                $customer = Contact::create($data);
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $this->respondWentWrong($e);
        }

        return $this->respond($customer);
    }

    /**
     * Function to send ledger notification
     */
    public function sendLedger(Request $request)
    {
        $notAllowed = $this->notificationUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        // Mesma permissão do getLedger: sem ela, quem não vê clientes mandava o extrato
        // de qualquer cadastro da empresa para qualquer e-mail.
        $this->exigirPermissaoDeVerContato();

        // Mesma trava do getLedger, fora do try (o catch genérico engoliria o 404):
        // sem ela o e-mail levava nome e tags do contato de outra empresa.
        $contact = Contact::where('business_id', request()->session()->get('business.id'))
            ->find($request->input('contact_id'));
        if ($contact === null) {
            abort(404);
        }
        $this->exigirAcessoAoContato($contact);
        $this->exigirVerTotalDaCompra($contact);

        try {
            $business_id = request()->session()->get('business.id');

            // A aba Extrato da ficha React pede só o e-mail: assunto, texto e cópias vêm do modelo
            // "Enviar razão" da empresa, como o modal Blade já fazia ao abrir (NotificationController@getTemplate).
            // O modelo é o padrão; o que o pedido trouxer preenchido tem prioridade.
            $modelo = NotificationTemplate::getTemplate($business_id, 'send_ledger');
            $padrao = [
                'subject' => $modelo['subject'] ?: __('lang_v1.send_ledger'),
                'email_body' => $modelo['email_body'],
                'cc' => $modelo['cc'],
                'bcc' => $modelo['bcc'],
                'ledger_format' => 'format_1',
            ];
            $data = array_merge($padrao, array_filter(
                $request->only(['to_email', 'subject', 'email_body', 'cc', 'bcc', 'ledger_format']),
                fn ($valor) => filled($valor)
            ));

            $emails_array = array_values(array_filter(array_map('trim', explode(',', (string) ($data['to_email'] ?? '')))));
            if (empty($emails_array)) {
                return ['success' => 0, 'msg' => __('validation.required', ['attribute' => 'e-mail'])];
            }

            $contact_id = $request->input('contact_id');

            $start_date = request()->input('start_date');
            $end_date = request()->input('end_date');
            $location_id = request()->input('location_id');

            $ledger_details = $this->transactionUtil->getLedgerDetails($contact_id, $start_date, $end_date, $data['ledger_format'], $location_id);

            $orig_data = [
                'email_body' => $data['email_body'],
                'subject' => $data['subject'],
            ];

            $tag_replaced_data = $this->notificationUtil->replaceTags($business_id, $orig_data, null, $contact);
            $data['email_body'] = $tag_replaced_data['email_body'];
            $data['subject'] = $tag_replaced_data['subject'];

            //replace balance_due
            $data['email_body'] = str_replace('{balance_due}', $this->notificationUtil->num_f($ledger_details['balance_due']), $data['email_body']);

            $data['email_settings'] = request()->session()->get('business.email_settings');

            $for_pdf = true;
            if ($data['ledger_format'] == 'format_2') {
                $html = view('contact.ledger_format_2')
                        ->with(compact('ledger_details', 'contact', 'for_pdf'))->render();
            } else {
                $html = view('contact.ledger')
                        ->with(compact('ledger_details', 'contact', 'for_pdf'))->render();
            }

            $mpdf = $this->getMpdf();
            $mpdf->WriteHTML($html);

            $path = config('constants.mpdf_temp_path');
            if (! file_exists($path)) {
                mkdir($path, 0777, true);
            }

            $file = $path.'/'.time().'_ledger.pdf';
            $mpdf->Output($file, 'F');

            $data['attachment'] = $file;
            $data['attachment_name'] = 'ledger.pdf';
            \Notification::route('mail', $emails_array)
                    ->notify(new CustomerNotification($data));

            if (file_exists($file)) {
                unlink($file);
            }

            $output = ['success' => 1, 'msg' => __('lang_v1.notification_sent_successfully')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            // O detalhe fica no log; a tela recebe a mensagem genérica (antes ia caminho e linha do arquivo).
            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Function to get product stock details for a supplier
     */
    public function getSupplierStockReport($supplier_id)
    {
        // Sem estas travas o relatório não conferia permissão nem empresa: qualquer usuário
        // logado lia os produtos, quantidades e valor em estoque comprados de um fornecedor de
        // OUTRA empresa trocando o número no endereço (Tier 0, ADR 0093).
        $this->exigirPermissaoDeVerContato();
        $business_id = (int) request()->session()->get('user.business_id');
        $this->exigirAcessoAoContato(Contact::where('business_id', $business_id)->findOrFail($supplier_id));

        //TODO: current stock not calculating stock transferred from other location
        $pl_query_string = $this->commonUtil->get_pl_quantity_sum_string();
        $query = PurchaseLine::join('transactions as t', 't.id', '=', 'purchase_lines.transaction_id')
                        ->join('products as p', 'p.id', '=', 'purchase_lines.product_id')
                        ->join('variations as v', 'v.id', '=', 'purchase_lines.variation_id')
                        ->join('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
                        ->join('units as u', 'p.unit_id', '=', 'u.id')
                        ->where('t.business_id', $business_id)
                        ->whereIn('t.type', ['purchase', 'purchase_return'])
                        ->where('t.contact_id', $supplier_id)
                        ->select(
                            'p.name as product_name',
                            'v.name as variation_name',
                            'pv.name as product_variation_name',
                            'p.type as product_type',
                            'u.short_name as product_unit',
                            'v.sub_sku',
                            DB::raw('SUM(quantity) as purchase_quantity'),
                            DB::raw('SUM(quantity_returned) as total_quantity_returned'),
                            DB::raw("SUM((SELECT SUM(TSL.quantity - TSL.quantity_returned) FROM transaction_sell_lines_purchase_lines as TSLPL 
                              JOIN transaction_sell_lines AS TSL ON TSLPL.sell_line_id=TSL.id
                              JOIN transactions AS sell ON sell.id=TSL.transaction_id
                              WHERE sell.status='final' AND sell.type='sell'
                              AND TSLPL.purchase_line_id=purchase_lines.id)) as total_quantity_sold"),
                            DB::raw("SUM((SELECT SUM(TSL.quantity - TSL.quantity_returned) FROM transaction_sell_lines_purchase_lines as TSLPL 
                              JOIN transaction_sell_lines AS TSL ON TSLPL.sell_line_id=TSL.id
                              JOIN transactions AS sell ON sell.id=TSL.transaction_id
                              WHERE sell.status='final' AND sell.type='sell_transfer'
                              AND TSLPL.purchase_line_id=purchase_lines.id)) as total_quantity_transfered"),
                            DB::raw("SUM( COALESCE(quantity - ($pl_query_string), 0) * purchase_price_inc_tax) as stock_price"),
                            DB::raw("SUM( COALESCE(quantity - ($pl_query_string), 0)) as current_stock")
                        )->groupBy('purchase_lines.variation_id');

        if (! empty(request()->location_id)) {
            $query->where('t.location_id', request()->location_id);
        }

        $ve_custo = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve((int) $business_id);
        $product_stocks = Datatables::of($query)
                            ->blacklist($ve_custo ? ['password'] : ['stock_price'])
                            ->editColumn('product_name', function ($row) {
                                $name = $row->product_name;
                                if ($row->product_type == 'variable') {
                                    $name .= ' - '.$row->product_variation_name.'-'.$row->variation_name;
                                }

                                return $name.' ('.$row->sub_sku.')';
                            })
                            ->editColumn('purchase_quantity', function ($row) {
                                $purchase_quantity = 0;
                                if ($row->purchase_quantity) {
                                    $purchase_quantity = (float) $row->purchase_quantity;
                                }

                                return '<span data-is_quantity="true" class="display_currency" data-currency_symbol=false  data-orig-value="'.$purchase_quantity.'" data-unit="'.$row->product_unit.'" >'.$purchase_quantity.'</span> '.$row->product_unit;
                            })
                            ->editColumn('total_quantity_sold', function ($row) {
                                $total_quantity_sold = 0;
                                if ($row->total_quantity_sold) {
                                    $total_quantity_sold = (float) $row->total_quantity_sold;
                                }

                                return '<span data-is_quantity="true" class="display_currency" data-currency_symbol=false  data-orig-value="'.$total_quantity_sold.'" data-unit="'.$row->product_unit.'" >'.$total_quantity_sold.'</span> '.$row->product_unit;
                            })
                            ->editColumn('total_quantity_transfered', function ($row) {
                                $total_quantity_transfered = 0;
                                if ($row->total_quantity_transfered) {
                                    $total_quantity_transfered = (float) $row->total_quantity_transfered;
                                }

                                return '<span data-is_quantity="true" class="display_currency" data-currency_symbol=false  data-orig-value="'.$total_quantity_transfered.'" data-unit="'.$row->product_unit.'" >'.$total_quantity_transfered.'</span> '.$row->product_unit;
                            })
                            ->editColumn('stock_price', function ($row) use ($ve_custo) {
                                if (! $ve_custo) {
                                    return '—';
                                }
                                $stock_price = 0;
                                if ($row->stock_price) {
                                    $stock_price = (float) $row->stock_price;
                                }

                                return '<span class="display_currency" data-currency_symbol=true >'.$stock_price.'</span> ';
                            })
                            ->editColumn('current_stock', function ($row) {
                                $current_stock = 0;
                                if ($row->current_stock) {
                                    $current_stock = (float) $row->current_stock;
                                }

                                return '<span data-is_quantity="true" class="display_currency" data-currency_symbol=false  data-orig-value="'.$current_stock.'" data-unit="'.$row->product_unit.'" >'.$current_stock.'</span> '.$row->product_unit;
                            });

        return $product_stocks->rawColumns(['current_stock', 'stock_price', 'total_quantity_sold', 'purchase_quantity', 'total_quantity_transfered'])->make(true);
    }

    public function updateStatus($id)
    {
        if (! auth()->user()->can('supplier.update') && ! auth()->user()->can('customer.update')) {
            abort(403, 'Unauthorized action.');
        }

        if ($this->isLegacyAjax()) {
            $business_id = request()->session()->get('user.business_id');
            // Outra empresa (ou id inexistente) é 404; antes o null virava erro 500.
            $contact = Contact::where('business_id', $business_id)->findOrFail($id);
            $this->exigirAcaoNoContato($contact, 'update');

            // A ficha React manda o estado que o usuário confirmou ("Desativar" → inactive).
            // Sem ele, inverter o estado atual reativava um cadastro que outra pessoa já
            // tinha desativado. O botão Blade antigo não manda nada e segue invertendo.
            $pedido = request()->input('status');
            if (in_array($pedido, ['active', 'inactive'], true)) {
                $contact->contact_status = $pedido;
            } else {
                $contact->contact_status = $contact->contact_status == 'active' ? 'inactive' : 'active';
            }
            $contact->save();

            $output = ['success' => true,
                'msg' => __('contact.updated_success'),
            ];

            return $output;
        }
    }

    /**
     * Display contact locations on map
     */
    public function contactMap()
    {
        if (! auth()->user()->can('supplier.view') && ! auth()->user()->can('customer.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // Uma empresa pode ter dezenas de milhares de clientes: a tela recebe só os primeiros, e a
        // busca é feita aqui (UC-CMAP-03).
        $limite = 100;
        $colunas = ['id', 'name', 'supplier_business_name', 'position', 'city', 'state', 'mobile'];
        $paraTela = fn ($c) => [
            'id' => (int) $c->id,
            'name' => (string) ($c->name ?: $c->supplier_business_name),
            'position' => $c->position,
            'city' => $c->city ?? null,
            'state' => $c->state ?? null,
            'mobile' => $c->mobile ?? null,
        ];

        $comPosicao = Contact::where('business_id', $business_id)
                        ->active()
                        ->whereNotNull('position')
                        ->where('position', '!=', '');
        if (! empty(request()->input('contacts'))) {
            $comPosicao->whereIn('id', (array) request()->input('contacts'));
        }

        $todos = Contact::where('business_id', $business_id)->active();
        $total = (clone $todos)->count();

        $busca = trim((string) request()->input('q', ''));
        if ($busca !== '') {
            $termo = '%'.addcslashes($busca, '%_\\').'%';
            $todos->where(fn ($q) => $q->where('name', 'like', $termo)
                ->orWhere('supplier_business_name', 'like', $termo)
                ->orWhere('city', 'like', $termo));
        }
        $encontrados = $busca === '' ? $total : (clone $todos)->count();

        return Inertia::render('Cliente/Map', [
            'contacts' => (clone $comPosicao)->orderBy('name')->limit($limite)->get($colunas)->map($paraTela)->all(),
            // Quem tem posição vem primeiro: é quem o mapa consegue mostrar.
            'all_contacts' => $todos->orderByRaw("(position IS NULL OR position = '')")
                ->orderBy('name')->orderBy('id')->limit($limite)->get($colunas)->map($paraTela)->all(),
            'totais' => [
                'com_posicao' => $comPosicao->count(),
                'todos' => $total,
                'encontrados' => $encontrados,
            ],
            'busca' => $busca,
        ]);
    }

    public function getContactPayments($contact_id)
    {
        // Mesma regra da aba nova (paymentsJson): sem ela qualquer usuário logado da empresa via
        // os pagamentos de qualquer cliente, com número de conta, cheque e cartão.
        $this->exigirPermissaoDeVerContato();
        $business_id = request()->session()->get('user.business_id');
        $this->exigirAcessoAoContato(Contact::where('business_id', $business_id)->findOrFail($contact_id));
        if ($this->isLegacyAjax()) {
            $payments = TransactionPayment::leftjoin('transactions as t', 'transaction_payments.transaction_id', '=', 't.id')
            ->leftjoin('transaction_payments as parent_payment', 'transaction_payments.parent_id', '=', 'parent_payment.id')
            ->where('transaction_payments.business_id', $business_id)
            ->whereNull('transaction_payments.parent_id')
            ->with(['child_payments' => fn ($q) => \App\Services\Acesso\LojasPermitidas::de() === null ? $q
                : $q->whereHas('transaction', \App\Services\Acesso\LojasPermitidas::limite()), 'child_payments.transaction'])
            ->where('transaction_payments.payment_for', $contact_id)
            // Compra paga de uma vez: o pagamento é o total dela.
            ->when(! app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veTotal((int) $business_id), fn ($q) => $q->where(fn ($w) => $w->whereNull('t.type')->orWhereNotIn('t.type', \App\Services\Estoque\CustoSoParaQuemVe::DOCUMENTOS)))
            ->tap(\App\Services\Acesso\LojasPermitidas::limite('t.location_id'))
                ->select(
                    'transaction_payments.id',
                    'transaction_payments.amount',
                    'transaction_payments.is_return',
                    'transaction_payments.method',
                    'transaction_payments.paid_on',
                    'transaction_payments.payment_ref_no',
                    'transaction_payments.parent_id',
                    'transaction_payments.transaction_no',
                    't.invoice_no',
                    't.ref_no',
                    't.type as transaction_type',
                    't.return_parent_id',
                    't.id as transaction_id',
                    'transaction_payments.cheque_number',
                    'transaction_payments.card_transaction_number',
                    'transaction_payments.bank_account_number',
                    'transaction_payments.id as DT_RowId',
                    'parent_payment.payment_ref_no as parent_payment_ref_no'
                )
                ->groupBy('transaction_payments.id')
                ->orderByDesc('transaction_payments.paid_on')
                ->paginate();

            $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);

            return view('contact.partials.contact_payments_tab')
                    ->with(compact('payments', 'payment_types'));
        }
    }

    public function getContactDue($contact_id)
    {
        if ($this->isLegacyAjax()) {
            $business_id = request()->session()->get('user.business_id');
            $due = $this->transactionUtil->getContactDue($contact_id, $business_id);

            $output = $due != 0 ? $this->transactionUtil->num_f($due, true) : '';

            return $output;
        }
    }

    /**
     * Quem cadastra ou edita contato (a tela que chama /check-mobile antes de salvar). Seguimento r1:
     * inclui quem só vê os próprios (`*.view_own`) — esses também cadastram; os nomes continuam só
     * para `customer.view`/`supplier.view`. A tela trata erro (403/429/rede) como "segue o envio".
     */
    public const PODE_CONFERIR_CELULAR = ['customer.create', 'customer.update', 'supplier.create', 'supplier.update', 'customer.view_own', 'supplier.view_own'];

    /**
     * "Celular já cadastrado?" do cadastro de contato (public/js/app.js, pos.js, purchase.js).
     *
     * PR U2 seguimento (refutação r3): antes bastava estar logado, comparava por SUFIXO de qualquer
     * tamanho e devolvia os nomes — dava para reconstruir o celular de cada pessoa por tentativas.
     * Agora: só quem cadastra/edita contato; só o número COMPLETO (10 a 13 dígitos, igual depois de
     * tirar a pontuação — {@see FiltroDePessoa::aplicarCelularCompleto}); conta no limite por minuto
     * ({@see LimiteDeBusca}); os nomes só para quem já vê os contatos (customer.view/supplier.view) —
     * os demais recebem só o aviso de que o número existe. Nos espaços (clínica, associação) a rota
     * responde 404 (config/espacos.php, grupo `contatos`).
     */
    public function checkMobile(Request $request)
    {
        $usuario = $request->user();
        abort_unless($usuario !== null && collect(self::PODE_CONFERIR_CELULAR)->contains(fn (string $p) => $usuario->can($p)), 403);

        $business_id = (int) $request->session()->get('user.business_id');
        $mobile_number = trim((string) $request->input('mobile_number'));
        $naoAchou = ['is_mobile_exists' => false, 'msg' => ''];

        $query = Contact::where('contacts.business_id', $business_id);
        if (! \App\Support\Busca\FiltroDePessoa::aplicarCelularCompleto($query, $mobile_number)) {
            return $naoAchou;
        }
        \App\Support\Busca\LimiteDeBusca::exigir($usuario, $mobile_number);

        if (! empty($request->input('contact_id'))) {
            $query->where('contacts.id', '!=', (int) $request->input('contact_id'));
        }

        $contacts = $query->orderBy('contacts.name')->limit(5)->pluck('contacts.name')->toArray();
        if (empty($contacts)) {
            return $naoAchou;
        }

        $veNomes = $usuario->can('customer.view') || $usuario->can('supplier.view');

        return [
            'is_mobile_exists' => true,
            'msg' => $veNomes
                ? __('lang_v1.mobile_already_registered', ['contacts' => implode(', ', $contacts), 'mobile' => $mobile_number])
                : __('lang_v1.mobile_already_registered_sem_nomes', ['mobile' => $mobile_number]),
        ];
    }
}
