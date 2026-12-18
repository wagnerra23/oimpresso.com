<?php

namespace Modules\Restaurante\Http\Controllers;

use App\TransactionSellLine;
use App\Utils\RestaurantUtil;
use App\Utils\Util;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Inertia\Inertia;

class KitchenController extends Controller
{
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
     * @return \Inertia\Response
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
        // ATENÇÃO: markAsCooked é mutação por GET, sem esse gate. Ver o resíduo declarado
        // na US-GOV-059 antes de assumir que a Cozinha está fechada. (Os refresh*List, que
        // serviam os pedidos sem gate para a Blade, saíram com ela em 2026-12-17.)
        if (! auth()->user()->can('sell.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // Só React desde 2026-12-17 (ADR 0503): a Blade restaurant.kitchen.index saiu.
        return Inertia::render('Restaurante/Cozinha/Index', [
            'pedidos' => Inertia::defer(fn () => $this->filaDaCozinha((int) $business_id)),
        ]);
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
}
