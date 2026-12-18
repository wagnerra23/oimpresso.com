<?php

namespace Modules\Restaurante\Http\Controllers;

use App\Services\FeatureFlagService;
use App\TransactionSellLine;
use App\Utils\RestaurantUtil;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Inertia\Inertia;

class KitchenController extends Controller
{
    /**
     * Flag do caminho React (thread restaurante/playbook/04, F3). Convenção `useV2<Modulo><Tela>`.
     * Sem a chave no GrowthBook o FeatureFlagService cai no fallbackDefaults, que não a lista: default OFF,
     * a Blade segue servindo. Ligar é toggle no GrowthBook (flag:set --biz=1), não deploy.
     *
     * @see memory/requisitos/Restaurante/RUNBOOK-cozinha.md
     */
    private const FLAG_V2 = 'useV2RestauranteCozinha';

    /** Mesmo filtro da fila da Blade: pedido de cozinha com algum item ainda por preparar. */
    private const FILTRO_FILA = ['line_order_status' => 'received', 'is_kitchen_order' => 1];

    /**
     * All Utils instance.
     */
    protected $commonUtil;

    protected $restUtil;

    /**
     * Constructor
     *
     * @param  Util  $commonUtil
     * @param  RestaurantUtil  $restUtil
     * @return void
     */
    public function __construct(Util $commonUtil, RestaurantUtil $restUtil)
    {
        $this->commonUtil = $commonUtil;
        $this->restUtil = $restUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function index()
    {
        // Gate reativado (US-GOV-059, 2026-08-07). Estava comentado: a tela filtrava
        // por business_id mas servia os PEDIDOS da cozinha a qualquer usuário
        // autenticado do business. `sell.view` é o nome que o próprio gate comentado
        // já trazia, é declarada no PermissionsTableSeeder e aparece na tela de papéis.
        // O link no sidebar (AdminSidebarMenu, menu Cozinha) carrega o MESMO predicado
        // — se um lado mudar, o outro muda junto, senão vira 403 pra quem vê o link
        // (classe A da US-GOV-059).
        //
        // ATENÇÃO: isto NÃO veda o dado. refreshOrdersList/refreshLineOrdersList (mesmo
        // arquivo) servem os mesmos pedidos sem gate, e markAsCooked é mutação por GET,
        // também aberta. Ver o resíduo declarado na US-GOV-059 antes de assumir que a
        // Cozinha está fechada.
        if (! auth()->user()->can('sell.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // `?classico=1` mantém a Blade alcançável com a flag ligada.
        if (! request()->boolean('classico') && (! request()->ajax() || request()->inertia())
            && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => $business_id])) {
            return Inertia::render('Restaurante/Cozinha/Index', [
                'pedidos' => Inertia::defer(fn () => $this->filaDaCozinha((int) $business_id)),
            ]);
        }

        $orders = $this->restUtil->getAllOrders($business_id, self::FILTRO_FILA);

        return view('restaurant.kitchen.index', compact('orders'));
    }

    /**
     * A fila da Blade em dados, para a tela React. Situação do pedido pela regra do partials/show_orders.blade.php
     * (RestaurantUtil::situacaoDoPedido).
     *
     * @return list<array<string, mixed>>
     */
    private function filaDaCozinha(int $business_id): array
    {
        $pedidos = $this->restUtil->getAllOrders($business_id, self::FILTRO_FILA)->load('sell_lines.product:id,name');

        return $pedidos->map(function ($p) {
            $linhas = $p->sell_lines;
            $situacao = $this->restUtil->situacaoDoPedido($linhas);

            return [
                'id' => $p->id,
                'nota' => $p->invoice_no,
                'feito_em' => (string) $p->created_at,
                'cliente' => $p->customer_name,
                'mesa' => $p->table_name,
                'local' => $p->business_location,
                'situacao' => $situacao,
                'itens' => $linhas->map(fn ($l) => [
                    'id' => $l->id,
                    'nome' => $l->product?->name,
                    'quantidade' => (float) $l->quantity,
                    'situacao' => $l->res_line_order_status ?? 'received',
                ])->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * Marks an order as cooked
     *
     * @return json $output
     */
    public function markAsCooked($id)
    {
        // if (!auth()->user()->can('sell.update')) {
        //     abort(403, 'Unauthorized action.');
        // }
        try {
            $business_id = request()->session()->get('user.business_id');
            $sl = TransactionSellLine::leftJoin('transactions as t', 't.id', '=', 'transaction_sell_lines.transaction_id')
                        ->where('t.business_id', $business_id)
                        ->where('transaction_id', $id)
                        ->where(function ($q) {
                            $q->whereNull('res_line_order_status')
                                ->orWhere('res_line_order_status', 'received');
                        })
                        ->update(['res_line_order_status' => 'cooked']);

            $output = ['success' => 1,
                'msg' => trans('restaurant.order_successfully_marked_cooked'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => trans('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Retrives fresh orders
     *
     * @return Json $output
     */
    public function refreshOrdersList(Request $request)
    {

        // if (!auth()->user()->can('sell.view')) {
        //     abort(403, 'Unauthorized action.');
        // }
        $business_id = request()->session()->get('user.business_id');
        $orders_for = $request->orders_for;
        $filter = [];
        $service_staff_id = request()->session()->get('user.id');

        if (! $this->restUtil->is_service_staff($service_staff_id) && ! empty($request->input('service_staff_id'))) {
            $service_staff_id = $request->input('service_staff_id');
        }

        if ($orders_for == 'kitchen') {
            $filter['line_order_status'] = 'received';
            $filter['is_kitchen_order'] = 1;
        } elseif ($orders_for == 'waiter') {
            $filter['waiter_id'] = $service_staff_id;
        }

        $orders = $this->restUtil->getAllOrders($business_id, $filter);

        return view('restaurant.partials.show_orders', compact('orders', 'orders_for'));
    }

    /**
     * Retrives fresh orders
     *
     * @return Json $output
     */
    public function refreshLineOrdersList(Request $request)
    {

        // if (!auth()->user()->can('sell.view')) {
        //     abort(403, 'Unauthorized action.');
        // }
        $business_id = request()->session()->get('user.business_id');
        $orders_for = $request->orders_for;
        $filter = [];
        $service_staff_id = request()->session()->get('user.id');

        if (! $this->restUtil->is_service_staff($service_staff_id) && ! empty($request->input('service_staff_id'))) {
            $service_staff_id = $request->input('service_staff_id');
        }

        if ($orders_for == 'kitchen') {
            $filter['order_status'] = 'received';
        } elseif ($orders_for == 'waiter') {
            $filter['waiter_id'] = $service_staff_id;
        }

        $line_orders = $this->restUtil->getLineOrders($business_id, $filter);

        return view('restaurant.partials.line_orders', compact('line_orders', 'orders_for'));
    }
}
