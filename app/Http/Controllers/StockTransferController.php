<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\PurchaseLine;
use App\Services\Estoque\PortaDoMovimento;
use App\Services\Loja\EstoqueEmTransito;
use App\Services\Loja\LojaDoUsuario;
use App\Transaction;
use App\TransactionSellLinesPurchaseLines;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Datatables;
use DB;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;
use App\Events\StockTransferCreatedOrModified;
use Inertia\Inertia;

class StockTransferController extends Controller
{
    use Concerns\RespondeExclusao;

    /**
     * Status TERMINAL do `sell_transfer` — o valor que a transferência assume DEPOIS
     * de o estoque ter sido movido.
     *
     * ⚠️ Há DOIS vocabulários de status aqui, e confundi-los já custou um defeito:
     *   · ENTRADA (o que chega em `$request->input('status')`, vindo do dropdown de
     *     `stockTransferStatuses()`): `pending` · `in_transit` · `completed`;
     *   · PERSISTÊNCIA (o que vai para `transactions.status`): `pending` · `in_transit`
     *     · `final` (sell_transfer) / `received` (purchase_transfer).
     *
     * `completed` NUNCA é gravado: os três writers o traduzem (`store()`, `update()`,
     * `updateStatus()`). A migration `2020_09_07_171059_change_completed_stock_transfer_
     * status_to_final` converteu os remanescentes em 2020. Portanto comparar um status
     * PERSISTIDO com a string `'completed'` compara camadas diferentes e nunca casa.
     */
    private const SELL_TRANSFER_TERMINAL = 'final';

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
        $this->status_colors = [
            'in_transit' => 'bg-yellow',
            'completed' => 'bg-green',
            'pending' => 'bg-red',
        ];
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

        $statuses = $this->stockTransferStatuses();

        // Cutover pelo menu · thread 04 (D1 [W] 2026-10-07): React é o padrão, `?classico=1`
        // mantém o Blade — molde `UnitController@index`; `?v=2` segue abrindo o React. A decisão
        // vem ANTES do ramo `ajax()`: o Inertia manda `X-Requested-With` junto do `X-Inertia`, e
        // com o `ajax()` primeiro o filtro da Page (`router.get`) recebia o JSON do DataTable
        // (§5 2026-09-08). O DataTable do Blade (AJAX sem `X-Inertia`) segue no ramo de baixo.
        if (request()->query('v') === '2' || (! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia')))) {
            return $this->indexInertia($statuses);
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $edit_days = request()->session()->get('business.transaction_edit_days');

            $stock_transfers = Transaction::join(
                'business_locations AS l1',
                'transactions.location_id',
                '=',
                'l1.id'
            )
                    ->join('transactions as t2', 't2.transfer_parent_id', '=', 'transactions.id')
                    ->join(
                        'business_locations AS l2',
                        't2.location_id',
                        '=',
                        'l2.id'
                    )
                    ->where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'sell_transfer');

                    if (! auth()->user()->can('purchase.view') && auth()->user()->can('view_own_purchase')) {
                        $stock_transfers->where('t2.created_by', request()->session()->get('user.id'));
                    }

                    $stock_transfers->select(
                        'transactions.id',
                        'transactions.transaction_date',
                        'transactions.ref_no',
                        'l1.name as location_from',
                        'l2.name as location_to',
                        'transactions.final_total',
                        'transactions.shipping_charges',
                        'transactions.additional_notes',
                        'transactions.id as DT_RowId',
                        'transactions.status'
                    );



            return Datatables::of($stock_transfers)
                ->addColumn('action', function ($row) use ($edit_days) {
                    $html = '<button type="button" title="'.__('stock_adjustment.view_details').'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-accent btn-modal" data-container=".view_modal" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'show'], [$row->id]).'"><i class="fa fa-eye" aria-hidden="true"></i> '.__('messages.view').'</button>';

                    $html .= ' <a href="#" class="print-invoice tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'printInvoice'], [$row->id]).'"><i class="fa fa-print" aria-hidden="true"></i> '.__('messages.print').'</a>';

                    $date = \Carbon::parse($row->transaction_date)
                        ->addDays((int) $edit_days);
                    $today = today();

                    if ($date->gte($today) && auth()->user()->can('purchase.delete')) {
                        $html .= '&nbsp;
                        <button type="button" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'destroy'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-error delete_stock_transfer"><i class="fa fa-trash" aria-hidden="true"></i> '.__('messages.delete').'</button>';
                    }

                    if ($row->status != 'final' && auth()->user()->can('purchase.update')) {
                        $html .= '&nbsp;
                        <a href="'.action([\App\Http\Controllers\StockTransferController::class, 'edit'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary"><i class="fa fa-edit" aria-hidden="true"></i> '.__('messages.edit').'</a>';
                    }

                    return $html;
                })
                ->editColumn(
                    'final_total',
                    function($row) {
                        if (auth()->user()->can('view_purchase_price')) {
                            return '<span class="display_currency" data-currency_symbol="true">' . $row->final_total . '</span>';
                        } else {
                            return '<span>-</span>';
                        }
                    }
                )
                ->editColumn(
                    'shipping_charges',
                    '<span class="display_currency" data-currency_symbol="true">{{$shipping_charges}}</span>'
                )
                ->editColumn('status', function ($row) use ($statuses) {
                    $row->status = $row->status == 'final' ? 'completed' : $row->status;
                    $status = $statuses[$row->status];
                    $status_color = ! empty($this->status_colors[$row->status]) ? $this->status_colors[$row->status] : 'bg-gray';
                    $status = $row->status != 'completed' ? '<a href="#" class="stock_transfer_status" data-status="'.$row->status.'" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'updateStatus'], [$row->id]).'"><span class="label '.$status_color.'">'.$statuses[$row->status].'</span></a>' : '<span class="label '.$status_color.'">'.$statuses[$row->status].'</span>';

                    return $status;
                })
                ->editColumn('transaction_date', fn ($row) => \App\Services\Suprimentos\DataDoDocumento::mostrar($row->transaction_date))
                ->rawColumns(['final_total', 'action', 'shipping_charges', 'status'])
                ->setRowAttr([
                    'data-href' => function ($row) {
                        return  action([\App\Http\Controllers\StockTransferController::class, 'show'], [$row->id]);
                    }, ])
                ->make(true);
        }

        // Blade legacy: só com `?classico=1` (cutover pelo menu · thread 04, ver o topo).
        return view('stock_transfer.index')->with(compact('statuses'));
    }

    /**
     * MWART Wave2 B5 — Inertia path para /stock-transfers.
     *
     * Tier 0 IRREVOGÁVEL (ADR 0093): `business_id` puxado da sessão, todas as
     * queries scopadas. `view_own_purchase` filtra por `created_by` quando
     * permission limitada.
     */
    private function indexInertia(array $statuses)
    {
        $business_id = request()->session()->get('user.business_id');
        $user = auth()->user();

        $query = Transaction::join('business_locations AS l1', 'transactions.location_id', '=', 'l1.id')
            ->join('transactions as t2', 't2.transfer_parent_id', '=', 'transactions.id')
            ->join('business_locations AS l2', 't2.location_id', '=', 'l2.id')
            ->where('transactions.business_id', $business_id)
            ->where('transactions.type', 'sell_transfer');

        if (! $user->can('purchase.view') && $user->can('view_own_purchase')) {
            $query->where('t2.created_by', request()->session()->get('user.id'));
        }

        $permitted_locations = $user->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }

        // Filtros UI
        if (request()->location_id) {
            $query->where('transactions.location_id', request()->location_id);
        }
        if (request()->status) {
            $query->where('transactions.status', request()->status);
        }
        if (request()->start_date && request()->end_date) {
            $query->whereBetween(DB::raw('date(transactions.transaction_date)'), [
                request()->start_date,
                request()->end_date,
            ]);
        }

        $rows = $query
            ->select(
                'transactions.id',
                'transactions.transaction_date',
                'transactions.ref_no',
                'l1.name as location_from',
                'l2.name as location_to',
                'transactions.final_total',
                'transactions.shipping_charges',
                'transactions.additional_notes',
                'transactions.status',
                'transactions.sub_status'
            )
            ->orderByDesc('transactions.transaction_date')
            ->limit(200)
            ->get();

        // closure D-14: por business, não muda com filtro — pula no partial reload
        // (only: rows/filters do aplicar() no StockTransfer/Index.tsx).
        $locationOptions = fn () => collect(BusinessLocation::forDropdown($business_id))
            ->map(fn ($name, $id) => ['id' => $id, 'label' => $name])
            ->values();

        $ve_custo = app(\App\Services\Estoque\CustoDaTransferencia::class)->veCusto((int) $business_id);

        return Inertia::render('StockTransfer/Index', [
            'rows' => $rows->map(fn ($r) => [
                'id' => $r->id,
                'ref_no' => $r->ref_no ?? '',
                'transaction_date' => $r->transaction_date,
                'location_from' => $r->location_from,
                'location_to' => $r->location_to,
                'status' => $r->status === 'final' ? 'completed' : $r->status,
                // UC-VLOJ-744: a origem já baixou e o destino ainda não somou (peça em trânsito fora do saldo).
                'saiu_da_origem' => $r->sub_status === \App\Services\Loja\EstoqueEmTransito::MARCA && $r->status !== 'final',
                'final_total' => $ve_custo ? (float) $r->final_total : null,
                'shipping_charges' => (float) $r->shipping_charges,
                'additional_notes' => $r->additional_notes,
            ]),
            'filters' => [
                'location_id' => (string) (request()->location_id ?? ''),
                'status' => (string) (request()->status ?? ''),
                'start_date' => (string) (request()->start_date ?? ''),
                'end_date' => (string) (request()->end_date ?? ''),
            ],
            'business_locations' => $locationOptions,
            'statuses' => $statuses,
            'permissions' => [
                'view' => $user->can('purchase.view') || $user->can('view_own_purchase'),
                'create' => $user->can('purchase.create'),
                'update' => $user->can('purchase.update'),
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
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockTransferController::class, 'index']));
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        $statuses = $this->stockTransferStatuses();

        // MWART Wave2 B5 — dual path Inertia (ADR 0104). Cutover pelo menu · thread 04: React
        // por padrão, Blade só com `?classico=1`; `?v=2` segue valendo.
        if (request()->query('v') === '2' || (! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia')))) {
            return $this->createInertia($business_id, $business_locations, $statuses);
        }

        return view('stock_transfer.create')
                ->with(compact('business_locations', 'statuses'));
    }

    /**
     * MWART Wave2 B5 — Inertia path para /stock-transfers/create.
     *
     * Tier 0 IRREVOGÁVEL: $business_id validado em create() (sessão).
     * $business_locations já vem filtrado por business — origem E destino
     * obrigatoriamente da MESMA business (R-XFER-004).
     */
    private function createInertia(int $business_id, $business_locations, array $statuses)
    {
        $user = auth()->user();

        return Inertia::render('StockTransfer/Create', [
            'business_locations' => $business_locations,
            'statuses' => $statuses,
            'default_datetime' => now()->format('Y-m-d H:i:s'),
            // "Transferir entre locais" da lista de produtos (UC-TRCRT-07): `?produto={id}` vira os
            // botões "Adicionar" das variações dele. Só oferece; a linha vem pelo mesmo caminho da busca.
            'produto_sugerido' => $this->produtoSugerido($business_id, (int) request()->query('produto')),
            // "Transferir" de um local na aba Estoque do painel do produto (UC-TRCRT-08): `?origem={id}`
            // já escolhe a filial de origem. Só vale local da lista acima (da empresa da sessão e que o
            // usuário pode usar); qualquer outro id fica de fora e a origem segue em branco.
            'origem_sugerida' => $this->origemSugerida($business_locations, (int) request()->query('origem')),
            'permissions' => [
                'view_purchase_price' => $user->can('view_purchase_price'),
                // UI-only: decide apenas o `readonly` do campo na tela — o servidor não re-checa
                // esta permissão no save (US-GOV-059).
                'edit_price' => $user->can('edit_purchase_price'),
            ],
        ]);
    }

    /**
     * A filial de origem que o painel do produto mandou (`?origem={id}`), se ela está entre as
     * filiais que a tela oferece. Tier 0 (ADR 0093): `$business_locations` já é só da empresa da
     * sessão e dos locais permitidos ao usuário; id fora dela vira `null`, sem erro.
     */
    private function origemSugerida($business_locations, int $location_id): ?string
    {
        if ($location_id <= 0) {
            return null;
        }

        return collect($business_locations)->has($location_id) ? (string) $location_id : null;
    }

    /**
     * O produto que a lista de produtos mandou transferir (`?produto={id}`), com as variações que
     * podem virar linha. Só leitura: a tela mostra um botão "Adicionar" por variação, e a linha vem
     * de `linhaDoProduto` como na busca (saldo no local de origem, custo, unidades e lotes).
     *
     * Tier 0 (ADR 0093): o produto tem de ser do negócio da sessão; de outro negócio, `null`.
     * Fica de fora o que não tem saldo próprio para transferir: estoque não controlado, kit
     * (`combo`, D-30: o kit não tem estoque próprio) e modificador.
     *
     * @return array{id: int, nome: string, variacoes: list<array{variation_id: int, nome: string}>}|null
     */
    private function produtoSugerido(int $business_id, int $product_id): ?array
    {
        if ($product_id <= 0) {
            return null;
        }

        $linhas = DB::table('products as p')
            ->join('variations as v', 'v.product_id', '=', 'p.id')
            ->where('p.business_id', $business_id)
            ->where('p.id', $product_id)
            ->where('p.enable_stock', 1)
            ->whereNotIn('p.type', ['combo', 'modifier'])
            ->whereNull('p.deleted_at')
            ->whereNull('v.deleted_at')
            ->orderBy('v.id')
            ->get(['p.id', 'p.name', 'p.type', 'v.id as variation_id', 'v.name as variacao']);

        if ($linhas->isEmpty()) {
            return null;
        }

        $primeira = $linhas->first();

        return [
            'id' => (int) $primeira->id,
            'nome' => (string) $primeira->name,
            'variacoes' => $linhas->map(fn ($l) => [
                'variation_id' => (int) $l->variation_id,
                'nome' => $l->type === 'variable' ? $l->name.' · '.$l->variacao : (string) $l->name,
            ])->values()->all(),
        ];
    }

    /**
     * Dados de UMA linha de transferência para a tela React (`StockTransfer/Create`), em JSON.
     *
     * São os MESMOS dados que a Blade recebe em `StockAdjustmentController::getProductRow`
     * (`type=stock_transfer`), pelas mesmas chamadas — `getDetailsFromVariation` (saldo no local
     * de origem + último custo de compra), `getSubUnits` e os lotes. Só muda o formato: lá vem
     * um `<tr>` pronto, aqui vêm os campos. Nada é gravado.
     *
     * Tier 0 (ADR 0093): o local tem de ser do negócio da sessão, e `getDetailsFromVariation`
     * resolve a variação com `p.business_id` — variação de outro negócio (ou sem saldo no
     * local) cai no `firstOrFail` e devolve 404.
     */
    public function linhaDoProduto(Request $request)
    {
        if (! auth()->user()->can('purchase.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) $request->session()->get('user.business_id');
        $variation_id = (int) $request->query('variation_id');
        $location_id = (int) $request->query('location_id');

        BusinessLocation::where('business_id', $business_id)->where('id', $location_id)->firstOrFail();

        return response()->json($this->dadosDaLinha($business_id, $variation_id, $location_id, true));
    }

    /**
     * Os campos de uma linha (produto, saldo NO local, custo, unidades, lotes) — o formato de
     * `linhaDoProduto` e de cada linha da edição. `$check_qty` é o de `getDetailsFromVariation`:
     * true na linha nova (sem saldo no local cai no `firstOrFail`), false na edição (como a Blade).
     */
    private function dadosDaLinha(int $business_id, int $variation_id, int $location_id, bool $check_qty): array
    {
        $product = $this->productUtil->getDetailsFromVariation($variation_id, $business_id, $location_id, $check_qty);
        $product_id = (int) $product->getAttribute('product_id');
        $unit_id = (int) $product->getAttribute('unit_id');

        $sub_unidades = [];
        foreach ($this->productUtil->getSubUnits($business_id, $unit_id, false, $product_id) as $id => $sub) {
            $sub_unidades[] = [
                'id' => (int) $id,
                'nome' => (string) $sub['name'],
                'multiplicador' => (float) $sub['multiplier'],
                'permite_decimal' => (bool) $sub['allow_decimal'],
            ];
        }

        $usa_lote = (int) request()->session()->get('business.enable_lot_number') === 1;
        $usa_validade = (int) request()->session()->get('business.enable_product_expiry') === 1;
        $lotes = [];
        if ($usa_lote || $usa_validade) {
            // O docblock legado de getLotNumbersFromVariation diz "@return bool"; ela devolve a coleção.
            /** @var iterable<PurchaseLine> $lotesDoLocal */
            $lotesDoLocal = $this->transactionUtil->getLotNumbersFromVariation($variation_id, $business_id, $location_id, true);
            foreach ($lotesDoLocal as $lote) {
                $numero = $lote->getAttribute('lot_number');
                $validade = $lote->getAttribute('exp_date');
                $lotes[] = [
                    'purchase_line_id' => (int) $lote->getAttribute('purchase_line_id'),
                    'lot_number' => $numero !== null ? (string) $numero : null,
                    'exp_date' => $validade !== null ? (string) $validade : null,
                    'qty_available' => (float) $lote->getAttribute('qty_available'),
                ];
            }
        }

        return [
            'product_id' => $product_id,
            'variation_id' => (int) $product->getAttribute('variation_id'),
            'nome' => (string) $product->getAttribute('product_name'),
            'sub_sku' => (string) $product->getAttribute('sub_sku'),
            'enable_stock' => (int) $product->getAttribute('enable_stock'),
            'qty_available' => (float) $product->getAttribute('qty_available'),
            'unidade' => (string) $product->getAttribute('unit'),
            'unit_id' => $unit_id,
            'permite_decimal' => (int) $product->getAttribute('unit_allow_decimal') === 1,
            // Mesmo valor que a Blade põe no campo de preço da linha (`last_purchased_price`). Com a regra
            // `custo_so_para_quem_ve`, quem não vê preço de compra recebe zero, e o servidor preenche ao gravar (`CustoDaTransferencia::completar`).
            'custo' => app(\App\Services\Estoque\CustoDaTransferencia::class)->veCusto($business_id) ? (float) $product->getAttribute('last_purchased_price') : 0.0,
            'sub_unidades' => $sub_unidades,
            'usa_lote' => $usa_lote,
            'usa_validade' => $usa_validade,
            'lotes' => $lotes,
        ];
    }

    /** Itens e situação da transferência conferidos no servidor (US-ESTOQUE-006). */
    private function conferirItensESituacao(PortaDoMovimento $porta, int $business_id, Request $request): void
    {
        $porta->situacao($request->input('status'), $this->stockTransferStatuses());
        $porta->itens($business_id, $request->input('products'), 'products', ['unit_price']);
        foreach ((array) $request->input('products') as $i => $item) {
            $lote = (int) ($item['lot_no_line_id'] ?? 0);
            if ($lote > 0 && ! PurchaseLine::whereKey($lote)->where('variation_id', (int) $item['variation_id'])
                ->whereIn('transaction_id', Transaction::where('business_id', $business_id)->select('id'))->exists()) {
                $porta->recusar("products.{$i}.lot_no_line_id", 'Lote não encontrado para este produto.');
            }
        }
    }

    /** Quem mexe na transferência precisa ter acesso à origem ou ao destino dela. */
    private function exigirFilialDaTransferencia(PortaDoMovimento $porta, int $business_id, int $id): void
    {
        $origem = Transaction::where('business_id', $business_id)->where('type', 'sell_transfer')->findOrFail($id);
        $destino = Transaction::where('business_id', $business_id)->where('type', 'purchase_transfer')
            ->where('transfer_parent_id', $id)->value('location_id');
        $porta->filial($business_id, $origem->location_id, 'location_id', true, $destino);
    }

    private function stockTransferStatuses()
    {
        return [
            'pending' => __('lang_v1.pending'),
            'in_transit' => __('lang_v1.in_transit'),
            'completed' => __('restaurant.completed'),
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
        // US-ESTOQUE-006: origem e destino desta empresa, origem do usuário, itens válidos, antes de gravar.
        $negocio = (int) $request->session()->get('user.business_id');
        $porta = app(PortaDoMovimento::class);
        $origem = $porta->filial($negocio, $request->input('location_id'));
        $destino = $porta->filial($negocio, $request->input('transfer_location_id'), 'transfer_location_id', false);
        if ($origem === $destino) {
            $porta->recusar('transfer_location_id', 'O destino precisa ser diferente da origem.');
        }
        $this->conferirItensESituacao($porta, $negocio, $request);
        app(\App\Services\Estoque\CustoDaTransferencia::class)->completar($request, $negocio, $origem);

        try {
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockTransferController::class, 'index']));
            }

            // UC-VNUM-03: contador e saldo são as primeiras travas da gravação, para esperar a venda do outro caixa em vez de falhar.
            $contador = \App\ReferenceCount::where('business_id', $business_id)->where('ref_type', 'stock_transfer')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $saldos = $this->productUtil->saldosDoPedido($this->productUtil->variacoesDoPedido($request->input('products')), [$request->input('location_id'), $request->input('transfer_location_id')]);
            \App\Support\GravacaoSimultanea::abrir(function () use ($contador, $saldos) {
                $this->transactionUtil->travarContadores(['esquema' => null, 'referencias' => array_values($contador)]);
                $this->productUtil->travarSaldosLidos($saldos);
            });

            $input_data = $request->only(['location_id', 'ref_no', 'transaction_date', 'additional_notes', 'shipping_charges', 'final_total']);
            $status = $request->input('status');
            $user_id = $request->session()->get('user.id');

            $input_data['total_before_tax'] = $input_data['final_total'];

            $input_data['type'] = 'sell_transfer';
            $input_data['business_id'] = $business_id;
            $input_data['created_by'] = $user_id;
            // A tela React manda a data em ISO (o que o <input type="datetime-local"> produz); a
            // Blade manda no formato da empresa. `uf_datetime_input` aceita os dois e, fora do ISO,
            // cai no mesmo `uf_date()` de antes. Não mexe em valor nem em estoque.
            $input_data['transaction_date'] = $this->productUtil->uf_datetime_input($input_data['transaction_date']);
            $input_data['shipping_charges'] = $this->productUtil->num_uf($input_data['shipping_charges']);
            $input_data['payment_status'] = 'paid';
            $input_data['status'] = $status == 'completed' ? 'final' : $status;

            //Update reference count
            $ref_count = $this->productUtil->setAndGetReferenceCount('stock_transfer');
            //Generate reference number
            if (empty($input_data['ref_no'])) {
                $input_data['ref_no'] = $this->productUtil->generateReferenceNumber('stock_transfer', $ref_count);
            }

            $products = $request->input('products');
            $sell_lines = [];
            $purchase_lines = [];

            if (! empty($products)) {
                foreach ($products as $product) {
                    $sell_line_arr = [
                        'product_id' => $product['product_id'],
                        'variation_id' => $product['variation_id'],
                        'quantity' => $this->productUtil->num_uf($product['quantity']),
                        'item_tax' => 0,
                        'tax_id' => null, ];

                    if (! empty($product['product_unit_id'])) {
                        $sell_line_arr['product_unit_id'] = $product['product_unit_id'];
                    }
                    if (! empty($product['sub_unit_id'])) {
                        $sell_line_arr['sub_unit_id'] = $product['sub_unit_id'];
                    }

                    $purchase_line_arr = $sell_line_arr;

                    if (! empty($product['base_unit_multiplier'])) {
                        $sell_line_arr['base_unit_multiplier'] = $product['base_unit_multiplier'];
                    }

                    $sell_line_arr['unit_price'] = $this->productUtil->num_uf($product['unit_price']);
                    $sell_line_arr['unit_price_inc_tax'] = $sell_line_arr['unit_price'];

                    $purchase_line_arr['purchase_price'] = $sell_line_arr['unit_price'];
                    $purchase_line_arr['purchase_price_inc_tax'] = $sell_line_arr['unit_price'];

                    if (! empty($product['lot_no_line_id'])) {
                        //Add lot_no_line_id to sell line
                        $sell_line_arr['lot_no_line_id'] = $product['lot_no_line_id'];

                        //Copy lot number and expiry date to purchase line
                        $lot_details = PurchaseLine::find($product['lot_no_line_id']);
                        $purchase_line_arr['lot_number'] = $lot_details->lot_number;
                        $purchase_line_arr['mfg_date'] = $lot_details->mfg_date;
                        $purchase_line_arr['exp_date'] = $lot_details->exp_date;
                    }

                    if (! empty($product['base_unit_multiplier'])) {
                        $purchase_line_arr['quantity'] = $purchase_line_arr['quantity'] * $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price'] = $purchase_line_arr['purchase_price'] / $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price_inc_tax'] = $purchase_line_arr['purchase_price_inc_tax'] / $product['base_unit_multiplier'];
                    }

                    if (isset($purchase_line_arr['sub_unit_id']) && $purchase_line_arr['sub_unit_id'] == $purchase_line_arr['product_unit_id']) {
                        unset($purchase_line_arr['sub_unit_id']);
                    }
                    unset($purchase_line_arr['product_unit_id']);

                    $sell_lines[] = $sell_line_arr;
                    $purchase_lines[] = $purchase_line_arr;
                }
            }

            //Create Sell Transfer transaction
            $sell_transfer = Transaction::create($input_data);

            //Create Purchase Transfer at transfer location
            $input_data['type'] = 'purchase_transfer';
            $input_data['location_id'] = $request->input('transfer_location_id');
            $input_data['transfer_parent_id'] = $sell_transfer->id;
            $input_data['status'] = $status == 'completed' ? 'received' : $status;

            $purchase_transfer = Transaction::create($input_data);

            //Sell Product from first location
            if (! empty($sell_lines)) {
                $this->transactionUtil->createOrUpdateSellLines($sell_transfer, $sell_lines, $input_data['location_id'], false, null, [], false);
            }

            //Purchase product in second location
            if (! empty($purchase_lines)) {
                $purchase_transfer->purchase_lines()->createMany($purchase_lines);
            }

            //Decrease product stock from sell location
            //And increase product stock at purchase location
            if ($status == 'completed') {
                $this->productUtil->travarSaldos($this->productUtil->variacoesDoPedido($products), [$sell_transfer->location_id, $purchase_transfer->location_id]); // UC-VLOJ-25
                foreach ($products as $product) {
                    if ($product['enable_stock']) {
                        $decrease_qty = $this->productUtil
                                    ->num_uf($product['quantity']);
                        if (! empty($product['base_unit_multiplier'])) {
                            $decrease_qty = $decrease_qty * $product['base_unit_multiplier'];
                        }

                        $this->productUtil->decreaseProductQuantity(
                            $product['product_id'],
                            $product['variation_id'],
                            $sell_transfer->location_id,
                            $decrease_qty
                        );

                        $this->productUtil->updateProductQuantity(
                            $purchase_transfer->location_id,
                            $product['product_id'],
                            $product['variation_id'],
                            $decrease_qty,
                            0,
                            null,
                            false
                        );
                    }
                }

                //Adjust stock over selling if found
                $this->productUtil->adjustStockOverSelling($purchase_transfer);

                //Map sell lines with purchase lines
                $business = ['id' => $business_id,
                    'accounting_method' => $request->session()->get('business.accounting_method'),
                    'location_id' => $sell_transfer->location_id,
                ];
                $this->transactionUtil->mapPurchaseSell($business, $sell_transfer->sell_lines, 'purchase');
            } elseif (app(EstoqueEmTransito::class)->deveSair($sell_transfer, $status)) {
                // UC-VLOJ-26: a peça está no caminhão, não na loja (chave `transito_fora_do_saldo`).
                app(EstoqueEmTransito::class)->sair($sell_transfer, $request->session()->get('business.accounting_method'));
            }

            $this->transactionUtil->activityLog($sell_transfer, 'added');

            event( new StockTransferCreatedOrModified($sell_transfer, 'added'));

            $output = ['success' => 1,
                'msg' => __('lang_v1.stock_transfer_added_successfully'),
            ];

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => \App\Support\GravacaoSimultanea::mensagemDe($e) ?? $e->getMessage(),
            ];
        }
        // UC-VLOJ-166: a tela de remanejamento grava várias, uma por par de lojas, e precisa saber de cada uma.
        if ($request->expectsJson()) {
            // @phpstan-ignore return.type (o docblock legado diz Response; as duas saídas são respostas HTTP)
            return response()->json($output + (isset($sell_transfer) ? ['ref_no' => $sell_transfer->ref_no] : []), $output['success'] ? 200 : 422);
        }

        return redirect('stock-transfers')->with('status', $output);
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

        $sell_transfer = Transaction::where('business_id', $business_id)
                            ->where('id', $id)
                            ->where('type', 'sell_transfer')
                            ->with(
                                'contact',
                                'sell_lines',
                                'sell_lines.product',
                                'sell_lines.variations',
                                'sell_lines.variations.product_variation',
                                'sell_lines.lot_details',
                                'sell_lines.sub_unit',
                                'location',
                                'sell_lines.product.unit'
                            )
                            ->first();

        // Sem isto, id inexistente ou de outro business caía em 500 (->sell_lines em null).
        if (empty($sell_transfer)) {
            abort(404);
        }

        foreach ($sell_transfer->sell_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_sell_line = $this->transactionUtil->recalculateSellLineTotals($business_id, $value);

                $sell_transfer->sell_lines[$key] = $formated_sell_line;
            }
        }

        $purchase_transfer = Transaction::where('business_id', $business_id)
                    ->where('transfer_parent_id', $sell_transfer->id)
                    ->where('type', 'purchase_transfer')
                    ->first();

        $location_details = ['sell' => $sell_transfer->location, 'purchase' => $purchase_transfer->location];

        $lot_n_exp_enabled = false;
        if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
            $lot_n_exp_enabled = true;
        }

        $statuses = $this->stockTransferStatuses();

        $statuses['final'] = __('restaurant.completed');

        $activities = Activity::forSubject($sell_transfer)
           ->with(['causer', 'subject'])
           ->latest()
           ->get();

        // O "Ver" da lista React pede JSON e abre o detalhe num diálogo. A visita Inertia
        // (`router.visit`) recebia este fragmento de modal Blade, que não é resposta Inertia.
        // O DataTable do Blade carrega o fragmento por AJAX HTML e segue no `view()` abaixo.
        if (request()->wantsJson() && ! request()->header('X-Inertia')) {
            return response()->json($this->detalheJson($sell_transfer, $location_details, $statuses, $lot_n_exp_enabled));
        }

        $ve_custo = app(\App\Services\Estoque\CustoDaTransferencia::class)->veCusto((int) $business_id);

        return view('stock_transfer.show')
                ->with(compact('sell_transfer', 'location_details', 'lot_n_exp_enabled', 'statuses', 'activities', 've_custo'));
    }

    /**
     * Os mesmos dados do modal `stock_transfer/show.blade.php`, para o diálogo da lista React.
     * Só leitura. Valores só com `view_purchase_price`, como as colunas da lista.
     */
    private function detalheJson($sell_transfer, array $location_details, array $statuses, bool $lot_n_exp_enabled): array
    {
        $pode_ver_preco = auth()->user()->can('view_purchase_price');

        $linhas = $sell_transfer->sell_lines->map(function ($l) use ($pode_ver_preco, $lot_n_exp_enabled) {
            $variavel = optional($l->product)->type == 'variable';

            return [
                'produto' => optional($l->product)->name,
                'variacao' => $variavel ? trim(optional(optional($l->variations)->product_variation)->name . ' - ' . optional($l->variations)->name, ' -') : null,
                'sku' => optional($l->variations)->sub_sku,
                'lote' => $lot_n_exp_enabled ? optional($l->lot_details)->lot_number : null,
                'validade' => $lot_n_exp_enabled ? optional($l->lot_details)->exp_date : null,
                'quantidade' => (float) $l->quantity,
                'unidade' => optional($l->sub_unit)->short_name ?? optional(optional($l->product)->unit)->short_name,
                'subtotal' => $pode_ver_preco ? (float) $l->unit_price_inc_tax * (float) $l->quantity : null,
            ];
        })->values();

        return [
            'id' => $sell_transfer->id,
            'ref_no' => $sell_transfer->ref_no,
            'transaction_date' => $sell_transfer->transaction_date,
            'status' => $statuses[$sell_transfer->status] ?? $sell_transfer->status,
            'origem' => optional($location_details['sell'])->name,
            'destino' => optional($location_details['purchase'])->name,
            'additional_notes' => $sell_transfer->additional_notes,
            'pode_ver_preco' => $pode_ver_preco,
            'linhas' => $linhas,
            'total_linhas' => $pode_ver_preco ? (float) $linhas->sum('subtotal') : null,
            'shipping_charges' => $pode_ver_preco ? (float) $sell_transfer->shipping_charges : null,
            'final_total' => $pode_ver_preco ? (float) $sell_transfer->final_total : null,
        ];
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        return $this->respostaDaExclusao($this->excluir($id), 'stock-transfers', (int) $id);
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

        // Tier 0 (ADR 0093): a transferência é procurada na empresa da sessão. Antes a busca era só pelo
        // id, e um usuário de outra empresa excluía a transferência (e mexia no estoque dela) pelo número.
        // Fora do try: o catch abaixo engoliria o 404 e responderia 200.
        $business_id = request()->session()->get('user.business_id');
        if (! Transaction::where('business_id', $business_id)->where('type', 'sell_transfer')->whereKey($id)->exists()) {
            abort(404);
        }

        // UC-VLOJ-23: só exclui transferência que sai de loja do usuário (chave `conferir_loja_ao_gravar`).
        app(LojaDoUsuario::class)->exigir((int) $business_id, 'excluir transferência', Transaction::where('business_id', $business_id)->whereKey($id)->value('location_id'));

        // Consignação (onda 8): a transferência do acerto só sai cancelando o acerto.
        $trava = app(\App\Domain\Devolucao\Services\TravaDaConsignacao::class)->daTransferencia((int) $business_id, (int) $id)
            ?? \App\Services\Loja\RecebimentoDaTransferencia::trava((int) $business_id, (int) $id) // UC-VLOJ-402
            ?? app(\App\Services\Loja\NotaDaTransferencia::class)->trava((int) $business_id, (int) $id); // UC-VLOJ-663
        if ($trava !== null) {
            return ['success' => 0, 'msg' => $trava];
        }

        try {
            if (request()->ajax()) {
                $edit_days = request()->session()->get('business.transaction_edit_days');
                if (! $this->transactionUtil->canBeEdited($id, $edit_days)) {
                    return ['success' => 0,
                        'msg' => __('messages.transaction_edit_not_allowed', ['days' => $edit_days]), ];
                }

                //Get sell transfer transaction
                $sell_transfer = Transaction::where('id', $id)
                                    ->where('business_id', $business_id)
                                    ->where('type', 'sell_transfer')
                                    ->with(['sell_lines'])
                                    ->first();

                //Get purchase transfer transaction
                $purchase_transfer = Transaction::where('transfer_parent_id', $sell_transfer->id)
                                    ->where('type', 'purchase_transfer')
                                    ->with(['purchase_lines'])
                                    ->first();

                //Check if any transfer stock is deleted and delete purchase lines
                $purchase_lines = $purchase_transfer->purchase_lines;
                foreach ($purchase_lines as $purchase_line) {
                    // UC-EST-27: vendida, ajustada, devolvida ou usada na produção do destino, tudo impede.
                    if ($purchase_line->quantity_used > 0) {
                        return ['success' => 0,
                            'msg' => __('lang_v1.stock_transfer_cannot_be_deleted'),
                        ];
                    }
                }

                event( new StockTransferCreatedOrModified($sell_transfer, 'deleted'));

                DB::beginTransaction();
                // UC-VLOJ-28: em trânsito com a origem já baixada, só a origem recebe de volta; o destino nunca somou.
                // Depois disto a linha não tem mais lote ligado, e o bloco abaixo (da concluída) não mexe em nada.
                if (app(EstoqueEmTransito::class)->saiu($sell_transfer)) {
                    app(EstoqueEmTransito::class)->voltar($sell_transfer);
                }
                //Get purchase lines from transaction_sell_lines_purchase_lines and decrease quantity_sold
                $sell_lines = $sell_transfer->sell_lines;
                $deleted_sell_purchase_ids = [];
                $products = []; //variation_id as array

                foreach ($sell_lines as $sell_line) {
                    // UC-EST-27: a linha pode ter saído de vários lotes; cada um recebe de volta a sua parte.
                    $purchase_sell_lines = TransactionSellLinesPurchaseLines::where('sell_line_id', $sell_line->id)->get();

                    if ($purchase_sell_lines->isNotEmpty()) {
                        foreach ($purchase_sell_lines as $purchase_sell_line) {
                            //Decrease quntity sold from purchase line
                            PurchaseLine::where('id', $purchase_sell_line->purchase_line_id)
                                    ->decrement('quantity_sold', $purchase_sell_line->quantity);

                            $deleted_sell_purchase_ids[] = $purchase_sell_line->id;
                        }

                        //variation details
                        if (isset($products[$sell_line->variation_id])) {
                            $products[$sell_line->variation_id]['quantity'] += $sell_line->quantity;
                            $products[$sell_line->variation_id]['product_id'] = $sell_line->product_id;
                        } else {
                            $products[$sell_line->variation_id]['quantity'] = $sell_line->quantity;
                            $products[$sell_line->variation_id]['product_id'] = $sell_line->product_id;
                        }
                    }
                }

                //Update quantity available in both location
                if (! empty($products)) {
                    foreach ($products as $key => $value) {
                        //Decrease from location 2
                        $this->productUtil->decreaseProductQuantity(
                            $products[$key]['product_id'],
                            $key,
                            $purchase_transfer->location_id,
                            $products[$key]['quantity']
                        );

                        //Increase in location 1
                        $this->productUtil->updateProductQuantity(
                            $sell_transfer->location_id,
                            $products[$key]['product_id'],
                            $key,
                            $products[$key]['quantity']
                        );
                    }
                }

                //Delete sale line purchase line
                if (! empty($deleted_sell_purchase_ids)) {
                    TransactionSellLinesPurchaseLines::whereIn('id', $deleted_sell_purchase_ids)
                        ->delete();
                }

                //Delete both transactions
                $sell_transfer->delete();
                $purchase_transfer->delete();
                event( new StockTransferCreatedOrModified($sell_transfer, 'deleted'));
                $output = ['success' => 1,
                    'msg' => __('lang_v1.stock_transfer_delete_success'),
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
     * Checks if ref_number and supplier combination already exists.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function printInvoice($id)
    {
        try {
            $business_id = request()->session()->get('user.business_id');

            $sell_transfer = Transaction::where('business_id', $business_id)
                                ->where('id', $id)
                                ->where('type', 'sell_transfer')
                                ->with(
                                    'contact',
                                    'sell_lines',
                                    'sell_lines.product',
                                    'sell_lines.variations',
                                    'sell_lines.variations.product_variation',
                                    'sell_lines.lot_details',
                                    'location',
                                    'sell_lines.product.unit'
                                )
                                ->first();

            $purchase_transfer = Transaction::where('business_id', $business_id)
                        ->where('transfer_parent_id', $sell_transfer->id)
                        ->where('type', 'purchase_transfer')
                        ->first();

            $location_details = ['sell' => $sell_transfer->location, 'purchase' => $purchase_transfer->location];

            $lot_n_exp_enabled = false;
            if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
                $lot_n_exp_enabled = true;
            }

            $output = ['success' => 1, 'receipt' => [], 'print_title' => $sell_transfer->ref_no];
            $ve_custo = app(\App\Services\Estoque\CustoDaTransferencia::class)->veCusto((int) $business_id);
            $output['receipt']['html_content'] = view('stock_transfer.print', compact('sell_transfer', 'location_details', 'lot_n_exp_enabled', 've_custo'))->render();
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        // Mesma permissão do `update()`, que é quem grava.
        if (! auth()->user()->can('purchase.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $business_locations = BusinessLocation::forDropdown($business_id);

        $statuses = $this->stockTransferStatuses();

        $sell_transfer = Transaction::where('business_id', $business_id)
                ->where('type', 'sell_transfer')
                ->where('status', '!=', 'final')
                ->with(['sell_lines'])
                ->findOrFail($id);

        $purchase_transfer = Transaction::where('business_id',
                $business_id)
                ->where('transfer_parent_id', $id)
                ->where('status', '!=', 'received')
                ->where('type', 'purchase_transfer')
                ->first();

        $ve_custo = app(\App\Services\Estoque\CustoDaTransferencia::class)->veCusto((int) $business_id);
        $products = [];
        foreach ($sell_transfer->sell_lines as $sell_line) {
            $product = $this->productUtil->getDetailsFromVariation($sell_line->variation_id, $business_id, $sell_transfer->location_id, false);
            $product->formatted_qty_available = $this->productUtil->num_f($product->qty_available);
            if (! $ve_custo) {
                $product->setAttribute('last_purchased_price', 0); // quem não vê não recebe; ao salvar, o servidor preenche
            }
            $product->sub_unit_id = $sell_line->sub_unit_id;
            $product->quantity_ordered = $sell_line->quantity;
            $product->transaction_sell_lines_id = $sell_line->id;
            $product->lot_no_line_id = $sell_line->lot_no_line_id;

            $product->unit_details = $this->productUtil->getSubUnits($business_id, $product->unit_id);

            //Get lot number dropdown if enabled
            $lot_numbers = [];
            if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
                $lot_number_obj = $this->transactionUtil->getLotNumbersFromVariation($sell_line->variation_id, $business_id, $sell_transfer->location_id, true);
                foreach ($lot_number_obj as $lot_number) {
                    $lot_number->qty_formated = $this->productUtil->num_f($lot_number->qty_available);
                    $lot_numbers[] = $lot_number;
                }
            }
            $product->lot_numbers = $lot_numbers;

            $products[] = $product;
        }

        // A tela é a Page React; a Blade só com `?classico=1` até o cutover da transferência.
        if (! request()->boolean('classico')) {
            return $this->editInertia($business_id, $sell_transfer, $purchase_transfer, $business_locations, $statuses);
        }

        return view('stock_transfer.edit')
                ->with(compact('sell_transfer', 'purchase_transfer', 'business_locations', 'statuses', 'products', 've_custo'));
    }

    /**
     * Edição em React. Tier 0: `$sell_transfer` e `$purchase_transfer` já vêm filtrados pelo
     * business da sessão em `edit()`. As linhas usam os dados da linha nova (`dadosDaLinha`, sem
     * exigir saldo, como a Blade) mais o que está gravado: quantidade (gravada na unidade base,
     * exibida na unidade da linha), sub-unidade, lote e a linha de venda. O custo segue a Blade:
     * último custo de compra × multiplicador, não o preço gravado.
     */
    private function editInertia(int $business_id, Transaction $sell_transfer, ?Transaction $purchase_transfer, $business_locations, array $statuses)
    {
        $user = auth()->user();

        $linhas = [];
        // getRelation em vez da propriedade mágica: mesma coleção já carregada em `edit()`,
        // sem somar mais um `$sell_lines` não tipado ao baseline do PHPStan.
        foreach ($sell_transfer->getRelation('sell_lines') as $sell_line) {
            $dados = $this->dadosDaLinha($business_id, (int) $sell_line->variation_id, (int) $sell_transfer->location_id, false);
            $sub_unit_id = ! empty($sell_line->sub_unit_id) && (int) $sell_line->sub_unit_id !== $dados['unit_id']
                ? (int) $sell_line->sub_unit_id
                : null;
            $multiplicador = 1.0;
            foreach ($dados['sub_unidades'] as $sub) {
                if ($sub_unit_id !== null && $sub_unit_id === $sub['id'] && $sub['multiplicador'] > 0) {
                    $multiplicador = $sub['multiplicador'];
                }
            }
            $linhas[] = [
                'dados' => $dados,
                'quantidade' => (float) $sell_line->quantity / $multiplicador,
                'custo' => $dados['custo'] * $multiplicador,
                'sub_unit_id' => $sub_unit_id,
                'lot_no_line_id' => ! empty($sell_line->lot_no_line_id) ? (int) $sell_line->lot_no_line_id : null,
                'transaction_sell_lines_id' => (int) $sell_line->id,
            ];
        }

        return Inertia::render('StockTransfer/Edit', [
            'transferencia' => [
                'id' => (int) $sell_transfer->id,
                'ref_no' => (string) $sell_transfer->ref_no,
                'transaction_date' => \Carbon\Carbon::parse($sell_transfer->transaction_date)->format('Y-m-d H:i'),
                'status' => (string) $sell_transfer->status,
                'location_id' => (int) $sell_transfer->location_id,
                'transfer_location_id' => $purchase_transfer ? (int) $purchase_transfer->location_id : null,
                'additional_notes' => (string) ($sell_transfer->additional_notes ?? ''),
                'shipping_charges' => (float) $sell_transfer->shipping_charges,
                'linhas' => $linhas,
            ],
            'business_locations' => $business_locations,
            'statuses' => $statuses,
            'permissions' => [
                'view_purchase_price' => $user->can('view_purchase_price'),
                // UI-only, como no Create: decide só o `readonly` do custo (US-GOV-059).
                'edit_price' => $user->can('edit_purchase_price'),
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
        if (! auth()->user()->can('purchase.create')) {
            abort(403, 'Unauthorized action.');
        }

        $negocio = (int) $request->session()->get('user.business_id');
        $porta = app(PortaDoMovimento::class);
        $this->exigirFilialDaTransferencia($porta, $negocio, (int) $id);
        $this->conferirItensESituacao($porta, $negocio, $request);
        app(\App\Services\Estoque\CustoDaTransferencia::class)->completar($request, $negocio, (int) Transaction::where('business_id', $negocio)->whereKey($id)->value('location_id'));

        try {
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockTransferController::class, 'index']));
            }

            $business_id = request()->session()->get('user.business_id');

            $sell_transfer = Transaction::where('business_id', $business_id)
                    ->where('type', 'sell_transfer')
                    ->findOrFail($id);

            // R-XFER-003 — mesma recusa do `updateStatus()`, no 2o caminho. O `edit()` (GET)
            // já não abre uma transferência concluída (:751), mas o PUT não tinha o filtro e
            // o bloco `if ($status == 'completed')` mais abaixo movimentava o saldo OUTRA VEZ
            // — alcançável por request mesmo com a tela fechada.
            //
            // É recusa EXPLÍCITA, e não `->where('status','!=',...)` na query acima, porque
            // ali o `findOrFail` lançaria DENTRO do `try`: o catch genérico chama
            // `DB::rollBack()` antes de este método ter aberto transação própria, revertendo
            // a transação de quem chamou. Medido em teste: a transferência sumia junto.
            // Retornar cedo não movimenta, não lança e ainda diz ao usuário o que houve.
            if ($sell_transfer->status === self::SELL_TRANSFER_TERMINAL) {
                return redirect('stock-transfers')->with('status', [
                    'success' => 0,
                    'msg' => __('lang_v1.stock_transfer_already_completed'),
                ]);
            }

            $trava = \App\Services\Loja\RecebimentoDaTransferencia::trava((int) $business_id, (int) $id) // UC-VLOJ-402
                ?? app(\App\Services\Loja\NotaDaTransferencia::class)->trava((int) $business_id, (int) $id); // UC-VLOJ-663
            if ($trava !== null) {
                return redirect('stock-transfers')->with('status', ['success' => 0, 'msg' => $trava]); // @phpstan-ignore return.type (como as outras recusas)
            }

            // UC-VLOJ-23: a edição não troca as lojas; quem manda é a origem (chave `conferir_loja_ao_gravar`).
            $lojaAlheia = app(LojaDoUsuario::class)->recusa((int) $business_id, 'editar transferência', $sell_transfer->location_id);
            if ($lojaAlheia !== null) {
                return redirect('stock-transfers')->with('status', ['success' => 0, 'msg' => $lojaAlheia]); // @phpstan-ignore return.type (como as outras recusas)
            }

            $sell_transfer_before = $sell_transfer->replicate();

            $purchase_transfer = Transaction::where('business_id',
                    $business_id)
                    ->where('transfer_parent_id', $id)
                    ->where('type', 'purchase_transfer')
                    ->with(['purchase_lines'])
                    ->first();

            $status = $request->input('status');

            $saldos = $this->productUtil->saldosDoPedido(array_merge($this->productUtil->variacoesDoPedido($request->input('products')),
                DB::table('transaction_sell_lines')->where('transaction_id', $sell_transfer->id)->pluck('variation_id')->all()), [$sell_transfer->location_id, $purchase_transfer?->location_id]);
            \App\Support\GravacaoSimultanea::abrir(function () use ($business_id, $sell_transfer, $saldos) {
                DB::table('transactions')->where('business_id', $business_id)->where('id', $sell_transfer->id)->lockForUpdate()->value('id');
                $this->productUtil->travarSaldosLidos($saldos); // UC-VNUM-03: a transferência e depois o saldo
            });

            // UC-VLOJ-27: a edição pode mudar item e quantidade. O que já saiu volta à origem e sai de novo, no fim,
            // pelo que ficou gravado; assim nada baixa duas vezes.
            $emTransito = app(EstoqueEmTransito::class);
            $jaTinhaSaido = $emTransito->saiu($sell_transfer);
            if ($jaTinhaSaido) {
                $emTransito->voltar($sell_transfer);
            }

            $input_data = $request->only(['transaction_date', 'additional_notes', 'shipping_charges', 'final_total']);
            $status = $request->input('status');

            $input_data['total_before_tax'] = $input_data['final_total'];

            // Como no `store()`: a tela React manda ISO, a Blade o formato da empresa.
            // `uf_datetime_input` aceita os dois. Não mexe em valor nem em estoque.
            $input_data['transaction_date'] = $this->productUtil->comOsSegundos(
                $this->productUtil->uf_datetime_input($input_data['transaction_date']), $sell_transfer->getRawOriginal('transaction_date'));
            $input_data['shipping_charges'] = $this->productUtil->num_uf($input_data['shipping_charges']);
            $input_data['status'] = $status == 'completed' ? 'final' : $status;

            $products = $request->input('products');
            $sell_lines = [];
            $purchase_lines = [];
            $edited_purchase_lines = [];
            if (! empty($products)) {
                foreach ($products as $product) {
                    $sell_line_arr = [
                        'product_id' => $product['product_id'],
                        'variation_id' => $product['variation_id'],
                        'quantity' => $this->productUtil->num_uf($product['quantity']),
                        'item_tax' => 0,
                        'tax_id' => null, ];

                    if (! empty($product['product_unit_id'])) {
                        $sell_line_arr['product_unit_id'] = $product['product_unit_id'];
                    }
                    if (! empty($product['sub_unit_id'])) {
                        $sell_line_arr['sub_unit_id'] = $product['sub_unit_id'];
                    }

                    $purchase_line_arr = $sell_line_arr;

                    if (! empty($product['base_unit_multiplier'])) {
                        $sell_line_arr['base_unit_multiplier'] = $product['base_unit_multiplier'];
                    }

                    $sell_line_arr['unit_price'] = $this->productUtil->num_uf($product['unit_price']);
                    $sell_line_arr['unit_price_inc_tax'] = $sell_line_arr['unit_price'];

                    $purchase_line_arr['purchase_price'] = $sell_line_arr['unit_price'];
                    $purchase_line_arr['purchase_price_inc_tax'] = $sell_line_arr['unit_price'];
                    if (isset($product['transaction_sell_lines_id'])) {
                        $sell_line_arr['transaction_sell_lines_id'] = $product['transaction_sell_lines_id'];
                    }

                    if (! empty($product['lot_no_line_id'])) {
                        //Add lot_no_line_id to sell line
                        $sell_line_arr['lot_no_line_id'] = $product['lot_no_line_id'];

                        //Copy lot number and expiry date to purchase line
                        $lot_details = PurchaseLine::find($product['lot_no_line_id']);
                        $purchase_line_arr['lot_number'] = $lot_details->lot_number;
                        $purchase_line_arr['mfg_date'] = $lot_details->mfg_date;
                        $purchase_line_arr['exp_date'] = $lot_details->exp_date;
                    }

                    if (! empty($product['base_unit_multiplier'])) {
                        $purchase_line_arr['quantity'] = $purchase_line_arr['quantity'] * $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price'] = $purchase_line_arr['purchase_price'] / $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price_inc_tax'] = $purchase_line_arr['purchase_price_inc_tax'] / $product['base_unit_multiplier'];
                    }

                    if (isset($purchase_line_arr['sub_unit_id']) && $purchase_line_arr['sub_unit_id'] == $purchase_line_arr['product_unit_id']) {
                        unset($purchase_line_arr['sub_unit_id']);
                    }
                    unset($purchase_line_arr['product_unit_id']);

                    $sell_lines[] = $sell_line_arr;

                    $purchase_line = [];
                    //check if purchase_line for the variation exists else create new
                    foreach ($purchase_transfer->purchase_lines as $pl) {
                        if ($pl->variation_id == $purchase_line_arr['variation_id']) {
                            $pl->update($purchase_line_arr);
                            $edited_purchase_lines[] = $pl->id;
                            $purchase_line = $pl;
                            break;
                        }
                    }
                    if (empty($purchase_line)) {
                        $purchase_line = new PurchaseLine($purchase_line_arr);
                    }

                    $purchase_lines[] = $purchase_line;
                }
            }

            //Create Sell Transfer transaction
            $sell_transfer->update($input_data);
            $sell_transfer->save();

            event( new StockTransferCreatedOrModified($sell_transfer, 'updated'));

            //Create Purchase Transfer at transfer location
            $input_data['status'] = $status == 'completed' ? 'received' : $status;

            $purchase_transfer->update($input_data);
            $purchase_transfer->save();

            //Sell Product from first location
            if (! empty($sell_lines)) {
                $this->transactionUtil->createOrUpdateSellLines($sell_transfer, $sell_lines, $sell_transfer->location_id, false, 'draft', [], false);
            }

            //Purchase product in second location
            if (! empty($purchase_lines)) {
                if (! empty($edited_purchase_lines)) {
                    PurchaseLine::where('transaction_id', $purchase_transfer->id)
                    ->whereNotIn('id', $edited_purchase_lines)
                    ->delete();
                }
                $purchase_transfer->purchase_lines()->saveMany($purchase_lines);
            }

            //Decrease product stock from sell location
            //And increase product stock at purchase location
            if ($status == 'completed') {
                $this->productUtil->travarSaldos($this->productUtil->variacoesDoPedido($products), [$sell_transfer->location_id, $purchase_transfer->location_id]); // UC-VLOJ-25
                foreach ($products as $product) {
                    if ($product['enable_stock']) {
                        $decrease_qty = $this->productUtil
                                    ->num_uf($product['quantity']);
                        if (! empty($product['base_unit_multiplier'])) {
                            $decrease_qty = $decrease_qty * $product['base_unit_multiplier'];
                        }

                        $this->productUtil->decreaseProductQuantity(
                            $product['product_id'],
                            $product['variation_id'],
                            $sell_transfer->location_id,
                            $decrease_qty
                        );

                        $this->productUtil->updateProductQuantity(
                            $purchase_transfer->location_id,
                            $product['product_id'],
                            $product['variation_id'],
                            $decrease_qty,
                            0,
                            null,
                            false
                        );
                    }
                }

                //Adjust stock over selling if found
                $this->productUtil->adjustStockOverSelling($purchase_transfer);

                //Map sell lines with purchase lines
                $business = ['id' => $business_id,
                    'accounting_method' => $request->session()->get('business.accounting_method'),
                    'location_id' => $sell_transfer->location_id,
                ];
                $this->transactionUtil->mapPurchaseSell($business, $sell_transfer->sell_lines, 'purchase');
            } elseif ($emTransito->deveSair($sell_transfer, $status) || ($jaTinhaSaido && $status === 'in_transit')) {
                $emTransito->sair($sell_transfer, $request->session()->get('business.accounting_method'));
            }

            $this->transactionUtil->activityLog($sell_transfer, 'edited', $sell_transfer_before);

            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_succesfully'),
            ];

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => \App\Support\GravacaoSimultanea::mensagemDe($e) ?? $e->getMessage(),
            ];
        }

        return redirect('stock-transfers')->with('status', $output);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function updateStatus(Request $request, $id)
    {
        if (! auth()->user()->can('purchase.update')) {
            abort(403, 'Unauthorized action.');
        }

        $negocio = (int) $request->session()->get('user.business_id');
        $porta = app(PortaDoMovimento::class);
        $porta->situacao($request->input('status'), $this->stockTransferStatuses());
        $this->exigirFilialDaTransferencia($porta, $negocio, (int) $id);

        $nivel = DB::transactionLevel();
        try {
            $business_id = request()->session()->get('user.business_id');

            // UC-VNUM-03: a transferência e depois o saldo, travados antes da primeira leitura comum.
            $saldos = $this->productUtil->saldosDoPedido(DB::table('transaction_sell_lines')->where('transaction_id', (int) $id)->pluck('variation_id')->all(),
                DB::table('transactions')->where('business_id', $business_id)->where(fn ($q) => $q->where('id', (int) $id)->orWhere('transfer_parent_id', (int) $id))->pluck('location_id')->all());
            \App\Support\GravacaoSimultanea::abrir(function () use ($business_id, $id, $saldos) {
                DB::table('transactions')->where('business_id', $business_id)->where('type', 'sell_transfer')->where('id', (int) $id)->lockForUpdate()->value('id');
                $this->productUtil->travarSaldosLidos($saldos);
            });
            // Lida com trava: dois cliques em "concluir" liam os dois "pendente" e o saldo andava duas vezes.
            $sell_transfer = Transaction::where('business_id', $business_id)
                    ->where('type', 'sell_transfer')
                    ->with(['sell_lines', 'sell_lines.product'])
                    ->lockForUpdate()
                    ->findOrFail($id);

            $purchase_transfer = Transaction::where('business_id',
                    $business_id)
                    ->where('transfer_parent_id', $id)
                    ->where('type', 'purchase_transfer')
                    ->with(['purchase_lines'])
                    ->first();

            $status = $request->input('status');

            // R-XFER-003 — transferência concluída é TERMINAL, e o backend passa a honrar
            // o que a UI já assume: a Blade não renderiza o link de troca de status para
            // concluídas (`index()` :137/:140) e o `edit()` (GET) não abre uma `final` (:751).
            //
            // Sem esta recusa, repetir o POST ou (a) movimentava o saldo OUTRA VEZ, sem teto
            // — `decreaseProductQuantity` usa `decrement()` puro (ProductUtil:424), então a
            // origem atravessa o zero — ou (b) reabria a transferência para `pending`/
            // `in_transit` sem estornar o que já tinha saído. O guard antigo comparava o
            // status PERSISTIDO com `'completed'`, que é vocabulário de ENTRADA e nunca é
            // gravado (ver self::SELL_TRANSFER_TERMINAL), logo era sempre verdadeiro.
            //
            // A recusa não gravou nada: só solta a trava.
            if ($sell_transfer->status === self::SELL_TRANSFER_TERMINAL) {
                DB::rollBack($nivel);

                return [
                    'success' => 0,
                    'msg' => __('lang_v1.stock_transfer_already_completed'),
                ];
            }

            $trava = \App\Services\Loja\RecebimentoDaTransferencia::trava((int) $business_id, (int) $id); // UC-VLOJ-402
            if ($trava !== null) {
                DB::rollBack($nivel);

                return ['success' => 0, 'msg' => $trava]; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
            }

            // UC-VLOJ-663: com a nota transmitida, a mercadoria não volta a "pendente" como se não tivesse saído.
            $travaDaNota = $status === 'pending' ? app(\App\Services\Loja\NotaDaTransferencia::class)->trava((int) $business_id, (int) $id) : null;
            if ($travaDaNota !== null) {
                DB::rollBack($nivel);

                return ['success' => 0, 'msg' => $travaDaNota]; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
            }

            // UC-VLOJ-23: manda quem tem a loja de origem. Receber o que já está no caminho, também quem tem a de destino.
            $recebendo = $status == 'completed' && $sell_transfer->getAttribute('status') === 'in_transit';
            $lojaAlheia = app(LojaDoUsuario::class)->recusa((int) $business_id, 'situação da transferência',
                $sell_transfer->location_id, ...($recebendo ? [$purchase_transfer->location_id] : []));
            if ($lojaAlheia !== null) {
                DB::rollBack($nivel);

                return ['success' => 0, 'msg' => $lojaAlheia]; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
            }

            // UC-VLOJ-26/27: se a origem já baixou na saída do caminhão, concluir só soma no destino, e voltar a
            // pendente devolve à origem.
            $emTransito = app(EstoqueEmTransito::class);
            $origemJaBaixou = $emTransito->saiu($sell_transfer);
            if ($emTransito->deveSair($sell_transfer, $status)) {
                $emTransito->sair($sell_transfer, $request->session()->get('business.accounting_method'));
            } elseif ($origemJaBaixou && $status !== 'completed' && $status !== 'in_transit') {
                $emTransito->voltar($sell_transfer);
            }
            // O `&& status != completed` que existia aqui era o guard quebrado; a recusa
            // acima já garante que uma transferência terminal nunca chega neste ponto.
            if ($status == 'completed') {
                $this->productUtil->travarSaldos($sell_transfer->getRelation('sell_lines')->pluck('variation_id')->all(), [$sell_transfer->location_id, $purchase_transfer->location_id]); // UC-VLOJ-25
                foreach ($sell_transfer->sell_lines as $sell_line) {
                    if ($sell_line->product->enable_stock) {
                        if (! $origemJaBaixou) {
                            $this->productUtil->decreaseProductQuantity(
                                $sell_line->product_id,
                                $sell_line->variation_id,
                                $sell_transfer->location_id,
                                $sell_line->quantity
                            );
                        }

                        $this->productUtil->updateProductQuantity(
                            $purchase_transfer->location_id,
                            $sell_line->product_id,
                            $sell_line->variation_id,
                            $sell_line->quantity,
                            0,
                            null,
                            false
                        );
                    }
                }

                // O núcleo só cobre a venda sem lote do destino com compra já "recebida" (UC-EST-43). Muda o custo da
                // venda já gravada, por isso só na empresa que ligou; desligada, a venda segue sem lote.
                if (app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada((int) $business_id, 'transferencia_cobre_venda_sem_lote')) {
                    $purchase_transfer->status = 'received';
                    $purchase_transfer->save();
                }

                //Adjust stock over selling if found
                $this->productUtil->adjustStockOverSelling($purchase_transfer);

                //Map sell lines with purchase lines
                $business = ['id' => $business_id,
                    'accounting_method' => $request->session()->get('business.accounting_method'),
                    'location_id' => $sell_transfer->location_id,
                ];
                if (! $origemJaBaixou) {
                    $this->transactionUtil->mapPurchaseSell($business, $sell_transfer->sell_lines, 'purchase');
                }
            }
            $purchase_transfer->status = $status == 'completed' ? 'received' : $status;
            $purchase_transfer->save();
            $sell_transfer->status = $status == 'completed' ? 'final' : $status;
            $sell_transfer->save();

            DB::commit();
            app(\App\Services\Loja\NotaDaTransferencia::class)->acompanhar((int) $business_id, (int) $id, (int) auth()->id()); // UC-VLOJ-660

            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_succesfully'),
            ];
        } catch (\Exception $e) {
            if (DB::transactionLevel() > $nivel) {
                DB::rollBack($nivel);
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => $e instanceof \App\Exceptions\PurchaseSellMismatch ? $e->getMessage() : (\App\Support\GravacaoSimultanea::mensagemDe($e) ?? __('messages.something_went_wrong')),
            ];
        }

        return $output;
    }
}
