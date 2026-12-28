<?php

namespace App\Http\Controllers;

use App\Brands;
use App\BusinessLocation;
use App\Category;
use App\PurchaseLine;
use App\Services\Estoque\PortaDoMovimento;
use App\TaxRate;
use App\Transaction;
use App\Services\FeatureFlagService;
use App\Utils\TransactionUtil;
use App\Utils\Util;
use App\Variation;
use App\VariationLocationDetails;
use DB;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Yajra\DataTables\Facades\DataTables;

class PurchaseRequisitionController extends Controller
{
    /**
     * Flag da tela React (thread compras/playbook/07, F3). Convenção `useV2<Modulo><Tela>`. Sem a chave no GrowthBook
     * o FeatureFlagService cai no fallbackDefaults, que não a lista: default OFF, a Blade segue servindo.
     *
     * @see memory/requisitos/Compras/_telas/RUNBOOK-purchase-requisition-index.md
     */
    private const FLAG_V2 = 'useV2ComprasRequisicoes';

    /** Teto de linhas da tela React; acima disso ela avisa e manda para a tela clássica, que pagina no servidor. */
    private const LIMITE_TELA = 1000;

    /**
     * Status da requisição (ordered · partial · completed), montados no construtor. Declarada para a tela React
     * (thread compras/playbook/07) e para o PHPStan, que acusava acesso a propriedade dinâmica.
     *
     * @var array<string, array{label: string, class: string}>
     */
    protected $purchaseRequisitionStatuses = [];

    protected $commonUtil;

    protected $transactionUtil;

    /**
     * Constructor
     *
     * @param  Util  $commonUtil
     * @return void
     */
    public function __construct(Util $commonUtil, TransactionUtil $transactionUtil)
    {
        $this->commonUtil = $commonUtil;
        $this->transactionUtil = $transactionUtil;

        $this->purchaseRequisitionStatuses = [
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
        if (! auth()->user()->can('purchase_requisition.view_all') && ! auth()->user()->can('purchase_requisition.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // `! inertia()`: o Inertia v3 manda `X-Requested-With` em toda visita; sem esta perna o ramo DataTable engoliria a tela React.
        if (request()->ajax() && ! request()->inertia()) {
            $purchase_requisitions = $this->consultaRequisicoes((int) $business_id, request());

            return Datatables::of($purchase_requisitions)
                ->addColumn('action', function ($row) {
                    $html = '<div class="btn-group">
                            <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max  dropdown-toggle" 
                                data-toggle="dropdown" aria-expanded="false">'.
                                __('messages.actions').
                                '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                                </span>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-left" role="menu">';
                    $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\PurchaseRequisitionController::class, 'show'], [$row->id]).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-eye" aria-hidden="true"></i>'.__('messages.view').'</a></li>';

                    if (auth()->user()->can('purchase_requisition.delete')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseRequisitionController::class, 'destroy'], [$row->id]).'" class="delete-purchase-requisition"><i class="fas fa-trash"></i>'.__('messages.delete').'</a></li>';
                    }

                    $html .= '</ul></div>';

                    return $html;
                })
                ->removeColumn('id')
                ->editColumn('delivery_date', fn ($row) => \App\Services\Suprimentos\DataDoDocumento::mostrar($row->delivery_date))
                ->editColumn('transaction_date', fn ($row) => \App\Services\Suprimentos\DataDoDocumento::mostrar($row->transaction_date))
                ->editColumn('status', function ($row) {
                    $status = '';
                    $order_statuses = $this->purchaseRequisitionStatuses;
                    if (array_key_exists($row->status, $order_statuses)) {
                        $status = '<span class="label '.$order_statuses[$row->status]['class']
                            .'" >'.$order_statuses[$row->status]['label'].'</span>';
                    }

                    return $status;
                })
                ->setRowAttr([
                    'data-href' => function ($row) {
                        return  action([\App\Http\Controllers\PurchaseRequisitionController::class, 'show'], [$row->id]);
                    }, ])
                ->rawColumns(['status', 'action'])
                ->make(true);
        }

        // Tela React (thread compras/playbook/07, F3) atrás da flag, por negócio. `?legacy=1` mantém a Blade
        // alcançável com a flag ligada: ver e excluir seguem no modal dela.
        if (! request()->boolean('legacy') && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => $business_id])) {
            return Inertia::render('PurchaseRequisition/Index', [
                'filtros' => [
                    'location_id' => request()->input('location_id') ?: null,
                    'status' => request()->input('status') ?: null,
                ],
                'permissoes' => [
                    'criar' => auth()->user()->can('purchase_requisition.create'),
                    // Onda E parte 3: "Comprar" na necessidade abre a compra com o insumo (`/purchases/create?produto=`).
                    'comprar' => auth()->user()->can('purchase.create'),
                ],
                'requisicoes' => Inertia::defer(fn () => $this->requisicoesDaTela((int) $business_id, request())),
                'opcoes' => Inertia::defer(fn () => $this->opcoesFiltroRequisicoes((int) $business_id)),
                // US-COM-030 (MRP): o que falta comprar somando OS e estoque mínimo, por local permitido.
                'necessidade' => Inertia::defer(fn () => $this->necessidadeDeCompra((int) $business_id, request())),
            ]);
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        $purchaseRequisitionStatuses = [];
        foreach ($this->purchaseRequisitionStatuses as $key => $value) {
            $purchaseRequisitionStatuses[$key] = $value['label'];
        }

        return view('purchase_requisition.index')->with(compact('business_locations', 'purchaseRequisitionStatuses'));
    }

    /**
     * Requisições de compra do negócio — o MESMO SQL para a DataTable da Blade e para a tela React (thread
     * compras/playbook/07). Movido do index() sem reescrever: escopo por negócio, tipo, locais permitidos,
     * "ver as próprias" e os filtros da Blade. Travado por RequisicoesCompraBaselineTest.
     */
    private function consultaRequisicoes(int $business_id, Request $request)
    {
        $purchase_requisitions = Transaction::join(
                    'business_locations AS BS',
                    'transactions.location_id',
                    '=',
                    'BS.id'
                )
                ->join('users as u', 'transactions.created_by', '=', 'u.id')
                // UC-REQMIN-07: a requisição pelo estoque mínimo nasce com o fornecedor da última compra.
                ->leftJoin('contacts as c', function ($j) use ($business_id) {
                    $j->on('transactions.contact_id', '=', 'c.id')->where('c.business_id', $business_id);
                })
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', 'purchase_requisition')
                ->select(
                    'transactions.id',
                    'transactions.delivery_date',
                    'transactions.ref_no',
                    'transactions.status',
                    'BS.name as location_name',
                    'transactions.transaction_date',
                    DB::raw("COALESCE(NULLIF(c.supplier_business_name, ''), c.name) as fornecedor"),
                    DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) as added_by")
                )
                ->groupBy('transactions.id');

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $purchase_requisitions->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! empty($request->location_id)) {
            $purchase_requisitions->where('transactions.location_id', $request->location_id);
        }

        if (! empty($request->status)) {
            $purchase_requisitions->where('transactions.status', $request->status);
        }

        if (! empty($request->start_date) && ! empty($request->end_date)) {
            $start = $request->start_date;
            $end = $request->end_date;
            $purchase_requisitions->whereDate('transactions.transaction_date', '>=', $start)
                        ->whereDate('transactions.transaction_date', '<=', $end);
        }

        if (! empty($request->required_by_start) && ! empty($request->required_by_end)) {
            $start = $request->required_by_start;
            $end = $request->required_by_end;
            $purchase_requisitions->whereDate('transactions.delivery_date', '>=', $start)
                        ->whereDate('transactions.delivery_date', '<=', $end);
        }

        if (! auth()->user()->can('purchase_requisition.view_all') && auth()->user()->can('purchase_requisition.view_own')) {
            $purchase_requisitions->where('transactions.created_by', $request->session()->get('user.id'));
        }

        if (! empty($request->from_dashboard)) {
            $purchase_requisitions->where('transactions.status', '!=', 'completed');
        }

        return $purchase_requisitions;
    }

    /**
     * Requisições no shape da tela React. Data e "necessário até" saem formatadas pela MESMA expressão da diretiva
     * `@format_datetime` que as colunas da Blade usam — a tela não formata data.
     */
    private function requisicoesDaTela(int $business_id, Request $request): array
    {
        $statuses = $this->purchaseRequisitionStatuses;
        $linhas = $this->consultaRequisicoes($business_id, $request)
            ->orderBy('transactions.transaction_date', 'desc')
            ->limit(self::LIMITE_TELA + 1)
            ->get();
        $truncado = $linhas->count() > self::LIMITE_TELA;
        $linhas = $linhas->take(self::LIMITE_TELA);

        $requisicoes = $linhas->map(fn ($row) => [
            'id' => (int) $row->id,
            'data' => $this->formatarDataComoBlade($row->transaction_date),
            'ref' => $row->ref_no,
            'local' => $row->location_name,
            'status' => $row->status,
            'status_rotulo' => $statuses[$row->status]['label'] ?? $row->status,
            'necessario_ate' => $this->formatarDataComoBlade($row->delivery_date),
            'adicionado_por' => trim(preg_replace('/\s+/', ' ', (string) $row->added_by)),
            'fornecedor' => $row->fornecedor,
        ])->values();

        return [
            'linhas' => $requisicoes->all(),
            'truncado' => $truncado,
            'kpis' => [
                'sem_pedido' => $requisicoes->where('status', 'ordered')->count(),
                'parciais' => $requisicoes->where('status', 'partial')->count(),
            ],
        ];
    }

    /** Opções dos filtros — as mesmas listas que a Blade monta para os selects. */
    /**
     * US-COM-030 — necessidade de compra (MRP) para a tela de requisições. O cálculo é do
     * `Modules\Compras\Services\NecessidadeDeCompra`; aqui só se aplicam os locais permitidos (R3 do
     * charter), o filtro de local da tela, e se trocam ids por nomes. A data vem formatada como na
     * Blade (`date_format` da empresa): a tela não formata data.
     *
     * @return list<array<string,mixed>>|null null quando o módulo Compras não está no código
     */
    private function necessidadeDeCompra(int $business_id, Request $request): ?array
    {
        if (! class_exists(\Modules\Compras\Services\NecessidadeDeCompra::class)) {
            return null;
        }

        $linhas = app(\Modules\Compras\Services\NecessidadeDeCompra::class)->listar($business_id);
        $permitidos = auth()->user()->permitted_locations();
        $filtro = $request->input('location_id');
        $linhas = array_values(array_filter($linhas, fn ($l) => ($permitidos === 'all' || in_array($l['location_id'], (array) $permitidos))
            && (empty($filtro) || (int) $filtro === $l['location_id'])));

        $locais = BusinessLocation::where('business_id', $business_id)->pluck('name', 'id');
        $fornecedores = \App\Contact::where('business_id', $business_id)
            ->whereIn('id', array_filter(array_column($linhas, 'fornecedor_id')))
            ->get(['id', 'name', 'supplier_business_name'])
            ->mapWithKeys(fn ($c) => [$c->id => $c->supplier_business_name ?: $c->name]);
        $formato = (string) ($request->session()->get('business.date_format') ?: 'd/m/Y');

        return array_map(fn ($l) => [
            'chave' => $l['location_id'].':'.$l['variation_id'],
            'product_id' => (int) $l['product_id'],
            'insumo' => $l['nome'],
            'local' => $locais[$l['location_id']] ?? '',
            'fornecedor' => $l['fornecedor_id'] !== null ? ($fornecedores[$l['fornecedor_id']] ?? null) : null,
            'saldo' => (float) $l['saldo'],
            'bloqueado' => (float) $l['bloqueado'],
            'comprometido' => (float) $l['comprometido'],
            'minimo' => (float) $l['minimo'],
            'a_caminho' => (float) $l['a_caminho'],
            'necessidade' => (float) $l['necessidade'],
            'prazo_dias' => $l['prazo_dias'],
            'pedir_ate' => \Illuminate\Support\Carbon::parse($l['pedir_ate'])->format($formato),
            'atrasado' => $l['atrasado'],
        ], $linhas);
    }

    private function opcoesFiltroRequisicoes(int $business_id): array
    {
        $status = [];
        foreach ($this->purchaseRequisitionStatuses as $key => $value) {
            $status[$key] = $value['label'];
        }

        return [
            'locais' => BusinessLocation::forDropdown($business_id),
            'status' => $status,
        ];
    }

    /**
     * A mesma data da coluna da Blade: a da ADR 0066, ou a hora certa na empresa que ligou (US-ESTOQUE-016). Vazio sai nulo.
     */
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
        if (! auth()->user()->can('purchase_requisition.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $business_locations = BusinessLocation::forDropdown($business_id);

        $categories = Category::forDropdown($business_id, 'product');

        $brands = Brands::forDropdown($business_id);

        return view('purchase_requisition.create')->with(compact('business_locations', 'categories', 'brands'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('purchase_requisition.create')) {
            abort(403, 'Unauthorized action.');
        }

        // Tier 0 (ADR 0093) — fora do try de propósito: dentro dele o 422 virava o
        // "algo deu errado" do catch genérico.
        $this->assertLocalEVariacoesDoNegocio($request);
        $this->assertHaQuantidade($request);

        try {
            $business_id = request()->session()->get('user.business_id');

            $transaction_data = [
                'business_id' => $business_id,
                'location_id' => $request->input('location_id'),
                'type' => 'purchase_requisition',
                'status' => 'ordered',
                'created_by' => auth()->user()->id,
                'transaction_date' => \Carbon::now()->toDateTimeString(),
            ];

            $transaction_data['delivery_date'] = ! empty($request->input('delivery_date')) ? $this->commonUtil->uf_date($request->input('delivery_date'), true) : null;

            $purchase_lines = [];
            foreach ($request->input('purchases') as $purchase_line) {
                $quantity = isset($purchase_line['quantity']) ? $this->commonUtil->num_uf($purchase_line['quantity']) : 0;
                $secondary_unit_quantity = isset($purchase_line['secondary_unit_quantity']) ? $this->commonUtil->num_uf($purchase_line['secondary_unit_quantity']) : 0;

                if (! empty($quantity) || ! empty($secondary_unit_quantity)) {
                    $purchase_lines[] = [
                        'variation_id' => $purchase_line['variation_id'],
                        'product_id' => $purchase_line['product_id'],
                        'quantity' => $quantity,
                        'purchase_price_inc_tax' => 0,
                        'item_tax' => 0,
                        'secondary_unit_quantity' => $secondary_unit_quantity,
                    ];
                }
            }

            DB::beginTransaction();

            //Update reference count
            $ref_count = $this->commonUtil->setAndGetReferenceCount($transaction_data['type']);
            //Generate reference number
            if (empty($transaction_data['ref_no'])) {
                $transaction_data['ref_no'] = $this->commonUtil->generateReferenceNumber($transaction_data['type'], $ref_count);
            }

            $purchase_requisition = Transaction::create($transaction_data);
            $purchase_requisition->purchase_lines()->createMany($purchase_lines);

            DB::commit();

            $output = ['success' => 1,
                'msg' => __('lang_v1.added_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }
        // UC-VLOJ-177: a tela de mínimo e máximo grava uma por loja e precisa saber de cada uma.
        if ($request->expectsJson()) {
            // @phpstan-ignore return.type (o docblock legado diz Response; as duas saídas são respostas HTTP)
            return response()->json($output + (isset($purchase_requisition) ? ['ref_no' => $purchase_requisition->ref_no] : []), $output['success'] ? 200 : 422);
        }

        return redirect()->action([\App\Http\Controllers\PurchaseRequisitionController::class, 'index'])->with('status', $output);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('purchase_requisition.view_all') && ! auth()->user()->can('purchase_requisition.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $query = Transaction::where('business_id', $business_id)
                        ->where('type', 'purchase_requisition')
                        ->where('id', $id)
                            ->with(
                                'purchase_lines',
                                'purchase_lines.product',
                                'purchase_lines.product.unit',
                                'purchase_lines.product.second_unit',
                                'purchase_lines.variations',
                                'purchase_lines.variations.product_variation',
                                'location',
                                'sales_person'
                            );

        $purchase = $query->firstOrFail();

        return view('purchase_requisition.show')
                ->with(compact('purchase'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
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
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('purchase_requisition.delete')) {
            abort(403, 'Unauthorized action.');
        }
        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) request()->session()->get('user.business_id'), 'excluir requisição', $id); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return ['success' => false, 'msg' => $lojaAlheia]; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
        }

        try {
            if (request()->ajax()) {
                $business_id = request()->session()->get('user.business_id');

                $transaction = Transaction::where('business_id', $business_id)
                                ->where('type', 'purchase_requisition')
                                ->with(['purchase_lines'])
                                ->find($id);

                //unset purchase_order_line_id if set
                PurchaseLine::whereIn('purchase_requisition_line_id', $transaction->purchase_lines->pluck('id'))
                        ->update(['purchase_requisition_line_id' => null]);

                $transaction->delete();

                $output = ['success' => true,
                    'msg' => __('lang_v1.deleted_success'),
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

    public function getRequisitionProducts()
    {
        // D3: lista de produtos para montar a requisição; mesma permissão do create().
        if (! auth()->user()->can('purchase_requisition.create')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            // UC-REQC-12: o que está em endereço bloqueado não conta no saldo, como em "O que comprar".
            $bloqueadas = app(\App\Services\Suprimentos\MercadoriaPresa::class)->bloqueadas((int) $business_id);

            $query = VariationLocationDetails::join(
                'product_variations as pv',
                'variation_location_details.product_variation_id',
                '=',
                'pv.id'
            )
                    ->join(
                        'variations as v',
                        'variation_location_details.variation_id',
                        '=',
                        'v.id'
                    )
                    ->join(
                        'products as p',
                        'variation_location_details.product_id',
                        '=',
                        'p.id'
                    )
                    ->leftjoin(
                        'business_locations as l',
                        'variation_location_details.location_id',
                        '=',
                        'l.id'
                    )
                    ->leftjoin('units as u', 'p.unit_id', '=', 'u.id')
                    ->leftjoin('units as su', 'p.secondary_unit_id', '=', 'su.id')
                    ->where('p.business_id', $business_id)
                    ->where('p.enable_stock', 1)
                    ->where('p.is_inactive', 0)
                    ->whereNull('v.deleted_at')
                    ->whereNotNull('p.alert_quantity')
                    ->where(function ($q) use ($bloqueadas) {
                        $q->whereRaw('variation_location_details.qty_available <= p.alert_quantity');
                        foreach ($bloqueadas as $variacao => $porFilial) {
                            foreach ($porFilial as $filial => $quantidade) {
                                $q->orWhere(fn ($w) => $w->where('variation_location_details.variation_id', $variacao)->where('variation_location_details.location_id', $filial)
                                    ->whereRaw('variation_location_details.qty_available - ? <= p.alert_quantity', [$quantidade]));
                            }
                        }
                    });

            //Check for permitted locations of a user
            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $query->whereIn('variation_location_details.location_id', $permitted_locations);
            }

            if (! empty(request()->input('location_id'))) {
                $query->where('variation_location_details.location_id', request()->input('location_id'));
            }
            $query->whereNotIn('variation_location_details.location_id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais((int) $business_id)); // US-ESTOQUE-020
            if (! empty(request()->input('brand_id'))) {
                $query->whereIn('p.brand_id', request()->input('brand_id'));
            }

            if (! empty(request()->input('category_id'))) {
                $query->whereIn('p.category_id', request()->input('category_id'));
            }

            $products = $query->select(
                'p.name as product',
                'p.type',
                'p.sku',
                'p.alert_quantity',
                'pv.name as product_variation',
                'v.name as variation',
                'v.sub_sku',
                'l.name as location',
                'variation_location_details.location_id',
                'variation_location_details.qty_available as stock',
                'u.short_name as unit',
                'v.id as variation_id',
                'p.id as product_id',
                'u.allow_decimal',
                'su.short_name as second_unit',
                'su.allow_decimal as su_allow_decimal'

            )
            ->groupBy('v.id')
            ->get()
            ->each(fn ($p) => $p->setAttribute('bloqueado', $bloqueadas[$p->variation_id][$p->location_id] ?? 0.0));

            return view('purchase_requisition.product_list')->with(compact('products'));
        }
    }

    /** Requisição pede ao menos um item com quantidade, e nenhuma quantidade é negativa (US-ESTOQUE-006). */
    private function assertHaQuantidade(Request $request): void
    {
        $porta = app(PortaDoMovimento::class);
        $algum = false;
        foreach ((array) $request->input('purchases', []) as $i => $item) {
            foreach (['quantity', 'secondary_unit_quantity'] as $campo) {
                $qtd = $porta->numero($item[$campo] ?? null);
                if ($qtd < 0) {
                    $porta->recusar("purchases.{$i}.{$campo}", 'A quantidade não pode ser negativa.');
                }
                $algum = $algum || $qtd > 0;
            }
        }
        if (! $algum) {
            $porta->recusar('purchases', 'Informe a quantidade de ao menos um item.');
        }
    }

    /**
     * O formulário da requisição manda `location_id` e `purchases.*.variation_id`/`product_id` crus,
     * e o store gravava as linhas sem conferir de quem eram (auditoria Compras 2026-11-05, A6): a
     * requisição nascia num local de outra empresa ou com produto de outra empresa. O local tem de
     * ser desta empresa e permitido ao usuário; cada variação, de um produto desta empresa, e o
     * `product_id` da linha, o da variação.
     */
    private function assertLocalEVariacoesDoNegocio(Request $request): void
    {
        $business_id = (int) $request->session()->get('user.business_id');

        $location_id = (int) $request->input('location_id');
        $permitidos = auth()->user()->permitted_locations($business_id);
        $localValido = BusinessLocation::where('business_id', $business_id)->whereKey($location_id)->exists()
            && ($permitidos === 'all' || in_array($location_id, (array) $permitidos));
        abort_unless($localValido, 422, 'Local inválido para este negócio.');

        $linhas = collect($request->input('purchases', []))
            ->filter(fn ($l) => ! empty($l['variation_id']) || ! empty($l['product_id']));
        if ($linhas->isEmpty()) {
            return;
        }

        $variacoes = Variation::query()
            ->join('products', 'products.id', '=', 'variations.product_id')
            ->whereIn('variations.id', $linhas->pluck('variation_id')->map(fn ($id) => (int) $id)->unique()->all())
            ->where('products.business_id', $business_id)
            ->pluck('variations.product_id', 'variations.id');

        foreach ($linhas as $l) {
            $produtoDaVariacao = $variacoes[(int) ($l['variation_id'] ?? 0)] ?? null;
            abort_if(
                $produtoDaVariacao === null || (int) $produtoDaVariacao !== (int) ($l['product_id'] ?? 0),
                422,
                'Variação de produto inválida para este negócio.'
            );
        }
    }

    public function getPurchaseRequisitions($location_id)
    {
        // D3: só quem cria ou edita pedido de compra puxa requisições para ele.
        if (! auth()->user()->can('purchase_order.create') && ! auth()->user()->can('purchase_order.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $purchase_requisitions = Transaction::where('business_id', $business_id)
                        ->where('type', 'purchase_requisition')
                        ->whereIn('status', ['partial', 'ordered'])
                        ->where('location_id', $location_id)
                        ->select('ref_no as text', 'id')
                        ->get();

        return $purchase_requisitions;
    }

    public function getPurchaseRequisitionLines($purchase_requisition_id)
    {
        // D3: só quem cria ou edita pedido de compra puxa requisições para ele.
        if (! auth()->user()->can('purchase_order.create') && ! auth()->user()->can('purchase_order.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $purchase_requisition = Transaction::where('business_id', $business_id)
                        ->where('type', 'purchase_requisition')
                        ->with(['purchase_lines', 'purchase_lines.variations',
                            'purchase_lines.product', 'purchase_lines.product.unit', 'purchase_lines.variations.product_variation', ])
                        ->findOrFail($purchase_requisition_id);

        $taxes = TaxRate::where('business_id', $business_id)
                            ->ExcludeForTaxGroup()
                            ->get();

        $sub_units_array = [];
        foreach ($purchase_requisition->purchase_lines as $pl) {
            $sub_units_array[$pl->id] = $this->transactionUtil->getSubUnits($business_id, $pl->product->unit->id, false, $pl->product_id);
        }
        $hide_tax = request()->session()->get('business.enable_inline_tax') == 1 ? '' : 'hide';
        $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);
        $row_count = request()->input('row_count');
        $is_purchase_order = true;
        $html = view('purchase_requisition.partials.purchase_requisition_lines')
                ->with(compact(
                    'purchase_requisition',
                    'taxes',
                    'hide_tax',
                    'currency_details',
                    'row_count',
                    'sub_units_array',
                    'is_purchase_order'
                ))->render();

        return [
            'html' => $html,
        ];
    }
}
