<?php

namespace App\Http\Controllers;

use App\AccountTransaction;
use App\BusinessLocation;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\ConsultaDevolucoesCompra;
use App\PurchaseLine;
use App\Transaction;
use App\Services\FeatureFlagService;
use App\Services\Purchase\DevolucaoCompraServidor;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Spatie\Activitylog\Models\Activity;
use Yajra\DataTables\Facades\DataTables;

class PurchaseReturnController extends Controller
{
    /**
     * Flag da tela React (thread compras/playbook/08, F3). Convenção `useV2<Modulo><Tela>`. Sem a chave no GrowthBook
     * o FeatureFlagService cai no fallbackDefaults, que não a lista: default OFF, a Blade segue servindo.
     *
     * @see memory/requisitos/Compras/_telas/RUNBOOK-purchase-return-index.md
     */
    public const FLAG_V2 = 'useV2ComprasDevolucoes';

    /** Teto de linhas da tela React; acima disso ela avisa e manda para a tela clássica, que pagina no servidor. */
    private const LIMITE_TELA = 1000;

    /**
     * All Utils instance.
     */
    protected $transactionUtil;

    protected $productUtil;

    protected DevolucaoCompraServidor $devolucaoServidor;

    /** Mensagem ao operador quando a compra ainda não entrou no estoque. */
    public const SO_COMPRA_RECEBIDA = 'Só uma compra recebida pode ser devolvida: esta ainda não entrou no estoque.';

    /**
     * Constructor
     *
     * @param  TransactionUtil  $transactionUtil
     * @return void
     */
    public function __construct(TransactionUtil $transactionUtil, ProductUtil $productUtil, DevolucaoCompraServidor $devolucaoServidor)
    {
        $this->transactionUtil = $transactionUtil;
        $this->productUtil = $productUtil;
        $this->devolucaoServidor = $devolucaoServidor;
    }

    /**
     * Cada linha devolvida (na unidade base) vai até o que a compra ainda tem em estoque:
     * comprado − vendido − ajustado, a mesma conta da tela `add`. A quantidade gravada é
     * absoluta (a devolução da compra é uma só e é reescrita), então o limite também é.
     *
     * @param  array<int|string,mixed>  $return_quantities  purchase_line_id => quantidade digitada
     */
    private function quantidadeForaDoSaldo(Transaction $purchase, array $return_quantities): ?string
    {
        // getAttribute: mesmo efeito de `->purchase_lines` (relação já carregada pelo store),
        // sem somar um acesso ao padrão ignorado no phpstan-baseline.neon.
        foreach ($purchase->getAttribute('purchase_lines') as $purchase_line) {
            if (empty($return_quantities[$purchase_line->id])) {
                continue;
            }
            $quantidade = (float) $this->productUtil->num_uf($return_quantities[$purchase_line->id]);
            if (! empty($purchase_line->sub_unit->base_unit_multiplier)) {
                $quantidade *= (float) $purchase_line->sub_unit->base_unit_multiplier;
            }
            if ($quantidade < 0) {
                return 'A quantidade devolvida não pode ser negativa.';
            }
            $limite = (float) $purchase_line->quantity - (float) $purchase_line->quantity_sold
                - (float) $purchase_line->quantity_adjusted - (float) $purchase_line->mfg_quantity_used;
            if ($quantidade > $limite + 0.00001) {
                $legivel = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, ',', '.'), '0'), ',');

                return 'A quantidade devolvida ('.$legivel($quantidade).') passa do que esta compra ainda tem em estoque ('
                    .$legivel(max($limite, 0)).') numa das linhas.';
            }
        }

        return null;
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
        if (! auth()->user()->can('purchase.view') && ! auth()->user()->can('purchase.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // `! inertia()`: o Inertia v3 manda `X-Requested-With` em toda visita; sem esta perna o ramo DataTable engoliria a tela React.
        if (request()->ajax() && ! request()->inertia()) {
            $purchases_returns = $this->consultaDevolucoes((int) $business_id, request());

            return Datatables::of($purchases_returns)
                ->addColumn('action', function ($row) {
                    $html = '<div class="btn-group">
                                    <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max dropdown-toggle" 
                                        data-toggle="dropdown" aria-expanded="false">'.
                                        __('messages.actions').
                                        '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                                        </span>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-right" role="menu">';
                    if (! empty($row->return_parent_id)) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseReturnController::class, 'add'], $row->return_parent_id).'" ><i class="glyphicon glyphicon-edit"></i>'.
                                __('messages.edit').
                                '</a></li>';
                    } else {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\CombinedPurchaseReturnController::class, 'edit'], $row->id).'" ><i class="glyphicon glyphicon-edit"></i>'.
                                __('messages.edit').
                                '</a></li>';
                    }

                    if ($row->payment_status != 'paid') {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'addPayment'], [$row->id]).'" class="add_payment_modal"><i class="fas fa-money-bill-alt"></i>'.__('purchase.add_payment').'</a></li>';
                    }

                    $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'show'], [$row->id]).'" class="view_payment_modal"><i class="fas fa-money-bill-alt"></i>'.__('purchase.view_payments').'</a></li>';

                    $html .= '<li><a href="'.action([\App\Http\Controllers\PurchaseReturnController::class, 'destroy'], $row->id).'" class="delete_purchase_return" ><i class="fa fa-trash"></i>'.
                                __('messages.delete').
                                '</a></li>';
                    $html .= '</ul></div>';

                    return $html;
                })
                ->removeColumn('id')
                ->removeColumn('return_parent_id')
                ->editColumn(
                    'final_total',
                    '<span class="display_currency final_total" data-currency_symbol="true" data-orig-value="{{$final_total}}">{{$final_total}}</span>'
                )
                ->editColumn('transaction_date', fn ($row) => \App\Services\Suprimentos\DataDoDocumento::mostrar($row->transaction_date))
                ->editColumn('name', function ($row) {
                    $name = ! empty($row->name) ? $row->name : '';

                    return $name.' '.$row->supplier_business_name;
                })
                ->editColumn(
                    'payment_status',
                    '<a href="{{ action([\App\Http\Controllers\TransactionPaymentController::class, \'show\'], [$id])}}" class="view_payment_modal payment-status payment-status-label" data-orig-value="{{$payment_status}}" data-status-name="@if($payment_status != "paid"){{__(\'lang_v1.\' . $payment_status)}}@else{{__("lang_v1.received")}}@endif"><span class="label @payment_status($payment_status)">@if($payment_status != "paid"){{__(\'lang_v1.\' . $payment_status)}} @else {{__("lang_v1.received")}} @endif
                        </span></a>'
                )
                ->editColumn('parent_purchase', function ($row) {
                    $html = '';
                    if (! empty($row->parent_purchase)) {
                        $html = '<a href="#" data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'show'], [$row->return_parent_id]).'" class="btn-modal" data-container=".view_modal">'.$row->parent_purchase.'</a>';
                    }

                    return $html;
                })
                ->addColumn('payment_due', function ($row) {
                    $due = $row->final_total - $row->amount_paid;

                    return '<span class="display_currency payment_due" data-currency_symbol="true" data-orig-value="'.$due.'">'.$due.'</sapn>';
                })
                ->setRowAttr([
                    'data-href' => function ($row) {
                        if (auth()->user()->can('purchase.view')) {
                            $return_id = ! empty($row->return_parent_id) ? $row->return_parent_id : $row->id;

                            return  action([\App\Http\Controllers\PurchaseReturnController::class, 'show'], [$return_id]);
                        } else {
                            return '';
                        }
                    }, ])
                ->rawColumns(['final_total', 'action', 'payment_status', 'parent_purchase', 'payment_due'])
                ->make(true);
        }

        // Tela React (thread compras/playbook/08, F3) atrás da flag, por negócio. `?legacy=1` mantém a Blade
        // alcançável com a flag ligada: editar, pagar, ver pagamentos e excluir seguem nela.
        if (! request()->boolean('legacy') && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => $business_id])) {
            // Onda 5 (roteiro Devolução V3.2): as ocorrências DC-xxxx com abas por estado, KPIs e a
            // gaveta. A lista de antes (uma devolução por compra, com pagamento e devido) continua
            // na aba "Por compra", com a mesma prop `devolucoes`.
            $consulta = app(ConsultaDevolucoesCompra::class);
            $estado = (string) request()->query('estado', '');
            if ($estado !== '' && $estado !== 'por_compra' && ! array_key_exists($estado, ConsultaDevolucoesCompra::ESTADOS)) {
                $estado = '';
            }
            // Empresa que só tem devoluções de antes abre direto na lista delas ("Por compra").
            // `estado=todas` é o clique na aba "Todas", que fica nela mesmo vazia.
            $abas = $consulta->abas((int) $business_id);
            if (! request()->has('estado') && array_sum(array_column($abas, 'n')) === 0) {
                $estado = 'por_compra';
            }
            $q = mb_substr(trim((string) request()->query('q', '')), 0, 60);
            $ver = (int) request()->query('ver', 0);
            $user = auth()->user();

            return Inertia::render('PurchaseReturn/Index', [
                'filtros' => [
                    'location_id' => request()->input('location_id') ?: null,
                    'estado' => $estado,
                    'q' => $q,
                ],
                'abas' => $abas,
                'kpis' => fn () => $consulta->kpis((int) $business_id),
                'ocorrencias' => fn () => $estado === 'por_compra' ? null : $consulta->linhas((int) $business_id, $estado, $q),
                'detalhe' => fn () => $ver > 0 ? $this->comNfe((int) $business_id, $consulta->detalhe((int) $business_id, $this->expedicaoEmDia((int) $business_id, $ver), [
                    'cancelar' => $user->can('purchase.delete'),
                    'editar' => $user->can('purchase.update'),
                ])) : null,
                'permissions' => ['registrar' => $user->can('purchase.update')],
                'devolucoes' => Inertia::defer(fn () => $this->devolucoesDaTela((int) $business_id, request())),
                'opcoes' => Inertia::defer(fn () => ['locais' => BusinessLocation::forDropdown((int) $business_id)]),
            ]);
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        return view('purchase_return.index')->with(compact('business_locations'));
    }

    /**
     * Onda 7 · antes de abrir a gaveta, acerta o estoque pela NF-e de devolução (autorizada ou
     * cancelada por outra tela, sem passar pelo evento). Idempotente; falha aqui só fica no log.
     */
    private function expedicaoEmDia(int $business_id, int $ocorrenciaId): int
    {
        try {
            app(\App\Domain\Devolucao\Services\ExpedicaoDaDevolucaoCompra::class)->sincronizar($business_id, $ocorrenciaId);
        } catch (\Throwable $e) {
            \Log::warning('DevolucaoCompra.expedicao_na_gaveta', ['business_id' => $business_id, 'ocorrencia_id' => $ocorrenciaId, 'error' => $e->getMessage()]);
        }

        return $ocorrenciaId;
    }

    /**
     * Onda 6 · a seção "NF-e de devolução" na gaveta (null esconde: flag NFEBRASIL_DEVOLUCAO_COMPRA
     * desligada para a empresa, sem permissão fiscal ou devolução que veio da tela antiga).
     *
     * @param  array<string, mixed>|null  $detalhe
     * @return array<string, mixed>|null
     */
    private function comNfe(int $business_id, ?array $detalhe): ?array
    {
        if ($detalhe === null) {
            return null;
        }
        $detalhe['nfe'] = $detalhe['legado'] || ! auth()->user()->can('purchase.update')
            ? null
            : app(\App\Domain\Devolucao\Services\NfeDaDevolucaoCompra::class)->gaveta(
                $business_id,
                (int) $detalhe['id'],
                (int) $detalhe['compra']['id'],
                $detalhe['efetivada_em'] !== null,
                $detalhe['cancelada_em'] !== null,
            );
        // Com a NF-e de devolução valendo, a devolução não cancela pela gaveta: a nota antes.
        if (($detalhe['nfe']['emitida'] ?? null) !== null) {
            $detalhe['acoes']['cancelar'] = false;
        }

        return $detalhe;
    }

    /**
     * Devoluções de compra do negócio com o pago (SUM dos pagamentos) — o MESMO SQL para a DataTable da Blade e para
     * a tela React (thread compras/playbook/08). Movido do index() sem reescrever: escopo por negócio, tipo, locais
     * permitidos e os filtros da Blade. Travado por DevolucoesCompraBaselineTest.
     */
    private function consultaDevolucoes(int $business_id, Request $request)
    {
        $purchases_returns = Transaction::leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')
                ->join(
                    'business_locations AS BS',
                    'transactions.location_id',
                    '=',
                    'BS.id'
                )
                ->leftJoin(
                    'transactions AS T',
                    'transactions.return_parent_id',
                    '=',
                    'T.id'
                )
                ->leftJoin(
                    'transaction_payments AS TP',
                    'transactions.id',
                    '=',
                    'TP.transaction_id'
                )
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', 'purchase_return')
                ->select(
                    'transactions.id',
                    'transactions.transaction_date',
                    'transactions.ref_no',
                    'contacts.name',
                    'contacts.supplier_business_name',
                    'transactions.status',
                    'transactions.payment_status',
                    'transactions.final_total',
                    'transactions.return_parent_id',
                    'BS.name as location_name',
                    'T.ref_no as parent_purchase',
                    DB::raw('SUM(TP.amount) as amount_paid')
                )
                ->groupBy('transactions.id');

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $purchases_returns->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! empty($request->location_id)) {
            $purchases_returns->where('transactions.location_id', $request->location_id);
        }

        if (! empty($request->supplier_id)) {
            $supplier_id = $request->supplier_id;
            $purchases_returns->where('contacts.id', $supplier_id);
        }
        if (! empty($request->start_date) && ! empty($request->end_date)) {
            $start = $request->start_date;
            $end = $request->end_date;
            $purchases_returns->whereDate('transactions.transaction_date', '>=', $start)
                        ->whereDate('transactions.transaction_date', '<=', $end);
        }

        return $purchases_returns;
    }

    /**
     * Devoluções no shape da tela React. É VALOR (regra mestre): o devido é a MESMA conta da coluna `payment_due` da
     * DataTable (`final_total − amount_paid`, pago nulo vale zero), e total e devido vão como número (ordenar) e como
     * texto já formatado pelo `num_f` (mostrar). A tela não calcula, não formata e não soma valor.
     */
    private function devolucoesDaTela(int $business_id, Request $request): array
    {
        $util = app(\App\Utils\Util::class);
        $linhas = $this->consultaDevolucoes($business_id, $request)
            ->orderBy('transactions.transaction_date', 'desc')
            ->limit(self::LIMITE_TELA + 1)
            ->get();
        $truncado = $linhas->count() > self::LIMITE_TELA;
        $linhas = $linhas->take(self::LIMITE_TELA);

        $acertado = \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::acertado($business_id, $linhas->pluck('return_parent_id')->filter()->map(fn ($id) => (int) $id)->values()->all());
        $devolucoes = $linhas->map(function ($row) use ($util, $acertado) {
            $noNucleo = (float) $row->final_total - (float) $row->amount_paid;
            $doFinanceiro = $acertado[(int) $row->return_parent_id] ?? 0.0;
            $devido = $doFinanceiro > 0 ? max(0.0, round($noNucleo - $doFinanceiro, 4)) : $noNucleo;

            return [
                'id' => (int) $row->id,
                'data' => $this->formatarDataComoBlade($row->transaction_date),
                'ref' => $row->ref_no,
                'compra_origem' => $row->parent_purchase ?: null,
                'local' => $row->location_name,
                'fornecedor' => trim(($row->name ?? '').' '.($row->supplier_business_name ?? '')),
                ...\App\Domain\Devolucao\Services\ConsultaDevolucoesCompra::situacaoDoAcerto((string) $row->payment_status, $noNucleo, $doFinanceiro),
                'total' => (float) $row->final_total,
                'total_texto' => $util->num_f((float) $row->final_total, true),
                'devido' => (float) $devido,
                'devido_texto' => $util->num_f((float) $devido, true),
            ];
        })->values();

        return [
            'linhas' => $devolucoes->all(),
            'truncado' => $truncado,
            // Contagem por status de pagamento: é contagem, não soma de valor (as somas do rodapé são decisão [W]).
            'por_pagamento' => $devolucoes->groupBy('pagamento')->map(fn ($g) => [
                'rotulo' => $g->first()['pagamento_rotulo'], 'quantidade' => $g->count(),
            ])->values()->all(),
        ];
    }

    /**
     * Mensagem quando a compra já tem devolução pela tela nova (onda 5), ou null. A tela antiga
     * reescreve a quantidade devolvida inteira e não pode mexer numa compra com ocorrências.
     */
    private function ocorrenciasDaCompra(int $business_id, int $compra_id): ?string
    {
        $numeros = DevolucaoOcorrencia::withoutGlobalScope(\App\Scopes\ScopeByBusiness::class)
            ->where('business_id', $business_id)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->where('origem_transaction_id', $compra_id)
            ->orderBy('sequencial')
            ->pluck('numero');
        if ($numeros->isEmpty()) {
            return null;
        }

        return 'Esta compra já tem devolução pela tela nova ('.$numeros->implode(', ').'). Use Compras › Devoluções para devolver mais ou cancelar.';
    }

    /** A mesma data da coluna da Blade: a da ADR 0066, ou a hora certa na empresa que ligou (US-ESTOQUE-016). */
    private function formatarDataComoBlade($data): ?string
    {
        return \App\Services\Suprimentos\DataDoDocumento::mostrar($data);
    }

    /**
     * Show the form for purchase return.
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function add($id)
    {
        if (! auth()->user()->can('purchase.update')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');

        // findOrFail: compra de outra empresa (ou inexistente) é 404, não erro 500 na view.
        $purchase = Transaction::where('business_id', $business_id)
                        ->where('type', 'purchase')
                        ->with(['purchase_lines', 'contact', 'tax', 'return_parent', 'purchase_lines.sub_unit', 'purchase_lines.product', 'purchase_lines.product.unit'])
                        ->findOrFail($id);

        // Onda 0 (roteiro Devolução V3.2): só volta ao fornecedor o que entrou no estoque.
        if ($purchase->status !== 'received') {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => self::SO_COMPRA_RECEBIDA]);
        }
        // Consignado do fornecedor: a devolução daqui geraria crédito do que não foi pago.
        $trava = \App\Services\Loja\ConsignadoDoFornecedor::trava($purchase);
        if ($trava !== null) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => $trava]);
        }

        // Onda 5: com a tela nova ligada, a devolução nasce nela (várias parciais por compra, até o
        // saldo). `?legacy=1` mantém o formulário antigo alcançável, como na lista.
        if (! request()->boolean('legacy') && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => $business_id])) {
            return redirect('/purchase-return/compra/'.$purchase->id);
        }

        foreach ($purchase->purchase_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_purchase_line = $this->productUtil->changePurchaseLineUnit($value, $business_id);
                $purchase->purchase_lines[$key] = $formated_purchase_line;
            }
        }

        foreach ($purchase->purchase_lines as $key => $value) {
            $qty_available = $value->quantity - $value->quantity_sold - $value->quantity_adjusted;

            $purchase->purchase_lines[$key]->formatted_qty_available = $this->transactionUtil->num_f($qty_available);
        }

        return view('purchase_return.add')
                    ->with(compact('purchase'));
    }

    /**
     * Saves Purchase returns in the database.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('purchase.update')) {
            abort(403, 'Unauthorized action.');
        }
        // UC-VLOJ-22: a peça sai da loja da compra, que tem de ser do usuário (chave `conferir_loja_ao_gravar`).
        $empresa = (int) $request->session()->get('user.business_id');
        app(\App\Services\Loja\LojaDoUsuario::class)->exigir($empresa, 'devolução de compra',
            Transaction::where('business_id', $empresa)->whereKey($request->input('transaction_id'))->value('location_id'));

        try {
            $business_id = request()->session()->get('user.business_id');

            $purchase = Transaction::where('business_id', $business_id)
                        ->where('type', 'purchase')
                        ->with(['purchase_lines', 'purchase_lines.sub_unit', 'tax'])
                        ->findOrFail($request->input('transaction_id'));

            $return_quantities = $request->input('returns');
            $return_total = 0;

            // Onda 0 (roteiro Devolução V3.2): as regras abaixo eram só do navegador. Conferidas
            // aqui, ANTES de gravar: compra recebida e cada linha até o que ainda está em estoque
            // (comprado − vendido − ajustado, a mesma conta da tela `add`), nunca negativa.
            if ($purchase->status !== 'received') {
                return redirect('purchase-return')->with('status', ['success' => 0, 'msg' => self::SO_COMPRA_RECEBIDA]);
            }
            $trava = \App\Services\Loja\ConsignadoDoFornecedor::trava($purchase);
            if ($trava !== null) {
                return redirect('purchase-return')->with('status', ['success' => 0, 'msg' => $trava]);
            }
            // Onda 5: a compra que já tem devolução pela tela nova (DC-xxxx) não pode ser regravada
            // aqui — esta tela REESCREVE a quantidade devolvida e apagaria as ocorrências.
            $dc = $this->ocorrenciasDaCompra((int) $business_id, (int) $purchase->id);
            if ($dc !== null) {
                return redirect('purchase-return')->with('status', ['success' => 0, 'msg' => $dc]);
            }
            try { // US-ESTOQUE-012: com frete somado no custo, o crédito do fornecedor sairia maior.
                app(\App\Services\Suprimentos\DespesaNoCusto::class)->exigirSemDespesa((int) $business_id, (int) $purchase->id);
            } catch (\DomainException $e) {
                return redirect('purchase-return')->with('status', ['success' => 0, 'msg' => $e->getMessage()]);
            }
            $erro_quantidade = $this->quantidadeForaDoSaldo($purchase, (array) $return_quantities);
            if ($erro_quantidade !== null) {
                return redirect('purchase-return')->with('status', ['success' => 0, 'msg' => $erro_quantidade]);
            }

            DB::beginTransaction();

            foreach ($purchase->purchase_lines as $purchase_line) {
                $old_return_qty = $purchase_line->quantity_returned;

                $return_quantity = ! empty($return_quantities[$purchase_line->id]) ? $this->productUtil->num_uf($return_quantities[$purchase_line->id]) : 0;

                $multiplier = 1;
                if (! empty($purchase_line->sub_unit->base_unit_multiplier)) {
                    $multiplier = $purchase_line->sub_unit->base_unit_multiplier;
                    $return_quantity = $return_quantity * $multiplier;
                }

                $purchase_line->quantity_returned = $return_quantity;
                $purchase_line->save();
                $return_total += $purchase_line->purchase_price_inc_tax * $purchase_line->quantity_returned;

                //Decrease quantity in variation location details
                if ($old_return_qty != $purchase_line->quantity_returned) {
                    $this->productUtil->decreaseProductQuantity(
                        $purchase_line->product_id,
                        $purchase_line->variation_id,
                        $purchase->location_id,
                        $purchase_line->quantity_returned,
                        $old_return_qty
                    );
                }
            }
            // Imposto pelo servidor: alíquota do imposto da COMPRA sobre a soma devolvida, a mesma
            // conta do JS da tela (`update_purchase_return_total`). O `tax_amount` do request é ignorado.
            $totais = $this->devolucaoServidor->totais((int) $business_id, (float) $return_total, $purchase->tax_id);

            $return_transaction_data = [
                'total_before_tax' => $totais['total_before_tax'],
                'final_total' => $totais['final_total'],
                'tax_amount' => $totais['tax_amount'],
                'tax_id' => $purchase->tax_id,
            ];

            if (empty($request->input('ref_no'))) {
                //Update reference count
                $ref_count = $this->transactionUtil->setAndGetReferenceCount('purchase_return');
                $return_transaction_data['ref_no'] = $this->transactionUtil->generateReferenceNumber('purchase_return', $ref_count);
            }

            $return_transaction = Transaction::where('business_id', $business_id)
                                            ->where('type', 'purchase_return')
                                            ->where('return_parent_id', $purchase->id)
                                            ->first();

            if (! empty($return_transaction)) {
                $return_transaction_before = $return_transaction->replicate();

                $return_transaction->update($return_transaction_data);

                $this->transactionUtil->activityLog($return_transaction, 'edited', $return_transaction_before);
            } else {
                $return_transaction_data['business_id'] = $business_id;
                $return_transaction_data['location_id'] = $purchase->location_id;
                $return_transaction_data['type'] = 'purchase_return';
                $return_transaction_data['status'] = 'final';
                $return_transaction_data['contact_id'] = $purchase->contact_id;
                $return_transaction_data['transaction_date'] = \Carbon::now();
                $return_transaction_data['created_by'] = request()->session()->get('user.id');
                $return_transaction_data['return_parent_id'] = $purchase->id;

                $return_transaction = Transaction::create($return_transaction_data);

                $this->transactionUtil->activityLog($return_transaction, 'added');
            }

            //update payment status
            $this->transactionUtil->updatePaymentStatus($return_transaction->id, $return_transaction->final_total);

            $output = ['success' => 1,
                'msg' => __('lang_v1.purchase_return_added_success'),
            ];

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect('purchase-return')->with('status', $output);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('purchase.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $purchase = Transaction::where('business_id', $business_id)
                        ->with(['return_parent', 'return_parent.tax', 'purchase_lines', 'contact', 'tax', 'purchase_lines.sub_unit', 'purchase_lines.product', 'purchase_lines.product.unit'])
                        ->find($id);

        foreach ($purchase->purchase_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_purchase_line = $this->productUtil->changePurchaseLineUnit($value, $business_id);
                $purchase->purchase_lines[$key] = $formated_purchase_line;
            }
        }

        $purchase_taxes = [];
        if (! empty($purchase->return_parent->tax)) {
            if ($purchase->return_parent->tax->is_tax_group) {
                $purchase_taxes = $this->transactionUtil->sumGroupTaxDetails($this->transactionUtil->groupTaxDetails($purchase->return_parent->tax, $purchase->return_parent->tax_amount));
            } else {
                $purchase_taxes[$purchase->return_parent->tax->name] = $purchase->return_parent->tax_amount;
            }
        }

        //For combined purchase return return_parent is empty
        if (empty($purchase->return_parent) && ! empty($purchase->tax)) {
            if ($purchase->tax->is_tax_group) {
                $purchase_taxes = $this->transactionUtil->sumGroupTaxDetails($this->transactionUtil->groupTaxDetails($purchase->tax, $purchase->tax_amount));
            } else {
                $purchase_taxes[$purchase->tax->name] = $purchase->tax_amount;
            }
        }
        $return = ! empty($purchase->return_parent) ? $purchase->return_parent : $purchase;
        $activities = Activity::forSubject($return)
           ->with(['causer', 'subject'])
           ->latest()
           ->get();

        return view('purchase_return.show')
                ->with(compact('purchase', 'purchase_taxes', 'activities'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('purchase.delete')) {
            abort(403, 'Unauthorized action.');
        }
        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) request()->session()->get('user.business_id'), 'excluir devolução de compra', $id); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return ['success' => false, 'msg' => $lojaAlheia]; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
        }

        try {
            if (request()->ajax()) {
                $business_id = request()->session()->get('user.business_id');

                $purchase_return = Transaction::where('id', $id)
                                ->where('business_id', $business_id)
                                ->where('type', 'purchase_return')
                                ->with(['purchase_lines'])
                                ->first();

                if (! empty($purchase_return->return_parent_id)) {
                    $dc = $this->ocorrenciasDaCompra((int) $business_id, (int) $purchase_return->return_parent_id);
                    if ($dc !== null) {
                        throw new \App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada($dc);
                    }
                }

                DB::beginTransaction();

                if (empty($purchase_return->return_parent_id)) {
                    $delete_purchase_lines = $purchase_return->purchase_lines;
                    $delete_purchase_line_ids = [];
                    foreach ($delete_purchase_lines as $purchase_line) {
                        $delete_purchase_line_ids[] = $purchase_line->id;
                        $this->productUtil->updateProductQuantity($purchase_return->location_id, $purchase_line->product_id, $purchase_line->variation_id, $purchase_line->quantity_returned, 0, null, false);
                    }
                    PurchaseLine::where('transaction_id', $purchase_return->id)
                                ->whereIn('id', $delete_purchase_line_ids)
                                ->delete();
                } else {
                    $parent_purchase = Transaction::where('id', $purchase_return->return_parent_id)
                                ->where('business_id', $business_id)
                                ->where('type', 'purchase')
                                ->with(['purchase_lines'])
                                ->first();

                    $updated_purchase_lines = $parent_purchase->purchase_lines;
                    foreach ($updated_purchase_lines as $purchase_line) {
                        $this->productUtil->updateProductQuantity($parent_purchase->location_id, $purchase_line->product_id, $purchase_line->variation_id, $purchase_line->quantity_returned, 0, null, false);
                        $purchase_line->quantity_returned = 0;
                        $purchase_line->save();
                    }
                }

                //Delete Transaction
                $purchase_return->delete();

                //Delete account transactions
                AccountTransaction::where('transaction_id', $id)->delete();

                DB::commit();

                $output = ['success' => true,
                    'msg' => __('lang_v1.deleted_success'),
                ];
            }
        } catch (\App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada $e) {
            // Onda 5: compra com DC — nada foi aberto nem gravado; a mensagem vai como está.
            $output = ['success' => false, 'msg' => $e->getMessage()];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }
}
