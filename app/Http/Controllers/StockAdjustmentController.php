<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\PurchaseLine;
use App\Services\Estoque\PortaDoMovimento;
use App\Services\Suprimentos\EnderecosDoEstoque;
use App\Services\Suprimentos\Painel\Listas;
use App\Transaction;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Datatables;
use DB;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;
use App\Events\StockAdjustmentCreatedOrModified;
use Inertia\Inertia;

class StockAdjustmentController extends Controller
{
    use Concerns\RespondeExclusao;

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
    public function __construct(ProductUtil $productUtil, TransactionUtil $transactionUtil, ModuleUtil $moduleUtil)
    {
        $this->productUtil = $productUtil;
        $this->transactionUtil = $transactionUtil;
        $this->moduleUtil = $moduleUtil;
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

        // A tela é a Page React; a lista Blade foi apagada (cutover, 2026-10-27). O JSON do
        // DataTable continua aqui porque o relatório Blade de ajustes
        // (`report/stock_adjustment_report` + `js/stock_adjustment.js`) lê `/stock-adjustments`.
        // A visita Inertia manda `X-Requested-With` junto do `X-Inertia` (§5 2026-09-08), por isso
        // o `X-Inertia` decide antes do `ajax()`.
        if (request()->ajax() && ! request()->header('X-Inertia')) {
            $business_id = request()->session()->get('user.business_id');

            $stock_adjustments = Transaction::join(
                'business_locations AS BL',
                'transactions.location_id',
                '=',
                'BL.id'
            )
                ->leftJoin('users as u', 'transactions.created_by', '=', 'u.id')
                    ->where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'stock_adjustment')
                    ->select(
                        'transactions.id',
                        'transaction_date',
                        'ref_no',
                        'BL.name as location_name',
                        'adjustment_type',
                        'final_total',
                        'total_amount_recovered',
                        'additional_notes',
                        'transactions.motivo_do_ajuste',
                        'transactions.id as DT_RowId',
                        DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) as added_by")
                    );

            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $stock_adjustments->whereIn('transactions.location_id', $permitted_locations);
            }

            $hide = '';
            $start_date = request()->get('start_date');
            $end_date = request()->get('end_date');
            if (! empty($start_date) && ! empty($end_date)) {
                $stock_adjustments->whereBetween(DB::raw('date(transaction_date)'), [$start_date, $end_date]);
                $hide = 'hide';
            }
            $location_id = request()->get('location_id');
            if (! empty($location_id)) {
                $stock_adjustments->where('transactions.location_id', $location_id);
            }

            if (! auth()->user()->can('purchase.view') && auth()->user()->can('view_own_purchase')) {
                $stock_adjustments->where('transactions.created_by', request()->session()->get('user.id'));
            }

            if(! auth()->user()->can('purchase.delete')){
                $hide = 'hide';
            }

            return Datatables::of($stock_adjustments)
                ->addColumn('action', '<button type="button" data-href="{{action([\App\Http\Controllers\StockAdjustmentController::class, \'show\'], [$id]) }}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary btn-modal" data-container=".view_modal"><i class="fa fa-eye" aria-hidden="true"></i> @lang("messages.view")</button>
                 &nbsp;
                    <button type="button" data-href="{{  action([\App\Http\Controllers\StockAdjustmentController::class, \'destroy\'], [$id]) }}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-error delete_stock_adjustment '.$hide.'"><i class="fa fa-trash" aria-hidden="true"></i> @lang("messages.delete")</button>')
                ->removeColumn('id')
                ->editColumn(
                    'final_total',
                    function ($row) {
                        if (auth()->user()->can('view_purchase_price')) {
                            return $this->transactionUtil->num_f($row->final_total, true);                     
                         } else {
                            return '<span>-</span>';
                        }
                        
                    }
                )

                ->editColumn(
                    'total_amount_recovered',
                    function ($row) {
                        if (auth()->user()->can('view_purchase_price')) {
                            return $this->transactionUtil->num_f($row->total_amount_recovered, true);                    
                         } else {
                            return '<span>-</span>';
                        }
                    }
                )
                ->editColumn('additional_notes', fn ($row) => \App\Services\Loja\MotivoDoAjuste::comObservacao($row->motivo_do_ajuste, $row->additional_notes))
                ->editColumn('transaction_date', fn ($row) => \App\Services\Suprimentos\DataDoDocumento::mostrar($row->transaction_date))
                ->editColumn('adjustment_type', function ($row) {
                    return __('stock_adjustment.'.$row->adjustment_type);
                })
                ->setRowAttr([
                    'data-href' => function ($row) {
                        return  action([\App\Http\Controllers\StockAdjustmentController::class, 'show'], [$row->id]);
                    }, ])
                ->rawColumns(['final_total', 'action', 'total_amount_recovered'])
                ->make(true);
        }

        return $this->indexInertia();
    }

    /**
     * MWART Wave2 B5 — Inertia path para /stock-adjustments.
     *
     * Tier 0 IRREVOGÁVEL (ADR 0093): business_id sessão, queries scopadas.
     * Ownership filter `view_own_purchase` preservado.
     */
    private function indexInertia()
    {
        $business_id = request()->session()->get('user.business_id');
        $user = auth()->user();

        $query = Transaction::join('business_locations AS BL', 'transactions.location_id', '=', 'BL.id')
            ->leftJoin('users as u', 'transactions.created_by', '=', 'u.id')
            ->where('transactions.business_id', $business_id)
            ->where('transactions.type', 'stock_adjustment')
            ->select(
                'transactions.id',
                'transactions.transaction_date',
                'transactions.ref_no',
                'BL.name as location_name',
                'transactions.adjustment_type',
                'transactions.final_total',
                'transactions.total_amount_recovered',
                'transactions.additional_notes',
                'transactions.motivo_do_ajuste',
                DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) as added_by")
            );

        $permitted_locations = $user->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! $user->can('purchase.view') && $user->can('view_own_purchase')) {
            $query->where('transactions.created_by', request()->session()->get('user.id'));
        }

        if (request()->location_id) {
            $query->where('transactions.location_id', request()->location_id);
        }
        if (request()->start_date && request()->end_date) {
            $query->whereBetween(DB::raw('date(transaction_date)'), [
                request()->start_date,
                request()->end_date,
            ]);
        }

        $rows = $query
            ->orderByDesc('transactions.transaction_date')
            ->limit(200)
            ->get();

        // closure D-14: por business, não muda com filtro — pula no partial reload
        // (only: rows/filters do aplicar() no StockAdjustment/Index.tsx).
        $locationOptions = fn () => collect(BusinessLocation::forDropdown($business_id))
            ->map(fn ($name, $id) => ['id' => $id, 'label' => $name])
            ->values();

        $ve_custo = app(\App\Services\Estoque\CustoDaTransferencia::class)->veCusto((int) $business_id);

        return Inertia::render('StockAdjustment/Index', [
            'rows' => $rows->map(fn ($r) => [
                'id' => $r->id,
                'ref_no' => $r->ref_no ?? '',
                'transaction_date' => $r->transaction_date,
                'location_name' => $r->location_name,
                'adjustment_type' => $r->adjustment_type ?: 'normal',
                'final_total' => $ve_custo ? (float) $r->final_total : null,
                'total_amount_recovered' => (float) ($r->total_amount_recovered ?? 0),
                'additional_notes' => $r->additional_notes,
                'motivo' => \App\Services\Loja\MotivoDoAjuste::nome($r->getAttribute('motivo_do_ajuste')),
                'added_by' => trim(preg_replace('/\\s+/', ' ', $r->added_by ?? '')),
            ]),
            'filters' => [
                'location_id' => (string) (request()->location_id ?? ''),
                'start_date' => (string) (request()->start_date ?? ''),
                'end_date' => (string) (request()->end_date ?? ''),
            ],
            'business_locations' => $locationOptions,
            'permissions' => [
                'view' => $user->can('purchase.view') || $user->can('view_own_purchase'),
                'create' => $user->can('purchase.create'),
                'delete' => $user->can('purchase.delete'),
                'view_purchase_price' => $user->can('view_purchase_price'),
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
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockAdjustmentController::class, 'index']));
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        // A tela é a Page React; o formulário Blade foi apagado (cutover, 2026-10-27).
        return $this->createInertia($business_id, $business_locations);
    }

    /**
     * MWART Wave2 B5 — Inertia path para /stock-adjustments/create.
     *
     * Tier 0 IRREVOGÁVEL (ADR 0093): business_id validado em create().
     */
    private function createInertia(int $business_id, $business_locations)
    {
        $user = auth()->user();

        return Inertia::render('StockAdjustment/Create', [
            'business_locations' => $business_locations,
            'default_datetime' => now()->format('Y-m-d H:i:s'),
            'motivos' => \App\Services\Loja\MotivoDoAjuste::MOTIVOS,
            'permissions' => [
                'view_purchase_price' => $user->can('view_purchase_price'),
                // UI-only: decide apenas o `readonly` do campo na tela — o servidor não re-checa
                // esta permissão no save (US-GOV-059).
                'edit_price' => $user->can('edit_purchase_price'),
            ],
        ]);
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
        // UC-VLOJ-237: opcional. Não muda valor nem estoque, só diz por quê.
        $motivo = $request->validate(['motivo_do_ajuste' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Services\Loja\MotivoDoAjuste::MOTIVOS))]])['motivo_do_ajuste'] ?? null;

        // US-ESTOQUE-006: conferido no servidor, antes de gravar.
        $negocio = (int) $request->session()->get('user.business_id');
        $porta = app(PortaDoMovimento::class);
        $porta->filial($negocio, $request->input('location_id'));
        $porta->situacao($request->input('adjustment_type'), ['normal' => '', 'abnormal' => ''], 'adjustment_type');
        $porta->itens($negocio, $request->input('products'), 'products', ['unit_price']);
        app(\App\Services\Estoque\CustoDaTransferencia::class)->completar($request, $negocio, (int) $request->input('location_id'));
        // O total é Σ quantidade × custo, a mesma conta da tela; o que o navegador manda não entra.
        $total = round(collect((array) $request->input('products'))
            ->sum(fn ($p) => $porta->numero($p['quantity']) * $porta->numero($p['unit_price'] ?? null)), 4);
        if ($porta->numero($request->input('total_amount_recovered')) < 0) {
            $porta->recusar('total_amount_recovered', 'O valor recuperado não pode ser negativo.');
        }

        try {
            DB::beginTransaction();

            $input_data = $request->only(['location_id', 'transaction_date', 'adjustment_type', 'additional_notes', 'total_amount_recovered', 'final_total', 'ref_no']);
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockAdjustmentController::class, 'index']));
            }

            $user_id = $request->session()->get('user.id');

            $input_data['final_total'] = $total;
            $input_data['type'] = 'stock_adjustment';
            $input_data['motivo_do_ajuste'] = $motivo ?: null;
            $input_data['business_id'] = $business_id;
            $input_data['created_by'] = $user_id;
            // A tela React manda a data em ISO (o que o <input type="datetime-local"> produz); a
            // Blade manda no formato da empresa. `uf_datetime_input` aceita os dois e, fora do ISO,
            // cai no mesmo `uf_date()` de antes. Não mexe em valor nem em estoque.
            $input_data['transaction_date'] = $this->productUtil->uf_datetime_input($input_data['transaction_date']);
            $input_data['total_amount_recovered'] = $this->productUtil->num_uf($input_data['total_amount_recovered']);

            //Update reference count
            $ref_count = $this->productUtil->setAndGetReferenceCount('stock_adjustment');
            //Generate reference number
            if (empty($input_data['ref_no'])) {
                $input_data['ref_no'] = $this->productUtil->generateReferenceNumber('stock_adjustment', $ref_count);
            }

            $products = $request->input('products');
            $doBloqueado = 0.0;

            if (! empty($products)) {
                $product_data = [];

                foreach ($products as $product) {
                    $adjustment_line = [
                        'product_id' => $product['product_id'],
                        'variation_id' => $product['variation_id'],
                        'quantity' => $this->productUtil->num_uf($product['quantity']),
                        'unit_price' => $this->productUtil->num_uf($product['unit_price']),
                    ];
                    if (! empty($product['lot_no_line_id'])) {
                        //Add lot_no_line_id to stock adjustment line
                        $adjustment_line['lot_no_line_id'] = $product['lot_no_line_id'];
                    }
                    $product_data[] = $adjustment_line;

                    //Decrease available quantity
                    $this->productUtil->decreaseProductQuantity(
                        $product['product_id'],
                        $product['variation_id'],
                        $input_data['location_id'],
                        $this->productUtil->num_uf($product['quantity'])
                    );
                }

                $stock_adjustment = Transaction::create($input_data);
                $stock_adjustment->stock_adjustment_lines()->createMany($product_data);

                //Map Stock adjustment & Purchase.
                $business = ['id' => $business_id,
                    'accounting_method' => $request->session()->get('business.accounting_method'),
                    'location_id' => $input_data['location_id'],
                ];
                $this->transactionUtil->mapPurchaseSell($business, $stock_adjustment->stock_adjustment_lines, 'stock_adjustment');
                $doBloqueado = app(EnderecosDoEstoque::class)->baixarDoBloqueado((int) $business_id, (int) $stock_adjustment->id, (int) $input_data['location_id'], $stock_adjustment->getRelationValue('stock_adjustment_lines')); // UC-SUPRI-71

                event(new StockAdjustmentCreatedOrModified($stock_adjustment, 'added'));

                $this->transactionUtil->activityLog($stock_adjustment, 'added', null, [], false);
            }

            $output = ['success' => 1,
                'msg' => __('stock_adjustment.stock_adjustment_added_successfully').($doBloqueado > 0 ? ' Do endereço bloqueado saíram '.Listas::br($doBloqueado).'.' : ''),
            ];

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $msg = trans('messages.something_went_wrong');

            if (get_class($e) == \App\Exceptions\PurchaseSellMismatch::class) {
                $msg = $e->getMessage();
            }

            $output = ['success' => 0,
                'msg' => $msg,
            ];
        }

        return redirect('stock-adjustments')->with('status', $output);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response|\Illuminate\Http\JsonResponse|\Illuminate\View\View
     */
    public function show($id)
    {
        if (! auth()->user()->can('purchase.view')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');
        $stock_adjustment = Transaction::where('transactions.business_id', $business_id)
                    ->where('transactions.id', $id)
                    ->where('transactions.type', 'stock_adjustment')
                    ->with(['stock_adjustment_lines', 'location', 'business', 'stock_adjustment_lines.variation', 'stock_adjustment_lines.variation.product', 'stock_adjustment_lines.variation.product_variation', 'stock_adjustment_lines.lot_details'])
                    ->first();

        // Sem isto, id inexistente ou de outro business renderizava o modal com `null`.
        if (empty($stock_adjustment)) {
            abort(404);
        }

        $lot_n_exp_enabled = false;
        if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
            $lot_n_exp_enabled = true;
        }

        $activities = Activity::forSubject($stock_adjustment)
           ->with(['causer', 'subject'])
           ->latest()
           ->get();

        // O "Ver" da lista React pede JSON e abre o detalhe num diálogo. A visita Inertia
        // (`router.visit`) recebia este fragmento de modal Blade, que não é resposta Inertia.
        // O DataTable do Blade carrega o fragmento por AJAX HTML e segue no `view()` abaixo.
        if (request()->wantsJson() && ! request()->header('X-Inertia')) {
            return response()->json($this->detalheJson($stock_adjustment, $lot_n_exp_enabled));
        }

        $ve_custo = app(\App\Services\Estoque\CustoDaTransferencia::class)->veCusto((int) $business_id);

        return view('stock_adjustment.show')
                ->with(compact('stock_adjustment', 'lot_n_exp_enabled', 'activities', 've_custo'));
    }

    /**
     * Os mesmos dados do modal `stock_adjustment/show.blade.php`, para o diálogo da lista React.
     * Só leitura. Valores só com `view_purchase_price`, como as colunas da lista.
     */
    private function detalheJson($stock_adjustment, bool $lot_n_exp_enabled): array
    {
        $pode_ver_preco = auth()->user()->can('view_purchase_price');

        $linhas = $stock_adjustment->stock_adjustment_lines->map(fn ($l) => [
            'produto' => optional($l->variation)->full_name,
            'lote' => $lot_n_exp_enabled ? optional($l->lot_details)->lot_number : null,
            'validade' => $lot_n_exp_enabled ? optional($l->lot_details)->exp_date : null,
            'quantidade' => (float) $l->quantity,
            'preco_unitario' => $pode_ver_preco ? (float) $l->unit_price : null,
            'subtotal' => $pode_ver_preco ? (float) $l->unit_price * (float) $l->quantity : null,
        ])->values();

        return [
            'id' => $stock_adjustment->id,
            'ref_no' => $stock_adjustment->ref_no,
            'transaction_date' => $stock_adjustment->transaction_date,
            'local' => optional($stock_adjustment->location)->name,
            'adjustment_type' => $stock_adjustment->adjustment_type,
            'tipo' => __('stock_adjustment.' . $stock_adjustment->adjustment_type),
            'additional_notes' => $stock_adjustment->additional_notes,
            'motivo' => \App\Services\Loja\MotivoDoAjuste::nome($stock_adjustment->motivo_do_ajuste),
            'pode_ver_preco' => $pode_ver_preco,
            'linhas' => $linhas,
            'final_total' => $pode_ver_preco ? (float) $stock_adjustment->final_total : null,
            'total_amount_recovered' => $pode_ver_preco ? (float) $stock_adjustment->total_amount_recovered : null,
        ];
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Transaction  $stockAdjustment
     * @return \Illuminate\Http\Response
     */
    public function edit(Transaction $stockAdjustment)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Transaction  $stockAdjustment
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Transaction $stockAdjustment)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        return $this->respostaDaExclusao($this->excluir($id), 'stock-adjustments', (int) $id);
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

        // Tier 0 (ADR 0093): o ajuste é procurado na empresa da sessão. Antes a busca era só pelo id,
        // e um usuário de outra empresa excluía o ajuste (e devolvia o estoque) pelo número.
        // Fora do try: o catch abaixo engoliria o 404 e responderia 200.
        $business_id = request()->session()->get('user.business_id');
        if (! Transaction::where('business_id', $business_id)->where('type', 'stock_adjustment')->whereKey($id)->exists()) {
            abort(404);
        }
        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusa((int) $business_id, 'excluir ajuste', Transaction::whereKey($id)->value('location_id'));
        if ($lojaAlheia !== null) {
            return ['success' => 0, 'msg' => $lojaAlheia];
        }

        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) request()->session()->get('user.business_id'), 'excluir ajuste', $id); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return ['success' => 0, 'msg' => $lojaAlheia];
        }

        // Consignação (onda 8): o ajuste da remessa só sai cancelando a remessa.
        // US-ESTOQUE-061/062: o aparelho desmontado e a peça do técnico se desfazem na tela deles.
        $trava = app(\App\Domain\Devolucao\Services\TravaDaConsignacao::class)->doAjuste((int) $business_id, (int) $id)
            ?? app(\App\Services\Suprimentos\AjusteDaAssistencia::class)->trava((int) $business_id, (int) $id);
        if ($trava !== null) {
            return ['success' => 0, 'msg' => $trava];
        }

        try {
            if (request()->ajax()) {
                DB::beginTransaction();

                $stock_adjustment = Transaction::where('id', $id)
                                    ->where('business_id', $business_id)
                                    ->where('type', 'stock_adjustment')
                                    ->with(['stock_adjustment_lines'])
                                    ->first();

                //Add deleted product quantity to available quantity
                $stock_adjustment_lines = $stock_adjustment->stock_adjustment_lines;
                if (! empty($stock_adjustment_lines)) {
                    $line_ids = [];
                    foreach ($stock_adjustment_lines as $stock_adjustment_line) {
                        $this->productUtil->updateProductQuantity(
                            $stock_adjustment->location_id,
                            $stock_adjustment_line->product_id,
                            $stock_adjustment_line->variation_id,
                            (float) $stock_adjustment_line->quantity,
                            0,
                            null,
                            false
                        );
                        $line_ids[] = $stock_adjustment_line->id;
                    }

                    $this->transactionUtil->mapPurchaseQuantityForDeleteStockAdjustment($line_ids);
                }
                app(EnderecosDoEstoque::class)->devolverAoBloqueado((int) $business_id, (int) $stock_adjustment->id); // UC-SUPRI-71
                $stock_adjustment->delete();

                event( new StockAdjustmentCreatedOrModified($stock_adjustment, 'deleted'));


                //Remove Mapping between stock adjustment & purchase.

                $output = ['success' => 1,
                    'msg' => __('stock_adjustment.delete_success'),
                ];

                DB::commit();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Return product rows
     *
     * @param  Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getProductRow(Request $request)
    {
        if (request()->ajax()) {
            $row_index = $request->input('row_index');
            $variation_id = $request->input('variation_id');
            $location_id = $request->input('location_id');

            $business_id = $request->session()->get('user.business_id');
            $product = $this->productUtil->getDetailsFromVariation($variation_id, $business_id, $location_id);
            $product->formatted_qty_available = $this->productUtil->num_f($product->qty_available);
            if (! app(\App\Services\Estoque\CustoDaTransferencia::class)->veCusto((int) $business_id)) {
                $product->setAttribute('last_purchased_price', 0);
            }
            $type = ! empty($request->input('type')) ? $request->input('type') : 'stock_adjustment';

            //Get lot number dropdown if enabled
            $lot_numbers = [];
            if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
                $lot_number_obj = $this->transactionUtil->getLotNumbersFromVariation($variation_id, $business_id, $location_id, true);
                foreach ($lot_number_obj as $lot_number) {
                    $lot_number->qty_formated = $this->productUtil->num_f($lot_number->qty_available);
                    $lot_numbers[] = $lot_number;
                }
            }
            $product->lot_numbers = $lot_numbers;

            $sub_units = $this->productUtil->getSubUnits($business_id, $product->unit_id, false, $product->id);
            // Só o formulário Blade de transferência (edição) ainda pede a linha em HTML; a do
            // ajuste saiu com o formulário Blade de ajuste (cutover, 2026-10-27).
            abort_unless($type == 'stock_transfer', 404);

            return view('stock_transfer.partials.product_table_row')
                ->with(compact('product', 'row_index', 'sub_units'));
        }
    }

    /**
     * Sets expired purchase line as stock adjustmnet
     *
     * @param  int  $purchase_line_id
     * @return json $output
     */
    public function removeExpiredStock($purchase_line_id)
    {
        if (! auth()->user()->can('purchase.delete')) {
            abort(403, 'Unauthorized action.');
        }

        // Tier 0 (ADR 0093): a linha de compra precisa ser da empresa da sessão (purchase_lines não tem
        // business_id; o dono é a transação). Antes a busca era só pelo id, e o descarte de vencidos
        // baixava o estoque e criava ajuste sobre a compra de outra empresa.
        // Fora do try: o catch abaixo engoliria o 404 e responderia 200.
        $business_id = request()->session()->get('user.business_id');
        $comprasDaEmpresa = Transaction::where('business_id', $business_id)->select('id');
        if (! PurchaseLine::whereKey($purchase_line_id)->whereIn('transaction_id', $comprasDaEmpresa)->exists()) {
            abort(404);
        }

        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) $business_id, 'descartar peça vencida', PurchaseLine::whereKey($purchase_line_id)->value('transaction_id')); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return ['success' => 0, 'msg' => $lojaAlheia]; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
        }

        try {
            $purchase_line = PurchaseLine::where('id', $purchase_line_id)
                                    ->whereIn('transaction_id', $comprasDaEmpresa)
                                    ->with(['transaction'])
                                    ->first();

            if (! empty($purchase_line)) {
                DB::beginTransaction();

                $qty_unsold = $purchase_line->quantity - $purchase_line->quantity_sold - $purchase_line->quantity_adjusted - $purchase_line->quantity_returned;
                $final_total = $purchase_line->purchase_price_inc_tax * $qty_unsold;

                $user_id = request()->session()->get('user.id');
                $business_id = request()->session()->get('user.business_id');

                //Update reference count
                $ref_count = $this->productUtil->setAndGetReferenceCount('stock_adjustment');

                $stock_adjstmt_data = [
                    'type' => 'stock_adjustment',
                    'business_id' => $business_id,
                    'created_by' => $user_id,
                    'transaction_date' => \Carbon::now()->format('Y-m-d'),
                    'total_amount_recovered' => 0,
                    'location_id' => $purchase_line->transaction->location_id,
                    'adjustment_type' => 'normal',
                    'final_total' => $final_total,
                    'ref_no' => $this->productUtil->generateReferenceNumber('stock_adjustment', $ref_count),
                ];

                //Create stock adjustment transaction
                $stock_adjustment = Transaction::create($stock_adjstmt_data);

                $stock_adjustment_line = [
                    'product_id' => $purchase_line->product_id,
                    'variation_id' => $purchase_line->variation_id,
                    'quantity' => $qty_unsold,
                    'unit_price' => $purchase_line->purchase_price_inc_tax,
                    'removed_purchase_line' => $purchase_line->id,
                ];

                //Create stock adjustment line with the purchase line
                $stock_adjustment->stock_adjustment_lines()->create($stock_adjustment_line);

                //Decrease available quantity
                $this->productUtil->decreaseProductQuantity(
                    $purchase_line->product_id,
                    $purchase_line->variation_id,
                    $purchase_line->transaction->location_id,
                    $qty_unsold
                );

                //Map Stock adjustment & Purchase.
                $business = ['id' => $business_id,
                    'accounting_method' => request()->session()->get('business.accounting_method'),
                    'location_id' => $purchase_line->transaction->location_id,
                ];
                $this->transactionUtil->mapPurchaseSell($business, $stock_adjustment->stock_adjustment_lines, 'stock_adjustment', false, $purchase_line->id);
                app(EnderecosDoEstoque::class)->baixarDoBloqueado((int) $business_id, (int) $stock_adjustment->id, (int) $stock_adjustment->getAttribute('location_id'), $stock_adjustment->getRelationValue('stock_adjustment_lines')); // UC-SUPRI-71

                DB::commit();

                $output = ['success' => 1,
                    'msg' => __('lang_v1.stock_removed_successfully'),
                ];
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $msg = trans('messages.something_went_wrong');

            if (get_class($e) == \App\Exceptions\PurchaseSellMismatch::class) {
                $msg = $e->getMessage();
            }

            $output = ['success' => 0,
                'msg' => $msg,
            ];
        }

        return $output;
    }
}
