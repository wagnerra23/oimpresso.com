<?php

namespace Modules\Crm\Http\Controllers;

use App\BusinessLocation;
use App\Contact;
use App\TaxRate;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ContactUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Crm\Utils\CrmUtil;
use App\Support\Privacy\PiiRedactor;
use Yajra\DataTables\Facades\DataTables;

class OrderRequestController extends Controller
{
    protected $transactionUtil;

    protected $businessUtil;

    protected $commonUtil;

    protected $productUtil;

    protected $contactUtil;

    protected $crmUtil;

    /** @var array<string, array{label: string, class: string}> */
    protected array $order_statuses = [];

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(TransactionUtil $transactionUtil, BusinessUtil $businessUtil, Util $commonUtil, ProductUtil $productUtil, ContactUtil $contactUtil, CrmUtil $crmUtil)
    {
        $this->productUtil = $productUtil;
        $this->transactionUtil = $transactionUtil;
        $this->businessUtil = $businessUtil;
        $this->commonUtil = $commonUtil;
        $this->contactUtil = $contactUtil;
        $this->crmUtil = $crmUtil;
        $this->order_statuses = [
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
     * @return Response
     */
    public function index()
    {
        // if (!auth()->user()->can('so.view_own') && !auth()->user()->can('so.view_all') && !auth()->user()->can('so.create')) {
        //     abort(403, 'Unauthorized action.');
        // }

        $business_id = request()->session()->get('user.business_id');
        $customer = Contact::where('business_id', auth()->user()->business_id)
                            ->findOrFail(auth()->user()->crm_contact_id);

        if (request()->ajax()) {
            $sells = $this->transactionUtil->getListSells($business_id, 'sales_order');

            $sells->where('transactions.contact_id', $customer->id)
                ->where('transactions.crm_is_order_request', 1)
                ->where('transactions.created_by', auth()->user()->id)
                ->groupBy('transactions.id');

            if (request()->has('location_id')) {
                $location_id = request()->get('location_id');
                if (! empty($location_id)) {
                    $sells->where('transactions.location_id', $location_id);
                }
            }

            if (! empty(request()->start_date) && ! empty(request()->end_date)) {
                $start = request()->start_date;
                $end = request()->end_date;
                $sells->whereDate('transactions.transaction_date', '>=', $start)
                            ->whereDate('transactions.transaction_date', '<=', $end);
            }

            if (! empty(request()->input('status'))) {
                $sells->where('transactions.status', request()->input('status'));
            }

            $datatable = Datatables::of($sells)
                ->removeColumn('id')
                ->editColumn(
                    'final_total',
                    '<span class="final-total" data-orig-value="{{$final_total}}">@format_currency($final_total)</span>'
                )
                ->addColumn('conatct_name', '@if(!empty($supplier_business_name)) {{$supplier_business_name}}, <br> @endif {{$name}}')
                ->editColumn('total_items', '{{@format_quantity($total_items)}}')
                ->filterColumn('conatct_name', function ($query, $keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('contacts.name', 'like', "%{$keyword}%")
                        ->orWhere('contacts.supplier_business_name', 'like', "%{$keyword}%");
                    });
                })

                ->editColumn('status', function ($row) {
                    $status = '<span class="label '.$this->order_statuses[$row->status]['class'].'" >'.$this->order_statuses[$row->status]['label'].'</span>';

                    return $status;
                })
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->editColumn('so_qty_remaining', '{{@format_quantity($so_qty_remaining)}}')
                ->setRowAttr([
                    'data-href' => function ($row) {
                        if (auth()->user()->can('sell.view') || auth()->user()->can('view_own_sell_only')) {
                            return  action([\App\Http\Controllers\SellController::class, 'show'], [$row->id]);
                        } else {
                            return '';
                        }
                    }, ]);

            $rawColumns = ['final_total', 'invoice_no', 'conatct_name', 'status'];

            return $datatable->rawColumns($rawColumns)
                      ->make(true);
        }

        $order_statuses = [];
        foreach ($this->order_statuses as $key => $value) {
            $order_statuses[$key] = $value['label'];
        }

        $business_locations = BusinessLocation::forDropdown($business_id, false, false, true, false);

        return view('crm::order_request.index')
            ->with(compact('business_locations', 'customer', 'order_statuses'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        $contact = Contact::where('business_id', auth()->user()->business_id)
                            ->findOrFail(auth()->user()->crm_contact_id);

        $business_id = request()->session()->get('user.business_id');

        $business_details = $this->businessUtil->getDetails($business_id);

        $business_locations = BusinessLocation::forDropdown($business_id, false, true, true, false);
        $bl_attributes = $business_locations['attributes'];
        $business_locations = $business_locations['locations'];

        $default_location = null;
        foreach ($business_locations as $id => $name) {
            $default_location = BusinessLocation::findOrFail($id);
            break;
        }

        $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

        return view('crm::order_request.create')
            ->with(compact(
                'business_details',
                'business_locations',
                'bl_attributes',
                'default_location',
                'pos_settings',
                'contact'
            ));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $is_direct_sale = true;

        try {
            $input = $request->except('_token');

            $input['status'] = 'ordered';
            $input['type'] = 'sales_order';
            $input['discount_amount'] = 0;

            $contact = Contact::where('business_id', auth()->user()->business_id)
                            ->findOrFail(auth()->user()->crm_contact_id);

            // S-03: o pedido é sempre do contato logado — o `contact_id` do formulário é ignorado.
            $input['contact_id'] = $contact->id;

            if (! empty($input['products'])) {
                $business_id = (int) $request->session()->get('user.business_id');

                $recusa = $this->conferePedidoDoPortal($business_id, $input);
                if ($recusa !== null) {
                    return redirect()
                        ->action([\Modules\Crm\Http\Controllers\OrderRequestController::class, 'index'])
                        ->with('status', ['success' => 0, 'msg' => $recusa]);
                }

                $user_id = $request->session()->get('user.id');
                $invoice_total = $this->productUtil->calculateInvoiceTotal($input['products'], null);

                // S-03: o total é o do servidor, a soma das linhas (quantidade × preço com imposto).
                // O portal não tem desconto geral, frete nem arredondamento; o campo `final_total`
                // do formulário era gravado como veio. Float nativo: o num_uf não reinterpreta.
                $input['final_total'] = round((float) $invoice_total['final_total'], 2);
                $input['discount_amount'] = 0;
                $input['shipping_charges'] = 0;
                $input['round_off_amount'] = 0;

                DB::beginTransaction();

                $input['transaction_date'] = \Carbon::now();
                $input['is_direct_sale'] = 1;

                //Customer group details
                $contact_id = $contact->id;
                $cg = $this->contactUtil->getCustomerGroup($business_id, $contact_id);
                $input['customer_group_id'] = (empty($cg) || empty($cg->id)) ? null : $cg->id;

                //set selling price group id
                $price_group_id = $request->has('price_group') ? $request->input('price_group') : null;

                //If default price group for the location exists
                $price_group_id = $price_group_id == 0 && $request->has('default_price_group') ? $request->input('default_price_group') : $price_group_id;

                // S-03: tabela de preço de outro negócio não entra no pedido.
                $input['selling_price_group_id'] = ! empty($price_group_id)
                    && DB::table('selling_price_groups')->where('business_id', $business_id)->where('id', (int) $price_group_id)->exists()
                    ? (int) $price_group_id : null;

                $crm_settings = $this->crmUtil->getCrmSettings($business_id);
                $order_request_prefix = $crm_settings['order_request_prefix'] ?? null;

                $ref_count = $this->productUtil->setAndGetReferenceCount('crm_order_request');

                $input['invoice_no'] = $this->productUtil->generateReferenceNumber('crm_order_request', $ref_count, $business_id, $order_request_prefix);

                $transaction = $this->transactionUtil->createSellTransaction($business_id, $input, $invoice_total, $user_id);

                $transaction->crm_is_order_request = 1;
                $transaction->save();

                $this->transactionUtil->createOrUpdateSellLines($transaction, $input['products'], $input['location_id']);

                $this->transactionUtil->activityLog($transaction, 'added');

                DB::commit();

                $output = ['success' => 1, 'msg' => __('lang_v1.added_success')];
            } else {
                $output = ['success' => 0,
                    'msg' => trans('messages.something_went_wrong'),
                ];
            }
        } catch (\Exception $e) {
            DB::rollBack();
            // D7 LGPD: redaciona PII em mensagens de erro antes de logar (order carrega contato + transação).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));
            // US-ESTOQUE-093: a recusa da regra diz ao cliente que quantidade pedir.
            $msg = $e instanceof \App\Exceptions\PurchaseSellMismatch ? $e->getMessage() : trans('messages.something_went_wrong');

            $output = ['success' => 0,
                'msg' => $msg,
            ];
        }

        return redirect()
                ->action([\Modules\Crm\Http\Controllers\OrderRequestController::class, 'index'])
                ->with('status', $output);
    }

    /**
     * S-03 (auditoria Crm 2026-12-22): o que o portal manda e o servidor não pode aceitar como veio.
     * O local e os produtos precisam ser do negócio da sessão; as linhas não podem apontar para
     * linha de venda existente (o portal só cria pedido, nunca edita venda). Devolve a mensagem
     * de recusa, ou null quando o pedido pode seguir. Ajusta `$input['products']` no lugar.
     */
    private function conferePedidoDoPortal(int $business_id, array &$input): ?string
    {
        $local = (int) ($input['location_id'] ?? 0);
        if (! BusinessLocation::where('business_id', $business_id)->whereKey($local)->exists()) {
            return 'Escolha um local de entrega da empresa.';
        }
        $naoVende = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->recusa($business_id, $local); // US-ESTOQUE-020
        if ($naoVende !== null) {
            return $naoVende;
        }

        $variacoes = [];
        foreach ($input['products'] as $chave => $linha) {
            unset($linha['transaction_sell_lines_id'], $linha['modifier_sell_line_id'], $linha['so_line_id']);
            $input['products'][$chave] = $linha;
            $variacoes[] = (int) ($linha['variation_id'] ?? 0);
        }
        $variacoes = array_values(array_unique($variacoes));
        $doNegocio = DB::table('variations')
            ->join('products', 'products.id', '=', 'variations.product_id')
            ->where('products.business_id', $business_id)
            ->whereIn('variations.id', $variacoes)
            ->count();
        if ($doNegocio !== count($variacoes)) {
            return 'Algum produto do pedido não está disponível. Monte o pedido de novo.';
        }

        return null;
    }

    public function getProductRow($variation_id, $location_id)
    {
        $output = [];

        try {
            $row_count = request()->get('product_row');
            $row_count = $row_count + 1;
            $quantity = request()->get('quantity', 1);

            $is_direct_sell = true;

            $output = $this->getSellLineRow($variation_id, $location_id, $quantity, $row_count, $is_direct_sell);
        } catch (\Exception $e) {
            // D7 LGPD: redaciona PII em mensagens de erro antes de logar (order carrega contato + transação).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

            $output['success'] = false;
            $output['msg'] = __('messages.something_went_wrong');
        }

        return $output;
    }

    private function getSellLineRow($variation_id, $location_id, $quantity, $row_count, $is_direct_sell)
    {
        $business_id = request()->session()->get('user.business_id');
        $business_details = $this->businessUtil->getDetails($business_id);

        $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

        $product = $this->productUtil->getDetailsFromVariation($variation_id, $business_id, $location_id, false);

        if (! isset($product->quantity_ordered)) {
            $product->quantity_ordered = $quantity;
        }

        $sub_units = $this->productUtil->getSubUnits($business_id, $product->unit_id, false, $product->product_id);

        //Get customer group and change the price accordingly
        $customer_id = request()->get('customer_id', null);
        $cg = $this->contactUtil->getCustomerGroup($business_id, $customer_id);
        $percent = (empty($cg) || empty($cg->amount) || $cg->price_calculation_type != 'percentage') ? 0 : $cg->amount;
        $product->default_sell_price = $product->default_sell_price + ($percent * $product->default_sell_price / 100);
        $product->sell_price_inc_tax = $product->sell_price_inc_tax + ($percent * $product->sell_price_inc_tax / 100);

        $price_group = request()->input('price_group');
        if (! empty($price_group)) {
            $variation_group_prices = $this->productUtil->getVariationGroupPrice($variation_id, $price_group, $product->tax_id);

            if (! empty($variation_group_prices['price_inc_tax'])) {
                $product->sell_price_inc_tax = $variation_group_prices['price_inc_tax'];
                $product->default_sell_price = $variation_group_prices['price_exc_tax'];
            }
        }

        $tax_dropdown = TaxRate::forBusinessDropdown($business_id, true, true);

        $output['success'] = true;
        $output['enable_sr_no'] = $product->enable_sr_no;

        $is_cg = ! empty($cg->id) ? true : false;

        $discount = $this->productUtil->getProductDiscount($product, $business_id, $location_id, $is_cg, $price_group, $variation_id);

        $output['html_content'] = view('crm::order_request.product_row')
                    ->with(compact('product', 'row_count', 'pos_settings', 'sub_units', 'discount', 'quantity', 'is_direct_sell', 'tax_dropdown'))
                    ->render();

        return $output;
    }

    public function listOrderRequests()
    {
        $business_id = request()->session()->get('user.business_id');
        $crm_settings = $this->crmUtil->getCrmSettings($business_id);

        $order_statuses = [];
        foreach ($this->order_statuses as $key => $value) {
            $order_statuses[$key] = $value['label'];
        }

        // S-11: quem não vê pedido também não recebe a lista de clientes e de locais nos filtros.
        $ve_pedidos = auth()->user()->can('so.view_all') || auth()->user()->can('so.view_own');
        $business_locations = $ve_pedidos ? BusinessLocation::forDropdown($business_id, false) : [];
        $customers = $ve_pedidos ? Contact::customersDropdown($business_id, false) : [];

        // F5 (2026-12-17): a Blade saiu; `?classico=1` volta para a tela React.
        if (request()->has('classico')) {
            return redirect(request()->fullUrlWithoutQuery('classico'));
        }

        $filtros = array_filter(request()->only('location_id', 'customer_id', 'status', 'start_date', 'end_date', 'q'), fn ($v) => $v !== null && $v !== '');
        $opcao = fn ($lista) => collect($lista)->map(fn ($label, $id) => ['value' => (string) $id, 'label' => (string) $label])->values();

        return Inertia::render('Crm/Pedidos/Index', [
            'filtros' => $filtros,
            // Trocar o status na lista segue a mesma regra da Blade: só Admin (UC-CRMPED-07).
            'pode_mudar_status' => (bool) $this->businessUtil->is_admin(auth()->user()),
            'opcoes' => Inertia::defer(fn () => ['locais' => $opcao($business_locations), 'clientes' => $opcao($customers), 'status' => $opcao($order_statuses)]),
            'pedidos' => Inertia::defer(fn () => $this->pedidosDeClientes((int) $business_id, $filtros)),
        ]);
    }

    /**
     * Troca o status do pedido de cliente na própria lista (onda F-backend, UC-CRMPED-07).
     *
     * Mesma regra do `SalesOrderController::postEditSalesOrderStatus` que a Blade usa (só Admin,
     * negócio da sessão, `activityLog` de/para), mais: só pedido de cliente (`sales_order` com
     * `crm_is_order_request`) e só um status da lista desta tela. Grava SÓ `status` — nenhum valor,
     * quantidade ou linha do pedido é tocado (regra mestre de valor/estoque fora do alcance).
     */
    public function mudarStatus(Request $request, $id)
    {
        $business_id = (int) $request->session()->get('user.business_id');
        if (! $this->businessUtil->is_admin(auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        $dados = $request->validate([
            'status' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($this->order_statuses))],
        ], [], ['status' => 'status']);

        $pedido = \App\Transaction::where('business_id', $business_id)
            ->where('type', 'sales_order')
            ->where('crm_is_order_request', 1)
            ->findOrFail((int) $id);

        if ($pedido->status === $dados['status']) {
            return response()->json(['success' => true, 'msg' => 'O pedido já estava com esse status.', 'status' => $pedido->status]);
        }

        $antes = $pedido->replicate();
        $pedido->status = $dados['status'];
        $pedido->save();

        $this->commonUtil->activityLog($pedido, 'status_updated', $antes, ['from' => $antes->status, 'to' => $pedido->status]);

        return response()->json([
            'success' => true,
            'msg' => 'Status do pedido atualizado para '.$this->order_statuses[$pedido->status]['label'].'.',
            'status' => $pedido->status,
        ]);
    }

    /**
     * Pedidos de cliente da lista da equipe — a mesma consulta que a Blade pede ao `SellController@index`
     * (`getListSells('sales_order')` + `crm_is_order_request`): negócio da sessão, locais permitidos e
     * "só os meus" para quem tem só `so.view_own`. Sem `so.view_all`/`so.view_own`, nenhuma linha
     * (a Blade nem desenha a grade). Só LÊ valor: `final_total` e a soma do conjunto filtrado.
     */
    private function pedidosDeClientes(int $business_id, array $filtros): array
    {
        $user = auth()->user();
        if (! $user->can('so.view_all') && ! $user->can('so.view_own')) {
            return ['pode_ver' => false, 'lista' => null, 'total' => '0.00'];
        }

        $query = $this->transactionUtil->getListSells($business_id, 'sales_order')
            ->where('transactions.crm_is_order_request', 1);

        $locais = $user->permitted_locations();
        if ($locais != 'all') {
            $query->whereIn('transactions.location_id', $locais);
        }
        if (! $user->can('so.view_all')) {
            $query->where('transactions.created_by', $user->id);
        }
        foreach (['location_id' => 'transactions.location_id', 'customer_id' => 'contacts.id', 'status' => 'transactions.status'] as $campo => $coluna) {
            if (! empty($filtros[$campo])) {
                $query->where($coluna, $filtros[$campo]);
            }
        }
        if (! empty($filtros['start_date']) && ! empty($filtros['end_date'])) {
            $query->whereDate('transactions.transaction_date', '>=', $filtros['start_date'])
                ->whereDate('transactions.transaction_date', '<=', $filtros['end_date']);
        }
        if (! empty($filtros['q'])) {
            $termo = '%'.$filtros['q'].'%';
            $query->where(fn ($q) => $q->where('transactions.invoice_no', 'like', $termo)->orWhere('contacts.name', 'like', $termo));
        }
        $query->groupBy('transactions.id');

        // A soma sai da consulta AGRUPADA: o leftJoin com as linhas de venda duplicaria o total.
        $total = (float) DB::query()->fromSub((clone $query), 'pedidos')->sum('pedidos.final_total');

        $lista = $query->orderByDesc('transactions.transaction_date')->paginate(25)->withQueryString()
            ->through(fn ($t) => [
                'id' => $t->id,
                'data' => $t->transaction_date ? \Carbon\Carbon::parse($t->transaction_date)->format('d/m/Y H:i') : null,
                'numero' => (string) $t->invoice_no,
                'contato' => trim(implode(', ', array_filter([$t->supplier_business_name, $t->name]))),
                'local' => $t->business_location,
                'status' => $t->status,
                'restante' => $t->so_qty_remaining !== null ? (float) $t->so_qty_remaining : null,
                'total' => number_format((float) $t->final_total, 2, '.', ''),
            ]);

        return ['pode_ver' => true, 'lista' => $lista, 'total' => number_format($total, 2, '.', '')];
    }
}
