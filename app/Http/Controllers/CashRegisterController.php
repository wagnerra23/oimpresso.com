<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\CashRegister;
use App\User;
use App\Utils\CashRegisterUtil;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashRegisterController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $cashRegisterUtil;

    protected $moduleUtil;

    /**
     * Constructor
     *
     * @param  CashRegisterUtil  $cashRegisterUtil
     * @return void
     */
    public function __construct(CashRegisterUtil $cashRegisterUtil, ModuleUtil $moduleUtil)
    {
        $this->cashRegisterUtil = $cashRegisterUtil;
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return view('cash_register.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function create()
    {
        //like:repair
        $sub_type = request()->get('sub_type');

        //Check if there is a open register, if yes then redirect to POS screen.
        if ($this->cashRegisterUtil->countOpenedRegister() != 0) {
            return redirect()->action([\App\Http\Controllers\SellPosController::class, 'create'], ['sub_type' => $sub_type]);
        }
        // UC-SCAIXA-25: quem vê o Caixa do dia abre o turno nele. O reparo (`sub_type`) segue na tela antiga.
        $user = auth()->user();
        if (empty($sub_type) && ($user->can('direct_sell.view') || $user->can('view_own_sell_only') || $user->can('view_commission_agent_sell'))) {
            return redirect('/vendas/caixa');
        }
        $business_id = request()->session()->get('user.business_id');
        $business_locations = BusinessLocation::forDropdown($business_id);

        return view('cash_register.create')->with(compact('business_locations', 'sub_type'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        // US-FIN-096: abre caixa quem abre a tela de venda do caixa (a mesma regra do SellPosController::create).
        $user = auth()->user();
        abort_unless($user->can('superadmin') || $user->can('sell.create')
            || ($this->moduleUtil->hasThePermissionInSubscription($request->session()->get('user.business_id'), 'repair_module') && $user->can('repair.create')),
            403, 'Unauthorized action.');

        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusa((int) $request->session()->get('user.business_id'), 'abrir caixa', \App\Services\Sells\TurnoDoCaixa::lojaAoAbrir((int) $request->session()->get('user.business_id'), $request->input('location_id'))); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => $lojaAlheia]); // @phpstan-ignore return.type (o mesmo formato das outras respostas desta ação)
        }

        //like:repair
        $sub_type = request()->get('sub_type');

        try {
            DB::beginTransaction();
            $initial_amount = 0;
            if (! empty($request->input('amount'))) {
                $initial_amount = $this->cashRegisterUtil->num_uf($request->input('amount'));
            }
            $user_id = $request->session()->get('user.id');
            $business_id = $request->session()->get('user.business_id');

            // Uma pessoa, um caixa aberto: o clique duplo entra em fila pela linha da pessoa e o segundo acha o primeiro.
            User::whereKey($user_id)->lockForUpdate()->value('id');
            $ja_aberto = CashRegister::where('user_id', $user_id)->where('status', 'open')->lockForUpdate()->first();

            $register = $ja_aberto ?? CashRegister::create([
                'business_id' => $business_id,
                'user_id' => $user_id,
                'status' => 'open',
                'location_id' => \App\Services\Sells\TurnoDoCaixa::lojaAoAbrir((int) $business_id, $request->input('location_id')), // UC-VLOJ-733
                'created_at' => \Carbon::now()->format('Y-m-d H:i:00'),
            ]);
            if ($ja_aberto === null && ! empty($initial_amount)) {
                $register->cash_register_transactions()->create([
                    'amount' => $initial_amount,
                    'pay_method' => 'cash',
                    'type' => 'credit',
                    'transaction_type' => 'initial',
                ]);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
        }

        return redirect()->action([\App\Http\Controllers\SellPosController::class, 'create'], ['sub_type' => $sub_type]);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\CashRegister  $cashRegister
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('view_cash_register')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $register_details = $this->cashRegisterUtil->getRegisterDetails($id);
        $user_id = $register_details->user_id;
        $open_time = $register_details['open_time'];
        $close_time = ! empty($register_details['closed_at']) ? $register_details['closed_at'] : \Carbon::now()->toDateTimeString();
        $details = $this->cashRegisterUtil->getRegisterTransactionDetails($user_id, $open_time, $close_time);

        $payment_types = $this->cashRegisterUtil->payment_types(null, false, $business_id);

        return view('cash_register.register_details')
                    ->with(compact('register_details', 'details', 'payment_types', 'close_time'));
    }

    /**
     * Shows register details modal.
     *
     * @param  void
     * @return \Illuminate\Http\Response
     */
    public function getRegisterDetails()
    {
        if (! auth()->user()->can('view_cash_register')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $register_details = $this->cashRegisterUtil->getRegisterDetails();

        $user_id = auth()->user()->id;
        $open_time = $register_details['open_time'];
        $close_time = \Carbon::now()->toDateTimeString();

        $is_types_of_service_enabled = $this->moduleUtil->isModuleEnabled('types_of_service');

        $details = $this->cashRegisterUtil->getRegisterTransactionDetails($user_id, $open_time, $close_time, $is_types_of_service_enabled);

        $payment_types = $this->cashRegisterUtil->payment_types($register_details->location_id, true, $business_id);

        return view('cash_register.register_details')
                ->with(compact('register_details', 'details', 'payment_types', 'close_time'));
    }

    /**
     * Shows close register form.
     *
     * @param  void
     * @return \Illuminate\Http\Response
     */
    public function getCloseRegister($id = null)
    {
        if (! auth()->user()->can('close_cash_register')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $register_details = $this->cashRegisterUtil->getRegisterDetails($id);

        $user_id = $register_details->user_id;
        $open_time = $register_details['open_time'];
        $close_time = \Carbon::now()->toDateTimeString();

        $is_types_of_service_enabled = $this->moduleUtil->isModuleEnabled('types_of_service');

        $details = $this->cashRegisterUtil->getRegisterTransactionDetails($user_id, $open_time, $close_time, $is_types_of_service_enabled);

        $payment_types = $this->cashRegisterUtil->payment_types($register_details->location_id, true, $business_id);

        $pos_settings = ! empty(request()->session()->get('business.pos_settings')) ? json_decode(request()->session()->get('business.pos_settings'), true) : [];

        return view('cash_register.close_register_modal')
                    ->with(compact('register_details', 'details', 'payment_types', 'pos_settings'));
    }

    /**
     * Closes currently opened register.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function postCloseRegister(Request $request)
    {
        if (! auth()->user()->can('close_cash_register')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            //Disable in demo
            if (config('app.env') == 'demo') {
                $output = ['success' => 0,
                    'msg' => 'Feature disabled in demo!!',
                ];

                return redirect()->action([\App\Http\Controllers\HomeController::class, 'index'])->with('status', $output);
            }

            $input = $request->only(['closing_amount', 'total_card_slips', 'total_cheques', 'closing_note']);
            $input['closing_amount'] = $this->cashRegisterUtil->num_uf($input['closing_amount']);
            $business_id = $request->session()->get('user.business_id');
            $user_id = $request->input('user_id');
            $input['closed_at'] = \Carbon::now()->format('Y-m-d H:i:s');
            $input['status'] = 'close';
            $input['denominations'] = ! empty(request()->input('denominations')) ? json_encode(request()->input('denominations')) : null;

            // Tier 0 (ADR 0093): CashRegister não tem global scope e $user_id vem do request.
            // Sem o filtro business_id, um tenant fecharia o caixa de outro business
            // passando um user_id alheio. business_id vem SEMPRE da session, nunca do input.
            $turnos = CashRegister::where('business_id', $business_id)->where('user_id', $user_id)->where('status', 'open')->pluck('id');
            CashRegister::where('business_id', $business_id)
                                ->where('user_id', $user_id)
                                ->where('status', 'open')
                                ->update($input);
            // US-FIN-099: a sobra ou a falta de cada forma fica gravada, na empresa que ligou a função.
            $conferencia = app(\App\Contracts\Financeiro\ConferenciaDoCaixa::class);
            if ($conferencia->ligada((int) $business_id)) {
                $contado = collect((array) $request->input('contado'))->only(['card', 'cheque', 'bank_transfer', 'other', ...array_map(fn ($n) => "custom_pay_{$n}", range(1, 7))])
                    ->filter(fn ($v) => $v !== null && $v !== '')->map(fn ($v) => (float) $this->cashRegisterUtil->num_uf($v))->all();
                foreach ($turnos as $id) {
                    $conferencia->conferir((int) $business_id, (int) $id, ['cash' => (float) $input['closing_amount']] + $contado,
                        $request->input('closing_note'), (int) auth()->id());
                }
            }
            $output = ['success' => 1,
                'msg' => __('cash_register.close_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()->back()->with('status', $output);
    }
}
