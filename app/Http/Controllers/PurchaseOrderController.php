<?php

namespace App\Http\Controllers;

use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\CustomerGroup;
use App\Media;
use App\PurchaseLine;
use App\Services\Estoque\PortaDoMovimento;
use App\TaxRate;
use App\Transaction;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Services\FeatureFlagService;
use App\Services\Purchase\PedidosAtrasados;
use App\Utils\TransactionUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Spatie\Activitylog\Models\Activity;
use Yajra\DataTables\Facades\DataTables;

class PurchaseOrderController extends Controller
{
    /**
     * Flag da tela React (thread compras/playbook/06, F3). Convenção `useV2<Modulo><Tela>`. Sem a chave no GrowthBook
     * o FeatureFlagService cai no fallbackDefaults, que não a lista: default OFF, a Blade segue servindo.
     *
     * @see memory/requisitos/Compras/_telas/RUNBOOK-purchase-order-index.md
     */
    private const FLAG_V2 = 'useV2ComprasPedidos';

    /** Teto de linhas da tela React; acima disso ela avisa e manda para a tela clássica, que pagina no servidor. */
    private const LIMITE_TELA = 1000;

    /**
     * All Utils instance.
     */
    protected $productUtil;

    protected $transactionUtil;

    protected $moduleUtil;

    /**
     * Status do pedido (ordered · partial · completed), montados no construtor. Declarada para a tela React
     * (thread compras/playbook/06) e para o PHPStan, que acusava acesso a propriedade dinâmica.
     *
     * @var array<string, array{label: string, class: string}>
     */
    protected $purchaseOrderStatuses = [];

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

        $this->purchaseOrderStatuses = [
            'ordered' => [
                'label' => __('lang_v1.ordered'),
                'class' => 'bg-info',
            ],
            'partial' => [
                'label' => __('lang_v1.partial'),
                'class' => 'bg-yellow',
            ],
            'completed' => [
                'label' => __('restaurant.completed'),
                'class' => 'bg-green',
            ],
        ];

        $this->shipping_status_colors = [
            'ordered' => 'bg-yellow',
            'packed' => 'bg-info',
            'shipped' => 'bg-navy',
            'delivered' => 'bg-green',
            'cancelled' => 'bg-red',
        ];
    }

    /**
     * Display a listing of the resource.
     *
     * DataTable (AJAX) → JsonResponse · Blade → View · tela React atrás da flag → Inertia\Response.
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\View\View|\Inertia\Response
     */
    public function index()
    {
        if (! auth()->user()->can('purchase_order.view_all') && ! auth()->user()->can('purchase_order.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $is_admin = $this->businessUtil->is_admin(auth()->user());
        $shipping_statuses = $this->transactionUtil->shipping_statuses();
        $business_id = request()->session()->get('user.business_id');
        // `! inertia()`: o Inertia v3 manda `X-Requested-With` em toda visita; sem esta perna o ramo DataTable engoliria a tela React.
        if (request()->ajax() && ! request()->inertia()) {
            $purchase_orders = $this->consultaPedidos((int) $business_id, request());

            return Datatables::of($purchase_orders)
                ->addColumn('action', function ($row) use ($is_admin) {
                    $html = '<div class="btn-group">
                            <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info tw-w-max dropdown-toggle" 
                                data-toggle="dropdown" aria-expanded="false">'.
                                __('messages.actions').
                                '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                                </span>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-left" role="menu">';
                    if (auth()->user()->can('purchase_order.view_all') || auth()->user()->can('purchase_order.view_own')) {
                        $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\PurchaseOrderController::class, 'show'], [$row->id]).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-eye" aria-hidden="true"></i>'.__('messages.view').'</a></li>';

                        $html .= '<li><a href="#" class="print-invoice" data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'printInvoice'], [$row->id]).'"><i class="fas fa-print" aria-hidden="true"></i>'.__('messages.print').'</a></li>';
                    }
                    if ((auth()->user()->can('purchase_order.view_all') || auth()->user()->can('purchase_order.view_own'))) {
                        $html .= '<li><a href="'.route('purchaseOrder.downloadPdf', [$row->id]).'" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> '.__('lang_v1.download_pdf').'</a></li>';
                    }
                    if (auth()->user()->can('purchase_order.update')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseOrderController::class, 'edit'], [$row->id]).'"><i class="fas fa-edit"></i>'.__('messages.edit').'</a></li>';
                    }
                    if (auth()->user()->can('purchase_order.delete')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseOrderController::class, 'destroy'], [$row->id]).'" class="delete-purchase-order"><i class="fas fa-trash"></i>'.__('messages.delete').'</a></li>';
                    }

                    if ($is_admin || auth()->user()->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
                        $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\SellController::class, 'editShipping'], [$row->id]).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-truck" aria-hidden="true"></i>'.__('lang_v1.edit_shipping').'</a></li>';
                    }

                    if ((auth()->user()->can('purchase_order.view_all') || auth()->user()->can('purchase_order.view_own')) && ! empty($row->document)) {
                        $document_name = ! empty(explode('_', $row->document, 2)[1]) ? explode('_', $row->document, 2)[1] : $row->document;
                        $html .= '<li><a href="'.url('uploads/documents/'.$row->document).'" download="'.$document_name.'"><i class="fas fa-download" aria-hidden="true"></i>'.__('purchase.download_document').'</a></li>';
                        if (isFileImage($document_name)) {
                            $html .= '<li><a href="#" data-href="'.url('uploads/documents/'.$row->document).'" class="view_uploaded_document"><i class="fas fa-image" aria-hidden="true"></i>'.__('lang_v1.view_document').'</a></li>';
                        }
                    }

                    $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $row->id, 'template_for' => 'purchase_order']).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-envelope" aria-hidden="true"></i> '.__('lang_v1.send_notification').'</a></li>';

                    $html .= '</ul></div>';

                    return $html;
                })
                ->removeColumn('id')
                ->editColumn(
                    'final_total',
                    '<span class="final_total" data-orig-value="{{$final_total}}">@format_currency($final_total)</span>'
                )
                ->editColumn('transaction_date', fn ($row) => \App\Services\Suprimentos\DataDoDocumento::mostrar($row->transaction_date))
                ->editColumn('po_qty_remaining', '{{@format_quantity($po_qty_remaining)}}')
                ->editColumn('name', '@if(!empty($supplier_business_name)) {{$supplier_business_name}}, <br> @endif {{$name}}')
                ->editColumn('status', function ($row) use ($is_admin) {
                    $status = '';
                    $order_statuses = $this->purchaseOrderStatuses;
                    if (array_key_exists($row->status, $order_statuses)) {
                        if ($is_admin && $row->status != 'completed') {
                            $status = '<span class="edit-po-status label '.$order_statuses[$row->status]['class']
                            .'" data-href="'.action([\App\Http\Controllers\PurchaseOrderController::class, 'getEditPurchaseOrderStatus'], ['id' => $row->id]).'">'.$order_statuses[$row->status]['label'].'</span>';
                        } else {
                            $status = '<span class="label '.$order_statuses[$row->status]['class']
                            .'" >'.$order_statuses[$row->status]['label'].'</span>';
                        }
                    }

                    return $status;
                })
                ->editColumn('shipping_status', function ($row) use ($shipping_statuses) {
                    $status_color = ! empty($this->shipping_status_colors[$row->shipping_status]) ? $this->shipping_status_colors[$row->shipping_status] : 'bg-gray';
                    $status = ! empty($row->shipping_status) ? '<a href="#" class="btn-modal" data-href="'.action([\App\Http\Controllers\SellController::class, 'editShipping'], [$row->id]).'" data-container=".view_modal"><span class="label '.$status_color.'">'.$shipping_statuses[$row->shipping_status].'</span></a>' : '';

                    return $status;
                })
                ->setRowAttr([
                    'data-href' => function ($row) {
                        return  action([\App\Http\Controllers\PurchaseOrderController::class, 'show'], [$row->id]);
                    }, ])
                ->rawColumns(['final_total', 'action', 'ref_no', 'name', 'status', 'shipping_status'])
                ->make(true);
        }

        // Tela React (thread compras/playbook/06, F3) atrás da flag, por negócio. `?legacy=1` mantém a Blade
        // alcançável com a flag ligada: status inline, envio, excluir e notificação seguem nos modais dela.
        if (! request()->boolean('legacy') && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => $business_id])) {
            return Inertia::render('PurchaseOrder/Index', [
                'filtros' => [
                    'location_id' => request()->input('location_id') ?: null,
                    'supplier_id' => request()->input('supplier_id') ?: null,
                    'status' => request()->input('status') ?: null,
                    'shipping_status' => request()->input('shipping_status') ?: null,
                    'atrasados' => request()->boolean('atrasados') ? '1' : null,
                ],
                'permissoes' => [
                    'criar' => auth()->user()->can('purchase_order.create'),
                    'editar' => auth()->user()->can('purchase_order.update'),
                    // Onda E parte 3: "Receber" abre a compra já com o pedido (`/purchases/create?pedido=`).
                    'receber' => auth()->user()->can('purchase.create'),
                    // US-ESTOQUE-009: encerrar o que não vai chegar, na empresa que ligou.
                    'encerrar' => auth()->user()->can('purchase_order.update')
                        && app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada((int) $business_id, 'encerrar_pedido'),
                ],
                'pedidos' => Inertia::defer(fn () => $this->pedidosDaTela((int) $business_id, request())),
                'opcoes' => Inertia::defer(fn () => $this->opcoesFiltroPedidos((int) $business_id)),
            ]);
        }

        $business_locations = BusinessLocation::forDropdown($business_id);
        $suppliers = Contact::suppliersDropdown($business_id, false);
        $purchaseOrderStatuses = [];
        foreach ($this->purchaseOrderStatuses as $key => $value) {
            $purchaseOrderStatuses[$key] = $value['label'];
        }

        return view('purchase_order.index')->with(compact('business_locations', 'suppliers', 'purchaseOrderStatuses', 'shipping_statuses'));
    }

    /**
     * Pedidos de compra do negócio com a quantidade restante — o MESMO SQL para a DataTable da Blade e para a tela
     * React (thread compras/playbook/06). Movido do index() sem reescrever: escopo por negócio, tipo, locais
     * permitidos, "ver os próprios" e os filtros da Blade. Travado por PedidosCompraBaselineTest.
     */
    /**
     * Ids que o formulário do pedido novo manda crus (auditoria Compras 2026-11-05, A2).
     *
     * - `purchase_requisition_ids` desce para `TransactionUtil::updatePurchaseOrderStatus`, que
     *   troca o status da requisição sem filtrar empresa;
     * - `purchases.*.purchase_requisition_line_id` desce para `ProductUtil::updatePurchaseOrderLine`,
     *   que soma a quantidade pedida na linha da requisição;
     * - `purchases.*.purchase_line_id` faz `createOrUpdatePurchaseLines` reaproveitar a linha pelo id
     *   (`PurchaseLine::findOrFail`). Pedido novo não tem linha própria: qualquer id é forjado.
     *
     * A requisição tem de ser `purchase_requisition` desta empresa; a linha, de uma requisição desta empresa.
     */
    private function assertRefsDoPedidoNovo(Request $request): void
    {
        $toIds = fn ($ids) => collect($ids)->filter(fn ($id) => ! empty($id))
            ->map(fn ($id) => (int) $id)->unique()->values();

        abort_if(
            $toIds(collect($request->input('purchases', []))->pluck('purchase_line_id'))->isNotEmpty(),
            422,
            'Linha de compra inválida para um pedido novo.'
        );

        $this->assertRefsDoPedido($request);
    }

    /** Filial, fornecedor, itens e total do pedido conferidos no servidor antes de gravar (US-ESTOQUE-006). */
    private function conferirPedido(Request $request, ?Transaction $pedido = null): void
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $porta = app(PortaDoMovimento::class);
        $porta->filial($business_id, $pedido?->location_id ?? $request->input('location_id'));
        if ($pedido === null || $request->has('contact_id')) { // sem o campo, a edição mantém o fornecedor gravado
            $porta->contato($business_id, $request->input('contact_id'));
        }
        $porta->itens($business_id, $request->input('purchases'), 'purchases', ['pp_without_discount', 'purchase_price', 'purchase_price_inc_tax', 'item_tax']);
        $porta->totalDaCompra($request->all());
    }

    /**
     * Ids que o formulário do pedido manda crus, ao criar e ao editar (UC-PEDC-11, ADR 0093).
     *
     * `purchases.*.purchase_order_line_id` e `purchases.*.purchase_requisition_line_id` descem para
     * `ProductUtil::updatePurchaseOrderLine`, que soma a quantidade na linha sem filtrar empresa;
     * `purchase_requisition_ids` desce para `TransactionUtil::updatePurchaseOrderStatus`. A edição
     * reenvia só referências que a própria empresa já tinha, então a mesma trava vale nas duas portas.
     */
    private function assertRefsDoPedido(Request $request): void
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $toIds = fn ($ids) => collect($ids)->filter(fn ($id) => ! empty($id))
            ->map(fn ($id) => (int) $id)->unique()->values();
        $linhas = collect($request->input('purchases', []));

        $requisicoes = $toIds($request->input('purchase_requisition_ids', []));
        if ($requisicoes->isNotEmpty()) {
            $validas = Transaction::where('business_id', $business_id)
                ->where('type', 'purchase_requisition')
                ->whereIn('id', $requisicoes->all())
                ->count();
            abort_if($validas !== $requisicoes->count(), 422, 'Requisição de compra inválida para este negócio.');
        }

        $linhasRequisicao = $toIds($linhas->pluck('purchase_requisition_line_id'));
        if ($linhasRequisicao->isNotEmpty()) {
            $validas = PurchaseLine::query()
                ->join('transactions', 'transactions.id', '=', 'purchase_lines.transaction_id')
                ->whereIn('purchase_lines.id', $linhasRequisicao->all())
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', 'purchase_requisition')
                ->count();
            abort_if($validas !== $linhasRequisicao->count(), 422, 'Linha de requisição inválida para este negócio.');
        }

        $linhasPedido = $toIds($linhas->pluck('purchase_order_line_id'));
        if ($linhasPedido->isNotEmpty()) {
            $validas = PurchaseLine::query()
                ->join('transactions', 'transactions.id', '=', 'purchase_lines.transaction_id')
                ->whereIn('purchase_lines.id', $linhasPedido->all())
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', 'purchase_order')
                ->count();
            abort_if($validas !== $linhasPedido->count(), 422, 'Linha de pedido de compra inválida para este negócio.');
        }
    }

    private function consultaPedidos(int $business_id, Request $request)
    {
        $purchase_orders = Transaction::leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')
                ->join(
                    'business_locations AS BS',
                    'transactions.location_id',
                    '=',
                    'BS.id'
                )
                ->leftJoin('purchase_lines as pl', 'transactions.id', '=', 'pl.transaction_id')
                ->leftJoin('users as u', 'transactions.created_by', '=', 'u.id')
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', 'purchase_order')
                ->select(
                    'transactions.id',
                    'transactions.document',
                    'transactions.transaction_date',
                    'transactions.ref_no',
                    'transactions.status',
                    'contacts.name',
                    'contacts.supplier_business_name',
                    'transactions.final_total',
                    'BS.name as location_name',
                    'transactions.pay_term_number',
                    'transactions.pay_term_type',
                    'transactions.shipping_status',
                    // Onda E parte 3: a entrega prometida pelo fornecedor, para a tela marcar o atraso.
                    'transactions.delivery_date',
                    'transactions.pedido_encerrado_em',
                    DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) as added_by"),
                    DB::raw('SUM(pl.quantity - pl.po_quantity_purchased) as po_qty_remaining')
                )
                ->groupBy('transactions.id');

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $purchase_orders->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! empty($request->supplier_id)) {
            $purchase_orders->where('contacts.id', $request->supplier_id);
        }
        if (! empty($request->location_id)) {
            $purchase_orders->where('transactions.location_id', $request->location_id);
        }

        if (! empty($request->status)) {
            $purchase_orders->where('transactions.status', $request->status);
        }

        if (! empty($request->from_dashboard)) {
            $purchase_orders->where('transactions.status', '!=', 'completed')
                ->orHavingRaw('po_qty_remaining > 0');
        }

        if (! empty($request->start_date) && ! empty($request->end_date)) {
            $start = $request->start_date;
            $end = $request->end_date;
            $purchase_orders->whereDate('transactions.transaction_date', '>=', $start)
                        ->whereDate('transactions.transaction_date', '<=', $end);
        }

        if (! auth()->user()->can('purchase_order.view_all') && auth()->user()->can('purchase_order.view_own')) {
            $purchase_orders->where('transactions.created_by', $request->session()->get('user.id'));
        }

        if (! empty($request->input('shipping_status'))) {
            $purchase_orders->where('transactions.shipping_status', $request->input('shipping_status'));
        }

        return $purchase_orders;
    }

    /**
     * Pedidos no shape da tela React. Data e quantidade restante saem formatadas pelas MESMAS fórmulas das diretivas
     * `@format_datetime` e `@format_quantity` que a coluna da Blade usa — a tela não formata número.
     * A quantidade restante é quantidade (não valor nem movimento de estoque).
     */
    private function pedidosDaTela(int $business_id, Request $request): array
    {
        $statuses = $this->purchaseOrderStatuses;
        $envios = $this->transactionUtil->shipping_statuses();
        $consulta = $this->consultaPedidos($business_id, $request);
        // Onda E parte 3: "Só atrasados" (a régua do cartão do gerente, `PedidosAtrasados`).
        if ($request->boolean('atrasados')) {
            $consulta->whereIn('transactions.status', PedidosAtrasados::ABERTOS)
                ->whereNotNull('transactions.delivery_date')
                ->whereDate('transactions.delivery_date', '<', now()->toDateString())
                ->havingRaw('SUM(pl.quantity - pl.po_quantity_purchased) > 0');
        }
        $linhas = $consulta
            ->orderBy('transactions.transaction_date', 'desc')
            ->limit(self::LIMITE_TELA + 1)
            ->get();
        $truncado = $linhas->count() > self::LIMITE_TELA;
        $linhas = $linhas->take(self::LIMITE_TELA);
        $hoje = now();
        $formatoData = (string) session('business.date_format', config('constants.default_date_format', 'd/m/Y'));

        $pedidos = $linhas->map(fn ($row) => [
            'id' => (int) $row->id,
            'data' => $this->formatarDataComoBlade($row->transaction_date),
            'ref' => $row->ref_no,
            'local' => $row->location_name,
            'fornecedor' => $row->name,
            'fornecedor_fantasia' => $row->supplier_business_name ?: null,
            'status' => $row->status,
            'status_rotulo' => $statuses[$row->status]['label'] ?? $row->status,
            'restante' => (float) $row->po_qty_remaining,
            'restante_texto' => $this->formatarQuantidadeComoBlade((float) $row->po_qty_remaining),
            'envio' => $row->shipping_status ?: null,
            'envio_rotulo' => ! empty($row->shipping_status) ? ($envios[$row->shipping_status] ?? $row->shipping_status) : null,
            'adicionado_por' => trim(preg_replace('/\s+/', ' ', (string) $row->added_by)),
            // Onda E parte 3: entrega prometida (só a data, no formato da empresa) e dias de atraso.
            'encerrado' => ! empty($row->pedido_encerrado_em),
            'entrega' => ! empty($row->delivery_date) ? \Carbon::parse($row->delivery_date)->format($formatoData) : null,
            'atraso_dias' => PedidosAtrasados::diasDeAtraso(
                $row->delivery_date !== null ? (string) $row->delivery_date : null,
                (string) $row->status,
                (float) $row->po_qty_remaining,
                $hoje,
            ),
        ])->values();

        // Pedido encerrado não chega mais: o que faltou dele não conta.
        $restanteTotal = (float) $pedidos->where('status', '!=', 'completed')->sum('restante');

        return [
            'linhas' => $pedidos->all(),
            'truncado' => $truncado,
            'kpis' => [
                'em_aberto' => $pedidos->where('status', '!=', 'completed')->count(),
                'atrasados' => $pedidos->whereNotNull('atraso_dias')->count(),
                'restante_total' => $restanteTotal,
                'restante_total_texto' => $this->formatarQuantidadeComoBlade($restanteTotal),
            ],
        ];
    }

    /** Opções dos filtros — as mesmas listas que a Blade monta para os selects. */
    private function opcoesFiltroPedidos(int $business_id): array
    {
        $status = [];
        foreach ($this->purchaseOrderStatuses as $key => $value) {
            $status[$key] = $value['label'];
        }

        return [
            'locais' => BusinessLocation::forDropdown($business_id),
            'fornecedores' => Contact::suppliersDropdown($business_id, false),
            'status' => $status,
            'envios' => $this->transactionUtil->shipping_statuses(),
        ];
    }

    /** Mesma expressão da diretiva `@format_quantity` (AppServiceProvider). */
    private function formatarQuantidadeComoBlade(float $quantidade): string
    {
        return number_format($quantidade, (int) session('business.quantity_precision', 2), session('currency')['decimal_separator'], session('currency')['thousand_separator']);
    }

    /** A mesma data da coluna da Blade; a hora certa é regra da empresa (US-ESTOQUE-016). */
    private function formatarDataComoBlade($data): ?string
    {
        return \App\Services\Suprimentos\DataDoDocumento::mostrar($data);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (! auth()->user()->can('purchase_order.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $taxes = TaxRate::where('business_id', $business_id)
                        ->ExcludeForTaxGroup()
                        ->get();

        $business_locations = BusinessLocation::forDropdown($business_id, false, true);
        $bl_attributes = $business_locations['attributes'];
        $business_locations = $business_locations['locations'];

        $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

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

        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        //Added check because $users is of no use if enable_contact_assign if false
        $users = config('constants.enable_contact_assign') ? User::forDropdown($business_id, false, false, false, true) : [];

        $common_settings = ! empty(session('business.common_settings')) ? session('business.common_settings') : [];

        return view('purchase_order.create')
            ->with(compact('taxes', 'business_locations', 'currency_details', 'customer_groups', 'types', 'shortcuts', 'bl_attributes', 'shipping_statuses', 'users', 'common_settings'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('purchase_order.create')) {
            abort(403, 'Unauthorized action.');
        }

        // Tier 0 (ADR 0093) — fora do try de propósito: dentro dele o 422 virava o
        // "algo deu errado" do catch genérico e o pedido seguia sem dizer por quê.
        $this->assertRefsDoPedidoNovo($request);
        $this->conferirPedido($request);

        try {
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\PurchaseController::class, 'index']));
            }

            $transaction_data = $request->only(['ref_no', 'contact_id', 'transaction_date', 'total_before_tax', 'location_id', 'discount_type', 'discount_amount', 'tax_id', 'tax_amount', 'shipping_details', 'shipping_charges', 'final_total', 'additional_notes', 'exchange_rate', 'pay_term_number', 'pay_term_type', 'shipping_address', 'shipping_status', 'delivered_to', 'delivery_date', 'purchase_requisition_ids']);

            $exchange_rate = $transaction_data['exchange_rate'];

            if ($request->has('shipping_custom_field_1')) {
                $transaction_data['shipping_custom_field_1'] = $request->input('shipping_custom_field_1');
            }
            if ($request->has('shipping_custom_field_2')) {
                $transaction_data['shipping_custom_field_2'] = $request->input('shipping_custom_field_2');
            }
            if ($request->has('shipping_custom_field_3')) {
                $transaction_data['shipping_custom_field_3'] = $request->input('shipping_custom_field_3');
            }
            if ($request->has('shipping_custom_field_4')) {
                $transaction_data['shipping_custom_field_4'] = $request->input('shipping_custom_field_4');
            }
            if ($request->has('shipping_custom_field_5')) {
                $transaction_data['shipping_custom_field_5'] = $request->input('shipping_custom_field_5');
            }

            //Reverse exchange rate and save it.
            //$transaction_data['exchange_rate'] = $transaction_data['exchange_rate'];

            //TODO: Check for "Undefined index: total_before_tax" issue
            //Adding temporary fix by validating
            $request->validate([
                'contact_id' => 'required',
                'transaction_date' => 'required',
                'total_before_tax' => 'required',
                'location_id' => 'required',
                'final_total' => 'required',
                'document' => 'file|max:'.(config('constants.document_size_limit') / 1000),
            ]);

            $user_id = $request->session()->get('user.id');
            $enable_product_editing = $request->session()->get('business.enable_editing_product_from_purchase');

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
            $transaction_data['type'] = 'purchase_order';
            $transaction_data['status'] = 'ordered';
            $transaction_data['transaction_date'] = $this->productUtil->uf_date($transaction_data['transaction_date'], true);
            $transaction_data['delivery_date'] = ! empty($transaction_data['delivery_date']) ? $this->productUtil->uf_date($transaction_data['delivery_date'], true) : null;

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

            //upload document
            $transaction_data['document'] = $this->transactionUtil->uploadFile($request, 'document', 'documents');

            DB::beginTransaction();

            //Update reference count
            $ref_count = $this->productUtil->setAndGetReferenceCount($transaction_data['type']);
            //Generate reference number
            if (empty($transaction_data['ref_no'])) {
                $transaction_data['ref_no'] = $this->productUtil->generateReferenceNumber($transaction_data['type'], $ref_count);
            }

            $transaction = Transaction::create($transaction_data);

            //Upload Shipping documents
            Media::uploadMedia($business_id, $transaction, $request, 'shipping_documents', false, 'shipping_document');

            $purchase_lines = [];
            $purchases = $request->input('purchases');

            $this->productUtil->createOrUpdatePurchaseLines($transaction, $purchases, $currency_details, $enable_product_editing);

            if (! empty($transaction->purchase_requisition_ids)) {
                $this->transactionUtil->updatePurchaseOrderStatus($transaction->purchase_requisition_ids);
            }

            $this->transactionUtil->activityLog($transaction, 'added');

            // US-COM-032: pedido acima do limite de quem o fez espera aprovação (alçada desligada por padrão).
            // US-ESTOQUE-012: e passa pela requisição aprovada, pelo contrato e pelo orçamento, nas empresas que ligaram.
            $aprovacao = app(\App\Services\Suprimentos\ControleDoPedido::class)->conferir((int) $business_id, (int) $transaction->id, (int) $user_id);

            DB::commit();

            $output = ['success' => 1,
                'msg' => $aprovacao === 'pendente' ? 'Pedido salvo. Ele passou do seu limite e aguarda aprovação.' : __('lang_v1.added_success'),
            ];
        } catch (\DomainException $e) {
            DB::rollBack();
            app(\App\Services\Estoque\PortaDoMovimento::class)->recusar('purchases', $e->getMessage());
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()->action([\App\Http\Controllers\PurchaseOrderController::class, 'index'])->with('status', $output);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('purchase_order.view_all') && ! auth()->user()->can('purchase_order.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $taxes = TaxRate::where('business_id', $business_id)
                            ->pluck('name', 'id');
        $query = Transaction::where('business_id', $business_id)
                                ->where('id', $id)
                                ->with(
                                    'contact',
                                    'purchase_lines',
                                    'purchase_lines.product',
                                    'purchase_lines.product.unit',
                                    'purchase_lines.variations',
                                    'purchase_lines.variations.product_variation',
                                    'purchase_lines.sub_unit',
                                    'location',
                                    'tax'
                                );
        if (! auth()->user()->can('purchase_order.view_all') && auth()->user()->can('purchase_order.view_own')) {
            $query->where('transactions.created_by', request()->session()->get('user.id'));
        }

        $purchase = $query->firstOrFail();

        foreach ($purchase->purchase_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_purchase_line = $this->productUtil->changePurchaseLineUnit($value, $business_id);
                $purchase->purchase_lines[$key] = $formated_purchase_line;
            }
        }

        $purchase_taxes = [];
        if (! empty($purchase->tax)) {
            if ($purchase->tax->is_tax_group) {
                $purchase_taxes = $this->transactionUtil->sumGroupTaxDetails($this->transactionUtil->groupTaxDetails($purchase->tax, $purchase->tax_amount));
            } else {
                $purchase_taxes[$purchase->tax->name] = $purchase->tax_amount;
            }
        }

        $activities = Activity::forSubject($purchase)
           ->with(['causer', 'subject'])
           ->latest()
           ->get();

        $shipping_statuses = $this->transactionUtil->shipping_statuses();
        $status_color_in_activity = $this->purchaseOrderStatuses;
        $po_statuses = $this->purchaseOrderStatuses;

        return view('purchase_order.show')
                ->with(compact('taxes', 'purchase', 'purchase_taxes', 'activities', 'shipping_statuses', 'status_color_in_activity', 'po_statuses'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (! auth()->user()->can('purchase_order.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $business = Business::find($business_id);

        $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

        $taxes = TaxRate::where('business_id', $business_id)
                            ->ExcludeForTaxGroup()
                            ->get();
        $query = Transaction::where('business_id', $business_id)
                    ->where('id', $id)
                    ->with(
                        'contact',
                        'purchase_lines',
                        'purchase_lines.product',
                        'purchase_lines.product.unit',
                        //'purchase_lines.product.unit.sub_units',
                        'purchase_lines.variations',
                        'purchase_lines.variations.product_variation',
                        'location',
                        'purchase_lines.sub_unit',
                        'purchase_lines.purchase_requisition_line'
                    );

        if (! auth()->user()->can('purchase_order.view_all') && auth()->user()->can('purchase_order.view_own')) {
            $query->where('transactions.created_by', request()->session()->get('user.id'));
        }

        $purchase = $query->first();

        foreach ($purchase->purchase_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_purchase_line = $this->productUtil->changePurchaseLineUnit($value, $business_id);
                $purchase->purchase_lines[$key] = $formated_purchase_line;
            }
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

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

        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        //Added check because $users is of no use if enable_contact_assign if false
        $users = config('constants.enable_contact_assign') ? User::forDropdown($business_id, false, false, false, true) : [];

        $delivery_date = ! empty($purchase->delivery_date) ? $this->productUtil->format_date_no_shift($purchase->delivery_date, true) : null;

        $common_settings = ! empty(session('business.common_settings')) ? session('business.common_settings') : [];

        $purchase_requisitions = null;
        if (! empty($common_settings['enable_purchase_requisition'])) {
            $purchase_requisitions = Transaction::where('business_id', $business_id)
                                        ->where('type', 'purchase_requisition')
                                        ->where('location_id', $purchase->location_id)
                                        ->where(function ($q) use ($purchase) {
                                            $q->where('status', '!=', 'completed');

                                            if (! empty($purchase->purchase_requisition_ids)) {
                                                $q->orWhereIn('id', $purchase->purchase_requisition_ids);
                                            }
                                        })
                                        ->pluck('ref_no', 'id');
        }

        return view('purchase_order.edit')
            ->with(compact(
                'taxes',
                'purchase',
                'business_locations',
                'business',
                'currency_details',
                'customer_groups',
                'types',
                'shortcuts',
                'shipping_statuses', 'users',
                'delivery_date',
                'common_settings',
                'purchase_requisitions'
            ));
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
        if (! auth()->user()->can('purchase_order.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // Tier 0 (ADR 0093): App\Transaction não tem global scope. O findOrFail($id) cru
        // deixava editar o pedido de OUTRA empresa pelo id da URL (auditoria Compras
        // 2026-11-05, A1). Pedido de outra empresa, ou id que não é pedido, responde 404.
        // Fora do try de propósito: dentro dele o catch genérico chamava DB::rollBack() sem
        // transação aberta e devolvia a mensagem da exceção como se fosse erro de validação.
        $transaction = Transaction::where('business_id', $business_id)
            ->where('type', 'purchase_order')
            ->findOrFail($id);

        // Tier 0 (ADR 0093) — fora do try pelo mesmo motivo do store(): dentro dele o 422 vira mensagem genérica.
        $this->assertRefsDoPedido($request);
        $this->conferirPedido($request, $transaction);

        try {
            //Validate document size
            $request->validate([
                'document' => 'file|max:'.(config('constants.document_size_limit') / 1000),
            ]);

            $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

            $update_data = $request->only(['ref_no', 'contact_id',
                'transaction_date', 'total_before_tax',
                'discount_type', 'discount_amount', 'tax_id',
                'tax_amount', 'shipping_details',
                'shipping_charges', 'final_total',
                'additional_notes', 'exchange_rate', 'pay_term_number', 'pay_term_type', 'shipping_address', 'shipping_status', 'delivered_to', 'delivery_date', 'purchase_requisition_ids', ]);

            $update_data['shipping_custom_field_1'] = $request->has('shipping_custom_field_1') ? $request->input('shipping_custom_field_1') : null;
            $update_data['shipping_custom_field_2'] = $request->has('shipping_custom_field_2') ? $request->input('shipping_custom_field_2') : null;
            $update_data['shipping_custom_field_3'] = $request->has('shipping_custom_field_3') ? $request->input('shipping_custom_field_3') : null;
            $update_data['shipping_custom_field_4'] = $request->has('shipping_custom_field_4') ? $request->input('shipping_custom_field_4') : null;
            $update_data['shipping_custom_field_5'] = $request->has('shipping_custom_field_5') ? $request->input('shipping_custom_field_5') : null;

            $exchange_rate = $update_data['exchange_rate'];

            //Reverse exchage rate and save
            //$update_data['exchange_rate'] = number_format(1 / $update_data['exchange_rate'], 2);

            $update_data['transaction_date'] = $this->productUtil->comOsSegundos(
                $this->productUtil->uf_date($update_data['transaction_date'], true), $transaction->getRawOriginal('transaction_date'));
            $update_data['delivery_date'] = ! empty($update_data['delivery_date']) ? $this->productUtil->uf_date($update_data['delivery_date'], true) : null;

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

            $update_data['additional_expense_key_1'] = $request->input('additional_expense_key_1');
            $update_data['additional_expense_key_2'] = $request->input('additional_expense_key_2');
            $update_data['additional_expense_key_3'] = $request->input('additional_expense_key_3');
            $update_data['additional_expense_key_4'] = $request->input('additional_expense_key_4');

            $update_data['additional_expense_value_1'] = $request->input('additional_expense_value_1') != '' ? $this->productUtil->num_uf($request->input('additional_expense_value_1'), $currency_details) * $exchange_rate : 0;
            $update_data['additional_expense_value_2'] = $request->input('additional_expense_value_2') != '' ? $this->productUtil->num_uf($request->input('additional_expense_value_2'), $currency_details) * $exchange_rate : 0;
            $update_data['additional_expense_value_3'] = $request->input('additional_expense_value_3') != '' ? $this->productUtil->num_uf($request->input('additional_expense_value_3'), $currency_details) * $exchange_rate : 0;
            $update_data['additional_expense_value_4'] = $request->input('additional_expense_value_4') != '' ? $this->productUtil->num_uf($request->input('additional_expense_value_4'), $currency_details) * $exchange_rate : 0;

            //upload document
            $document_name = $this->transactionUtil->uploadFile($request, 'document', 'documents');
            if (! empty($document_name)) {
                $update_data['document'] = $document_name;
            }

            $transaction_before = $transaction->replicate();

            $purchase_requisition_ids = $transaction->purchase_requisition_ids ?? [];
            $retrato = \App\Services\Suprimentos\ControleDoPedido::retrato((int) $transaction->id);

            DB::beginTransaction();

            //update transaction
            $transaction->update($update_data);

            Media::uploadMedia($business_id, $transaction, $request, 'shipping_documents', false, 'shipping_document');

            $purchases = $request->input('purchases');

            $delete_purchase_lines = $this->productUtil->createOrUpdatePurchaseLines($transaction, $purchases, $currency_details, false);

            $this->transactionUtil->updatePurchaseOrderStatus([$transaction->id]);

            $new_purchase_requisition_ids = $transaction->purchase_requisition_ids ?? [];
            $purchase_requisition_ids = array_merge($purchase_requisition_ids, $new_purchase_requisition_ids);
            if (! empty($purchase_requisition_ids)) {
                $this->transactionUtil->updatePurchaseOrderStatus($purchase_requisition_ids);
            }

            $this->transactionUtil->activityLog($transaction, 'edited', $transaction_before);

            // US-COM-032 (auditoria 2026-11-05, A7): a alçada era decidida só quando o pedido
            // nascia. Subir o valor na edição mantinha a aprovação dada ao valor antigo e o
            // pedido podia virar compra recebida sem quem tem alçada ver o valor novo. Valor
            // mudou: a regra roda de novo para o valor gravado, com quem editou como autor. Trocar fornecedor, filial,
            // produto, quantidade ou preço com o mesmo total também: não é mais o que foi aprovado.
            $aprovacao = app(\App\Services\Suprimentos\ControleDoPedido::class)->conferir((int) $business_id, (int) $transaction->id, (int) auth()->id(),
                $retrato !== \App\Services\Suprimentos\ControleDoPedido::retrato((int) $transaction->id));

            DB::commit();

            $output = ['success' => 1,
                'msg' => $aprovacao === 'pendente'
                    ? 'Pedido salvo. O que mudou passa do seu limite e aguarda aprovação.'
                    : __('purchase.purchase_update_success'),
            ];
        } catch (\DomainException $e) {
            DB::rollBack();
            app(\App\Services\Estoque\PortaDoMovimento::class)->recusar('purchases', $e->getMessage());
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => $e->getMessage(),
            ];

            return back()->with('status', $output);
        }

        return redirect()->action([\App\Http\Controllers\PurchaseOrderController::class, 'index'])->with('status', $output);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('purchase_order.delete')) {
            abort(403, 'Unauthorized action.');
        }
        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) request()->session()->get('user.business_id'), 'excluir pedido de compra', $id); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return ['success' => false, 'msg' => $lojaAlheia]; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
        }

        try {
            if (request()->ajax()) {
                $business_id = request()->session()->get('user.business_id');

                $transaction = Transaction::where('business_id', $business_id)
                                ->where('type', 'purchase_order')
                                ->with('purchase_lines')
                                ->findOrFail($id);
                if (app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada((int) $business_id, 'pedido_recebido_nao_exclui')
                    && (float) PurchaseLine::where('transaction_id', $transaction->id)->sum('po_quantity_purchased') > 0) {
                    return ['success' => false, 'msg' => 'Este pedido já recebeu mercadoria e não pode ser excluído. Exclua antes a compra que o recebeu.']; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
                }

                //unset purchase_order_line_id if set
                PurchaseLine::whereIn('purchase_order_line_id', $transaction->purchase_lines->pluck('id'))
                        ->update(['purchase_order_line_id' => null]);

                $log_properities = [
                    'id' => $transaction->id,
                    'ref_no' => $transaction->ref_no,
                ];
                $this->transactionUtil->activityLog($transaction, 'po_deleted', null, $log_properities);

                $transaction->delete();

                $output = ['success' => true,
                    'msg' => __('lang_v1.purchase_order_delete_success'),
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

    public function getPurchaseOrders($contact_id)
    {
        $business_id = request()->session()->get('user.business_id');

        $purchase_orders = Transaction::where('business_id', $business_id)
                        ->where('type', 'purchase_order')
                        ->whereIn('status', ['partial', 'ordered'])
                        ->where('contact_id', $contact_id)
                        ->select('ref_no as text', 'id')
                        ->get();

        return $purchase_orders;
    }

    /**
     * download pdf for given purchase order
     */
    public function downloadPdf($id)
    {
        if (! ((auth()->user()->can('purchase_order.view_all') || auth()->user()->can('purchase_order.view_own')))) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $taxes = TaxRate::where('business_id', $business_id)
                                ->get();

        $purchase = Transaction::where('business_id', $business_id)
                    ->where('id', $id)
                    ->with(
                        'contact',
                        'purchase_lines',
                        'purchase_lines.product',
                        'purchase_lines.product.brand',
                        'purchase_lines.product.category',
                        'purchase_lines.variations',
                        'purchase_lines.variations.product_variation',
                        'location',
                        'payment_lines'
                    )
                    // Quem só vê os próprios pedidos também só baixa os próprios, como na lista e no detalhe.
                    ->when(! auth()->user()->can('purchase_order.view_all'), fn ($q) => $q->where('created_by', request()->session()->get('user.id')))
                    ->firstOrFail();

        foreach ($purchase->purchase_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_purchase_line = $this->productUtil->changePurchaseLineUnit($value, $business_id);
                $purchase->purchase_lines[$key] = $formated_purchase_line;
            }
        }

        $location_details = BusinessLocation::find($purchase->location_id);
        $invoice_layout = $this->businessUtil->invoiceLayout($business_id, $location_details->invoice_layout_id);

        //Logo
        $logo = $invoice_layout->show_logo != 0 && ! empty($invoice_layout->logo) && file_exists(public_path('uploads/invoice_logos/'.$invoice_layout->logo)) ? asset('uploads/invoice_logos/'.$invoice_layout->logo) : false;

        $word_format = ($invoice_layout->common_settings['num_to_word_format'] ?? null) ?: 'international';
        $total_in_words = $this->transactionUtil->numToWord($purchase->final_total, null, $word_format);

        $custom_labels = json_decode(session('business.custom_labels'), true);

        $last_purchase = Transaction::where('purchase_order_ids', 'like', '%"'.$purchase->id.'"%')->orderBy('transaction_date', 'desc')->first();
        //Generate pdf
        $body = view('purchase_order.receipts.download_pdf')
                    ->with(compact('purchase', 'invoice_layout', 'location_details', 'logo', 'total_in_words', 'custom_labels', 'taxes', 'last_purchase'))
                    ->render();

        $mpdf = new \Mpdf\Mpdf(['tempDir' => public_path('uploads/temp'),
            'mode' => 'utf-8',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'autoVietnamese' => true,
            'autoArabic' => true,
            'margin_top' => 8,
            'margin_bottom' => 8,
            'format' => 'A4',
        ]);

        $mpdf->useSubstitutions = true;
        $mpdf->SetWatermarkText($purchase->business->name, 0.1);
        $mpdf->showWatermarkText = true;
        $mpdf->SetTitle('PO-'.$purchase->ref_no.'.pdf');
        $mpdf->WriteHTML($body);
        $nome = 'PO-'.preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $purchase->ref_no).'.pdf';

        return response($mpdf->Output($nome, 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$nome.'"']);
    }

    /**
     * get required resources
     *
     * to edit purchase order status
     *
     * @return \Illuminate\Http\Response
     */
    public function getEditPurchaseOrderStatus(Request $request, $id)
    {
        $is_admin = $this->businessUtil->is_admin(auth()->user());
        if (! $is_admin) {
            abort(403, 'Unauthorized action.');
        }

        if ($request->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            // D3 (auditoria de Compras, 2026-11-05): só pedido de compra. Antes, qualquer
            // transação da empresa (venda, compra, despesa) abria este modal.
            $transaction = Transaction::where('business_id', $business_id)
                                ->where('type', 'purchase_order')
                                ->findOrFail($id);

            $status = $transaction->status;
            $statuses = $this->purchaseOrderStatuses;

            return view('purchase_order.edit_status_modal')
                ->with(compact('id', 'status', 'statuses'));
        }
    }

    /**
     * updare purchase order status
     *
     * @return \Illuminate\Http\Response
     */
    public function postEditPurchaseOrderStatus(Request $request, $id)
    {
        $is_admin = $this->businessUtil->is_admin(auth()->user());
        if (! $is_admin) {
            abort(403, 'Unauthorized action.');
        }

        if ($request->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');
                // D3: só pedido de compra, e só um status da lista do pedido. Antes qualquer
                // transação da empresa aceitava qualquer texto em `status` (ex.: uma venda
                // final virava `ordered`).
                $transaction = Transaction::where('business_id', $business_id)
                                ->where('type', 'purchase_order')
                                ->findOrFail($id);

                if (! array_key_exists((string) $request->input('status'), $this->purchaseOrderStatuses)) {
                    throw new \InvalidArgumentException('Status fora da lista do pedido de compra.');
                }

                $transaction_before = $transaction->replicate();

                $transaction->status = $request->input('status');
                $transaction->save();

                $activity_property = ['from' => $transaction_before->status, 'to' => $request->input('status')];
                $this->transactionUtil->activityLog($transaction, 'status_updated', $transaction_before, $activity_property);

                $output = [
                    'success' => 1,
                    'msg' => trans('lang_v1.success'),
                ];
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
                $output = [
                    'success' => 0,
                    'msg' => trans('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }
}
