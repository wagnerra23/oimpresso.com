<?php

namespace App\Http\Controllers;

use App\AccountTransaction;
use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\CustomerGroup;
use App\Product;
use App\PurchaseLine;
use App\Services\Estoque\PortaDoMovimento;
use App\Services\Suprimentos\PapelEmKg;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\TaxRate;
use App\Transaction;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Services\Purchase\GradeLayoutBuilder;
use App\Variation;
use Excel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;
use App\Events\PurchaseCreatedOrModified;
use Inertia\Inertia;

class PurchaseController extends Controller
{
    use Concerns\RespondeExclusao;

    /** Valores do item que nunca são negativos (US-ESTOQUE-006). */
    private const CUSTOS_DO_ITEM = ['pp_without_discount', 'purchase_price', 'purchase_price_inc_tax', 'item_tax'];

    /** Quantas compras a lista de `/purchases` mostra; ela não tem páginas (charter, Non-Goals). */
    private const LIMITE_DA_LISTA = 200;

    /**
     * All Utils instance.
     */
    protected $productUtil;

    protected $transactionUtil;

    protected $moduleUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(ProductUtil $productUtil, TransactionUtil $transactionUtil, BusinessUtil $businessUtil, ModuleUtil $moduleUtil)
    {
        $this->productUtil = $productUtil;
        $this->transactionUtil = $transactionUtil;
        $this->businessUtil = $businessUtil;
        $this->moduleUtil = $moduleUtil;

        $this->dummyPaymentLine = ['method' => 'cash', 'amount' => 0, 'note' => '', 'card_transaction_number' => '', 'card_number' => '', 'card_type' => '', 'card_holder_name' => '', 'card_month' => '', 'card_year' => '', 'card_security' => '', 'cheque_number' => '', 'bank_account_number' => '',
            'is_return' => 0, 'transaction_no' => '', ];
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (! auth()->user()->can('purchase.view') && ! auth()->user()->can('purchase.create') && ! auth()->user()->can('view_own_purchase')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');

        // === HOT-FIX (PR pos-#601) MWART: Inertia ANTES de AJAX ===
        // router.get do Inertia envia X-Inertia=true + X-Requested-With=XMLHttpRequest.
        // Sem este check upstream, o `request()->ajax()` abaixo capturava o request
        // Inertia e retornava JSON Datatables → "All Inertia requests must receive a
        // valid Inertia response" + filtros quebravam a tela em prod.
        // Cutover pelo menu · thread 03 (D1 [W] 2026-10-07): React é o padrão, `?classico=1`
        // mantém o Blade — molde `UnitController@index`. O AJAX sem `X-Inertia` (DataTable do
        // Blade) segue no ramo de baixo. `?v=2` continua abrindo o React (opt-in antigo).
        if (request()->query('v') === '2' || (! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia')))) {
            // D-14 (2026-07-06): dropdowns viraram closures dentro de indexInertia()
            // — no partial reload (only: rows/filters) nem rodam a query.
            return $this->indexInertia($business_id);
        }

        if (request()->ajax()) {
            $purchases = $this->transactionUtil->getListPurchases($business_id);

            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $purchases->whereIn('transactions.location_id', $permitted_locations);
            }

            if (! empty(request()->supplier_id)) {
                $purchases->where('contacts.id', request()->supplier_id);
            }
            if (! empty(request()->location_id)) {
                $purchases->where('transactions.location_id', request()->location_id);
            }
            if (! empty(request()->input('payment_status')) && request()->input('payment_status') != 'overdue') {
                $purchases->where('transactions.payment_status', request()->input('payment_status'));
            } elseif (request()->input('payment_status') == 'overdue') {
                $purchases->whereIn('transactions.payment_status', ['due', 'partial'])
                    ->whereNotNull('transactions.pay_term_number')
                    ->whereNotNull('transactions.pay_term_type')
                    ->whereRaw("IF(transactions.pay_term_type='days', DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY) < CURDATE(), DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH) < CURDATE())");
            }

            if (! empty(request()->status)) {
                $purchases->where('transactions.status', request()->status);
            }

            if (! empty(request()->start_date) && ! empty(request()->end_date)) {
                $start = request()->start_date;
                $end = request()->end_date;
                $purchases->whereDate('transactions.transaction_date', '>=', $start)
                            ->whereDate('transactions.transaction_date', '<=', $end);
            }

            if (! auth()->user()->can('purchase.view') && auth()->user()->can('view_own_purchase')) {
                $purchases->where('transactions.created_by', request()->session()->get('user.id'));
            }

            app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->naConsulta((int) $business_id, $purchases, 'amount_paid');

            $ve = $this->valoresDaCompra((int) $business_id);

            // Procurar ou ordenar pelo total diria o total.
            return Datatables::of($purchases)
                ->blacklist($ve['total'] ? ['password'] : ['final_total', 'transactions.final_total'])
                ->addColumn('action', function ($row) use ($ve) {
                    $html = '<div class="btn-group">
                            <button type="button" class="btn-modal tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max dropdown-toggle" 
                                data-toggle="dropdown" aria-expanded="false">'.
                                __('messages.actions').
                                '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                                </span>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-left" role="menu">';
                    if (auth()->user()->can('purchase.view')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseController::class, 'show'], [$row->id]).'" target="_blank" rel="noopener"><i class="fas fa-eye" aria-hidden="true"></i>'.__('messages.view').'</a></li>';
                    }
                    if (auth()->user()->can('purchase.view') && $ve['custo']) {
                        $html .= '<li><a href="#" class="print-invoice" data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'printInvoice'], [$row->id]).'"><i class="fas fa-print" aria-hidden="true"></i>'.__('messages.print').'</a></li>';
                    }
                    if (auth()->user()->can('purchase.update') && $ve['custo']) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseController::class, 'edit'], [$row->id]).'"><i class="fas fa-edit"></i>'.__('messages.edit').'</a></li>';
                    }
                    if (auth()->user()->can('purchase.delete')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseController::class, 'destroy'], [$row->id]).'" class="delete-purchase"><i class="fas fa-trash"></i>'.__('messages.delete').'</a></li>';
                    }

                    $html .= '<li><a href="'.action([\App\Http\Controllers\LabelsController::class, 'show']).'?purchase_id='.$row->id.'" data-toggle="tooltip" title="'.__('lang_v1.label_help').'"><i class="fas fa-barcode"></i>'.__('barcode.labels').'</a></li>';

                    if (auth()->user()->can('purchase.view') && ! empty($row->document) && $ve['custo']) {
                        $document_name = ! empty(explode('_', $row->document, 2)[1]) ? explode('_', $row->document, 2)[1] : $row->document;
                        $html .= '<li><a href="'.url('uploads/documents/'.$row->document).'" download="'.$document_name.'"><i class="fas fa-download" aria-hidden="true"></i>'.__('purchase.download_document').'</a></li>';
                        if (isFileImage($document_name)) {
                            $html .= '<li><a href="#" data-href="'.url('uploads/documents/'.$row->document).'" class="view_uploaded_document"><i class="fas fa-image" aria-hidden="true"></i>'.__('lang_v1.view_document').'</a></li>';
                        }
                    }

                    if (auth()->user()->can('purchase.payments') ||
                        auth()->user()->can('edit_purchase_payment') ||
                        auth()->user()->can('delete_purchase_payment')) {
                        $html .= '<li class="divider"></li>';
                        if ($row->payment_status != 'paid') {
                            $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'addPayment'], [$row->id]).'" class="add_payment_modal"><i class="fas fa-money-bill-alt" aria-hidden="true"></i>'.__('purchase.add_payment').'</a></li>';
                        }

                        $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'show'], [$row->id]).
                        '" class="view_payment_modal"><i class="fas fa-money-bill-alt" aria-hidden="true" ></i>'.__('purchase.view_payments').'</a></li>';
                    }

                    if (auth()->user()->can('purchase.update') && $ve['custo']) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseReturnController::class, 'add'], [$row->id]).
                        '"><i class="fas fa-undo" aria-hidden="true" ></i>'.__('lang_v1.purchase_return').'</a></li>';
                    }

                    if (auth()->user()->can('purchase.update') || auth()->user()->can('purchase.update_status')) {
                        $html .= '<li><a href="#" data-purchase_id="'.$row->id.
                        '" data-status="'.$row->status.'" class="update_status"><i class="fas fa-edit" aria-hidden="true" ></i>'.__('lang_v1.update_status').'</a></li>';
                    }

                    if ($row->status == 'ordered') {
                        $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $row->id, 'template_for' => 'new_order']).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-envelope" aria-hidden="true"></i> '.__('lang_v1.new_order_notification').'</a></li>';
                    } elseif ($row->status == 'received') {
                        $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $row->id, 'template_for' => 'items_received']).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-envelope" aria-hidden="true"></i> '.__('lang_v1.item_received_notification').'</a></li>';
                    } elseif ($row->status == 'pending') {
                        $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $row->id, 'template_for' => 'items_pending']).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-envelope" aria-hidden="true"></i> '.__('lang_v1.item_pending_notification').'</a></li>';
                    }

                    $html .= '</ul></div>';

                    return $html;
                })
                ->removeColumn('id', ...($ve['custo'] ? [] : ['document']), ...($ve['total'] ? [] : ['amount_paid', 'amount_return', 'return_paid']))
                ->editColumn('ref_no', function ($row) {
                    return ! empty($row->return_exists) ? $row->ref_no.' <small class="label bg-red label-round no-print" title="'.__('lang_v1.some_qty_returned').'"><i class="fas fa-undo"></i></small>' : $row->ref_no;
                })
                ->editColumn(
                    'final_total',
                    $ve['total'] ? '<span class="final_total" data-orig-value="{{$final_total}}">@format_currency($final_total)</span>' : '—'
                )
                ->editColumn('transaction_date', fn ($row) => \App\Services\Suprimentos\DataDoDocumento::mostrar($row->transaction_date))
                ->editColumn('name', '@if(!empty($supplier_business_name)) {{$supplier_business_name}}, <br> @endif {{$name}}')
                ->editColumn(
                    'status',
                    '<a href="#" @if(auth()->user()->can("purchase.update") || auth()->user()->can("purchase.update_status")) class="update_status no-print" data-purchase_id="{{$id}}" data-status="{{$status}}" @endif><span class="label @transaction_status($status) status-label" data-status-name="{{__(\'lang_v1.\' . $status)}}" data-orig-value="{{$status}}">{{__(\'lang_v1.\' . $status)}}
                        </span></a>'
                )
                ->editColumn(
                    'payment_status',
                    function ($row) {
                        $payment_status = Transaction::getPaymentStatus($row);

                        return (string) view('sell.partials.payment_status', ['payment_status' => $payment_status, 'id' => $row->id, 'for_purchase' => true]);
                    }
                )
                ->addColumn('payment_due', function ($row) use ($ve) {
                    if (! $ve['total']) {
                        return '—';
                    }
                    $due = $row->final_total - $row->amount_paid;
                    $due_html = '<strong>'.__('lang_v1.purchase').':</strong> <span class="payment_due" data-orig-value="'.$due.'">'.$this->transactionUtil->num_f($due, true).'</span>';

                    if (! empty($row->return_exists)) {
                        $return_due = $row->amount_return - $row->return_paid;
                        $due_html .= '<br><strong>'.__('lang_v1.purchase_return').':</strong> <a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'show'], [$row->return_transaction_id]).'" class="view_purchase_return_payment_modal"><span class="purchase_return" data-orig-value="'.$return_due.'">'.$this->transactionUtil->num_f($return_due, true).'</span></a>';
                    }

                    return $due_html;
                })
                // Sem `data-href` na linha: o clique abria o show como modal AJAX, e a Blade dele saiu
                // no cutover de 2026-10-27. "Ver" no menu da linha abre a tela React em nova aba.
                ->rawColumns(['final_total', 'action', 'payment_due', 'payment_status', 'status', 'ref_no', 'name'])
                ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown($business_id);
        $suppliers = Contact::suppliersDropdown($business_id, false);
        $orderStatuses = $this->productUtil->orderStatuses();

        // Blade legacy: só com `?classico=1` (cutover pelo menu · thread 03).
        // Inertia path tratado upstream antes do AJAX check (HOT-FIX MWART).
        return view('purchase.index')
            ->with(compact('business_locations', 'suppliers', 'orderStatuses'));
    }

    /**
     * MWART dual path: Inertia render preservando todos os scopes do legacy index().
     * Snapshot paridade: memory/mwart-inventory/purchase/index.snapshot.md
     */
    private function indexInertia($business_id)
    {
        $purchasesQuery = $this->transactionUtil->getListPurchases($business_id);
        // Onda 5 (roteiro Devolução V3.2): linhas com saldo para devolver ao fornecedor (comprado −
        // vendido − ajustado − já devolvido). Subselect: não toca o GROUP BY nem os agregados.
        $purchasesQuery->addSelect(DB::raw(\App\Domain\Devolucao\Services\OcorrenciaDevolucaoCompra::sqlLinhasComSaldo((int) $business_id)));

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $purchasesQuery->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! empty(request()->location_id)) {
            $purchasesQuery->where('transactions.location_id', request()->location_id);
        }
        if (! empty(request()->supplier_id)) {
            $purchasesQuery->where('contacts.id', request()->supplier_id);
        }
        if (! empty(request()->input('payment_status')) && request()->input('payment_status') != 'overdue') {
            $purchasesQuery->where('transactions.payment_status', request()->input('payment_status'));
        } elseif (request()->input('payment_status') == 'overdue') {
            $purchasesQuery->whereIn('transactions.payment_status', ['due', 'partial'])
                ->whereNotNull('transactions.pay_term_number')
                ->whereNotNull('transactions.pay_term_type')
                ->whereRaw("IF(transactions.pay_term_type='days', DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY) < CURDATE(), DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH) < CURDATE())");
        }
        if (! empty(request()->status)) {
            $purchasesQuery->where('transactions.status', request()->status);
        }
        // De e Até valem cada um sozinho (UC-PURIDX-10).
        if (! empty(request()->start_date)) {
            $purchasesQuery->whereDate('transactions.transaction_date', '>=', request()->start_date);
        }
        if (! empty(request()->end_date)) {
            $purchasesQuery->whereDate('transactions.transaction_date', '<=', request()->end_date);
        }
        if (! auth()->user()->can('purchase.view') && auth()->user()->can('view_own_purchase')) {
            $purchasesQuery->where('transactions.created_by', request()->session()->get('user.id'));
        }

        // A 201ª diz se há mais; só então conta o total, com os mesmos filtros (UC-PURIDX-11).
        $purchases = $purchasesQuery->orderByDesc('transactions.transaction_date')->limit(self::LIMITE_DA_LISTA + 1)->get();
        $total = $purchases->count();
        if ($total > self::LIMITE_DA_LISTA) {
            $total = $purchasesQuery->toBase()->getCountForPagination();
            $purchases = $purchases->take(self::LIMITE_DA_LISTA);
        }
        app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->completarPago((int) $business_id, $purchases, 'amount_paid');

        $acertado = \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::acertado((int) $business_id, $purchases->where('return_exists')->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
        $ve = $this->valoresDaCompra((int) $business_id);
        $rows = $purchases->map(function ($p) use ($acertado, $ve) {
            $due = (float) ($p->final_total ?? 0) - (float) ($p->amount_paid ?? 0);
            return [
                'id' => (int) $p->id,
                'ref_no' => $p->ref_no ?? '',
                'transaction_date' => (string) $p->transaction_date,
                'location_name' => $p->location_name ?? '',
                'supplier_name' => $p->name ?? '',
                'supplier_business_name' => $p->supplier_business_name,
                'status' => $p->status,
                'payment_status' => $p->payment_status,
                'final_total' => $ve['total'] ? (float) $p->final_total : null,
                'amount_paid' => $ve['total'] ? (float) ($p->amount_paid ?? 0) : null,
                'payment_due' => $ve['total'] ? $due : null,
                'added_by_name' => $p->added_by_name ?? '',
                'return_exists' => (bool) ($p->return_exists ?? false),
                'return_due' => ! $ve['total'] ? null : max(0.0, round((float) ($p->amount_return ?? 0) - (float) ($p->return_paid ?? 0) - ($acertado[(int) $p->id] ?? 0), 4)),
                'document' => $ve['custo'] ? $p->document : null, // o anexo é a nota do fornecedor, com os preços
                // Onda 5: dá para devolver ao fornecedor (recebida e com algum item com saldo).
                'pode_devolver' => $p->status === 'received' && (int) ($p->linhas_com_saldo ?? 0) > 0,
            ];
        });

        // closure D-14: por business, não muda com filtro — pula no partial reload
        // (only: rows/filters do aplicar() no Purchase/Index.tsx).
        $business_locations = fn () => collect(BusinessLocation::forDropdown($business_id))->map(fn ($label, $id) => [
            'id' => (int) $id,
            'label' => (string) $label,
        ])->values();

        // closure D-14: por business, não muda com filtro — pula no partial reload
        $suppliers = fn () => collect(Contact::suppliersDropdown($business_id, false))->map(fn ($label, $id) => [
            'id' => (int) $id,
            'label' => (string) $label,
        ])->values();

        // closure D-14: estático por config, não muda com filtro — pula no partial reload
        $order_statuses = fn () => collect($this->productUtil->orderStatuses())->map(fn ($label, $id) => [
            'id' => (string) $id,
            'label' => (string) $label,
        ])->values();

        $user = auth()->user();
        return Inertia::render('Purchase/Index', [
            'rows' => $rows,
            'total' => $total,
            'filters' => [
                'location_id' => (string) (request()->location_id ?? ''),
                'supplier_id' => (string) (request()->supplier_id ?? ''),
                'status' => (string) (request()->status ?? ''),
                'payment_status' => (string) (request()->payment_status ?? ''),
                'start_date' => (string) (request()->start_date ?? ''),
                'end_date' => (string) (request()->end_date ?? ''),
            ],
            'business_locations' => $business_locations,
            'suppliers' => $suppliers,
            'order_statuses' => $order_statuses,
            'permissions' => [
                'view' => $user->can('purchase.view'),
                // Lançar, editar, devolver e imprimir trabalham com o preço: só para quem o vê.
                'create' => $user->can('purchase.create') && $ve['custo'],
                'update' => $user->can('purchase.update') && $ve['custo'],
                'print' => $ve['custo'],
                'delete' => $user->can('purchase.delete'),
                'update_status' => $user->can('purchase.update_status'),
                'payments' => $user->can('purchase.payments') || $user->can('edit_purchase_payment') || $user->can('delete_purchase_payment'),
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (! auth()->user()->can('purchase.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        //Check if subscribed or not
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse();
        }

        $taxes = TaxRate::where('business_id', $business_id)
                        ->ExcludeForTaxGroup()
                        ->get();
        $orderStatuses = $this->productUtil->orderStatuses();
        $business_locations = BusinessLocation::forDropdown($business_id, false, true);
        $bl_attributes = $business_locations['attributes'];
        $business_locations = $business_locations['locations'];

        $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

        $default_purchase_status = null;
        if (request()->session()->get('business.enable_purchase_status') != 1) {
            $default_purchase_status = 'received';
        }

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

        $business_details = $this->businessUtil->getDetails($business_id);
        $shortcuts = json_decode($business_details->keyboard_shortcuts, true);

        $payment_line = $this->dummyPaymentLine;
        $payment_types = app(\App\Services\Sells\FormaDePagamento::class)->semVagaTresSemNome($this->productUtil->payment_types(null, true, $business_id), (int) $business_id);

        //Accounts
        $accounts = $this->moduleUtil->accountsDropdown($business_id, true);

        $common_settings = ! empty(session('business.common_settings')) ? session('business.common_settings') : [];

        // MWART Wave2 B5 — dual path Inertia (ADR 0104, 0149). Cutover pelo menu · thread 03
        // (D1 [W] 2026-10-07): React por padrão, Blade só com `?classico=1`; `?v=2` segue valendo.
        if (request()->query('v') === '2' || (! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia')))) {
            return $this->createInertia(
                $business_id,
                $business_locations,
                $taxes,
                $orderStatuses,
                $default_purchase_status,
                $currency_details,
                $customer_groups,
                $accounts,
                $payment_types,
                $common_settings
            );
        }

        return view('purchase.create')
            ->with(compact('taxes', 'orderStatuses', 'business_locations', 'currency_details', 'default_purchase_status', 'customer_groups', 'types', 'shortcuts', 'payment_line', 'payment_types', 'accounts', 'bl_attributes', 'common_settings'));
    }

    /**
     * MWART Wave2 B5 — Inertia path para /purchases/create.
     *
     * Multi-tenant Tier 0 IRREVOGÁVEL (ADR 0093): $business_id chega como
     * parâmetro vindo de create() que já validou sessão.
     */
    private function createInertia(
        int $business_id,
        $business_locations,
        $taxes,
        array $orderStatuses,
        ?string $default_purchase_status,
        $currency_details,
        $customer_groups,
        $accounts,
        $payment_types,
        array $common_settings
    ) {
        $user = auth()->user();

        return Inertia::render('Purchase/Create', [
            // Compra em parcelas (null com a chave `parcelas_na_compra` desligada).
            'parcelas_compra' => app(\App\Services\Loja\ParcelasDaCompra::class)->props((int) $business_id),
            // Packs de fábrica para abrir na grade (vazio com a chave `pack_na_compra` desligada).
            'packs' => app(\App\Services\Loja\PacksDaLoja::class)->paraEscolher((int) $business_id),
            'business_locations' => $business_locations,
            'taxes' => $taxes->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'amount' => (float) $t->amount,
            ])->values(),
            'order_statuses' => $orderStatuses,
            'default_purchase_status' => $default_purchase_status,
            'payment_types' => $payment_types,
            // Só a empresa que compra em outra moeda, com a regra `cambio_na_compra`, informa o câmbio; vem o último usado.
            'cambio' => $currency_details->purchase_in_diff_currency && app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada((int) $business_id, 'cambio_na_compra') ? ((float) $currency_details->p_exchange_rate ?: 1.0) : null,
            'currency' => [
                'symbol' => $currency_details->symbol ?? 'R$',
                'code' => $currency_details->code ?? 'BRL',
                'thousand_separator' => $currency_details->thousand_separator ?? '.',
                'decimal_separator' => $currency_details->decimal_separator ?? ',',
                'decimal' => $currency_details->decimal ?? 2,
            ],
            'customer_groups' => $customer_groups,
            'accounts' => $accounts,
            'default_datetime' => now()->format('Y-m-d H:i:s'),
            'permissions' => [
                'create_supplier' => $user->can('supplier.create'),
                'create_customer' => $user->can('customer.create'),
                // UI-only: decide apenas o `readonly` do campo na tela. store()/update() NÃO
                // re-checam esta permissão — o preço postado é aceito de qualquer forma.
                // Barrar de verdade exige gate no servidor (decisão de desenho separada, US-GOV-059).
                'edit_price' => $user->can('edit_purchase_price'),
                'view_purchase_price' => $user->can('view_purchase_price'),
            ],
            'common_settings' => $common_settings,
            // "Comprar" da lista de produtos (/products) abre esta tela com o produto já na compra.
            'produto_inicial' => $this->produtoInicialDaCompra($business_id),
            // Onda E parte 3: "Receber" da lista de pedidos de compra abre esta tela com o pedido (`?pedido={id}`).
            'pedido_inicial' => $this->pedidoInicialDaCompra((int) $business_id),
            // US-COM-003: preencher pela nota do fornecedor, na empresa que ligou `compra_pela_nota`.
            'compra_pela_nota' => app(\Modules\NfeBrasil\Services\Entrada\ImportarXmlEntradaService::class)->ligada((int) $business_id)
                ? ['criar_produto' => auth()->user()->can('product.create')] : null,
            // UC-JUNICA-36 (estoque): a compra nova que a Jana preencheu (`?rascunho={id}`), só o rascunho aberto desta
            // pessoa. Sem valor: o custo entra pela busca da tela, como no "Comprar" da lista.
            'rascunho_jana' => request()->integer('rascunho') > 0
                ? app(\App\Services\Jana\CompraNovaDaJana::class)->paraTela((int) $business_id, (int) $user->id, request()->integer('rascunho'))
                : null,
            // US-VEST-031: "Sugerir pela curva" só com o módulo instalado e no pacote da empresa.
            // A rota só existe com o módulo ativo. `purchase.create` já foi conferida em create().
            'curva_compra_disponivel' => Route::has('vestuario.curva-compra')
                && (bool) $this->moduleUtil->hasThePermissionInSubscription($business_id, 'vestuario_module', 'superadmin_package'),
        ]);
    }

    /**
     * Produto pedido em `?produto={id}` (botão "Comprar" da lista de produtos), para a tela
     * adicionar a primeira linha como se a pessoa o tivesse escolhido na busca.
     *
     * A regra de quem pode entrar é a MESMA da busca de produtos desta tela (`getProducts`):
     * do negócio da sessão, ativo e com controle de estoque. Fora disso devolve null e a tela
     * abre vazia, como sem o parâmetro. Tier 0 (ADR 0093): o id vem da URL, o negócio da sessão.
     *
     * @return array{product_id: int, label: string}|null
     */
    private function produtoInicialDaCompra(int $business_id): ?array
    {
        $id = (int) request()->query('produto', 0);
        if ($id <= 0) {
            return null;
        }

        $produto = Product::where('business_id', $business_id)
            ->active()
            ->where('enable_stock', 1)
            ->where('id', $id)
            ->first(['id', 'name']);

        if (! $produto) {
            return null;
        }

        return ['product_id' => (int) $produto->getAttribute('id'), 'label' => (string) $produto->getAttribute('name')];
    }

    /**
     * Pedido de compra pedido em `?pedido={id}` (botão "Receber" da lista de pedidos, onda E parte 3), para a
     * tela entrar com o fornecedor, a filial e as linhas que faltam receber (estas pelo mesmo
     * `GET /purchases/pedidos-abertos` do seletor "Receber de um pedido").
     *
     * Só serve o pedido de compra DESTA empresa (Tier 0, ADR 0093: o id vem da URL, a empresa da sessão),
     * ainda aberto (`ordered`/`partial`), com fornecedor e num local que o usuário pode usar. Fora disso
     * devolve null e a tela abre vazia, como sem o parâmetro.
     *
     * @return array{id: int, ref: string, contact_id: int, contact_name: string, location_id: int}|null
     */
    private function pedidoInicialDaCompra(int $business_id): ?array
    {
        $id = (int) request()->query('pedido', 0);
        if ($id <= 0 || $business_id <= 0) {
            return null;
        }

        $pedido = Transaction::where('business_id', $business_id)
            ->where('type', 'purchase_order')
            ->whereIn('status', \App\Services\Purchase\PedidosAtrasados::ABERTOS)
            ->whereNotNull('contact_id')
            ->where('id', $id)
            ->first(['id', 'ref_no', 'contact_id', 'location_id']);
        if (! $pedido) {
            return null;
        }

        $permitidos = auth()->user()->permitted_locations($business_id);
        if ($permitidos !== 'all' && ! in_array((int) $pedido->getAttribute('location_id'), array_map('intval', (array) $permitidos), true)) {
            return null;
        }

        $fornecedor = Contact::where('business_id', $business_id)
            ->where('id', (int) $pedido->getAttribute('contact_id'))
            ->first(['id', 'name', 'supplier_business_name']);
        if (! $fornecedor) {
            return null;
        }
        $nome = trim((string) ($fornecedor->getAttribute('supplier_business_name') ?: $fornecedor->getAttribute('name')));

        return [
            'id' => (int) $pedido->getAttribute('id'),
            'ref' => (string) ($pedido->getAttribute('ref_no') ?: '#'.$pedido->getAttribute('id')),
            'contact_id' => (int) $fornecedor->getAttribute('id'),
            'contact_name' => $nome,
            'location_id' => (int) $pedido->getAttribute('location_id'),
        ];
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('purchase.create')) {
            abort(403, 'Unauthorized action.');
        }

        // Tier 0 (ADR 0093) — valida ownership das variations ANTES de qualquer escrita.
        // store() é compartilhado Blade+Inertia; bloqueia payload forjado cross-tenant.
        // Fora do try de propósito pra o 422 não ser engolido pelo catch genérico.
        $this->assertPurchaseVariationsOwnership($request);
        // US-COM-029 (Tier 0): compra NOVA não tem linha própria ainda, então qualquer
        // `purchase_line_id` no payload é forjado. Sem esta trava, createOrUpdatePurchaseLines
        // fazia PurchaseLine::findOrFail no id cru e reaproveitava a linha de OUTRA empresa
        // (movia a linha e o estoque dela). Transação 0 não existe: qualquer id reprova com 422.
        $this->assertPurchaseLinesBelongTo($request, 0);
        $this->assertPurchaseOrderRefsBelongTo($request); // US-COM-029
        $this->assertPurchaseOrdersAprovados($request); // US-COM-032
        $negocio = (int) $request->session()->get('user.business_id');
        $this->papelEmFolhas($negocio, $request); // US-ESTOQUE-040: antes de conferir quantidade, pedido e total
        $notaId = $request->integer('nota_id'); // US-COM-003: a compra que nasce da nota do fornecedor

        // Validação FORA do try: dentro dele a ValidationException era engolida pelo catch
        // genérico e virava "algo deu errado" — a tela React nunca recebia o erro do campo.
        // contact_id escopado ao negócio (Tier 0, ADR 0093): a tela React manda o id cru.
        $request->validate([
            'status' => 'required',
            'contact_id' => ['required', Rule::exists('contacts', 'id')->where('business_id', $request->session()->get('user.business_id'))],
            'transaction_date' => 'required',
            'total_before_tax' => 'required',
            'location_id' => 'required',
            'final_total' => 'required',
            // A nota do fornecedor entra mesmo sem nenhum item ligado: eles ficam para a conferência (D-20).
            'purchases' => $notaId > 0 ? 'nullable|array' : 'required|array|min:1',
            'purchases.*.product_id' => 'required',
            'purchases.*.variation_id' => 'required',
            'document' => 'file|max:'.(config('constants.document_size_limit') / 1000),
        ], [
            'contact_id.required' => 'Escolha o fornecedor.',
            'contact_id.exists' => 'Fornecedor não encontrado neste negócio.',
            'purchases.required' => 'Adicione ao menos um item à compra.',
            'purchases.*.product_id.required' => 'Há item sem produto do cadastro.',
            'purchases.*.variation_id.required' => 'Há item sem produto do cadastro.',
        ]);
        // US-ESTOQUE-006: filial da empresa e do usuário, itens e total conferidos antes de gravar.
        $porta = app(PortaDoMovimento::class);
        $porta->filial($negocio, $request->input('location_id'));
        $porta->situacao($request->input('status'), $this->productUtil->orderStatuses());
        if ($notaId <= 0 || ! empty($request->input('purchases'))) {
            $porta->itens($negocio, $request->input('purchases'), 'purchases', self::CUSTOS_DO_ITEM);
        }
        $porta->totalDaCompra($request->all(), 'final_total', $notaId > 0 ? $this->foraDosItensDaNota($negocio, $notaId) : 0.0);
        $this->assertNaoPassaDoPedido($negocio, $request);

        try {
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\PurchaseController::class, 'index']));
            }

            $transaction_data = $request->only(['ref_no', 'status', 'contact_id', 'transaction_date', 'total_before_tax', 'location_id', 'discount_type', 'discount_amount', 'tax_id', 'tax_amount', 'shipping_details', 'shipping_charges', 'final_total', 'additional_notes', 'exchange_rate', 'pay_term_number', 'pay_term_type', 'purchase_order_ids']);

            $exchange_rate = $transaction_data['exchange_rate'];

            //Reverse exchange rate and save it.
            //$transaction_data['exchange_rate'] = $transaction_data['exchange_rate'];

            $user_id = $request->session()->get('user.id');
            $enable_product_editing = $request->session()->get('business.enable_editing_product_from_purchase');
            // US-COM-026: com a regra de custo da empresa, o custo vem dela, não do último preço.
            $custoDaRegra = $this->custoDoRecebimento($business_id);
            $enable_product_editing = $custoDaRegra ? 0 : $enable_product_editing;

            //Update business exchange rate.
            Business::update_business($business_id, ['p_exchange_rate' => ($transaction_data['exchange_rate'])]);

            $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

            //unformat input values
            $transaction_data['total_before_tax'] = $this->productUtil->num_uf($transaction_data['total_before_tax'], $currency_details) * $exchange_rate;

            // If discount type is fixed them multiply by exchange rate, else don't
            if ($transaction_data['discount_type'] == 'fixed') {
                $transaction_data['discount_amount'] = $this->productUtil->num_uf($transaction_data['discount_amount'], $currency_details) * $exchange_rate;
            } elseif ($transaction_data['discount_type'] == 'percentage') {
                $transaction_data['discount_amount'] = $this->productUtil->num_uf($transaction_data['discount_amount'], $currency_details);
            } else {
                $transaction_data['discount_amount'] = 0;
            }

            $transaction_data['tax_amount'] = $this->productUtil->num_uf($transaction_data['tax_amount'], $currency_details) * $exchange_rate;
            $transaction_data['shipping_charges'] = $this->productUtil->num_uf($transaction_data['shipping_charges'], $currency_details) * $exchange_rate;
            $transaction_data['final_total'] = $this->productUtil->num_uf($transaction_data['final_total'], $currency_details) * $exchange_rate;

            $transaction_data['business_id'] = $business_id;
            $transaction_data['created_by'] = $user_id;
            $transaction_data['type'] = 'purchase';
            $transaction_data['payment_status'] = 'due';
            $transaction_data['transaction_date'] = $this->productUtil->uf_datetime_input($transaction_data['transaction_date']);

            //upload document
            $transaction_data['document'] = $this->transactionUtil->uploadFile($request, 'document', 'documents');

            $transaction_data['custom_field_1'] = $request->input('custom_field_1', null);
            $transaction_data['custom_field_2'] = $request->input('custom_field_2', null);
            $transaction_data['custom_field_3'] = $request->input('custom_field_3', null);
            $transaction_data['custom_field_4'] = $request->input('custom_field_4', null);

            $transaction_data['shipping_custom_field_1'] = $request->input('shipping_custom_field_1', null);
            $transaction_data['shipping_custom_field_2'] = $request->input('shipping_custom_field_2', null);
            $transaction_data['shipping_custom_field_3'] = $request->input('shipping_custom_field_3', null);
            $transaction_data['shipping_custom_field_4'] = $request->input('shipping_custom_field_4', null);
            $transaction_data['shipping_custom_field_5'] = $request->input('shipping_custom_field_5', null);

            if ($request->input('additional_expense_value_1') != '') {
                $transaction_data['additional_expense_key_1'] = $request->input('additional_expense_key_1');
                $transaction_data['additional_expense_value_1'] = $this->productUtil->num_uf($request->input('additional_expense_value_1'), $currency_details) * $exchange_rate;
            }

            if ($request->input('additional_expense_value_2') != '') {
                $transaction_data['additional_expense_key_2'] = $request->input('additional_expense_key_2');
                $transaction_data['additional_expense_value_2'] = $this->productUtil->num_uf($request->input('additional_expense_value_2'), $currency_details) * $exchange_rate;
            }

            if ($request->input('additional_expense_value_3') != '') {
                $transaction_data['additional_expense_key_3'] = $request->input('additional_expense_key_3');
                $transaction_data['additional_expense_value_3'] = $this->productUtil->num_uf($request->input('additional_expense_value_3'), $currency_details) * $exchange_rate;
            }

            if ($request->input('additional_expense_value_4') != '') {
                $transaction_data['additional_expense_key_4'] = $request->input('additional_expense_key_4');
                $transaction_data['additional_expense_value_4'] = $this->productUtil->num_uf($request->input('additional_expense_value_4'), $currency_details) * $exchange_rate;
            }

            DB::beginTransaction();

            //Update reference count
            $ref_count = $this->productUtil->setAndGetReferenceCount($transaction_data['type']);
            //Generate reference number
            if (empty($transaction_data['ref_no'])) {
                $transaction_data['ref_no'] = $this->productUtil->generateReferenceNumber($transaction_data['type'], $ref_count);
            }

            $transaction = Transaction::create($transaction_data);

            $purchase_lines = [];
            $purchases = $request->input('purchases') ?? [];
            if ($notaId > 0) {
                $purchases = array_map(fn (array $l) => ['custo_do_cadastro' => $l['purchase_price_inc_tax']] + $l, $purchases);
            }

            $this->productUtil->createOrUpdatePurchaseLines($transaction, $purchases, $currency_details, $enable_product_editing);
            $custoDaRegra?->aoReceber($transaction);

            //Add Purchase payments
            // A tela React (Purchase/Create.tsx) não envia `payment` — compra nasce a prazo.
            // Sem o `?? []` o foreach de createOrUpdatePaymentLines recebe null, o warning vira
            // ErrorException e o catch abaixo devolve "algo deu errado" (UC-PURCRE-10).
            $this->transactionUtil->createOrUpdatePaymentLines($transaction, $request->input('payment') ?? []);

            //update payment status
            $this->transactionUtil->updatePaymentStatus($transaction->id, $transaction->final_total);
            // Uma conta a pagar por parcela (chave `parcelas_na_compra`; desligada, não faz nada).
            app(\App\Services\Loja\ParcelasDaCompra::class)->naCriacao($transaction, $request->input('parcelas_compra'));

            if (! empty($transaction->purchase_order_ids)) {
                $this->transactionUtil->updatePurchaseOrderStatus($transaction->purchase_order_ids);
            }

            //Adjust stock over selling if found
            $this->productUtil->adjustStockOverSelling($transaction);

            $this->transactionUtil->activityLog($transaction, 'added');

            if ($notaId > 0) {
                app(\Modules\Compras\Services\PreencherCompraPelaNota::class)->vincular((int) $business_id, $notaId, $transaction); // US-COM-003
                app(\Modules\Compras\Services\PreencherCompraPelaNota::class)->parcelar((int) $business_id, $notaId, $transaction);
            }

            PurchaseCreatedOrModified::dispatch($transaction);

            DB::commit();

            // UC-JUNICA-36 (estoque): salvou a compra que a Jana preencheu; fecha só o rascunho aberto desta pessoa
            // (o da conversa ou um do motor, que guarda a tarefa no registro: por isso o registro fica livre).
            if ($request->integer('rascunho') > 0) {
                app(\App\Services\Jana\RascunhosAoLado::class)->fechar(
                    (int) $business_id, (int) auth()->id(), $request->integer('rascunho'), 'salvo', \App\Services\Jana\CompraNovaDaJana::TIPO, null,
                );
            }

            $output = ['success' => 1,
                'msg' => __('purchase.purchase_add_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                // A recusa da nota (já deu entrada) é para a pessoa ler.
                'msg' => $e instanceof \InvalidArgumentException && $notaId > 0 ? $e->getMessage() : __('messages.something_went_wrong'),
            ];
            // Parcelas que não fecham: a pessoa volta para a compra que digitou, com o motivo.
            if ($e instanceof \App\Services\Sells\PlanoDeParcelasInvalido) {
                return back()->withErrors(['parcelas_compra' => $e->getMessage()])->with('status', ['success' => 0, 'msg' => $e->getMessage()]); // @phpstan-ignore return.type
            }
        }

        return redirect('purchases')->with('status', $output);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('purchase.view') && ! auth()->user()->can('view_own_purchase')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $taxes = TaxRate::where('business_id', $business_id)
                            ->pluck('name', 'id');
        $purchase = Transaction::where('business_id', $business_id)
                                ->where('id', $id)
                                ->with(
                                    'contact',
                                    'purchase_lines',
                                    'purchase_lines.product',
                                    'purchase_lines.product.unit',
                                    'purchase_lines.product.second_unit',
                                    'purchase_lines.variations',
                                    'purchase_lines.variations.product_variation',
                                    'purchase_lines.sub_unit',
                                    'location',
                                    'payment_lines',
                                    'tax'
                                )
                                ->firstOrFail();

        foreach ($purchase->purchase_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_purchase_line = $this->productUtil->changePurchaseLineUnit($value, $business_id);
                $purchase->purchase_lines[$key] = $formated_purchase_line;
            }
        }

        $payment_methods = $this->productUtil->payment_types($purchase->location_id, true);

        $purchase_taxes = [];
        if (! empty($purchase->tax)) {
            if ($purchase->tax->is_tax_group) {
                $purchase_taxes = $this->transactionUtil->sumGroupTaxDetails($this->transactionUtil->groupTaxDetails($purchase->tax, $purchase->tax_amount));
            } else {
                $purchase_taxes[$purchase->tax->name] = $purchase->tax_amount;
            }
        }

        // Cutover F5 (2026-10-27): a Blade `purchase.show` (fragmento de modal AJAX, já quebrado em
        // prod pelo `DNS1D::getBarcodePNG()` do show_details) foi apagada. Toda requisição abre a
        // Page React. Os links que abriam o modal (aba Compras do contato, linha de pagamento e
        // pagamentos filhos) passaram a abrir esta tela em nova aba. `show_details` segue vivo:
        // é a impressão (`printInvoice`) e o show do pedido de compra.
        return $this->showInertia($purchase, $taxes, $payment_methods, $purchase_taxes);
    }

    /**
     * MWART dual path: renderiza Purchase/Show Inertia preservando Tier 0.
     * Snapshot: memory/mwart-inventory/purchase/show.snapshot.md
     */
    private function showInertia($purchase, $taxes, $payment_methods, $purchase_taxes)
    {
        $purchase_lines = $purchase->purchase_lines->map(function ($line) use ($taxes) {
            $unit_name = ! empty($line->sub_unit) ? $line->sub_unit->actual_name : ($line->product->unit->actual_name ?? '');
            $variation_name = null;
            if ($line->product->type === 'variable' && $line->variations) {
                $variation_name = trim(($line->variations->product_variation->name ?? '') . ' - ' . ($line->variations->name ?? ''), ' -');
            }
            $sku = $line->product->type === 'variable' ? ($line->variations->sub_sku ?? '') : ($line->product->sku ?? '');
            return [
                'id' => (int) $line->id,
                'product_name' => (string) ($line->product->name ?? ''),
                'sku' => (string) $sku,
                'variation_name' => $variation_name,
                'quantity' => (float) $line->quantity,
                'unit_name' => (string) $unit_name,
                'pp_without_discount' => (float) ($line->pp_without_discount ?? 0),
                'discount_percent' => (float) ($line->discount_percent ?? 0),
                'purchase_price' => (float) ($line->purchase_price ?? 0),
                'item_tax' => (float) ($line->item_tax ?? 0),
                'tax_name' => isset($taxes[$line->tax_id]) ? (string) $taxes[$line->tax_id] : null,
                'purchase_price_inc_tax' => (float) ($line->purchase_price_inc_tax ?? 0),
                'subtotal' => (float) (($line->purchase_price_inc_tax ?? 0) * ($line->quantity ?? 0)),
                'lot_number' => $line->lot_number,
                'mfg_date' => $line->mfg_date,
                'exp_date' => $line->exp_date,
            ];
        })->values();

        $payment_lines = $purchase->payment_lines->map(function ($p) use ($payment_methods) {
            return [
                'id' => (int) $p->id,
                'paid_on' => (string) $p->paid_on,
                'payment_ref_no' => $p->payment_ref_no,
                'amount' => (float) $p->amount,
                'method_label' => (string) ($payment_methods[$p->method] ?? $p->method),
                'note' => $p->note,
            ];
        })->values();

        // Itens da compra importada do Delphi cujo produto não existe mais (decisão [W] 2026-12-15,
        // 2A · UC-PURSHW-14). Entram na tabela e no subtotal, senão a soma dos itens fica menor que
        // o total gravado da nota. O total (final_total) não muda: segue o do banco (UC-PURSHW-05).
        $itens_texto = $this->itensSoTextoDaCompra($purchase);
        $itens_texto_total = round((float) array_sum(array_column($itens_texto, 'subtotal')), 4);

        $net_total = (float) $purchase->purchase_lines->sum(fn ($l) => ($l->quantity ?? 0) * ($l->purchase_price ?? 0))
            + $itens_texto_total;
        $discount_value = $purchase->discount_type === 'percentage'
            ? (float) ($purchase->discount_amount * $net_total / 100)
            : (float) $purchase->discount_amount;

        $tax_breakdown = [];
        foreach ($purchase_taxes as $name => $amount) {
            $tax_breakdown[] = ['name' => (string) $name, 'amount' => (float) $amount];
        }
        // Compra sem alíquota cadastrada (a importada do Delphi, ou lançada sem alíquota) pode ter
        // imposto gravado: o IPI e a substituição tributária da nota. Sem esta linha o detalhe não
        // fechava a conta. Decisão 3 de memory/decisions/proposals/2026-12-16-compra-importada-
        // impostos-no-total-decisao-w.md (UC-PURSHW-15).
        if ($tax_breakdown === [] && round((float) ($purchase->tax_amount ?? 0), 4) != 0.0) {
            $tax_breakdown[] = ['name' => 'Impostos da nota', 'amount' => (float) $purchase->tax_amount];
        }

        $final_total = (float) $purchase->final_total;
        $amount_paid = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)
            ->pagoNaTela((int) $purchase->business_id, (int) $purchase->id, (float) $purchase->payment_lines->sum('amount'), $final_total);

        $location_city_state = implode(', ', array_filter([
            $purchase->location->city ?? null,
            $purchase->location->state ?? null,
            $purchase->location->country ?? null,
        ]));

        $user = auth()->user();
        $ve = $this->valoresDaCompra((int) $purchase->business_id, (string) $purchase->type);
        if (! $ve['custo']) {
            $semCusto = array_fill_keys(['pp_without_discount', 'discount_percent', 'purchase_price', 'item_tax', 'tax_name', 'purchase_price_inc_tax', 'subtotal'], null);
            $purchase_lines = $purchase_lines->map(fn (array $l) => array_merge($l, $semCusto));
            $itens_texto = array_map(fn (array $i) => array_merge($i, ['valor_unitario' => null, 'subtotal' => null]), $itens_texto);
        }
        if (! $ve['total']) {
            $payment_lines = $payment_lines->map(fn (array $p) => array_merge($p, ['amount' => null]));
        }
        $dinheiro = fn (float $valor): ?float => $ve['total'] ? $valor : null;

        return Inertia::render('Purchase/Show', [
            'purchase' => [
                'id' => (int) $purchase->id,
                'ref_no' => (string) ($purchase->ref_no ?? ''),
                'transaction_date' => (string) $purchase->transaction_date,
                'type' => (string) $purchase->type,
                'status' => (string) $purchase->status,
                'payment_status' => (string) $purchase->payment_status,
                'additional_notes' => $purchase->additional_notes,
                // Supplier
                'supplier_name' => (string) ($purchase->contact->name ?? ''),
                'supplier_business_name' => $purchase->contact->supplier_business_name ?? null,
                // Texto puro (a tela renderiza como texto); nome e razão social já vão em campos próprios.
                'supplier_address' => $purchase->contact ? (implode(', ', $purchase->contact->contact_address_array) ?: null) : null,
                'supplier_tax_number' => $purchase->contact->tax_number ?? null,
                'supplier_mobile' => $purchase->contact->mobile ?? null,
                'supplier_email' => $purchase->contact->email ?? null,
                // Business
                'business_name' => (string) ($purchase->business->name ?? ''),
                'business_tax_label_1' => $purchase->business->tax_label_1 ?? null,
                'business_tax_number_1' => $purchase->business->tax_number_1 ?? null,
                'business_tax_label_2' => $purchase->business->tax_label_2 ?? null,
                'business_tax_number_2' => $purchase->business->tax_number_2 ?? null,
                'location_name' => (string) ($purchase->location->name ?? ''),
                'location_landmark' => $purchase->location->landmark ?? null,
                'location_city_state' => $location_city_state ?: null,
                'location_mobile' => $purchase->location->mobile ?? null,
                'location_email' => $purchase->location->email ?? null,
                // Document
                'document_path' => $ve['custo'] ? ($purchase->document_path ?? null) : null, // o anexo é a nota do fornecedor, com os preços
                'document_name' => $ve['custo'] ? ($purchase->document_name ?? null) : null,
                // Items + totais
                'purchase_lines' => $purchase_lines,
                'itens_texto' => $itens_texto,
                'itens_texto_total' => $dinheiro($itens_texto_total),
                'payment_lines' => $payment_lines,
                'net_total' => $dinheiro($net_total),
                'discount_type' => (string) ($purchase->discount_type ?? 'fixed'),
                'discount_amount' => $dinheiro((float) ($purchase->discount_amount ?? 0)),
                'discount_value' => $dinheiro($discount_value),
                'tax_breakdown' => $ve['total'] ? $tax_breakdown : [],
                'shipping_charges' => $dinheiro((float) ($purchase->shipping_charges ?? 0)),
                'additional_expenses' => $ve['total'] ? $this->despesasAdicionaisDaCompra($purchase, true) : [],
                'final_total' => $dinheiro($final_total),
                'amount_paid' => $dinheiro($amount_paid),
                'payment_due' => $dinheiro($final_total - $amount_paid),
            ],
            // US-COM-028: preços propostos pelo recebimento (null = módulo Compras desligado).
            'precos_propostos' => Inertia::defer(fn () => $ve['custo'] && app()->bound(\App\Contracts\Compras\PropostasDePreco::class)
                ? app(\App\Contracts\Compras\PropostasDePreco::class)->daCompra((int) $purchase->business_id, (int) $purchase->id)
                : null),
            // Markup da loja, em %, para sugerir o preço de venda (null = chave `markup_na_compra` desligada ou compra por receber).
            'markup_na_compra' => $ve['custo'] && $purchase->status === 'received' ? app(\App\Services\Loja\RegrasDaLoja::class)->valor((int) $purchase->business_id, \App\Services\Loja\MarkupNaCompra::REGRA) : null,
            'permissions' => [
                'update' => $user->can('purchase.update') && $ve['custo'],
                'print' => $ve['custo'],
                'receber' => ! $ve['custo'] && $purchase->status !== 'received' && $user->canAny(['purchase.update', 'purchase.update_status']),
                // US-COM-034: conferir a mercadoria, na empresa que ligou a inspeção.
                'conferir' => $purchase->status === 'received' && $user->can('purchase.update')
                    && app(\Modules\Compras\Services\InspecaoDoRecebimento::class)->ativa((int) $purchase->business_id),
                'delete' => $user->can('purchase.delete'),
                'payments' => $user->can('purchase.payments') || $user->can('edit_purchase_payment') || $user->can('delete_purchase_payment'),
                'aprovar_preco' => $user->can('product.update') && $ve['custo'],
                // Onda 5 (Devolução V3.2): devolver ao fornecedor — purchase.update (a permissão da
                // devolução), compra recebida e algum item com saldo (comprado − vendido − ajustado − devolvido).
                'devolver' => $user->can('purchase.update') && $ve['custo'] && $purchase->status === 'received'
                    && collect($purchase->getAttribute('purchase_lines'))->contains(fn ($l) => (float) $l->quantity - (float) $l->quantity_sold - (float) $l->quantity_adjusted - (float) $l->quantity_returned > 0.00001),
            ],
        ]);
    }

    /**
     * Itens da compra cujo produto não existe mais, guardados só como texto pelo importador do
     * Delphi em `itens_historico_texto` (decisão [W] 2026-12-15, 2A · UC-PURSHW-14). Lista vazia
     * quando não há. Tier 0 (ADR 0093): filtrado pelo business_id da compra.
     * O subtotal é quantidade × valor unitário, como o Delphi gravou; sem valor unitário, 0.
     *
     * @return list<array{id:int, codigo:?string, descricao:string, quantidade:float, unidade:?string, valor_unitario:?float, subtotal:float}>
     */
    /**
     * As despesas adicionais da compra (`additional_expense_key_1..4` / `additional_expense_value_1..4`),
     * colunas do sistema base que já entram no total da compra (`public/js/purchase.js`).
     *
     * Com `$soPreenchidas`, devolve só as que têm valor, com nome de exibição (o detalhe). Sem, devolve
     * as 4 posições como estão, para a tela de editar mandá-las de volta: o `update()` zera a posição
     * que não vier no pedido.
     *
     * @return array<int, array{key: ?string, value: float}>|array<int, array{name: string, amount: float}>
     */
    private function despesasAdicionaisDaCompra(Transaction $purchase, bool $soPreenchidas): array
    {
        $despesas = [];
        foreach ([1, 2, 3, 4] as $n) {
            $nome = $purchase->{"additional_expense_key_{$n}"};
            $valor = (float) ($purchase->{"additional_expense_value_{$n}"} ?? 0);

            if (! $soPreenchidas) {
                $despesas[] = ['key' => $nome !== null ? (string) $nome : null, 'value' => $valor];

                continue;
            }
            if (round($valor, 4) != 0.0) {
                $despesas[] = [
                    'name' => trim((string) $nome) !== '' ? (string) $nome : 'Despesa adicional',
                    'amount' => $valor,
                ];
            }
        }

        return $despesas;
    }

    private function itensSoTextoDaCompra(Transaction $purchase): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('itens_historico_texto')) {
            return [];
        }

        return DB::table('itens_historico_texto')
            ->where('business_id', (int) $purchase->business_id)
            ->where('transaction_id', (int) $purchase->id)
            ->orderBy('id')
            ->get(['id', 'codigo_produto', 'descricao', 'quantidade', 'unidade', 'valor_unitario'])
            ->map(fn ($i) => [
                'id' => (int) $i->id,
                'codigo' => $i->codigo_produto !== null ? (string) $i->codigo_produto : null,
                'descricao' => (string) $i->descricao,
                'quantidade' => (float) $i->quantidade,
                'unidade' => $i->unidade !== null ? (string) $i->unidade : null,
                'valor_unitario' => $i->valor_unitario !== null ? (float) $i->valor_unitario : null,
                'subtotal' => round((float) $i->quantidade * (float) ($i->valor_unitario ?? 0), 4),
            ])
            ->values()
            ->all();
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (! auth()->user()->can('purchase.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        //Check if subscribed or not
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\PurchaseController::class, 'index']));
        }

        // Consignado do fornecedor: editar aqui recalcularia o total e criaria a dívida que ele não tem.
        $trava = \App\Services\Loja\ConsignadoDoFornecedor::trava(Transaction::where('business_id', $business_id)->find($id));
        if ($trava !== null) {
            return back()->with('status', ['success' => 0, 'msg' => $trava]); // @phpstan-ignore return.type
        }

        //Check if the transaction can be edited or not.
        $edit_days = request()->session()->get('business.transaction_edit_days');
        if (! $this->transactionUtil->canBeEdited($id, $edit_days)) {
            return back()
                ->with('status', ['success' => 0,
                    'msg' => __('messages.transaction_edit_not_allowed', ['days' => $edit_days]), ]);
        }

        //Check if return exist then not allowed
        if ($this->transactionUtil->isReturnExist($id)) {
            return back()->with('status', ['success' => 0,
                'msg' => __('lang_v1.return_exist'), ]);
        }

        $business = Business::find($business_id);

        $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

        $taxes = TaxRate::where('business_id', $business_id)
                            ->ExcludeForTaxGroup()
                            ->get();
        $purchase = Transaction::where('business_id', $business_id)
                    ->where('id', $id)
                    ->with(
                        'contact',
                        'purchase_lines',
                        'purchase_lines.product',
                        'purchase_lines.product.unit',
                        'purchase_lines.product.second_unit',
                        //'purchase_lines.product.unit.sub_units',
                        'purchase_lines.variations',
                        'purchase_lines.variations.product_variation',
                        'location',
                        'purchase_lines.sub_unit',
                        'purchase_lines.purchase_order_line'
                    )
                    ->first();

        foreach ($purchase->purchase_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_purchase_line = $this->productUtil->changePurchaseLineUnit($value, $business_id);
                $purchase->purchase_lines[$key] = $formated_purchase_line;
            }
        }

        $orderStatuses = $this->productUtil->orderStatuses();

        $business_locations = BusinessLocation::forDropdown($business_id);

        $default_purchase_status = null;
        if (request()->session()->get('business.enable_purchase_status') != 1) {
            $default_purchase_status = 'received';
        }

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

        $business_details = $this->businessUtil->getDetails($business_id);
        $shortcuts = json_decode($business_details->keyboard_shortcuts, true);

        $common_settings = ! empty(session('business.common_settings')) ? session('business.common_settings') : [];

        $purchase_orders = null;
        if (! empty($common_settings['enable_purchase_order'])) {
            $purchase_orders = Transaction::where('business_id', $business_id)
                                        ->where('type', 'purchase_order')
                                        ->where('contact_id', $purchase->contact_id)
                                        ->where(function ($q) use ($purchase) {
                                            $q->where('status', '!=', 'completed');

                                            if (! empty($purchase->purchase_order_ids)) {
                                                $q->orWhereIn('id', $purchase->purchase_order_ids);
                                            }
                                        })
                                        ->pluck('ref_no', 'id');
        }

        // MWART Wave2 B5 — dual path opt-in Inertia via ?v=2 (ADR 0104).
        if (request()->header('X-Inertia') || request()->query('v') === '2') {
            return $this->editInertia(
                $business_id,
                $purchase,
                $business_locations,
                $taxes,
                $orderStatuses,
                $currency_details
            );
        }

        return view('purchase.edit')
            ->with(compact(
                'taxes',
                'purchase',
                'orderStatuses',
                'business_locations',
                'business',
                'currency_details',
                'default_purchase_status',
                'customer_groups',
                'types',
                'shortcuts',
                'purchase_orders',
                'common_settings'
            ));
    }

    /**
     * MWART Wave2 B5 — Inertia path para /purchases/{id}/edit.
     *
     * Tier 0 IRREVOGÁVEL: $business_id chega de edit() já validado em sessão.
     * $purchase já vem com where('business_id') aplicado, garantindo isolamento.
     */
    private function editInertia(
        int $business_id,
        $purchase,
        $business_locations,
        $taxes,
        array $orderStatuses,
        $currency_details
    ) {
        $user = auth()->user();
        // US-COM-037: a tela mostra e devolve na unidade em que o item foi comprado e na moeda da compra; quem multiplica
        // é o update(). O edit() já converteu a linha para a unidade dela.
        $cambio = \App\Services\Compras\EdicaoDaCompra::cambio($purchase);
        $naMoeda = fn ($valor): float => (float) ($valor ?? 0) / $cambio;

        $purchaseLines = $purchase->purchase_lines->map(function ($line) use ($business_id, $naMoeda) {
            $product = $line->product;
            $unidade = \App\Services\Compras\EdicaoDaCompra::unidade($line, $business_id);

            return [
                'id' => $line->id,
                'product_name' => $product?->name ?? '',
                'product_id' => $line->product_id,
                'variation_id' => $line->variation_id,
                'product_unit_id' => $product?->unit_id,
                'sub_unit_id' => $unidade?->id,
                'unit_name' => $unidade->short_name ?? $product?->unit?->short_name ?? 'un',
                'quantity' => (float) $line->quantity,
                'pp_without_discount' => $naMoeda($line->pp_without_discount),
                'discount_percent' => (float) ($line->discount_percent ?? 0),
                'item_tax' => $naMoeda($line->item_tax),
                'tax_id' => $line->tax_id,
                'purchase_price' => $naMoeda($line->purchase_price),
                'purchase_price_inc_tax' => $naMoeda($line->purchase_price_inc_tax),
            ];
        })->values();

        return Inertia::render('Purchase/Edit', [
            'versao' => \App\Support\MesmaVersao::doLancamento($business_id, (int) $purchase->id), // UC-PUREDT-20
            // Compra em parcelas (null com a chave `parcelas_na_compra` desligada).
            'parcelas_compra' => app(\App\Services\Loja\ParcelasDaCompra::class)->props((int) $business_id, (int) $purchase->id),
            'purchase' => [
                'id' => $purchase->id,
                'ref_no' => $purchase->ref_no ?? '',
                'status' => $purchase->status,
                'contact_id' => $purchase->contact_id,
                // Como na busca: cadastro só com a razão social aparece por ela (UC-PUREDT-21).
                'contact_name' => trim((string) $purchase->contact?->name) ?: trim((string) $purchase->contact?->supplier_business_name),
                // A data vem do banco como texto: `optional(...)->format()` devolvia nulo e o campo abria vazio.
                'transaction_date' => (string) $purchase->getRawOriginal('transaction_date'),
                'location_id' => $purchase->location_id,
                'discount_type' => $purchase->discount_type ?? 'fixed',
                'discount_amount' => $purchase->discount_type === 'percentage' ? (float) $purchase->discount_amount : $naMoeda($purchase->discount_amount),
                'tax_id' => $purchase->tax_id,
                'tax_amount' => $naMoeda($purchase->tax_amount),
                'shipping_charges' => $naMoeda($purchase->shipping_charges),
                // As 4 posições, sempre: a tela devolve cada uma no salvar, senão o update() as zera
                // (UC-PUREDT-09).
                'additional_expenses' => array_map(
                    fn (array $d): array => ['value' => $naMoeda($d['value'] ?? 0)] + $d,
                    $this->despesasAdicionaisDaCompra($purchase, false)
                ),
                'additional_notes' => $purchase->additional_notes,
                'exchange_rate' => $cambio,
                'total_before_tax' => $naMoeda($purchase->total_before_tax),
                'final_total' => $naMoeda($purchase->final_total),
                'purchase_lines' => $purchaseLines,
            ],
            'business_locations' => $business_locations,
            'taxes' => $taxes->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'amount' => (float) $t->amount,
            ])->values(),
            'order_statuses' => $orderStatuses,
            'currency' => [
                'symbol' => $currency_details->symbol ?? 'R$',
                'code' => $currency_details->code ?? 'BRL',
                'thousand_separator' => $currency_details->thousand_separator ?? '.',
                'decimal_separator' => $currency_details->decimal_separator ?? ',',
                'decimal' => $currency_details->decimal ?? 2,
            ],
            'permissions' => [
                // UI-only: decide apenas o `readonly` do campo na tela. store()/update() NÃO
                // re-checam esta permissão — o preço postado é aceito de qualquer forma.
                // Barrar de verdade exige gate no servidor (decisão de desenho separada, US-GOV-059).
                'edit_price' => $user->can('edit_purchase_price'),
                'view_purchase_price' => $user->can('view_purchase_price'),
                'create_supplier' => $user->can('supplier.create'),
            ],
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        if (! auth()->user()->can('purchase.update')) {
            abort(403, 'Unauthorized action.');
        }

        // UC-PUREDT-20: outra pessoa editou esta compra com a tela aberta.
        \App\Support\MesmaVersao::conferirLancamento($request, (int) $request->session()->get('user.business_id'), (int) $id);

        // Tier 0 (ADR 0093) — mesmo gate do store(): variação forjada de outro negócio, e
        // `purchase_line_id` de linha que não é desta compra (createOrUpdatePurchaseLines faz
        // PurchaseLine::findOrFail sem escopo). Fora do try pra o 422 não virar mensagem crua.
        $this->assertPurchaseVariationsOwnership($request);
        $this->assertPurchaseLinesBelongTo($request, (int) $id);
        $this->assertPurchaseOrderRefsBelongTo($request); // US-COM-029
        $this->assertPurchaseOrdersAprovados($request); // US-COM-032
        // UC-VLOJ-22: a edição não troca a loja da compra; o que vale é a loja dela.
        $empresa = (int) $request->session()->get('user.business_id');
        $trava = \App\Services\Loja\ConsignadoDoFornecedor::trava(Transaction::where('business_id', $empresa)->find($id));
        abort_if($trava !== null, 422, (string) $trava);

        $business_id = (int) request()->session()->get('user.business_id');
        // Só compra desta empresa (US-ESTOQUE-006): sem o tipo, o id de uma venda entrava aqui e a venda era
        // regravada como compra. Fora do try: outra empresa ou outro tipo é 404.
        $atual = Transaction::where('business_id', $business_id)->where('type', 'purchase')->findOrFail($id);
        // US-COM-037: o que a tela não mandou fica como está gravado (unidade, câmbio, lote, validade, pedido, campos próprios).
        $request->merge(app(\App\Services\Compras\EdicaoDaCompra::class)->completar($atual, $request->all()));
        $porta = app(PortaDoMovimento::class);
        // US-COM-003: o total desta compra é o da nota; editar com item sem produto tiraria o valor dele da conta.
        if ($atual->getAttribute('chave_entrada') && app(\Modules\Compras\Services\PreencherCompraPelaNota::class)->itensPendentesDaCompra($business_id, (int) $atual->id) > 0) {
            $porta->recusar('purchases', 'Há item da nota sem produto nesta compra. Ligue o item em Nova compra, Pela nota do fornecedor, e edite depois.');
        }
        $porta->filial($business_id, $atual->location_id);
        $this->semDespesaNoCusto($business_id, (int) $atual->id);
        if ($request->has('contact_id')) { // sem o campo, a edição mantém o fornecedor gravado
            $porta->contato($business_id, $request->input('contact_id'));
        }
        $porta->situacao($request->input('status'), $this->productUtil->orderStatuses());
        $porta->itens($business_id, $request->input('purchases'), 'purchases', self::CUSTOS_DO_ITEM);
        $porta->totalDaCompra($request->all());
        $this->assertNaoFicaAbaixoDoDevolvido($atual, $request);
        $this->assertNaoPassaDoPedido($business_id, $request);

        try {
            //Validate document size
            $request->validate([
                'document' => 'file|max:'.(config('constants.document_size_limit') / 1000),
            ]);

            $transaction = Transaction::where('business_id', $business_id)
                                ->where('type', 'purchase')
                                ->where('id', $id)
                                ->firstOrFail();
            $before_status = $transaction->status;
            $enable_product_editing = $request->session()->get('business.enable_editing_product_from_purchase');
            $custoDaRegra = $this->custoDoRecebimento($business_id); // US-COM-026
            $enable_product_editing = $custoDaRegra ? 0 : $enable_product_editing;

            $transaction_before = $transaction->replicate();

            $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

            $update_data = $request->only(['ref_no', 'status', 'contact_id',
                'transaction_date', 'total_before_tax',
                'discount_type', 'discount_amount', 'tax_id',
                'tax_amount', 'shipping_details',
                'shipping_charges', 'final_total',
                'additional_notes', 'exchange_rate', 'pay_term_number', 'pay_term_type', 'purchase_order_ids', ]);

            $exchange_rate = $update_data['exchange_rate'];

            //Reverse exchage rate and save
            //$update_data['exchange_rate'] = number_format(1 / $update_data['exchange_rate'], 2);

            $update_data['transaction_date'] = $this->productUtil->comOsSegundos(
                $this->productUtil->uf_datetime_input($update_data['transaction_date']), $transaction->getRawOriginal('transaction_date'));

            //unformat input values
            $update_data['total_before_tax'] = $this->productUtil->num_uf($update_data['total_before_tax'], $currency_details) * $exchange_rate;

            // If discount type is fixed them multiply by exchange rate, else don't
            if ($update_data['discount_type'] == 'fixed') {
                $update_data['discount_amount'] = $this->productUtil->num_uf($update_data['discount_amount'], $currency_details) * $exchange_rate;
            } elseif ($update_data['discount_type'] == 'percentage') {
                $update_data['discount_amount'] = $this->productUtil->num_uf($update_data['discount_amount'], $currency_details);
            } else {
                $update_data['discount_amount'] = 0;
            }

            $update_data['tax_amount'] = $this->productUtil->num_uf($update_data['tax_amount'], $currency_details) * $exchange_rate;
            $update_data['shipping_charges'] = $this->productUtil->num_uf($update_data['shipping_charges'], $currency_details) * $exchange_rate;
            $update_data['final_total'] = $this->productUtil->num_uf($update_data['final_total'], $currency_details) * $exchange_rate;
            //unformat input values ends

            $update_data['custom_field_1'] = $request->input('custom_field_1', null);
            $update_data['custom_field_2'] = $request->input('custom_field_2', null);
            $update_data['custom_field_3'] = $request->input('custom_field_3', null);
            $update_data['custom_field_4'] = $request->input('custom_field_4', null);

            $update_data['shipping_custom_field_1'] = $request->input('shipping_custom_field_1', null);
            $update_data['shipping_custom_field_2'] = $request->input('shipping_custom_field_2', null);
            $update_data['shipping_custom_field_3'] = $request->input('shipping_custom_field_3', null);
            $update_data['shipping_custom_field_4'] = $request->input('shipping_custom_field_4', null);
            $update_data['shipping_custom_field_5'] = $request->input('shipping_custom_field_5', null);

            //upload document
            $document_name = $this->transactionUtil->uploadFile($request, 'document', 'documents');
            if (! empty($document_name)) {
                $update_data['document'] = $document_name;
            }

            $purchase_order_ids = $transaction->purchase_order_ids ?? [];

            $update_data['additional_expense_key_1'] = $request->input('additional_expense_key_1');
            $update_data['additional_expense_key_2'] = $request->input('additional_expense_key_2');
            $update_data['additional_expense_key_3'] = $request->input('additional_expense_key_3');
            $update_data['additional_expense_key_4'] = $request->input('additional_expense_key_4');

            $update_data['additional_expense_value_1'] = $request->input('additional_expense_value_1') != '' ? $this->productUtil->num_uf($request->input('additional_expense_value_1'), $currency_details) * $exchange_rate : 0;
            $update_data['additional_expense_value_2'] = $request->input('additional_expense_value_2') != '' ? $this->productUtil->num_uf($request->input('additional_expense_value_2'), $currency_details) * $exchange_rate : 0;
            $update_data['additional_expense_value_3'] = $request->input('additional_expense_value_3') != '' ? $this->productUtil->num_uf($request->input('additional_expense_value_3'), $currency_details) * $exchange_rate : 0;
            $update_data['additional_expense_value_4'] = $request->input('additional_expense_value_4') != '' ? $this->productUtil->num_uf($request->input('additional_expense_value_4'), $currency_details) * $exchange_rate : 0;

            DB::beginTransaction();

            //update transaction
            $transaction->update($update_data);

            //Update transaction payment status
            $payment_status = $this->transactionUtil->updatePaymentStatus($transaction->id);
            $transaction->payment_status = $payment_status;
            // Parcelas da compra: sem parcela paga, refaz; com parcela paga, recusa mudar (chave `parcelas_na_compra`).
            app(\App\Services\Loja\ParcelasDaCompra::class)->naEdicao($transaction, $request->has('parcelas_compra'), $request->input('parcelas_compra'));

            $purchases = app(\Modules\Compras\Services\PreencherCompraPelaNota::class)->itensDaEdicao($business_id, $transaction, (array) $request->input('purchases')); // UC-PUREDT-22

            $delete_purchase_lines = $this->productUtil->createOrUpdatePurchaseLines($transaction, $purchases, $currency_details, $enable_product_editing, $before_status);
            if ($before_status !== 'received') {
                $custoDaRegra?->aoReceber($transaction);
            }

            //Update mapping of purchase & Sell.
            $this->transactionUtil->adjustMappingPurchaseSellAfterEditingPurchase($before_status, $transaction, $delete_purchase_lines);

            //Adjust stock over selling if found
            $this->productUtil->adjustStockOverSelling($transaction);

            $new_purchase_order_ids = $transaction->purchase_order_ids ?? [];
            $purchase_order_ids = array_merge($purchase_order_ids, $new_purchase_order_ids);
            if (! empty($purchase_order_ids)) {
                $this->transactionUtil->updatePurchaseOrderStatus($purchase_order_ids);
            }

            $this->transactionUtil->activityLog($transaction, 'edited', $transaction_before);

            PurchaseCreatedOrModified::dispatch($transaction);

            DB::commit();

            $output = ['success' => 1,
                'msg' => __('purchase.purchase_update_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => $e->getMessage(),
            ];
            $erros = $e instanceof \App\Services\Sells\PlanoDeParcelasInvalido ? ['parcelas_compra' => $e->getMessage()] : [];

            return back()->withErrors($erros)->with('status', $output);
        }

        return redirect('purchases')->with('status', $output);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        return $this->respostaDaExclusao($this->excluir($id), 'purchases', (int) $id);
    }

    /**
     * @param  int|string  $id
     * @return array<string, mixed>
     */
    private function excluir($id)
    {
        if (! auth()->user()->can('purchase.delete')) {
            abort(403, 'Unauthorized action.');
        }

        // Só compra desta empresa e de filial do usuário (US-ESTOQUE-006). A busca era só pelo id: o número de
        // uma venda caía no ramo "não recebida" e a venda era apagada. Fora do try: o catch responderia 200.
        $business_id = (int) request()->session()->get('user.business_id');
        $compra = Transaction::where('business_id', $business_id)->where('type', 'purchase')->findOrFail($id);
        app(PortaDoMovimento::class)->filial($business_id, $compra->location_id);
        $this->semDespesaNoCusto($business_id, (int) $compra->id);
        if (app(RegrasDeSuprimentos::class)->ligada($business_id, 'compra_paga_nao_exclui')
            && \App\TransactionPayment::where('transaction_id', $compra->id)->whereNull('parent_id')->exists()) {
            return ['success' => false, 'msg' => 'Esta compra tem pagamento lançado. Exclua o pagamento antes de excluir a compra.'];
        }

        try {
            if (request()->ajax()) {

                //Check if return exist then not allowed
                if ($this->transactionUtil->isReturnExist($id)) {
                    $output = [
                        'success' => false,
                        'msg' => __('lang_v1.return_exist'),
                    ];

                    return $output;
                }

                $transaction = Transaction::where('id', $id)
                                ->where('business_id', $business_id)
                                ->where('type', 'purchase')
                                ->with(['purchase_lines'])
                                ->firstOrFail();

                // Consignado que já vendeu, devolveu ou foi acertado não some por aqui.
                $trava = \App\Services\Loja\ConsignadoDoFornecedor::trava($transaction, true);
                if ($trava !== null) {
                    return ['success' => false, 'msg' => $trava];
                }

                //Check if lot numbers from the purchase is selected in sale
                if (request()->session()->get('business.enable_lot_number') == 1 && $this->transactionUtil->isLotUsed($transaction)) {
                    $output = [
                        'success' => false,
                        'msg' => __('lang_v1.lot_numbers_are_used_in_sale'),
                    ];

                    return $output;
                }

                $delete_purchase_lines = $transaction->purchase_lines;
                DB::beginTransaction();

                $log_properities = [
                    'id' => $transaction->id,
                    'ref_no' => $transaction->ref_no,
                ];
                $this->transactionUtil->activityLog($transaction, 'purchase_deleted', $log_properities);
                \App\Services\Acesso\LancamentosApagados::guardar($transaction); // UC-SEGU-37

                // A compra que atendia um pedido devolve a quantidade a ele: o pedido volta a esperar a mercadoria.
                foreach ($delete_purchase_lines as $purchase_line) {
                    $this->productUtil->updatePurchaseOrderLine($purchase_line->purchase_order_line_id, 0, (float) $purchase_line->quantity);
                }
                $this->transactionUtil->updatePurchaseOrderStatus($transaction->purchase_order_ids ?? []);

                $transaction_status = $transaction->status;
                if ($transaction_status != 'received') {
                    $transaction->delete();
                } else {
                    //Delete purchase lines first
                    $delete_purchase_line_ids = [];
                    foreach ($delete_purchase_lines as $purchase_line) {
                        $delete_purchase_line_ids[] = $purchase_line->id;
                        $this->productUtil->decreaseProductQuantity(
                            $purchase_line->product_id,
                            $purchase_line->variation_id,
                            $transaction->location_id,
                            $purchase_line->quantity
                        );
                    }
                    PurchaseLine::where('transaction_id', $transaction->id)
                                ->whereIn('id', $delete_purchase_line_ids)
                                ->delete();

                    //Update mapping of purchase & Sell.
                    $this->transactionUtil->adjustMappingPurchaseSellAfterEditingPurchase($transaction_status, $transaction, $delete_purchase_lines);
                }

                //Delete Transaction
                $transaction->delete();

                //Delete account transactions
                AccountTransaction::where('transaction_id', $id)->delete();

                PurchaseCreatedOrModified::dispatch($transaction, true);

                DB::commit();

                $output = ['success' => true,
                    'msg' => __('lang_v1.purchase_delete_success'),
                ];
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => $e->getMessage(),
            ];
        }

        return $output;
    }

    /**
     * Retrieves supliers list.
     *
     * @return \Illuminate\Http\Response
     */
    public function getSuppliers()
    {
        if (request()->ajax()) {
            $term = request()->q;
            if (empty($term)) {
                return json_encode([]);
            }

            $business_id = request()->session()->get('user.business_id');
            $user_id = request()->session()->get('user.id');

            $query = Contact::where('business_id', $business_id)
                            ->active();

            $suppliers = $query->where(function ($query) use ($term) {
                $query->where('name', 'like', '%'.$term.'%')
                                ->orWhere('supplier_business_name', 'like', '%'.$term.'%')
                                ->orWhere('contacts.contact_id', 'like', '%'.$term.'%');
            })
                        ->select(
                            'contacts.id',
                            DB::raw('IF(name="", supplier_business_name, name) as text'),
                            'supplier_business_name as business_name',
                            'contacts.mobile',
                            'contacts.address_line_1',
                            'contacts.address_line_2',
                            'contacts.city',
                            'contacts.state',
                            'contacts.country',
                            'contacts.zip_code',
                            'contacts.contact_id',
                            'contacts.pay_term_type',
                            'contacts.pay_term_number',
                            'contacts.balance'
                        )
                        ->onlySuppliers()
                        ->get();

            return json_encode($suppliers);
        }
    }

    /**
     * Retrieves products list.
     *
     * @return \Illuminate\Http\Response
     */
    public function getProducts()
    {
        if (request()->ajax()) {
            $term = request()->term;

            $check_enable_stock = true;
            if (isset(request()->check_enable_stock)) {
                $check_enable_stock = filter_var(request()->check_enable_stock, FILTER_VALIDATE_BOOLEAN);
            }

            $only_variations = false;
            if (isset(request()->only_variations)) {
                $only_variations = filter_var(request()->only_variations, FILTER_VALIDATE_BOOLEAN);
            }

            if (empty($term)) {
                return json_encode([]);
            }

            $business_id = request()->session()->get('user.business_id');
            $q = Product::leftJoin(
                'variations',
                'products.id',
                '=',
                'variations.product_id'
            )
                ->where(function ($query) use ($term) {
                    $query->where('products.name', 'like', '%'.$term.'%');
                    $query->orWhere('sku', 'like', '%'.$term.'%');
                    $query->orWhere('sub_sku', 'like', '%'.$term.'%');
                    $query->orWhere('variations.ean', 'like', '%'.$term.'%');
                })
                ->active()
                ->where('business_id', $business_id)
                ->whereNull('variations.deleted_at')
                ->select(
                    'products.id as product_id',
                    'products.name',
                    'products.type',
                    // 'products.sku as sku',
                    'variations.id as variation_id',
                    'variations.name as variation',
                    'variations.sub_sku as sub_sku'
                )
                ->groupBy('variation_id');

            if ($check_enable_stock) {
                $q->where('enable_stock', 1);
            }
            if (! empty(request()->location_id)) {
                $q->ForLocation(request()->location_id);
            }
            $products = $q->get();

            $products_array = [];
            foreach ($products as $product) {
                $products_array[$product->product_id]['name'] = $product->name;
                $products_array[$product->product_id]['sku'] = $product->sub_sku;
                $products_array[$product->product_id]['type'] = $product->type;
                $products_array[$product->product_id]['variations'][]
                = [
                    'variation_id' => $product->variation_id,
                    'variation_name' => $product->variation,
                    'sub_sku' => $product->sub_sku,
                ];
            }

            $result = [];
            $i = 1;
            $no_of_records = $products->count();
            if (! empty($products_array)) {
                foreach ($products_array as $key => $value) {
                    if ($no_of_records > 1 && $value['type'] != 'single' && ! $only_variations) {
                        $result[] = ['id' => $i,
                            'text' => $value['name'].' - '.$value['sku'],
                            'variation_id' => 0,
                            'product_id' => $key,
                        ];
                    }
                    $name = $value['name'];
                    foreach ($value['variations'] as $variation) {
                        $text = $name;
                        if ($value['type'] == 'variable') {
                            $text = $text.' ('.$variation['variation_name'].')';
                        }
                        $i++;
                        $result[] = ['id' => $i,
                            'text' => $text.' - '.$variation['sub_sku'],
                            'product_id' => $key,
                            'variation_id' => $variation['variation_id'],
                        ];
                    }
                    $i++;
                }
            }

            return json_encode($result);
        }
    }

    /**
     * Tier 0 (ADR 0093) — garante que toda linha de compra referencia uma variation
     * de produto do business_id da sessão. Defesa contra payload forjado cross-tenant
     * (store() é compartilhado Blade legacy + Inertia + modo grade). No-op pro fluxo
     * manual MVP1 (variation_id null → nada a validar).
     */
    /**
     * As linhas enviadas com `purchase_line_id` têm de pertencer a ESTA compra, e a compra ao
     * negócio da sessão. Sem isso o update() alteraria quantidade/custo de linha alheia.
     */
    private function assertPurchaseLinesBelongTo(Request $request, int $transaction_id): void
    {
        $line_ids = collect($request->input('purchases', []))
            ->pluck('purchase_line_id')
            ->filter(fn ($id) => ! empty($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($line_ids->isEmpty()) {
            return;
        }

        $valid_count = PurchaseLine::query()
            ->join('transactions', 'transactions.id', '=', 'purchase_lines.transaction_id')
            ->whereIn('purchase_lines.id', $line_ids->all())
            ->where('purchase_lines.transaction_id', $transaction_id)
            ->where('transactions.business_id', $request->session()->get('user.business_id'))
            ->count();

        abort_if($valid_count !== $line_ids->count(), 422, 'Linha de compra inválida para esta compra.');
    }

    /**
     * US-COM-029 (Tier 0, ADR 0093) — compra feita a partir de pedido de compra.
     *
     * `purchase_order_ids` e `purchases.*.purchase_order_line_id` chegam crus do formulário e
     * descem para `ProductUtil::updatePurchaseOrderLine` (PurchaseLine::find) e
     * `TransactionUtil::updatePurchaseOrderStatus` (Transaction::find), que não filtram por
     * empresa: um id forjado somava quantidade recebida e trocava o status de pedido de OUTRA
     * empresa. O pedido tem de ser `purchase_order` desta empresa; a linha, de um pedido desta
     * empresa. Não exige a linha dentro de `purchase_order_ids` porque a edição pode tirar um
     * pedido da lista e manter a linha já vinculada.
     */
    private function assertPurchaseOrderRefsBelongTo(Request $request): void
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $toIds = fn ($ids) => collect($ids)->filter(fn ($id) => ! empty($id))
            ->map(fn ($id) => (int) $id)->unique()->values();

        $po_ids = $toIds((array) $request->input('purchase_order_ids', []));
        if ($po_ids->isNotEmpty()) {
            $valid = Transaction::where('business_id', $business_id)
                ->where('type', 'purchase_order')
                ->whereIn('id', $po_ids->all())
                ->count();
            abort_if($valid !== $po_ids->count(), 422, 'Pedido de compra inválido para este negócio.');
        }

        $line_ids = $toIds(collect($request->input('purchases', []))->pluck('purchase_order_line_id'));
        if ($line_ids->isNotEmpty()) {
            $valid = PurchaseLine::query()
                ->join('transactions', 'transactions.id', '=', 'purchase_lines.transaction_id')
                ->whereIn('purchase_lines.id', $line_ids->all())
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', 'purchase_order')
                ->count();
            abort_if($valid !== $line_ids->count(), 422, 'Linha de pedido de compra inválida para este negócio.');
        }
    }

    /**
     * US-COM-032 — pedido de compra que passou da alçada só vira compra recebida depois de aprovado.
     * Pendente ou recusado = 422 antes de qualquer escrita. Sem o módulo Compras, não há alçada.
     */
    private function assertPurchaseOrdersAprovados(Request $request): void
    {
        $ids = array_filter(array_map('intval', (array) $request->input('purchase_order_ids', [])));
        if ($ids === [] || ! class_exists(\Modules\Compras\Services\AlcadaDoPedido::class)) {
            return;
        }
        $bloqueados = app(\Modules\Compras\Services\AlcadaDoPedido::class)
            ->bloqueiaRecebimento((int) $request->session()->get('user.business_id'), $ids);
        abort_if($bloqueados !== [], 422, 'Há pedido de compra aguardando aprovação da alçada (ou recusado).');
    }

    /** US-ESTOQUE-012: compra com frete ou despesa somada no custo não muda nem sai sem desfazer a despesa antes. */
    private function semDespesaNoCusto(int $businessId, int $compraId): void
    {
        try {
            app(\App\Services\Suprimentos\DespesaNoCusto::class)->exigirSemDespesa($businessId, $compraId);
        } catch (\DomainException $e) {
            app(PortaDoMovimento::class)->recusar('purchases', $e->getMessage());
        }
    }

    /**
     * Regra `receber_ate_o_pedido` (desligada por padrão): o recebido de cada linha do pedido, somando esta compra e
     * tirando o que ela mesma já tinha, não passa do pedido mais a tolerância em % (UC-EST-41).
     */
    private function assertNaoPassaDoPedido(int $businessId, Request $request): void
    {
        $tolerancia = app(RegrasDeSuprimentos::class)->valor($businessId, 'receber_ate_o_pedido');
        if ($tolerancia === null) {
            return;
        }
        $porta = app(PortaDoMovimento::class);
        $unidades = \App\Unit::where('business_id', $businessId)->pluck('base_unit_multiplier', 'id');
        $chegando = [];
        foreach ((array) $request->input('purchases', []) as $item) {
            $doPedido = (int) ($item['purchase_order_line_id'] ?? 0);
            if ($doPedido > 0) {
                $fator = (float) ($unidades[(int) ($item['sub_unit_id'] ?? 0)] ?? 1) ?: 1.0;
                $jaTinha = (float) PurchaseLine::whereKey((int) ($item['purchase_line_id'] ?? 0))->where('purchase_order_line_id', $doPedido)->value('quantity');
                $chegando[$doPedido] = ($chegando[$doPedido] ?? 0.0) + $porta->numero($item['quantity'] ?? null) * $fator - $jaTinha;
            }
        }
        $legivel = fn (float $n): string => rtrim(rtrim(number_format($n, 4, ',', '.'), '0'), ',');
        foreach (PurchaseLine::whereIn('id', array_keys($chegando))->get() as $linha) {
            $limite = (float) $linha->quantity * (1 + (is_int($tolerancia) ? $tolerancia : 0) / 100);
            $falta = $limite - (float) $linha->po_quantity_purchased;
            if ($chegando[(int) $linha->id] > $falta + 0.00005) {
                $porta->recusar('purchases', 'A quantidade passa do pedido: ainda cabem '.$legivel(max(0.0, $falta)).' de um dos itens.');
            }
        }
    }

    /** A linha que já teve devolução ao fornecedor não pode ficar menor que o devolvido, nem sair da compra. */
    private function assertNaoFicaAbaixoDoDevolvido(Transaction $compra, Request $request): void
    {
        $porta = app(PortaDoMovimento::class);
        $unidades = \App\Unit::where('business_id', $compra->business_id)->pluck('base_unit_multiplier', 'id');
        $novas = [];
        foreach ((array) $request->input('purchases', []) as $item) {
            $fator = (float) ($unidades[(int) ($item['sub_unit_id'] ?? 0)] ?? 1) ?: 1.0;
            $novas[(int) ($item['purchase_line_id'] ?? 0)] = $porta->numero($item['quantity'] ?? null) * $fator;
        }
        foreach (PurchaseLine::where('transaction_id', $compra->id)->where('quantity_returned', '>', 0)->get() as $linha) {
            $devolvido = (float) $linha->quantity_returned;
            if (($novas[(int) $linha->id] ?? 0.0) < $devolvido - 0.00005) {
                $porta->recusar('purchases', 'Um item desta compra já teve '.rtrim(rtrim(number_format($devolvido, 4, ',', '.'), '0'), ',').' devolvido ao fornecedor. A quantidade não pode ficar abaixo disso.');
            }
        }
    }

    private function assertPurchaseVariationsOwnership(Request $request): void
    {
        $business_id = $request->session()->get('user.business_id');

        $variation_ids = collect($request->input('purchases', []))
            ->pluck('variation_id')
            ->filter(fn ($id) => ! empty($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($variation_ids->isEmpty()) {
            return;
        }

        // JOIN direto em products (1:1) em vez de whereHas('product') — o larastan não
        // reconhece relations belongsTo em App\Variation (relationExistence), então evitamos.
        $valid_count = Variation::query()
            ->join('products', 'products.id', '=', 'variations.product_id')
            ->whereIn('variations.id', $variation_ids->all())
            ->where('products.business_id', $business_id)
            ->count();

        abort_if(
            $valid_count !== $variation_ids->count(),
            422,
            'Variação de produto inválida para este negócio.'
        );
    }

    /**
     * MWART US-COM-005 — Layout da grade tam×cor pra um produto variável.
     *
     * Multi-tenant Tier 0 IRREVOGÁVEL (ADR 0093): o produto é resolvido com scope
     * business_id da sessão (firstOrFail → 404 cross-tenant). UltimatePOS guarda
     * variação em 1 eixo (variation.name = 1 valor); este endpoint AUTO-DETECTA 2D
     * (nomes compostos parseáveis tipo "P/Preto") e cai pra grade de 1 eixo quando
     * não dá. NUNCA fallback silencioso — loga o modo detectado (AP-18).
     *
     * Resposta casa 1:1 com GradeMatrixInputProps (rows/cols = {id,label};
     * cellVariationMap keyed `${rowId}__${colId}` igual ao cellKey do componente).
     */
    /**
     * US-COM-013 — pedidos de compra abertos do fornecedor, com o que falta receber por linha.
     * A tela de compra usa para receber o pedido em partes (decisão coordenação 2026-10-26).
     * Tier 0: o serviço filtra pela empresa da sessão; fornecedor de outra empresa = lista vazia.
     */
    public function pedidosAbertos(Request $request)
    {
        if (! auth()->user()->can('purchase.create')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'contact_id' => 'required|integer',
            'location_id' => 'nullable|integer',
        ]);

        $pedidos = app(\App\Services\Purchase\PedidosAbertosDoFornecedor::class)->listar(
            (int) $request->session()->get('user.business_id'),
            (int) $request->input('contact_id'),
            $request->filled('location_id') ? (int) $request->input('location_id') : null,
        );

        return response()->json(['pedidos' => $pedidos]);
    }

    public function gradeMatrix(Request $request)
    {
        if (! auth()->user()->can('purchase.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $product_id = (int) $request->input('product_id');

        // Tier 0: produto precisa ser do business da sessão (cross-tenant → 404).
        $product = Product::where('business_id', $business_id)
            ->where('id', $product_id)
            ->firstOrFail();

        // Sem eager-load da relation product_variation — só usamos id + name aqui
        // (evita 3ª ocorrência do ignore larastan.relationExistence no baseline).
        $variations = Variation::where('product_id', $product->id)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();

        $layout = (new GradeLayoutBuilder())->build(
            (string) $product->type,
            $variations->map(fn ($v) => ['id' => (int) $v->id, 'name' => (string) $v->name])->all()
        );

        \Log::info('purchase.grade_matrix.detect', [
            'business_id' => $business_id,
            'product_id' => $product->id,
            'mode' => $layout['mode'],
            'n_variations' => $variations->count(),
        ]);

        return response()->json(array_merge([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'type' => $product->type,
            'unit_cost' => (float) (optional($variations->first())->default_purchase_price ?? 0),
            // US-ESTOQUE-040: kg por folha de cada papel cadastrado; nulo sem a regra.
            'papel' => app(PapelEmKg::class)->pesos((int) $business_id, $variations->map(fn ($v) => (int) $v->id)->all()) ?: null,
        ], $layout));
    }

    /** O item comprado em kg vira folha aqui, para dali em diante a compra ser uma compra em folhas como outra qualquer. */
    private function papelEmFolhas(int $empresa, Request $request): void
    {
        $itens = $request->input('purchases');
        if (! is_array($itens)) {
            return;
        }
        try {
            $request->merge(['purchases' => app(PapelEmKg::class)->converter($empresa, $itens)]);
        } catch (\DomainException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['purchases' => $e->getMessage()]);
        }
    }

    /**
     * Retrieves products list.
     *
     * @return \Illuminate\Http\Response
     */
    public function getPurchaseEntryRow(Request $request)
    {
        // Tier 0 (ADR 0093): a linha devolve produto, variações, estoque e o último custo de
        // compra. Antes não conferia permissão nem empresa: qualquer usuário logado lia o
        // produto/custo de outra empresa pelo id. Quem chama é a tela de compra e a de pedido.
        $pode = collect(['purchase.create', 'purchase.update', 'purchase_order.create', 'purchase_order.update'])
            ->contains(fn ($perm) => auth()->user()->can($perm));
        if (! $pode) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $product_id = $request->input('product_id');
            $variation_id = $request->input('variation_id');
            $business_id = request()->session()->get('user.business_id');
            $location_id = $request->input('location_id');
            $is_purchase_order = $request->has('is_purchase_order');
            $supplier_id = $request->input('supplier_id');

            $hide_tax = 'hide';
            if ($request->session()->get('business.enable_inline_tax') == 1) {
                $hide_tax = '';
            }

            $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

            if (! empty($product_id)) {
                $row_count = $request->input('row_count');
                $product = Product::where('id', $product_id)
                                    ->where('business_id', $business_id)
                                    ->with(['unit', 'second_unit'])
                                    ->firstOrFail();

                // Local de outra empresa: o estoque (variation_location_details) e o último
                // custo (getLastPurchaseLine) seriam lidos dele.
                if (! empty($location_id)) {
                    abort_unless(
                        BusinessLocation::where('business_id', $business_id)->whereKey($location_id)->exists(),
                        404
                    );
                }

                $sub_units = $this->productUtil->getSubUnits($business_id, $product->unit->id, false, $product_id);

                $query = Variation::where('product_id', $product_id)
                                ->with([
                                    'product_variation',
                                    'variation_location_details' => function ($q) use ($location_id) {
                                        $q->where('location_id', $location_id);
                                    },
                                ]);
                if ($variation_id !== '0') {
                    $query->where('id', $variation_id);
                }

                $variations = $query->get();
                $taxes = TaxRate::where('business_id', $business_id)
                            ->ExcludeForTaxGroup()
                            ->get();

                $last_purchase_line = $this->getLastPurchaseLine($variation_id, $location_id, $supplier_id, (int) $business_id);

                return view('purchase.partials.purchase_entry_row')
                    ->with(compact(
                        'product',
                        'variations',
                        'row_count',
                        'variation_id',
                        'taxes',
                        'currency_details',
                        'hide_tax',
                        'sub_units',
                        'is_purchase_order',
                        'last_purchase_line'
                    ));
            }
        }
    }

    /**
     * Finds last purchase line of a variation for the supplier for a location
     */
    private function getLastPurchaseLine($variation_id, $location_id, $supplier_id = null, ?int $business_id = null)
    {
        $query = PurchaseLine::join('transactions as t', 'purchase_lines.transaction_id',
                        '=', 't.id')
                        ->where('t.business_id', $business_id ?? request()->session()->get('user.business_id'))
                        ->where('t.location_id', $location_id)
                        ->where('t.type', 'purchase')
                        ->where('t.status', 'received')
                        ->where('purchase_lines.variation_id', $variation_id);

        if (! empty($supplier_id)) {
            $query = $query->where('t.contact_id', '=', $supplier_id);
        }
        $purchase_line = $query->orderBy('transaction_date', 'desc')
                            ->select('purchase_lines.*')
                            ->first();

        return $purchase_line;
    }

    public function importPurchaseProducts(Request $request)
    {
        try {
            $file = $request->file('file');

            $parsed_array = Excel::toArray([], $file);
            //Remove header row
            $imported_data = array_splice($parsed_array[0], 1);

            $business_id = $request->session()->get('user.business_id');
            $location_id = $request->input('location_id');
            $row_count = $request->input('row_count');

            $formatted_data = [];
            $row_index = 0;
            $error_msg = '';
            foreach ($imported_data as $key => $value) {
                $row_index = $key + 1;
                $temp_array = [];

                if (! empty($value[0])) {
                    $variation = Variation::where('sub_sku', trim($value[0]))
                                        ->join('products', 'products.id', '=', 'variations.product_id')
                                        ->where('products.business_id', $business_id) 
                                        ->with([
                                            'product_variation',
                                            'variation_location_details' => function ($q) use ($location_id) {
                                                $q->where('location_id', $location_id);
                                            },
                                        ])
                                        ->select('variations.*')
                                        ->first();
                    $temp_array['variation'] = $variation;

                    if (empty($variation)) {
                        $error_msg = __('lang_v1.product_not_found_exception', ['row' => $row_index, 'sku' => $value[0]]);
                        break;
                    }

                    $product = Product::where('id', $variation->product_id)
                                    ->where('business_id', $business_id)
                                    ->with(['unit'])
                                    ->first();

                    if (empty($product)) {
                        $error_msg = __('lang_v1.product_not_found_exception', ['row' => $row_index, 'sku' => $value[0]]);
                        break;
                    }

                    $temp_array['product'] = $product;

                    $sub_units = $this->productUtil->getSubUnits($business_id, $product->unit->id, false, $product->id);

                    $temp_array['sub_units'] = $sub_units;
                } else {
                    $error_msg = __('lang_v1.product_not_found_exception', ['row' => $row_index, 'sku' => $value[0]]);
                    break;
                }

                if (! empty($value[0])) {
                    $temp_array['quantity'] = $value[1];
                } else {
                    $error_msg = __('lang_v1.quantity_required', ['row' => $row_index]);
                    break;
                }

                $temp_array['unit_cost_before_discount'] = ! empty($value[2]) ? $value[2] : $variation->default_purchase_price;
                $temp_array['discount_percent'] = ! empty($value[3]) ? $value[3] : 0;

                $tax_id = null;

                if (! empty($value[4])) {
                    $tax_name = trim($value[4]);
                    $tax = TaxRate::where('business_id', $business_id)
                                ->where('name', 'like', "%{$tax_name}%")
                                ->first();

                    $tax_id = $tax->id ?? $tax_id;
                }

                $temp_array['tax_id'] = $tax_id;
                $temp_array['lot_number'] = ! empty($value[5]) ? $value[5] : null;
                $temp_array['mfg_date'] = ! empty($value[6]) ? $this->productUtil->format_date($value[6]) : null;
                $temp_array['exp_date'] = ! empty($value[7]) ? $this->productUtil->format_date($value[7]) : null;

                $formatted_data[] = $temp_array;
            }

            if (! empty($error_msg)) {
                return [
                    'success' => false,
                    'msg' => $error_msg,
                ];
            }

            $hide_tax = 'hide';
            if ($request->session()->get('business.enable_inline_tax') == 1) {
                $hide_tax = '';
            }

            $taxes = TaxRate::where('business_id', $business_id)
                            ->ExcludeForTaxGroup()
                            ->get();

            $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

            $html = view('purchase.partials.imported_purchase_product_rows')
                        ->with(compact('formatted_data', 'taxes', 'currency_details', 'hide_tax', 'row_count'))->render();

            return [
                'success' => true,
                'msg' => __('lang_v.imported'),
                'html' => $html,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'msg' => $e->getMessage(),
            ];
        }
    }

    public function getPurchaseOrderLines($purchase_order_id)
    {
        // D3: só quem lança ou edita compra puxa as linhas de um pedido para a compra.
        if (! auth()->user()->can('purchase.create') && ! auth()->user()->can('purchase.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $purchase_order = Transaction::where('business_id', $business_id)
                        ->where('type', 'purchase_order')
                        ->with(['purchase_lines', 'purchase_lines.variations',
                            'purchase_lines.product', 'purchase_lines.product.unit', 'purchase_lines.variations.product_variation', ])
                        ->findOrFail($purchase_order_id);

        $taxes = TaxRate::where('business_id', $business_id)
                            ->ExcludeForTaxGroup()
                            ->get();

        $sub_units_array = [];
        foreach ($purchase_order->purchase_lines as $pl) {
            $sub_units_array[$pl->id] = $this->productUtil->getSubUnits($business_id, $pl->product->unit->id, false, $pl->product_id);
        }
        $hide_tax = request()->session()->get('business.enable_inline_tax') == 1 ? '' : 'hide';
        $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);
        $row_count = request()->input('row_count');

        $html = view('purchase.partials.purchase_order_lines')
                ->with(compact(
                    'purchase_order',
                    'taxes',
                    'hide_tax',
                    'currency_details',
                    'row_count',
                    'sub_units_array'
                ))->render();

        return [
            'html' => $html,
            'po' => $purchase_order,
        ];
    }

    /**
     * Checks if ref_number and supplier combination already exists.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function checkRefNumber(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $contact_id = $request->input('contact_id');
        $ref_no = $request->input('ref_no');
        $purchase_id = $request->input('purchase_id');

        $count = 0;
        if (! empty($contact_id) && ! empty($ref_no)) {
            //check in transactions table
            $query = Transaction::where('business_id', $business_id)
                            ->where('ref_no', $ref_no)
                            ->where('contact_id', $contact_id);
            if (! empty($purchase_id)) {
                $query->where('id', '!=', $purchase_id);
            }
            $count = $query->count();
        }
        if ($count == 0) {
            echo 'true';
            exit;
        } else {
            echo 'false';
            exit;
        }
    }

    /**
     * Checks if ref_number and supplier combination already exists.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function printInvoice($id)
    {
        // D3: imprimir é ver a compra; mesma permissão do show().
        if (! auth()->user()->can('purchase.view') && ! auth()->user()->can('view_own_purchase')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = request()->session()->get('user.business_id');
            $taxes = TaxRate::where('business_id', $business_id)
                                ->pluck('name', 'id');
            $purchase = Transaction::where('business_id', $business_id)
                                    ->where('id', $id)
                                    ->with(
                                        'contact',
                                        'purchase_lines',
                                        'purchase_lines.product',
                                        'purchase_lines.variations',
                                        'purchase_lines.variations.product_variation',
                                        'location',
                                        'payment_lines'
                                    )
                                    ->first();
            $payment_methods = $this->productUtil->payment_types(null, false, $business_id);


            foreach ($purchase->purchase_lines as $key => $value) {
                if (! empty($value->sub_unit_id)) {
                    $formated_purchase_line = $this->productUtil->changePurchaseLineUnit($value, $business_id);
                    $purchase->purchase_lines[$key] = $formated_purchase_line;
                }
            }

            //Purchase orders
            $purchase_order_nos = '';
            $purchase_order_dates = '';
            if (! empty($purchase->purchase_order_ids)) {
                $purchase_orders = Transaction::find($purchase->purchase_order_ids);

                $purchase_order_nos = implode(', ', $purchase_orders->pluck('ref_no')->toArray());
                $order_dates = [];
                foreach ($purchase_orders as $purchase_order) {
                    $order_dates[] = \App\Services\Suprimentos\DataDoDocumento::mostrar($purchase_order->transaction_date);
                }
                $purchase_order_dates = implode(', ', $order_dates);
            }

            $output = ['success' => 1, 'receipt' => [], 'print_title' => $purchase->ref_no];
            $output['receipt']['html_content'] = view('purchase.partials.show_details', compact('taxes', 'purchase', 'payment_methods', 'purchase_order_nos', 'purchase_order_dates'))->render();
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Regra de custo e preço do recebimento (US-COM-026 · UC-FLX-17): devolve quem aplica só se o
     * módulo Compras está ligado e a empresa gravou a regra. Null = comportamento de antes.
     */
    /** Parte do valor da nota que não está nas linhas da compra (US-COM-003); recusa a nota que não serve. */
    private function foraDosItensDaNota(int $businessId, int $notaId): float
    {
        abort_unless(app(\Modules\NfeBrasil\Services\Entrada\ImportarXmlEntradaService::class)->ligada($businessId), 404);
        $notas = app(\Modules\Compras\Services\PreencherCompraPelaNota::class);
        try {
            return $notas->preparar($businessId, $notas->nota($businessId, $notaId))['fora_dos_itens'];
        } catch (\InvalidArgumentException $e) {
            app(PortaDoMovimento::class)->recusar('nota_id', $e->getMessage());
        }
    }

    /**
     * O que a lista e o detalhe mostram a esta pessoa (regra `custo_so_para_quem_ve`, UC-EST-91). `custo` é o preço de cada
     * item. `total` é o da compra: também vê quem paga ao fornecedor ou tem o relatório de compras, senão não trabalha.
     * Este endereço também abre ajuste, transferência e ordem de fabricação: neles o total é o custo (UC-EST-94).
     *
     * @return array{custo: bool, total: bool}
     */
    private function valoresDaCompra(int $business_id, string $tipo = 'purchase'): array
    {
        $regra = app(\App\Services\Estoque\CustoSoParaQuemVe::class);
        $custo = $regra->ve($business_id) && (! str_starts_with($tipo, 'production_') || auth()->user()->can('view_purchase_price'));
        $compra = in_array($tipo, ['purchase', 'purchase_order', 'purchase_requisition', 'purchase_return', 'sell'], true);

        return ['custo' => $custo, 'total' => $compra ? $regra->veTotal($business_id) : $custo];
    }

    private function custoDoRecebimento(int $business_id): ?\App\Contracts\Compras\CustoDoRecebimento
    {
        if (! app()->bound(\App\Contracts\Compras\CustoDoRecebimento::class)) {
            return null;
        }
        $regra = app(\App\Contracts\Compras\CustoDoRecebimento::class);

        return $regra->assume($business_id) ? $regra : null;
    }

    /**
     * Update purchase status.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function updateStatus(Request $request)
    {
        if (! auth()->user()->can('purchase.update') && ! auth()->user()->can('purchase.update_status')) {
            abort(403, 'Unauthorized action.');
        }
        $negocio = (int) $request->session()->get('user.business_id');
        $compra = Transaction::where('business_id', $negocio)->where('type', 'purchase')->findOrFail($request->integer('purchase_id'));
        $porta = app(PortaDoMovimento::class);
        $porta->filial($negocio, $compra->location_id);
        $porta->situacao($request->input('status'), $this->productUtil->orderStatuses());

        //Check if the transaction can be edited or not.
        $edit_days = request()->session()->get('business.transaction_edit_days');
        if (! $this->transactionUtil->canBeEdited($request->input('purchase_id'), $edit_days)) {
            return ['success' => 0,
                'msg' => __('messages.transaction_edit_not_allowed', ['days' => $edit_days]), ];
        }

        try {
            $business_id = request()->session()->get('user.business_id');

            DB::beginTransaction();

            // Lida com trava, dentro da transação: dois cliques em "recebida" liam os dois "pendente" e o
            // saldo entrava duas vezes.
            $transaction = Transaction::where('business_id', $business_id)
                                ->where('type', 'purchase')
                                ->with(['purchase_lines'])
                                ->lockForUpdate()
                                ->findOrFail($request->input('purchase_id'));

            $before_status = $transaction->status;

            $update_data['status'] = $request->input('status');

            //update transaction
            $transaction->update($update_data);

            $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);
            foreach ($transaction->purchase_lines as $purchase_line) {
                $this->productUtil->updateProductStock($before_status, $transaction, $purchase_line->product_id, $purchase_line->variation_id, $purchase_line->quantity, $purchase_line->quantity, $currency_details);
            }
            if ($before_status !== 'received') {
                $custoDaRegra = $this->custoDoRecebimento($business_id);
                $custoDaRegra?->aoReceber($transaction); // US-COM-026
                if ($custoDaRegra === null && $transaction->status === 'received' && $request->session()->get('business.enable_editing_product_from_purchase')) {
                    $this->productUtil->custoDoCadastroAoReceber($transaction);
                }
            }

            //Update mapping of purchase & Sell.
            $this->transactionUtil->adjustMappingPurchaseSellAfterEditingPurchase($before_status, $transaction, null);

            //Adjust stock over selling if found
            $this->productUtil->adjustStockOverSelling($transaction);

            DB::commit();

            $output = ['success' => 1,
                'msg' => __('purchase.purchase_update_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => $e->getMessage(),
            ];
        }

        return $output;
    }
}
