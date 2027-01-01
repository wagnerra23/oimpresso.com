<?php

namespace App\Http\Controllers;

use App\Brands;
use App\BusinessLocation;
use App\CashRegister;
use App\Category;
use App\Charts\CommonChart;
use App\Contact;
use App\CustomerGroup;
use App\ExpenseCategory;
use App\Product;
use App\PurchaseLine;
use App\Restaurant\ResTable;
use App\SellingPriceGroup;
use App\TaxRate;
use App\Transaction;
use App\TransactionPayment;
use App\TransactionSellLine;
use App\Unit;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Variation;
use Datatables;
use DB;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Contracts\Fiscal\ImpostosDasNotas;
use Spatie\Activitylog\Models\Activity;

class ReportController extends Controller
{
    use \App\Http\Controllers\Relatorios\ApoioDaTelaNova;
    use \App\Http\Controllers\Relatorios\TelaDeAjustes;
    use \App\Http\Controllers\Relatorios\TelaDeAtendentes;
    use \App\Http\Controllers\Relatorios\TelaDeItens;

    /**
     * All Utils instance.
     */
    protected $transactionUtil;

    protected $productUtil;

    protected $moduleUtil;

    protected $businessUtil;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(TransactionUtil $transactionUtil, ProductUtil $productUtil, ModuleUtil $moduleUtil, BusinessUtil $businessUtil)
    {
        $this->transactionUtil = $transactionUtil;
        $this->productUtil = $productUtil;
        $this->moduleUtil = $moduleUtil;
        $this->businessUtil = $businessUtil;
        $this->middleware(function (Request $request, \Closure $next) {
            $this->tiraFiltroEmLista($request);

            return $next($request);
        });
    }

    public function getStockBySellingPrice(Request $request)
    {
        // Só quem vê o relatório de lucro e prejuízo: é o único consumidor (updateStockBySellingPrice, chamado depois
        // de /reports/profit-loss responder — página de lucro e modal "lucro de hoje"). O endpoint não conferia
        // permissão nenhuma. A página de estoque usa outro endpoint (/reports/get-stock-value).
        if (! auth()->user()->can('profit_loss_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        // Sem as duas datas o Carbon::createFromFormat estourava (500); a página de lucro sempre manda.
        $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date'   => ['required', 'date_format:Y-m-d'],
        ]);

        $business_id = $request->session()->get('user.business_id');

        return $this->estoquePorPrecoDeVenda((int) $business_id, (string) $request->get('start_date'), (string) $request->get('end_date'), $request->get('location_id'));
    }

    /**
     * Estoque inicial e final pelo preço de venda (os dois valores que a página de lucro e prejuízo busca à parte).
     * Movido de getStockBySellingPrice sem mudança; o JSON e a tela nova chamam este método.
     *
     * @return array{opening_stock_by_sp: mixed, closing_stock_by_sp: mixed}
     */
    private function estoquePorPrecoDeVenda(int $business_id, string $start_date, string $end_date, mixed $location_id): array
    {
        $day_before_start_date = \Carbon::createFromFormat('Y-m-d', $start_date)->subDay()->format('Y-m-d');

        $permitted_locations = auth()->user()->permitted_locations();

        $opening_stock_by_sp = $this->transactionUtil->getOpeningClosingStock($business_id, $day_before_start_date, $location_id, true, true, [], $permitted_locations);

        $closing_stock_by_sp = $this->transactionUtil->getOpeningClosingStock($business_id, $end_date, $location_id, false, true, [], $permitted_locations);

        return [
            'opening_stock_by_sp' => $opening_stock_by_sp,
            'closing_stock_by_sp' => $closing_stock_by_sp,
        ];
    }

    /**
     * Shows profit\loss of a business
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|string
     */
    public function getProfitLoss(Request $request)
    {
        if (! auth()->user()->can('profit_loss_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda X-Requested-With. Os números
        // saem da MESMA montagem do partial da Blade (dadosDeLucro) e do mesmo estoque pelo preço de venda.
        if ($this->abreATelaNova($request)) {
            return $this->telaLucro($request, (int) $business_id);
        }

        //Return the details in ajax call
        if ($request->ajax()) {
            $data = $this->dadosDeLucro((int) $business_id, $request->only(['location_id', 'start_date', 'end_date', 'user_id']));

            // $data['closing_stock'] = $data['closing_stock'] - $data['total_sell_return'];

            return view('report.partials.profit_loss_details', compact('data'))->render();
        }

        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('report.profit_loss', compact('business_locations'));
    }

    /**
     * Lucro e prejuízo — os números do partial da Blade (profit_loss_details), montados por getProfitLossDetails com
     * os mesmos padrões de antes: sem local = todos; sem período = ano fiscal atual. Movido do ramo ajax() sem mudança.
     *
     * @param  array<string, mixed>  $filtros  location_id, start_date, end_date, user_id
     * @return array<string, mixed>
     */
    private function dadosDeLucro(int $business_id, array $filtros): array
    {
        $fy = $this->businessUtil->getCurrentFinancialYear($business_id);

        $location_id = ! empty($filtros['location_id'] ?? null) ? $filtros['location_id'] : null;
        $start_date = ! empty($filtros['start_date'] ?? null) ? $filtros['start_date'] : $fy['start'];
        $end_date = ! empty($filtros['end_date'] ?? null) ? $filtros['end_date'] : $fy['end'];

        $user_id = $filtros['user_id'] ?? null;

        $permitted_locations = auth()->user()->permitted_locations();

        return $this->transactionUtil->getProfitLossDetails($business_id, $location_id, $start_date, $end_date, $user_id, $permitted_locations);
    }

    /**
     * Tela nova de lucro e prejuízo: os mesmos números do partial da Blade (dadosDeLucro) e o mesmo estoque pelo preço
     * de venda (estoquePorPrecoDeVenda), com o CMV pela mesma fórmula da Blade (estoque inicial − compras + estoque
     * final). Período padrão = ano fiscal atual, como a Blade.
     */
    private function telaLucro(Request $request, int $business_id): \Inertia\Response
    {
        $fy = $this->businessUtil->getCurrentFinancialYear($business_id);
        $filtros = [
            'location_id' => (string) $request->query('location_id', ''),
            'start_date' => $this->dataIsoOu((string) $request->query('start_date', ''), (string) $fy['start']),
            'end_date' => $this->dataIsoOu((string) $request->query('end_date', ''), (string) $fy['end']),
        ];

        $d = $this->dadosDeLucro($business_id, $filtros);
        $sp = $this->estoquePorPrecoDeVenda($business_id, $filtros['start_date'], $filtros['end_date'], $filtros['location_id']);
        $n = fn ($v) => (float) $v;
        $modulos = fn ($lista) => collect($lista ?? [])->map(fn ($m) => ['rotulo' => (string) ($m['label'] ?? ''), 'valor' => (float) ($m['value'] ?? 0)])->values();

        return Inertia::render('Relatorios/LucroPrejuizo/Index', [
            'esquerda' => [
                ['rotulo' => 'Estoque inicial (preço de compra)', 'valor' => $n($d['opening_stock'])],
                ['rotulo' => 'Estoque inicial (preço de venda)', 'valor' => $n($sp['opening_stock_by_sp'])],
                ['rotulo' => 'Total de compras (sem imposto e desconto)', 'valor' => $n($d['total_purchase'])],
                ['rotulo' => 'Total de ajustes de estoque', 'valor' => $n($d['total_adjustment'])],
                ['rotulo' => 'Total de despesas', 'valor' => $n($d['total_expense'])],
                ['rotulo' => 'Frete das compras', 'valor' => $n($d['total_purchase_shipping_charge'])],
                ['rotulo' => 'Despesas adicionais das compras', 'valor' => $n($d['total_purchase_additional_expense'])],
                ['rotulo' => 'Frete de transferências', 'valor' => $n($d['total_transfer_shipping_charges'])],
                ['rotulo' => 'Descontos nas vendas', 'valor' => $n($d['total_sell_discount'])],
                ['rotulo' => 'Pontos de recompensa', 'valor' => $n($d['total_reward_amount'])],
                ['rotulo' => 'Devoluções de venda', 'valor' => $n($d['total_sell_return'])],
                // US-PCP-035: só para quem tem; já está descontado do lucro bruto.
                ...($n($d['custo_material_os'] ?? 0) != 0.0 ? [['rotulo' => 'Material usado nas OS', 'valor' => $n($d['custo_material_os'])]] : []),
            ],
            'esquerda_modulos' => $modulos($d['left_side_module_data'] ?? []),
            'direita' => [
                ['rotulo' => 'Estoque final (preço de compra)', 'valor' => $n($d['closing_stock'])],
                ['rotulo' => 'Estoque final (preço de venda)', 'valor' => $n($sp['closing_stock_by_sp'])],
                ['rotulo' => 'Total de vendas (sem imposto e desconto)', 'valor' => $n($d['total_sell'])],
                ['rotulo' => 'Frete das vendas', 'valor' => $n($d['total_sell_shipping_charge'])],
                ['rotulo' => 'Despesas adicionais das vendas', 'valor' => $n($d['total_sell_additional_expense'])],
                ['rotulo' => 'Estoque recuperado', 'valor' => $n($d['total_recovered'])],
                ['rotulo' => 'Devoluções de compra', 'valor' => $n($d['total_purchase_return'])],
                ['rotulo' => 'Descontos nas compras', 'valor' => $n($d['total_purchase_discount'])],
                ['rotulo' => 'Arredondamento das vendas', 'valor' => $n($d['total_sell_round_off'])],
            ],
            'direita_modulos' => $modulos($d['right_side_module_data'] ?? []),
            // Como a Blade: o detalhe por subtipo de venda só aparece quando há mais de um.
            'vendas_por_subtipo' => count($d['total_sell_by_subtype'] ?? []) > 1
                ? collect($d['total_sell_by_subtype'])->map(fn ($v) => ['subtipo' => (string) ($v->sub_type ?? ''), 'valor' => (float) $v->total_before_tax])->values()
                : [],
            'resultado' => [
                // Mesma fórmula do net_gross_profit_report_details.blade.php.
                'cmv' => $n($d['opening_stock']) - $n($d['total_purchase']) + $n($d['closing_stock']),
                'lucro_bruto' => $n($d['gross_profit']),
                'lucro_bruto_extras' => collect($d['gross_profit_label'] ?? [])->map(fn ($v) => (string) $v)->values(),
                'lucro_liquido' => $n($d['net_profit']),
            ],
            'filtros' => $filtros,
            'locais' => collect(BusinessLocation::forDropdown($business_id, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows product report of a business
     *
     * @return \Inertia\Response|\Illuminate\Http\RedirectResponse|array<string, mixed>
     */
    public function getPurchaseSell(Request $request)
    {
        if (! auth()->user()->can('purchase_n_sell_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // F5 (2026-12-17): a Blade saiu; `?classico=1` volta para a tela React.
        if ($request->has('classico')) {
            return redirect($request->fullUrlWithoutQuery('classico'));
        }

        // Os totais da tela React vêm deste JSON, que a Page busca com `fetch` (X-Requested-With, sem
        // X-Inertia). A visita Inertia também manda X-Requested-With: por isso a perna `! X-Inertia`.
        if ($request->query('tela') !== 'nova' && $request->ajax() && ! $request->header('X-Inertia')) {
            $start_date = $request->get('start_date');
            // Só o início = dali em diante: os três utils ignoram o início que vem sem fim.
            $end_date = $request->get('end_date') ?: (empty($start_date) ? null : '9999-12-31');

            $location_id = $request->get('location_id');

            // Só os locais que o usuário pode ver (Tier 0, mesmo desenho do #8986): 'all' = todos. Os três utils só
            // filtram quando recebem a lista, e tratam lista VAZIA como "sem filtro" (!empty) — o que mostraria tudo
            // a quem não tem local nenhum. [0] não casa local nenhum: lista vazia = nada (fail-closed).
            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations !== 'all' && empty($permitted_locations)) {
                $permitted_locations = [0];
            }

            $purchase_details = $this->transactionUtil->getPurchaseTotals($business_id, $start_date, $end_date, $location_id, null, $permitted_locations);

            $sell_details = $this->transactionUtil->getSellTotals(
                $business_id,
                $start_date,
                $end_date,
                $location_id,
                null,
                $permitted_locations
            );

            $transaction_types = [
                'purchase_return', 'sell_return',
            ];

            $transaction_totals = $this->transactionUtil->getTransactionTotals(
                $business_id,
                $transaction_types,
                $start_date,
                $end_date,
                $location_id,
                null,
                $permitted_locations
            );

            $total_purchase_return_inc_tax = $transaction_totals['total_purchase_return_inc_tax'];
            $total_sell_return_inc_tax = $transaction_totals['total_sell_return_inc_tax'];

            $difference = [
                'total' => $sell_details['total_sell_inc_tax'] - $total_sell_return_inc_tax - ($purchase_details['total_purchase_inc_tax'] - $total_purchase_return_inc_tax),
                'due' => $sell_details['invoice_due'] - $purchase_details['purchase_due'],
            ];

            return ['purchase' => $purchase_details,
                'sell' => $sell_details,
                'total_purchase_return' => $total_purchase_return_inc_tax,
                'total_sell_return' => $total_sell_return_inc_tax,
                'difference' => $difference,
            ];
        }

        // Tela React (playbook sistema/07).
        return Inertia::render('Relatorios/CompraVenda/Index', [
            'locais' => collect(BusinessLocation::forDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'periodo' => [
                'inicio' => (string) $request->session()->get('financial_year.start', now()->startOfYear()->toDateString()),
                'fim' => (string) $request->session()->get('financial_year.end', now()->endOfYear()->toDateString()),
            ],
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows report for Supplier
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getCustomerSuppliers(Request $request)
    {
        if (! auth()->user()->can('contacts_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        if ($this->abreATelaNova($request)) {
            return $this->telaContatos($request, $business_id);
        }

        //Return the details in ajax call
        if ($request->ajax()) {
            $contacts = $this->consultaContatos($business_id, $request->only(self::FILTROS_CONTATOS));
            $soNoFinanceiro = $this->comOFinanceiro($business_id, $request->only(self::FILTROS_CONTATOS));

            return Datatables::of($contacts)
                ->editColumn('name', function ($row) {
                    $name = $row->name;
                    if (! empty($row->supplier_business_name)) {
                        $name .= ', '.$row->supplier_business_name;
                    }

                    return '<a href="'.action([\App\Http\Controllers\ContactController::class, 'show'], [$row->id]).'" target="_blank" class="no-print">'.
                            $name.
                        '</a>';
                })
                ->editColumn(
                    'total_purchase',
                    '<span class="total_purchase" data-orig-value="{{$total_purchase}}">@format_currency($total_purchase)</span>'
                )
                ->editColumn(
                    'total_purchase_return',
                    '<span class="total_purchase_return" data-orig-value="{{$total_purchase_return}}">@format_currency($total_purchase_return)</span>'
                )
                ->editColumn(
                    'total_sell_return',
                    '<span class="total_sell_return" data-orig-value="{{$total_sell_return}}">@format_currency($total_sell_return)</span>'
                )
                ->editColumn(
                    'total_invoice',
                    '<span class="total_invoice" data-orig-value="{{$total_invoice}}">@format_currency($total_invoice)</span>'
                )

                ->addColumn('due', function ($row) use ($soNoFinanceiro) {
                    $due = $this->devidoDoContato($soNoFinanceiro($row));

                    $due_formatted = $this->transactionUtil->num_f($due, true);

                    return '<span class="total_due" data-orig-value="'.$due.'">'.$due_formatted.'</span>';
                })
                ->addColumn(
                    'opening_balance_due',
                    '<span class="opening_balance_due" data-orig-value="{{$opening_balance - $opening_balance_paid}}">@format_currency($opening_balance - $opening_balance_paid)</span>'
                )
                ->removeColumn('supplier_business_name')
                ->removeColumn('invoice_received')
                ->removeColumn('purchase_paid')
                ->removeColumn('id')
                ->filterColumn('name', function ($query, $keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('contacts.name', 'like', "%{$keyword}%")
                        ->orWhere('contacts.supplier_business_name', 'like', "%{$keyword}%");
                    });
                })
                ->rawColumns(['total_purchase', 'total_invoice', 'due', 'name', 'total_purchase_return', 'total_sell_return', 'opening_balance_due'])
                ->make(true);
        }

        $customer_group = CustomerGroup::forDropdown($business_id, false, true);
        $types = [
            '' => __('lang_v1.all'),
            'customer' => __('report.customer'),
            'supplier' => __('report.supplier'),
        ];

        $business_locations = BusinessLocation::forDropdown($business_id, true);

        $contact_dropdown = Contact::contactDropdown($business_id, false, false);

        return view('report.contact')
        ->with(compact('customer_group', 'types', 'business_locations', 'contact_dropdown'));
    }

    /** Filtros do relatório Clientes e fornecedores — os mesmos nomes que o report.js manda. */
    private const FILTROS_CONTATOS = ['customer_group_id', 'contact_type', 'location_id', 'start_date', 'end_date', 'contact_id'];

    /**
     * Clientes e fornecedores — a consulta do relatório, usada pelo DataTable da Blade e pela tela nova
     * (playbook sistema/07). Corpo movido sem mudança de regra do ramo ajax() de getCustomerSuppliers.
     *
     * @param  array<string, mixed>  $filtros  FILTROS_CONTATOS
     */
    private function consultaContatos(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $contacts = Contact::where('contacts.business_id', $business_id)
            ->join('transactions AS t', 'contacts.id', '=', 't.contact_id')
            ->active()
            ->groupBy('contacts.id')
            ->select(
                DB::raw("SUM(IF(t.type = 'purchase', final_total, 0)) as total_purchase"),
                DB::raw("SUM(IF(t.type = 'purchase_return', final_total, 0)) as total_purchase_return"),
                DB::raw("SUM(IF(t.type = 'sell' AND t.status = 'final', final_total, 0)) as total_invoice"),
                DB::raw("SUM(IF(t.type = 'purchase', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as purchase_paid"),
                DB::raw("SUM(IF(t.type = 'sell' AND t.status = 'final', (SELECT SUM(IF(is_return = 1,-1*amount,amount)) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as invoice_received"),
                DB::raw("SUM(IF(t.type = 'sell_return', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as sell_return_paid"),
                DB::raw("SUM(IF(t.type = 'purchase_return', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as purchase_return_received"),
                DB::raw("SUM(IF(t.type = 'sell_return', final_total, 0)) as total_sell_return"),
                DB::raw("SUM(IF(t.type = 'opening_balance', final_total, 0)) as opening_balance"),
                DB::raw("SUM(IF(t.type = 'opening_balance', (SELECT SUM(IF(is_return = 1,-1*amount,amount)) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as opening_balance_paid"),
                DB::raw("SUM(IF(t.type = 'ledger_discount' AND sub_type='sell_discount', final_total, 0)) as total_ledger_discount_sell"),
                DB::raw("SUM(IF(t.type = 'ledger_discount' AND sub_type='purchase_discount', final_total, 0)) as total_ledger_discount_purchase"),
                'contacts.supplier_business_name',
                'contacts.name',
                'contacts.id',
                'contacts.type as contact_type'
            );
        $permitted_locations = auth()->user()->permitted_locations();

        if ($permitted_locations != 'all') {
            $contacts->whereIn('t.location_id', $permitted_locations);
        }
        $contacts->whereRaw(\App\Services\Pessoas\LojasDaPessoa::sql('t')); // US-FIN-102

        if (! empty($filtros['customer_group_id'] ?? null)) {
            $contacts->where('contacts.customer_group_id', $filtros['customer_group_id']);
        }

        if (! empty($filtros['location_id'] ?? null)) {
            $contacts->where('t.location_id', $filtros['location_id']);
        }

        if (! empty($filtros['contact_id'] ?? null)) {
            $contacts->where('t.contact_id', $filtros['contact_id']);
        }

        if (! empty($filtros['contact_type'] ?? null)) {
            $contacts->whereIn('contacts.type', [$filtros['contact_type'], 'both']);
        }

        $start_date = ($filtros['start_date'] ?? null);
        $end_date = ($filtros['end_date'] ?? null);
        if (! empty($start_date) && ! empty($end_date)) {
            $contacts->where('t.transaction_date', '>=', $start_date)
                ->where('t.transaction_date', '<=', $this->fimDoPeriodo((string) $end_date));
        }

        return $contacts;
    }

    /**
     * Soma ao recebido e ao pago da linha o que só o Financeiro tem (UC-SH-21), nas mesmas vendas e compras do relatório.
     *
     * @param  array<string, mixed>  $filtros  FILTROS_CONTATOS
     * @return \Closure(object): object
     */
    private function comOFinanceiro(int $business_id, array $filtros): \Closure
    {
        $permitidas = auth()->user()->permitted_locations();
        $por = function (string $tipo) use ($business_id, $filtros, $permitidas): array {
            return app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebidoSoNoFinanceiroPorContato($business_id,
                \App\Transaction::where('transactions.business_id', $business_id)->where('transactions.type', $tipo)
                    ->when($tipo === 'sell', fn ($q) => $q->where('transactions.status', 'final'))
                    ->when($permitidas != 'all', fn ($q) => $q->whereIn('transactions.location_id', $permitidas))
                    ->whereRaw(\App\Services\Pessoas\LojasDaPessoa::sql())
                    ->when(! empty($filtros['location_id'] ?? null), fn ($q) => $q->where('transactions.location_id', $filtros['location_id']))
                    ->when(! empty($filtros['contact_id'] ?? null), fn ($q) => $q->where('transactions.contact_id', $filtros['contact_id']))
                    ->when(! empty($filtros['start_date'] ?? null) && ! empty($filtros['end_date'] ?? null), fn ($q) => $q
                        ->where('transactions.transaction_date', '>=', $filtros['start_date'])
                        ->where('transactions.transaction_date', '<=', $this->fimDoPeriodo((string) $filtros['end_date']))));
        };
        $vendas = $por('sell');
        $compras = $por('purchase');

        return function (object $linha) use ($vendas, $compras): object {
            $linha = clone $linha;
            $linha->invoice_received = (float) $linha->invoice_received + ($vendas[(int) $linha->id] ?? 0.0);
            $linha->purchase_paid = (float) $linha->purchase_paid + ($compras[(int) $linha->id] ?? 0.0);

            return $linha;
        };
    }

    /**
     * Devido de um contato — a conta da coluna "Total devido" do relatório, usada pela Blade e pela tela nova.
     *
     * O desconto de razão de VENDA (total_ledger_discount_sell) abate o devido, como o de compra. Até 2026-10-08 ele
     * não entrava: a conta original (UltimatePOS) lia uma variável local inexistente em vez de $row. Corrigido por
     * decisão [W] de 2026-10-08; vale para as duas telas.
     */
    private function devidoDoContato(object $row): float
    {
        $total_ledger_discount_purchase = $row->total_ledger_discount_purchase ?? 0;
        $total_ledger_discount_sell = $row->total_ledger_discount_sell ?? 0;
        $due = ($row->total_invoice - $row->invoice_received - $total_ledger_discount_sell) - ($row->total_purchase - $row->purchase_paid - $total_ledger_discount_purchase) - ($row->total_sell_return - $row->sell_return_paid) + ($row->total_purchase_return - $row->purchase_return_received);

        if ($row->contact_type == 'supplier') {
            $due -= $row->opening_balance - $row->opening_balance_paid;
        } else {
            $due += $row->opening_balance - $row->opening_balance_paid;
        }

        return (float) $due;
    }

    /**
     * Tela nova de Clientes e fornecedores: as mesmas linhas da consulta acima, 25 por página, na ordem do
     * DataTable da Blade (nome, crescente), com o rodapé por coluna somando só a página.
     */
    private function telaContatos(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filtros = array_filter($request->only(self::FILTROS_CONTATOS), fn ($v) => $v !== null && $v !== '');
        // A Blade sempre manda o período do daterangepicker, que nasce no ano fiscal da sessão.
        $filtros['start_date'] = $this->dataIsoOu((string) $request->query('start_date', ''), (string) $request->session()->get('financial_year.start', now()->startOfYear()->toDateString()));
        $filtros['end_date'] = $this->dataIsoOu((string) $request->query('end_date', ''), (string) $request->session()->get('financial_year.end', now()->endOfYear()->toDateString()));

        $consulta = $this->comBusca($this->consultaContatos($business_id, $filtros), $request, ['contacts.name', 'contacts.supplier_business_name'])
            ->orderBy('contacts.name', 'asc')->orderBy('contacts.id', 'asc')->toBase();

        $soNoFinanceiro = $this->comOFinanceiro($business_id, $filtros);
        $linha = fn (\stdClass $r): array => [
            'id' => (int) $r->id,
            'nome' => (string) $r->name.(! empty($r->supplier_business_name) ? ', '.$r->supplier_business_name : ''),
            'compras' => (float) $r->total_purchase,
            'devolucoes_compra' => (float) $r->total_purchase_return,
            'vendas' => (float) $r->total_invoice,
            'devolucoes_venda' => (float) $r->total_sell_return,
            'saldo_inicial_devido' => (float) ($r->opening_balance - $r->opening_balance_paid),
            'devido' => $this->devidoDoContato($soNoFinanceiro($r)),
        ];
        $colunas = ['compras', 'devolucoes_compra', 'vendas', 'devolucoes_venda', 'saldo_inicial_devido', 'devido'];

        // Exportar: as mesmas linhas, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('clientes-e-fornecedores',
                ['Contato', 'Total de compras', 'Devoluções de compra', 'Total de vendas', 'Devoluções de venda', 'Saldo inicial devido', 'Total devido'],
                $consulta->get()->map($linha)->map(fn (array $l) => [$l['nome'], ...array_map(fn (string $c) => $this->dinheiroComoNaTela($l[$c], $request), $colunas)]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        $rodape = [];
        foreach ($colunas as $c) {
            $rodape[$c] = (float) $linhas->sum($c);
        }

        return Inertia::render('Relatorios/Contatos/Index', [
            'linhas' => $linhas,
            'rodape' => $rodape,
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => [
                'customer_group_id' => (string) ($filtros['customer_group_id'] ?? ''),
                'contact_type' => in_array($filtros['contact_type'] ?? '', ['customer', 'supplier'], true) ? (string) $filtros['contact_type'] : '',
                'location_id' => (string) ($filtros['location_id'] ?? ''),
                'contact_id' => (string) ($filtros['contact_id'] ?? ''),
                'start_date' => $filtros['start_date'],
                'end_date' => $filtros['end_date'],
                'q' => $this->buscaPedida($request),
            ],
            'grupos' => collect(CustomerGroup::forDropdown($business_id, false, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'locais' => collect(BusinessLocation::forDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'contatos' => collect(Contact::contactDropdown($business_id, false, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows product stock report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|string|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getStockReport(Request $request)
    {
        if (! auth()->user()->can('stock_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        $selling_price_groups = SellingPriceGroup::where('business_id', $business_id)
                                                ->get();
        $allowed_selling_price_group = false;
        foreach ($selling_price_groups as $selling_price_group) {
            if (auth()->user()->can('selling_price_group.'.$selling_price_group->id)) {
                $allowed_selling_price_group = true;
                break;
            }
        }
        if ($this->moduleUtil->isModuleInstalled('Manufacturing') && (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module'))) {
            $show_manufacturing_data = 1;
        } else {
            $show_manufacturing_data = 0;
        }
        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda X-Requested-With. As linhas
        // saem do MESMO getProductStockDetails do DataTable, com os mesmos filtros (filtrosDoEstoque).
        if ($this->abreATelaNova($request)) {
            return $this->telaEstoque($request, (int) $business_id, (int) $show_manufacturing_data);
        }

        if ($request->ajax()) {
            $filters = $this->productUtil->filtrosDoEstoque(request()->all(), (int) $show_manufacturing_data);

            //Return the details in ajax call
            $for = request()->input('for') == 'view_product' ? 'view_product' : 'datatables';

            $products = $this->productUtil->getProductStockDetails($business_id, $filters, $for);
            //To show stock details on view product modal
            if ($for == 'view_product' && ! empty(request()->input('product_id'))) {
                $product_stock_details = $products;

                return view('product.partials.product_stock_details')->with(compact('product_stock_details'));
            }

            // Colunas de valor só para quem pode ver o valor do estoque — a Blade já as escondia na tela
            // (@can('view_product_stock_value')), mas o JSON as entregava a qualquer um com stock_report.view.
            $ver_valor = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veValorDoEstoque();

            $datatable = Datatables::of($products)
                ->editColumn('stock', function ($row) {
                    if ($row->enable_stock) {
                        $stock = $row->stock ? $row->stock : 0;

                        return  '<span class="current_stock" data-orig-value="'.(float) $stock.'" data-unit="'.$row->unit.'"> '.$this->transactionUtil->num_f($stock, false, null, true).'</span>'.' '.$row->unit;
                    } else {
                        return '--';
                    }
                })
                ->editColumn('product', function ($row) {
                    $name = $row->product;

                    return $name;
                })
                ->addColumn('action', function ($row) {
                    return '<a class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max " href="'.action([\App\Http\Controllers\ProductController::class, 'productStockHistory'], [$row->product_id]).
                    '?location_id='.$row->location_id.'&variation_id='.$row->variation_id.
                    '"><i class="fas fa-history"></i> '.__('lang_v1.product_stock_history').'</a>';
                })
                ->addColumn('variation', function ($row) {
                    $variation = '';
                    if ($row->type == 'variable') {
                        $variation .= $row->product_variation.'-'.$row->variation_name;
                    }

                    return $variation;
                })
                ->editColumn('total_sold', function ($row) {
                    $total_sold = 0;
                    if ($row->total_sold) {
                        $total_sold = (float) $row->total_sold;
                    }

                    return '<span data-is_quantity="true" class="total_sold" data-orig-value="'.$total_sold.'" data-unit="'.$row->unit.'" >'.$this->transactionUtil->num_f($total_sold, false, null, true).'</span> '.$row->unit;
                })
                ->editColumn('total_transfered', function ($row) {
                    $total_transfered = 0;
                    if ($row->total_transfered) {
                        $total_transfered = (float) $row->total_transfered;
                    }

                    return '<span class="total_transfered" data-orig-value="'.$total_transfered.'" data-unit="'.$row->unit.'" >'.$this->transactionUtil->num_f($total_transfered, false, null, true).'</span> '.$row->unit;
                })

                ->editColumn('total_adjusted', function ($row) {
                    $total_adjusted = 0;
                    if ($row->total_adjusted) {
                        $total_adjusted = (float) $row->total_adjusted;
                    }

                    return '<span class="total_adjusted" data-orig-value="'.$total_adjusted.'" data-unit="'.$row->unit.'" >'.$this->transactionUtil->num_f($total_adjusted, false, null, true).'</span> '.$row->unit;
                })
                ->editColumn('unit_price', function ($row) use ($allowed_selling_price_group) {
                    $html = '';
                    if (auth()->user()->can('access_default_selling_price')) {
                        $html .= $this->transactionUtil->num_f($row->unit_price, true);
                    }

                    if ($allowed_selling_price_group) {
                        $html .= ' <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary tw-w-max btn-modal no-print" data-container=".view_modal" data-href="'.action([\App\Http\Controllers\ProductController::class, 'viewGroupPrice'], [$row->product_id]).'">'.__('lang_v1.view_group_prices').'</button>';
                    }

                    return $html;
                })
                ->editColumn('stock_price', function ($row) use ($ver_valor) {
                    if (! $ver_valor) {
                        return null;
                    }

                    $html = '<span class="total_stock_price" data-orig-value="'
                        .$row->stock_price.'">'.
                        $this->transactionUtil->num_f($row->stock_price, true).'</span>';

                    return $html;
                })
                ->editColumn('stock_value_by_sale_price', function ($row) use ($ver_valor) {
                    if (! $ver_valor) {
                        return null;
                    }

                    $stock_price = $this->productUtil->valorDoEstoquePorVenda($row);

                    return  '<span class="stock_value_by_sale_price" data-orig-value="'.(float) $stock_price.'" > '.$this->transactionUtil->num_f($stock_price, true).'</span>';
                })
                ->addColumn('potential_profit', function ($row) use ($ver_valor) {
                    if (! $ver_valor) {
                        return null;
                    }

                    $potential_profit = $this->productUtil->lucroPotencialDoEstoque($row);

                    return  '<span class="potential_profit" data-orig-value="'.(float) $potential_profit.'" > '.$this->transactionUtil->num_f($potential_profit, true).'</span>';
                })
                ->setRowClass(function ($row) {
                    return $row->enable_stock && $row->stock <= $row->alert_quantity ? 'bg-danger' : '';
                })
                ->filterColumn('variation', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(COALESCE(pv.name, ''), '-', COALESCE(variations.name, '')) like ?", ["%{$keyword}%"]);
                })
                ->removeColumn('enable_stock')
                ->removeColumn('unit')
                ->removeColumn('id');

            $raw_columns = ['unit_price', 'total_transfered', 'total_sold',
                'total_adjusted', 'stock', 'stock_price', 'stock_value_by_sale_price',
                'potential_profit', 'action', ];

            if ($show_manufacturing_data) {
                $datatable->editColumn('total_mfg_stock', function ($row) {
                    $total_mfg_stock = 0;
                    if ($row->total_mfg_stock) {
                        $total_mfg_stock = (float) $row->total_mfg_stock;
                    }

                    return '<span data-is_quantity="true" class="total_mfg_stock"  data-orig-value="'.$total_mfg_stock.'" data-unit="'.$row->unit.'" >'.$this->transactionUtil->num_f($total_mfg_stock, false, null, true).'</span> '.$row->unit;
                });
                $raw_columns[] = 'total_mfg_stock';
            }

            return $datatable->rawColumns($raw_columns)->make(true);
        }

        $categories = Category::forDropdown($business_id, 'product');
        $brands = Brands::forDropdown($business_id);
        $units = Unit::where('business_id', $business_id)
                            ->pluck('short_name', 'id');
        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('report.stock_report')
            ->with(compact('categories', 'brands', 'units', 'business_locations', 'show_manufacturing_data'));
    }

    /**
     * Tela nova do relatório de estoque: as mesmas linhas de getProductStockDetails, 25 por página na ordem do DataTable
     * da Blade (SKU, crescente), com as mesmas contas de valor e o rodapé da página. O preço de venda só aparece com
     * access_default_selling_price e as colunas de valor só com view_product_stock_value, como na Blade.
     */
    private function telaEstoque(Request $request, int $business_id, int $show_manufacturing_data): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filtros = array_filter([
            'location_id' => (string) $request->query('location_id', ''),
            'category_id' => (string) $request->query('category_id', ''),
            'sub_category_id' => (string) $request->query('sub_category_id', ''),
            'brand_id' => (string) $request->query('brand_id', ''),
            'unit_id' => (string) $request->query('unit_id', ''),
            // `only_mfg=true` é o link do relatório de Fabricação. Sem o módulo, o filtro não existe (como na clássica).
            'only_mfg_products' => $show_manufacturing_data && ($request->query('only_mfg') === 'true' || $request->query('only_mfg_products') === '1') ? '1' : '',
        ], fn ($v) => $v !== '');
        $verPreco = auth()->user()->can('access_default_selling_price');
        $verValor = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veValorDoEstoque();

        // Busca por nome ou SKU no servidor (vale em todas as páginas) e ordem por coluna (whitelist).
        [$ordem, $direcao] = $this->ordemPedida($request, ['sku', 'produto'], 'sku', 'asc');

        $consulta = $this->comBusca(
            $this->productUtil->getProductStockDetails($business_id, $this->productUtil->filtrosDoEstoque($filtros, $show_manufacturing_data), 'datatables'),
            $request, ['p.name', 'p.sku', 'variations.sub_sku']);
        $consulta = $ordem === 'produto'
            ? $consulta->orderBy('p.name', $direcao)->orderBy('variations.sub_sku', 'asc')
            : $consulta->orderBy('variations.sub_sku', $direcao);
        $consulta = $consulta->orderBy('vld.location_id', 'asc')->toBase();

        $linha = fn (\stdClass $r): array => $this->productUtil->linhaDoRelatorioEstoque($r, $verPreco, $verValor) + [
            // O mesmo destino do botão "Histórico" da clássica.
            'historico_url' => '/products/stock-history/'.(int) $r->product_id.'?location_id='.(int) $r->location_id.'&variation_id='.(int) $r->variation_id,
            'personalizados' => array_map(fn (int $n) => (string) ($r->{'product_custom_field'.$n} ?? ''), [1, 2, 3, 4]),
            'fabricado' => $show_manufacturing_data ? (float) ($r->total_mfg_stock ?? 0) : null,
        ];
        // Campo personalizado: aparece com o nome que a empresa deu, ou quando algum produto da lista o preencheu.
        $rotulos = json_decode((string) session('business.custom_labels'), true)['product'] ?? [];
        $personalizadosDe = function (\Illuminate\Support\Collection $linhas) use ($rotulos): array {
            $campos = [];
            foreach ([1, 2, 3, 4] as $n) {
                $nome = (string) ($rotulos['custom_field_'.$n] ?? '');
                if ($nome !== '' || $linhas->contains(fn (array $l) => $l['personalizados'][$n - 1] !== '')) {
                    $campos[] = ['indice' => $n - 1, 'rotulo' => $nome !== '' ? $nome : 'Campo personalizado '.$n];
                }
            }

            return $campos;
        };

        // Exportar: as mesmas linhas, os mesmos filtros e a mesma ordem, sem paginar; preço e valor só com a permissão.
        if ($this->pediuCsv($request)) {
            $linhas = $consulta->get()->map($linha);
            $personalizados = $personalizadosDe($linhas);
            $dinheiro = fn (?float $v) => $v === null ? '' : $this->dinheiroComoNaTela($v, $request);

            return $this->csvDoRelatorio('estoque', [
                'SKU', 'Produto', 'Variação', 'Categoria', 'Loja', ...($verPreco ? ['Preço de venda'] : []), 'Estoque',
                ...($verValor ? ['Valor (compra)', 'Valor (venda)', 'Lucro potencial'] : []), 'Vendido', 'Transferido', 'Ajustado',
                ...array_column($personalizados, 'rotulo'), ...($show_manufacturing_data ? ['Fabricado em estoque'] : []),
            ], $linhas->map(fn (array $l) => [
                $l['sku'], $l['produto'], $l['variacao'], $l['categoria'], $l['local'], ...($verPreco ? [$dinheiro($l['preco'])] : []),
                $l['estoque'] === null ? '--' : $this->quantidadeComoNaTela($l['estoque'], $l['unidade']),
                ...($verValor ? [$dinheiro($l['valor_compra']), $dinheiro($l['valor_venda']), $dinheiro($l['lucro_potencial'])] : []),
                ...array_map(fn (string $c) => $this->quantidadeComoNaTela($l[$c], $l['unidade']), ['vendido', 'transferido', 'ajustado']),
                ...array_map(fn (array $p) => $l['personalizados'][$p['indice']], $personalizados),
                ...($show_manufacturing_data ? [$this->quantidadeComoNaTela((float) $l['fabricado'], $l['unidade'])] : []),
            ]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();
        $personalizados = $personalizadosDe($linhas);

        $soma = fn (string $c) => (float) $linhas->sum(fn (array $l) => $l[$c] ?? 0);

        return Inertia::render('Relatorios/Estoque/Index', [
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página.
            'rodape' => [
                'estoque' => $soma('estoque'), 'vendido' => $soma('vendido'), 'transferido' => $soma('transferido'), 'ajustado' => $soma('ajustado'),
                'valor_compra' => $verValor ? $soma('valor_compra') : null,
                'valor_venda' => $verValor ? $soma('valor_venda') : null,
                'lucro_potencial' => $verValor ? $soma('lucro_potencial') : null,
            ],
            'mostra_preco' => $verPreco,
            'mostra_valor' => $verValor,
            // O resumo do topo da clássica (GET /reports/get-stock-value), com os mesmos filtros. Agregação: vai deferida.
            'resumo' => $verValor ? Inertia::defer(fn () => $this->resumoDoEstoque($business_id, $filtros['location_id'] ?? null, $filtros)) : null,
            'mostra_fabricacao' => (bool) $show_manufacturing_data,
            'personalizados' => $personalizados,
            'subcategorias' => empty($filtros['category_id']) ? [] : Category::where('business_id', $business_id)->where('parent_id', $filtros['category_id'])
                ->orderBy('name')->get(['id', 'name'])->map(fn (Category $c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->values(),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => [
                'location_id' => (string) ($filtros['location_id'] ?? ''),
                'category_id' => (string) ($filtros['category_id'] ?? ''),
                'sub_category_id' => (string) ($filtros['sub_category_id'] ?? ''),
                'brand_id' => (string) ($filtros['brand_id'] ?? ''),
                'unit_id' => (string) ($filtros['unit_id'] ?? ''),
                'only_mfg_products' => (string) ($filtros['only_mfg_products'] ?? ''),
                'q' => $this->buscaPedida($request),
                'ordem' => $ordem,
                'direcao' => $direcao,
            ],
            'locais' => collect(BusinessLocation::forDropdown($business_id, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'categorias' => collect(Category::forDropdown($business_id, 'product'))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'marcas' => collect(Brands::forDropdown($business_id))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'unidades' => collect(Unit::where('business_id', $business_id)->pluck('short_name', 'id'))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    // // this function copy of above get route becouse of large size parameter 
    // public function postStockReport(Request $request){
    //     if ($request->ajax()) {
    //         $filters = request()->only(['location_id', 'category_id', 'sub_category_id', 'brand_id', 'unit_id', 'tax_id', 'type',
    //             'only_mfg_products', 'active_state',  'not_for_selling', 'repair_model_id', 'product_id', 'active_state', ]);

    //         $filters['not_for_selling'] = isset($filters['not_for_selling']) && $filters['not_for_selling'] == 'true' ? 1 : 0;

    //         $filters['show_manufacturing_data'] = $show_manufacturing_data;

    //         //Return the details in ajax call
    //         $for = request()->input('for') == 'view_product' ? 'view_product' : 'datatables';

    //         $products = $this->productUtil->getProductStockDetails($business_id, $filters, $for);
    //         //To show stock details on view product modal
    //         if ($for == 'view_product' && ! empty(request()->input('product_id'))) {
    //             $product_stock_details = $products;

    //             return view('product.partials.product_stock_details')->with(compact('product_stock_details'));
    //         }

    //         $datatable = Datatables::of($products)
    //             ->editColumn('stock', function ($row) {
    //                 if ($row->enable_stock) {
    //                     $stock = $row->stock ? $row->stock : 0;

    //                     return  '<span class="current_stock" data-orig-value="'.(float) $stock.'" data-unit="'.$row->unit.'"> '.$this->transactionUtil->num_f($stock, false, null, true).'</span>'.' '.$row->unit;
    //                 } else {
    //                     return '--';
    //                 }
    //             })
    //             ->editColumn('product', function ($row) {
    //                 $name = $row->product;

    //                 return $name;
    //             })
    //             ->addColumn('action', function ($row) {
    //                 return '<a class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info" href="'.action([\App\Http\Controllers\ProductController::class, 'productStockHistory'], [$row->product_id]).
    //                 '?location_id='.$row->location_id.'&variation_id='.$row->variation_id.
    //                 '"><i class="fas fa-history"></i> '.__('lang_v1.product_stock_history').'</a>';
    //             })
    //             ->addColumn('variation', function ($row) {
    //                 $variation = '';
    //                 if ($row->type == 'variable') {
    //                     $variation .= $row->product_variation.'-'.$row->variation_name;
    //                 }

    //                 return $variation;
    //             })
    //             ->editColumn('total_sold', function ($row) {
    //                 $total_sold = 0;
    //                 if ($row->total_sold) {
    //                     $total_sold = (float) $row->total_sold;
    //                 }

    //                 return '<span data-is_quantity="true" class="total_sold" data-orig-value="'.$total_sold.'" data-unit="'.$row->unit.'" >'.$this->transactionUtil->num_f($total_sold, false, null, true).'</span> '.$row->unit;
    //             })
    //             ->editColumn('total_transfered', function ($row) {
    //                 $total_transfered = 0;
    //                 if ($row->total_transfered) {
    //                     $total_transfered = (float) $row->total_transfered;
    //                 }

    //                 return '<span class="total_transfered" data-orig-value="'.$total_transfered.'" data-unit="'.$row->unit.'" >'.$this->transactionUtil->num_f($total_transfered, false, null, true).'</span> '.$row->unit;
    //             })

    //             ->editColumn('total_adjusted', function ($row) {
    //                 $total_adjusted = 0;
    //                 if ($row->total_adjusted) {
    //                     $total_adjusted = (float) $row->total_adjusted;
    //                 }

    //                 return '<span class="total_adjusted" data-orig-value="'.$total_adjusted.'" data-unit="'.$row->unit.'" >'.$this->transactionUtil->num_f($total_adjusted, false, null, true).'</span> '.$row->unit;
    //             })
    //             ->editColumn('unit_price', function ($row) use ($allowed_selling_price_group) {
    //                 $html = '';
    //                 if (auth()->user()->can('access_default_selling_price')) {
    //                     $html .= $this->transactionUtil->num_f($row->unit_price, true);
    //                 }

    //                 if ($allowed_selling_price_group) {
    //                     $html .= ' <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary btn-modal no-print" data-container=".view_modal" data-href="'.action([\App\Http\Controllers\ProductController::class, 'viewGroupPrice'], [$row->product_id]).'">'.__('lang_v1.view_group_prices').'</button>';
    //                 }

    //                 return $html;
    //             })
    //             ->editColumn('stock_price', function ($row) {
    //                 $html = '<span class="total_stock_price" data-orig-value="'
    //                     .$row->stock_price.'">'.
    //                     $this->transactionUtil->num_f($row->stock_price, true).'</span>';

    //                 return $html;
    //             })
    //             ->editColumn('stock_value_by_sale_price', function ($row) {
    //                 $stock = $row->stock ? $row->stock : 0;
    //                 $unit_selling_price = (float) $row->group_price > 0 ? $row->group_price : $row->unit_price;
    //                 $stock_price = $stock * $unit_selling_price;

    //                 return  '<span class="stock_value_by_sale_price" data-orig-value="'.(float) $stock_price.'" > '.$this->transactionUtil->num_f($stock_price, true).'</span>';
    //             })
    //             ->addColumn('potential_profit', function ($row) {
    //                 $stock = $row->stock ? $row->stock : 0;
    //                 $unit_selling_price = (float) $row->group_price > 0 ? $row->group_price : $row->unit_price;
    //                 $stock_price_by_sp = $stock * $unit_selling_price;
    //                 $potential_profit = (float) $stock_price_by_sp - (float) $row->stock_price;

    //                 return  '<span class="potential_profit" data-orig-value="'.(float) $potential_profit.'" > '.$this->transactionUtil->num_f($potential_profit, true).'</span>';
    //             })
    //             ->setRowClass(function ($row) {
    //                 return $row->enable_stock && $row->stock <= $row->alert_quantity ? 'bg-danger' : '';
    //             })
    //             ->filterColumn('variation', function ($query, $keyword) {
    //                 $query->whereRaw("CONCAT(COALESCE(pv.name, ''), '-', COALESCE(variations.name, '')) like ?", ["%{$keyword}%"]);
    //             })
    //             ->removeColumn('enable_stock')
    //             ->removeColumn('unit')
    //             ->removeColumn('id');

    //         $raw_columns = ['unit_price', 'total_transfered', 'total_sold',
    //             'total_adjusted', 'stock', 'stock_price', 'stock_value_by_sale_price',
    //             'potential_profit', 'action', ];

    //         if ($show_manufacturing_data) {
    //             $datatable->editColumn('total_mfg_stock', function ($row) {
    //                 $total_mfg_stock = 0;
    //                 if ($row->total_mfg_stock) {
    //                     $total_mfg_stock = (float) $row->total_mfg_stock;
    //                 }

    //                 return '<span data-is_quantity="true" class="total_mfg_stock"  data-orig-value="'.$total_mfg_stock.'" data-unit="'.$row->unit.'" >'.$this->transactionUtil->num_f($total_mfg_stock, false, null, true).'</span> '.$row->unit;
    //             });
    //             $raw_columns[] = 'total_mfg_stock';
    //         }

    //         return $datatable->rawColumns($raw_columns)->make(true);
    //     }
    // }

    /**
     * Shows product stock details
     *
     * @return \Illuminate\Http\Response
     */
    public function getStockDetails(Request $request)
    {
        // Não conferia permissão nenhuma: qualquer usuário logado lia estoque por variação. É o
        // detalhe do relatório de estoque (report.js get_stock_details) — mesma permissão dele.
        if (! auth()->user()->can('stock_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        //Return the details in ajax call
        if ($request->ajax()) {
            $business_id = $request->session()->get('user.business_id');
            $product_id = $request->input('product_id');
            $query = Product::leftjoin('units as u', 'products.unit_id', '=', 'u.id')
                ->join('variations as v', 'products.id', '=', 'v.product_id')
                ->join('product_variations as pv', 'pv.id', '=', 'v.product_variation_id')
                ->leftjoin('variation_location_details as vld', 'v.id', '=', 'vld.variation_id')
                ->where('products.business_id', $business_id)
                ->where('products.id', $product_id)
                ->whereNull('v.deleted_at');

            $permitted_locations = auth()->user()->permitted_locations();
            $location_filter = '';
            if ($permitted_locations != 'all') {
                $query->whereIn('vld.location_id', $permitted_locations);
                $locations_imploded = implode(', ', $permitted_locations);
                $location_filter .= "AND transactions.location_id IN ($locations_imploded) ";
            }

            if (! empty($request->input('location_id'))) {
                $location_id = (int) $request->input('location_id'); // vai cru no SQL abaixo: só inteiro

                $query->where('vld.location_id', $location_id);

                $location_filter .= "AND transactions.location_id=$location_id";
            }

            $product_details = $query->select(
                'products.name as product',
                'u.short_name as unit',
                'pv.name as product_variation',
                'v.name as variation',
                'v.sub_sku as sub_sku',
                'v.sell_price_inc_tax',
                DB::raw('SUM(vld.qty_available) as stock'),
                DB::raw("(SELECT SUM(IF(transactions.type='sell', TSL.quantity - TSL.quantity_returned, -1* TPL.quantity) ) FROM transactions 
                        LEFT JOIN transaction_sell_lines AS TSL ON transactions.id=TSL.transaction_id

                        LEFT JOIN purchase_lines AS TPL ON transactions.id=TPL.transaction_id

                        WHERE transactions.status='final' AND transactions.type='sell' $location_filter 
                        AND (TSL.variation_id=v.id OR TPL.variation_id=v.id)) as total_sold"),
                DB::raw("(SELECT SUM(IF(transactions.type='sell_transfer', TSL.quantity, 0) ) FROM transactions 
                        LEFT JOIN transaction_sell_lines AS TSL ON transactions.id=TSL.transaction_id
                        WHERE (transactions.status='final' OR transactions.sub_status='origem_baixada') AND transactions.type='sell_transfer' $location_filter 
                        AND (TSL.variation_id=v.id)) as total_transfered"),
                DB::raw("(SELECT SUM(IF(transactions.type='stock_adjustment', SAL.quantity, 0) ) FROM transactions 
                        LEFT JOIN stock_adjustment_lines AS SAL ON transactions.id=SAL.transaction_id
                        WHERE transactions.status='received' AND transactions.type='stock_adjustment' $location_filter 
                        AND (SAL.variation_id=v.id)) as total_adjusted")
                // DB::raw("(SELECT SUM(quantity) FROM transaction_sell_lines LEFT JOIN transactions ON transaction_sell_lines.transaction_id=transactions.id WHERE transactions.status='final' $location_filter AND
                //     transaction_sell_lines.variation_id=v.id) as total_sold")
            )
                        ->groupBy('v.id')
                        ->get();

            return view('report.stock_details')
                        ->with(compact('product_details'));
        }
    }

    /**
     * Shows tax report of a business
     *
     * @return \Inertia\Response|\Illuminate\Http\JsonResponse|null|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getTaxDetails(Request $request)
    {
        if (! auth()->user()->can('tax_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas e o imposto por alíquota saem da MESMA consulta e da MESMA conta do DataTable.
        if ($request->query('tela') === 'nova') {
            return $this->telaImpostos($request, (int) $request->session()->get('user.business_id'));
        }

        if ($request->ajax()) {
            $business_id = $request->session()->get('user.business_id');
            $taxes = TaxRate::forBusiness($business_id);
            $type = $request->input('type');

            $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);

            $sells = $this->consultaImpostos($business_id, (string) $type, $request->only(['location_id', 'contact_id', 'start_date', 'end_date']));
            $datatable = Datatables::of($sells);
            $raw_cols = ['total_before_tax', 'discount_amount', 'contact_name', 'payment_methods'];
            $group_taxes = $this->gruposDeImposto($business_id);
            foreach ($taxes as $tax) {
                $col = 'tax_'.$tax['id'];
                $raw_cols[] = $col;
                $datatable->addColumn($col, function ($row) use ($tax, $type, $col, $group_taxes) {
                    $tax_amount = $this->impostoPorAliquota($row, $tax, $type, $group_taxes);

                    if ($tax_amount > 0) {
                        return '<span class="display_currency '.$col.'" data-currency_symbol="true" data-orig-value="'.$tax_amount.'">'.$tax_amount.'</span>';
                    } else {
                        return '';
                    }
                });
            }

            $datatable->editColumn(
                    'total_before_tax',
                    function ($row) {
                        return '<span class="total_before_tax" 
                        data-orig-value="'.$row->total_before_tax.'">'.
                        $this->transactionUtil->num_f($row->total_before_tax, true).'</span>';
                    }
                )->editColumn('discount_amount', function ($row) {
                    $d = '';
                    if ($row->discount_amount !== 0) {
                        $symbol = $row->discount_type != 'percentage';
                        $d .= $this->transactionUtil->num_f($row->discount_amount, $symbol);

                        if ($row->discount_type == 'percentage') {
                            $d .= '%';
                        }
                    }

                    return $d;
                })
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->editColumn('contact_name', '@if(!empty($supplier_business_name)) {{$supplier_business_name}},<br>@endif {{$contact_name}}')
                ->addColumn('payment_methods', function ($row) use ($payment_types) {
                    $methods = array_unique($row->payment_lines->pluck('method')->toArray());
                    $count = count($methods);
                    $payment_method = '';
                    if ($count == 1) {
                        $payment_method = $payment_types[$methods[0]];
                    } elseif ($count > 1) {
                        $payment_method = __('lang_v1.checkout_multi_pay');
                    }

                    $html = ! empty($payment_method) ? '<span class="payment-method" data-orig-value="'.$payment_method.'" data-status-name="'.$payment_method.'">'.$payment_method.'</span>' : '';

                    return $html;
                });

            return $datatable->rawColumns($raw_cols)
                            ->make(true);
        }

        // Endpoint sem Blade própria (DataTables da página de impostos): fora do ajax sempre devolveu nada.
        return null;
    }

    /**
     * Relatório de impostos — a consulta de uma aba (tipo purchase = entrada, sell = saída, expense = despesa), usada
     * pelo DataTable da Blade e pela tela nova (playbook sistema/07). Corpo movido sem mudança de regra.
     *
     * @param  array<string, mixed>  $filtros  location_id, contact_id, start_date, end_date
     */
    private function consultaImpostos(int $business_id, string $type, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $sells = Transaction::leftJoin('tax_rates as tr', 'transactions.tax_id', '=', 'tr.id')
                        ->leftJoin('contacts as c', 'transactions.contact_id', '=', 'c.id')
            ->where('transactions.business_id', $business_id)
            ->with(['payment_lines'])
            ->select('c.name as contact_name',
                    'c.supplier_business_name',
                    'c.tax_number',
                    'transactions.ref_no',
                    'transactions.invoice_no',
                    'transactions.transaction_date',
                    'transactions.total_before_tax',
                    'transactions.tax_id',
                    'transactions.tax_amount',
                    'transactions.id',
                    'transactions.type',
                    'transactions.discount_type',
                    'transactions.discount_amount'
                );
        if ($type == 'sell') {
            $sells->where('transactions.type', 'sell')
                ->where('transactions.status', 'final')
                ->where(function ($query) {
                    $query->whereHas('sell_lines', function ($q) {
                        $q->whereNotNull('transaction_sell_lines.tax_id');
                    })->orWhereNotNull('transactions.tax_id');
                })
                ->with(['sell_lines' => function ($q) {
                    $q->whereNotNull('transaction_sell_lines.tax_id');
                }, 'sell_lines.line_tax']);
        }
        if ($type == 'purchase') {
            $sells->where('transactions.type', 'purchase')
                ->where('transactions.status', 'received')
                ->where(function ($query) {
                    $query->whereHas('purchase_lines', function ($q) {
                        $q->whereNotNull('purchase_lines.tax_id');
                    })->orWhereNotNull('transactions.tax_id');
                })
                ->with(['purchase_lines' => function ($q) {
                    $q->whereNotNull('purchase_lines.tax_id');
                }, 'purchase_lines.line_tax']);
        }

        if ($type == 'expense') {
            $sells->where('transactions.type', 'expense')
                    ->whereNotNull('transactions.tax_id');
        }

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $sells->whereIn('transactions.location_id', $permitted_locations);
        }

        if (array_key_exists('location_id', $filtros)) {
            $location_id = $filtros['location_id'];
            if (! empty($location_id)) {
                $sells->where('transactions.location_id', $location_id);
            }
        }

        if (array_key_exists('contact_id', $filtros)) {
            $contact_id = $filtros['contact_id'];
            if (! empty($contact_id)) {
                $sells->where('transactions.contact_id', $contact_id);
            }
        }

        if (! empty($filtros['start_date'] ?? null) && ! empty($filtros['end_date'] ?? null)) {
            $start = $filtros['start_date'];
            $end = $filtros['end_date'];
            $sells->whereDate('transactions.transaction_date', '>=', $start)
                            ->whereDate('transactions.transaction_date', '<=', $end);
        }

        return $sells;
    }

    /**
     * Impostos compostos do negócio, por id, com as alíquotas que os compõem (usado na quebra do imposto composto).
     *
     * @return array<int, array{sub_taxes: array<int, mixed>}>
     */
    private function gruposDeImposto(int $business_id): array
    {
        $group_taxes_array = TaxRate::groupTaxes($business_id);
        $group_taxes = [];
        foreach ($group_taxes_array as $group_tax) {
            foreach ($group_tax['sub_taxes'] as $sub_tax) {
                $group_taxes[$group_tax->id]['sub_taxes'][$sub_tax->id] = $sub_tax;
            }
        }

        return $group_taxes;
    }

    /**
     * Imposto de UMA alíquota numa transação do relatório de impostos — a conta que a coluna "tax_{id}" do DataTable
     * fazia inline, movida sem mudança: imposto dos itens (por item, × quantidade líquida, com a quebra do imposto
     * composto) + imposto da própria transação (com a mesma quebra).
     *
     * @param  array<string, mixed>  $tax
     * @param  array<int, array{sub_taxes: array<int, mixed>}>  $group_taxes
     */
    private function impostoPorAliquota(object $row, array $tax, ?string $type, array $group_taxes): float
    {
        $tax_amount = 0;
        if ($type == 'sell') {
            foreach ($row->sell_lines as $sell_line) {
                if ($sell_line->tax_id == $tax['id']) {
                    $tax_amount += ($sell_line->item_tax * ($sell_line->quantity - $sell_line->quantity_returned));
                }

                //break group tax
                if ($sell_line->line_tax->is_tax_group == 1 && array_key_exists($tax['id'], $group_taxes[$sell_line->tax_id]['sub_taxes'])) {
                    $group_tax_details = $this->transactionUtil->groupTaxDetails($sell_line->line_tax, $sell_line->item_tax);

                    $sub_tax_share = 0;
                    foreach ($group_tax_details as $sub_tax_details) {
                        if ($sub_tax_details['id'] == $tax['id']) {
                            $sub_tax_share = $sub_tax_details['calculated_tax'];
                        }
                    }

                    $tax_amount += ($sub_tax_share * ($sell_line->quantity - $sell_line->quantity_returned));
                }
            }
        } elseif ($type == 'purchase') {
            foreach ($row->purchase_lines as $purchase_line) {
                if ($purchase_line->tax_id == $tax['id']) {
                    $tax_amount += ($purchase_line->item_tax * ($purchase_line->quantity - $purchase_line->quantity_returned));
                }

                //break group tax
                if ($purchase_line->line_tax->is_tax_group == 1 && array_key_exists($tax['id'], $group_taxes[$purchase_line->tax_id]['sub_taxes'])) {
                    $group_tax_details = $this->transactionUtil->groupTaxDetails($purchase_line->line_tax, $purchase_line->item_tax);

                    $sub_tax_share = 0;
                    foreach ($group_tax_details as $sub_tax_details) {
                        if ($sub_tax_details['id'] == $tax['id']) {
                            $sub_tax_share = $sub_tax_details['calculated_tax'];
                        }
                    }

                    $tax_amount += ($sub_tax_share * ($purchase_line->quantity - $purchase_line->quantity_returned));
                }
            }
        }
        if ($row->tax_id == $tax['id']) {
            $tax_amount += $row->tax_amount;
        }

        //break group tax
        if (! empty($group_taxes[$row->tax_id]) && array_key_exists($tax['id'], $group_taxes[$row->tax_id]['sub_taxes'])) {
            $group_tax_details = $this->transactionUtil->groupTaxDetails($row->tax_id, $row->tax_amount);

            $sub_tax_share = 0;
            foreach ($group_tax_details as $sub_tax_details) {
                if ($sub_tax_details['id'] == $tax['id']) {
                    $sub_tax_share = $sub_tax_details['calculated_tax'];
                }
            }

            $tax_amount += $sub_tax_share;
        }

        return (float) $tax_amount;
    }

    /**
     * Resumo do relatório de impostos — "imposto de saída menos imposto de entrada" do topo da Blade: saída (vendas +
     * o que os módulos somam) − entrada (compras) − despesas. Movido do ramo ajax() de getTaxReport sem mudança; o
     * JSON da Blade e a tela nova chamam este método.
     *
     * @param  array<string, mixed>  $filtros  start_date, end_date, location_id, contact_id
     */
    private function diferencaDeImposto(int $business_id, array $filtros): float
    {
        $start_date = $filtros['start_date'] ?? null;
        $end_date = $filtros['end_date'] ?? null;
        $location_id = $filtros['location_id'] ?? null;
        $contact_id = $filtros['contact_id'] ?? null;

        $input_tax_details = $this->transactionUtil->getInputTax($business_id, $start_date, $end_date, $location_id, $contact_id);

        $output_tax_details = $this->transactionUtil->getOutputTax($business_id, $start_date, $end_date, $location_id, $contact_id);

        $expense_tax_details = $this->transactionUtil->getExpenseTax($business_id, $start_date, $end_date, $location_id, $contact_id);

        $module_output_taxes = $this->moduleUtil->getModuleData('getModuleOutputTax', ['start_date' => $start_date, 'end_date' => $end_date]);

        $total_module_output_tax = 0;
        foreach ($module_output_taxes as $key => $module_output_tax) {
            $total_module_output_tax += $module_output_tax;
        }

        $total_output_tax = $output_tax_details['total_tax'] + $total_module_output_tax;

        $tax_diff = $total_output_tax - $input_tax_details['total_tax'] - $expense_tax_details['total_tax'];

        return (float) $tax_diff;
    }

    /**
     * Tela nova do relatório de impostos, uma aba por vez (tipo purchase = entrada, sell = saída, expense = despesa):
     * as mesmas linhas da consulta acima, 25 por página na ordem de cada DataTable da Blade (entrada e despesa por data
     * crescente; saída por data decrescente), com o imposto de cada alíquota pela MESMA conta da coluna da Blade
     * (impostoPorAliquota). Rodapé da página como o da Blade: total e cada alíquota somados. Período padrão = ano
     * fiscal, como o daterangepicker da Blade.
     */
    private function telaImpostos(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        // Sem aba escolhida, abre nas notas. As três abas do imposto antigo (`tax_rates`) ficam só como histórico.
        $tipo = in_array($request->query('tipo'), ['nota_entrada', 'purchase', 'sell', 'expense'], true) ? (string) $request->query('tipo') : 'nota_saida';
        $filtros = [
            'location_id' => (string) $request->query('location_id', ''),
            'contact_id' => (string) $request->query('contact_id', ''),
            'start_date' => $this->dataIsoOu((string) $request->query('start_date', ''), (string) $request->session()->get('financial_year.start', now()->startOfYear()->toDateString())),
            'end_date' => $this->dataIsoOu((string) $request->query('end_date', ''), (string) $request->session()->get('financial_year.end', now()->endOfYear()->toDateString())),
        ];

        if (in_array($tipo, ['nota_saida', 'nota_entrada'], true)) {
            return $this->telaImpostosDasNotas($request, $business_id, $tipo, $filtros);
        }

        $aliquotas = TaxRate::forBusiness($business_id);
        $grupos = $this->gruposDeImposto($business_id);
        $tiposDePagamento = $this->transactionUtil->payment_types(null, true, $business_id);

        $consulta = $this->consultaImpostos($business_id, $tipo, $filtros)
            ->orderBy('transactions.transaction_date', $tipo === 'sell' ? 'desc' : 'asc')
            ->orderBy('transactions.id', $tipo === 'sell' ? 'desc' : 'asc');

        $data = $request->session()->get('business.time_format') == 24 ? 'H:i' : 'h:i A';
        $data = (string) $request->session()->get('business.date_format', config('constants.default_date_format', 'd/m/Y')).' '.$data;

        $linha = function (\Illuminate\Database\Eloquent\Model $t) use ($aliquotas, $tipo, $grupos, $tiposDePagamento, $data): array {
            $impostos = [];
            foreach ($aliquotas as $aliquota) {
                $impostos[(string) $aliquota['id']] = $this->impostoPorAliquota($t, $aliquota, $tipo, $grupos);
            }
            // Forma de pagamento como a coluna da Blade: uma forma = o nome dela; mais de uma = "pagamento múltiplo".
            $metodos = collect($t->getRelation('payment_lines'))->pluck('method')->unique()->values();
            $empresa = (string) $t->getAttribute('supplier_business_name');

            return [
                // Mesma conta do @format_datetime da Blade.
                'data' => \Carbon\Carbon::createFromTimestamp(strtotime((string) $t->getAttribute('transaction_date')))->format($data),
                'referencia' => (string) ($tipo === 'sell' ? $t->getAttribute('invoice_no') : $t->getAttribute('ref_no')),
                'contato' => trim(($empresa !== '' ? $empresa.', ' : '').$t->getAttribute('contact_name')),
                'documento' => (string) $t->getAttribute('tax_number'),
                'total' => (float) $t->getAttribute('total_before_tax'),
                'pagamento' => $metodos->count() > 1 ? (string) __('lang_v1.checkout_multi_pay') : (string) ($tiposDePagamento[$metodos->first()] ?? ''),
                'desconto' => (float) $t->getAttribute('discount_amount'),
                'desconto_tipo' => (string) ($t->getAttribute('discount_type') ?? ''),
                'impostos' => $impostos,
            ];
        };

        // Exportar: as mesmas linhas da aba, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('impostos-'.['purchase' => 'entrada', 'sell' => 'saida', 'expense' => 'despesas'][$tipo],
                ['Data', $tipo === 'sell' ? 'Nº da venda' : 'Ref.', ...($tipo === 'expense' ? [] : [$tipo === 'sell' ? 'Cliente' : 'Fornecedor']), 'CPF/CNPJ', 'Total', 'Pagamento',
                    ...($tipo === 'expense' ? [] : ['Desconto']), ...collect($aliquotas)->map(fn ($a) => (string) $a['name'])->values()->all()],
                $consulta->get()->map($linha)->map(fn (array $l) => [
                    $l['data'], $l['referencia'], ...($tipo === 'expense' ? [] : [$l['contato']]), $l['documento'], $this->dinheiroComoNaTela($l['total'], $request), $l['pagamento'],
                    ...($tipo === 'expense' ? [] : [$l['desconto_tipo'] === 'percentage' ? $this->quantidadeComoNaTela($l['desconto']).'%' : $this->dinheiroComoNaTela($l['desconto'], $request)]),
                    ...array_map(fn (float $v) => $v > 0 ? $this->dinheiroComoNaTela($v, $request) : '', array_values($l['impostos'])),
                ]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        $rodapeImpostos = [];
        foreach ($aliquotas as $aliquota) {
            $rodapeImpostos[(string) $aliquota['id']] = (float) $linhas->sum(fn (array $l) => $l['impostos'][(string) $aliquota['id']]);
        }

        return Inertia::render('Relatorios/Impostos/Index', [
            'tipo' => $tipo,
            // O topo da Blade: imposto de saída menos imposto de entrada (e despesas), no mesmo período e filtros.
            'resumo' => ['diferenca' => $this->diferencaDeImposto($business_id, $filtros)],
            'aliquotas' => collect($aliquotas)->map(fn ($a) => ['id' => (string) $a['id'], 'nome' => (string) $a['name']])->values(),
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página.
            'rodape' => ['total' => (float) $linhas->sum('total'), 'impostos' => $rodapeImpostos],
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $filtros,
            ...$this->opcoesDosImpostos($request, $business_id),
        ]);
    }

    /** @return array<string, mixed> locais, contatos e moeda da tela de impostos */
    private function opcoesDosImpostos(Request $request, int $business_id): array
    {
        return [
            'locais' => collect(BusinessLocation::forDropdown($business_id, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'contatos' => collect(Contact::contactDropdown($business_id, false, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ];
    }

    /**
     * As abas lidas das notas (UC-RIM-08): emitidas e de compra, com o imposto que está no XML.
     *
     * @param  array{location_id: string, contact_id: string, start_date: string, end_date: string}  $filtros
     */
    private function telaImpostosDasNotas(Request $request, int $business_id, string $tipo, array $filtros): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $entrada = $tipo === 'nota_entrada';
        $permitidos = auth()->user()->permitted_locations();
        $locais = $permitidos === 'all' ? null : array_map('intval', (array) $permitidos);
        $formato = (string) $request->session()->get('business.date_format', config('constants.default_date_format', 'd/m/Y'))
            .' '.($request->session()->get('business.time_format') == 24 ? 'H:i' : 'h:i A');
        $data = fn (array $l): string => \Carbon\Carbon::createFromTimestamp(strtotime($l['quando']))->format($formato);
        $notas = app(ImpostosDasNotas::class);
        $colunas = $notas->colunas();

        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio($entrada ? 'impostos-notas-de-compra' : 'impostos-notas-emitidas',
                ['Data', 'Nota', $entrada ? 'Fornecedor' : 'Cliente', 'CPF/CNPJ', 'Total', ...array_column($colunas, 'nome'), 'Aviso'],
                $notas->todas($business_id, $entrada, $filtros, $locais)->map(fn (array $l) => [
                    $data($l), $l['referencia'], $l['contato'], $l['documento'], $this->dinheiroComoNaTela($l['total'], $request),
                    ...array_map(fn (float $v) => $v > 0 ? $this->dinheiroComoNaTela($v, $request) : '', array_values($l['impostos'])), $l['aviso'],
                ]));
        }

        $pagina = $notas->pagina($business_id, $entrada, $filtros, $locais);
        $linhas = collect($pagina->items())->map(fn (array $l) => ['data' => $data($l), 'pagamento' => '', 'desconto' => 0.0, 'desconto_tipo' => ''] + \Illuminate\Support\Arr::except($l, 'quando'))->values();

        return Inertia::render('Relatorios/Impostos/Index', [
            'tipo' => $tipo,
            'resumo' => null, // saída menos entrada só vale para o imposto antigo: o crédito da nota depende do regime
            'aliquotas' => $colunas,
            'linhas' => $linhas,
            'rodape' => ['total' => round((float) $linhas->sum('total'), 2),
                'impostos' => collect($colunas)->mapWithKeys(fn (array $c) => [$c['id'] => round((float) $linhas->sum(fn (array $l) => $l['impostos'][$c['id']]), 2)])->all()],
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $filtros,
            ...$this->opcoesDosImpostos($request, $business_id),
        ]);
    }

    /**
     * Shows tax report of a business
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|array<string, float>|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getTaxReport(Request $request)
    {
        if (! auth()->user()->can('tax_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07): a mesma tela das abas (getTaxDetails), com o resumo do topo.
        if ($this->abreATelaNova($request)) {
            return $this->telaImpostos($request, (int) $business_id);
        }

        //Return the details in ajax call
        if ($request->ajax()) {
            return [
                'tax_diff' => $this->diferencaDeImposto((int) $business_id, $request->only(['start_date', 'end_date', 'location_id', 'contact_id'])),
            ];
        }

        $business_locations = BusinessLocation::forDropdown($business_id, true);

        $taxes = TaxRate::forBusiness($business_id);

        $tax_report_tabs = $this->moduleUtil->getModuleData('getTaxReportViewTabs');

        $contact_dropdown = Contact::contactDropdown($business_id, false, false);

        return view('report.tax_report')
            ->with(compact('business_locations', 'taxes', 'tax_report_tabs', 'contact_dropdown'));
    }

    /**
     * Shows trending products
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function getTrendingProducts(Request $request)
    {
        if (! auth()->user()->can('trending_product_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        $filters = request()->only(['category', 'sub_category', 'brand', 'unit', 'limit', 'location_id', 'product_type']);

        $date_range = request()->input('date_range');

        if (! empty($date_range)) {
            $date_range_array = explode('~', $date_range);
            $filters['start_date'] = $this->transactionUtil->uf_date(trim($date_range_array[0]));
            $filters['end_date'] = $this->transactionUtil->uf_date(trim($date_range_array[1]));
        }

        // Tela React (playbook sistema/07): período em ISO (o date_range da Blade vem no formato do
        // negócio); sem período = tudo, como na Blade. Fora isso, os MESMOS filtros e a MESMA consulta.
        // React padrão ([W] 2026-12-17, "pode ligar as telas do React"): a Blade só com `?classico=1`;
        // `?tela=nova` segue abrindo o React. O formulário da Blade leva o `classico` adiante.
        $telaNova = request()->query('tela') === 'nova' || ! request()->has('classico');
        if ($telaNova) {
            foreach (['start_date', 'end_date'] as $campo) {
                $iso = (string) request()->query($campo, '');
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso)) {
                    $filters[$campo] = $iso;
                }
            }
        }

        $products = $this->productUtil->getTrendingProducts($business_id, $filters);

        if ($telaNova) {
            return Inertia::render('Relatorios/Tendencia/Index', [
                // data_get: product/sku/unit/total_unit_sold vêm do SELECT, não são atributos do Model (Larastan).
                'linhas' => collect($products)->map(fn ($p): array => [
                    'produto' => (string) data_get($p, 'product'),
                    'sku' => (string) data_get($p, 'sku'),
                    'unidade' => (string) data_get($p, 'unit', ''),
                    'vendido' => (float) data_get($p, 'total_unit_sold', 0),
                ])->values(),
                'filtros' => [
                    'location_id' => (string) ($filters['location_id'] ?? ''),
                    'category' => (string) ($filters['category'] ?? ''),
                    'brand' => (string) ($filters['brand'] ?? ''),
                    'unit' => (string) ($filters['unit'] ?? ''),
                    'product_type' => (string) ($filters['product_type'] ?? ''),
                    'limit' => (string) ($filters['limit'] ?? '5'),
                    'start_date' => (string) ($filters['start_date'] ?? ''),
                    'end_date' => (string) ($filters['end_date'] ?? ''),
                ],
                'locais' => collect(BusinessLocation::forDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
                'categorias' => collect(Category::forDropdown($business_id, 'product'))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
                'marcas' => collect(Brands::forDropdown($business_id))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
                'unidades' => Unit::where('business_id', $business_id)->pluck('short_name', 'id')
                    ->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            ]);
        }

        $values = [];
        $labels = [];
        foreach ($products as $product) {
            $values[] = (float) $product->total_unit_sold;
            $labels[] = $product->product.' - '.$product->sku.' ('.$product->unit.')';
        }

        $chart = new CommonChart;
        $chart->labels($labels)
            ->dataset(__('report.total_unit_sold'), 'column', $values);

        $categories = Category::forDropdown($business_id, 'product');
        $brands = Brands::forDropdown($business_id);
        $units = Unit::where('business_id', $business_id)
                            ->pluck('short_name', 'id');
        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('report.trending_products')
                    ->with(compact('chart', 'categories', 'brands', 'units', 'business_locations'));
    }

    public function getTrendingProductsAjax()
    {
        $business_id = request()->session()->get('user.business_id');
    }

    /**
     * Shows expense report of a business
     *
     * @return \Inertia\Response|\Illuminate\Http\RedirectResponse
     */
    public function getExpenseReport(Request $request)
    {
        if (! auth()->user()->can('expense_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $filters = $request->only(['category', 'location_id']);
        $filters['permitted_locations'] = auth()->user()->permitted_locations($business_id); // Tier 0: só locais do usuário

        $date_range = $request->input('date_range');

        if (! empty($date_range)) {
            $date_range_array = explode('~', $date_range);
            $filters['start_date'] = $this->transactionUtil->uf_date(trim($date_range_array[0]));
            $filters['end_date'] = $this->transactionUtil->uf_date(trim($date_range_array[1]));
        } else {
            $filters['start_date'] = \Carbon::now()->startOfMonth()->format('Y-m-d');
            $filters['end_date'] = \Carbon::now()->endOfMonth()->format('Y-m-d');
        }

        // F5 (2026-12-17): a Blade saiu; `?classico=1` volta para a tela React.
        if ($request->has('classico')) {
            return redirect($request->fullUrlWithoutQuery('classico'));
        }

        // Tela React (playbook sistema/07): período em ISO. Fora disso, os mesmos filtros e a mesma
        // consulta de antes.
        foreach (['start_date', 'end_date'] as $campo) {
            $iso = (string) $request->query($campo, '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso)) {
                $filters[$campo] = $iso;
            }
        }

        $expenses = $this->transactionUtil->getExpenseReport($business_id, $filters);

        $linhas = collect($expenses)->map(fn ($e) => [
            'categoria' => $e->category,
            'total' => (float) $e->total_expense,
        ])->values();
        // Mesma soma que o tfoot da Blade faz sobre as linhas.
        $total = (float) $linhas->sum('total');
        // Participação de cada categoria no total do período (a tela não pagina: o total é o do período).
        $linhas = $linhas->map(fn (array $l) => $l + ['participacao' => $this->participacao($l['total'], $total)])->values();

        return Inertia::render('Relatorios/Despesas/Index', [
            'linhas' => $linhas,
            'total' => $total,
            'filtros' => [
                'location_id' => (string) ($filters['location_id'] ?? ''),
                'category' => (string) ($filters['category'] ?? ''),
                'start_date' => $filters['start_date'],
                'end_date' => $filters['end_date'],
            ],
            'locais' => collect(BusinessLocation::forDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'categorias' => ExpenseCategory::where('business_id', $business_id)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows stock adjustment report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse|Transaction
     */
    public function getStockAdjustmentReport(Request $request)
    {
        if (! auth()->user()->can('stock_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        if ($this->abreATelaNova($request)) {
            return $this->telaAjustes($request, (int) $business_id);
        }

        //Return the details in ajax call
        if ($request->ajax()) {
            $query = $this->consultaAjustes((int) $business_id, $request->only(['start_date', 'end_date', 'location_id']));
            $por_motivo = app(\App\Services\Loja\MotivoDoAjuste::class)->totais($query); // UC-VLOJ-237
            $stock_adjustment_details = $this->totaisDosAjustes($query);
            // `custo_so_para_quem_ve` (UC-EST-93): a quantidade fica, o valor não sai para quem não vê o custo.
            if (! app(\App\Services\Estoque\CustoDaTransferencia::class)->veCusto((int) $business_id)) {
                foreach (['total_amount', 'total_recovered', 'total_normal', 'total_abnormal'] as $campo) {
                    $stock_adjustment_details->setAttribute($campo, null);
                }
                $stock_adjustment_details->setAttribute('sem_custo', true);
                $por_motivo = array_map(fn (array $m) => ['total' => null] + $m, collect($por_motivo)->sortByDesc('ajustes')->values()->all());
            }
            $stock_adjustment_details->setAttribute('por_motivo', $por_motivo);

            return $stock_adjustment_details;
        }
        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('report.stock_adjustment_report')
                    ->with(compact('business_locations'));
    }

    /**
     * Shows register report of a business
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getRegisterReport(Request $request)
    {
        if (! auth()->user()->can('register_report.view')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta (TransactionUtil::registerReport).
        if ($this->abreATelaNova($request)) {
            return $this->telaCaixa($request, $business_id);
        }

        //Return the details in ajax call
        if ($request->ajax()) {

        $start_date = request()->input('start_date');
        $end_date = request()->input('end_date');
        $user_id = request()->input('user_id');

        $permitted_locations = auth()->user()->permitted_locations();

            $registers = $this->transactionUtil->registerReport($business_id, $permitted_locations, $start_date, $end_date, $user_id);

            return Datatables::of($registers)
                ->editColumn('total_card_payment', function ($row) {
                    return '<span data-orig-value="'.$row->total_card_payment.'" >'.$this->transactionUtil->num_f($row->total_card_payment, true).' ('.$row->total_card_slips.')</span>';
                })
                ->editColumn('total_cheque_payment', function ($row) {
                    return '<span data-orig-value="'.$row->total_cheque_payment.'" >'.$this->transactionUtil->num_f($row->total_cheque_payment, true).' ('.$row->total_cheques.')</span>';
                })
                ->editColumn('total_cash_payment', function ($row) {
                    return '<span data-orig-value="'.$row->total_cash_payment.'" >'.$this->transactionUtil->num_f($row->total_cash_payment, true).'</span>';
                })
                ->editColumn('total_bank_transfer_payment', function ($row) {
                    return '<span data-orig-value="'.$row->total_bank_transfer_payment.'" >'.$this->transactionUtil->num_f($row->total_bank_transfer_payment, true).'</span>';
                })
                ->editColumn('total_other_payment', function ($row) {
                    return '<span data-orig-value="'.$row->total_other_payment.'" >'.$this->transactionUtil->num_f($row->total_other_payment, true).'</span>';
                })
                ->editColumn('total_advance_payment', function ($row) {
                    return '<span data-orig-value="'.$row->total_advance_payment.'" >'.$this->transactionUtil->num_f($row->total_advance_payment, true).'</span>';
                })
                ->editColumn('total_custom_pay_1', function ($row) {
                    return '<span data-orig-value="'.$row->total_custom_pay_1.'" >'.$this->transactionUtil->num_f($row->total_custom_pay_1, true).'</span>';
                })
                ->editColumn('total_custom_pay_2', function ($row) {
                    return '<span data-orig-value="'.$row->total_custom_pay_2.'" >'.$this->transactionUtil->num_f($row->total_custom_pay_2, true).'</span>';
                })
                ->editColumn('total_custom_pay_3', function ($row) {
                    return '<span data-orig-value="'.$row->total_custom_pay_3.'" >'.$this->transactionUtil->num_f($row->total_custom_pay_3, true).'</span>';
                })
                ->editColumn('total_custom_pay_4', function ($row) {
                    return '<span data-orig-value="'.$row->total_custom_pay_4.'" >'.$this->transactionUtil->num_f($row->total_custom_pay_4, true).'</span>';
                })
                ->editColumn('total_custom_pay_5', function ($row) {
                    return '<span data-orig-value="'.$row->total_custom_pay_5.'" >'.$this->transactionUtil->num_f($row->total_custom_pay_5, true).'</span>';
                })
                ->editColumn('total_custom_pay_6', function ($row) {
                    return '<span data-orig-value="'.$row->total_custom_pay_6.'" >'.$this->transactionUtil->num_f($row->total_custom_pay_6, true).'</span>';
                })
                ->editColumn('total_custom_pay_7', function ($row) {
                    return '<span data-orig-value="'.$row->total_custom_pay_7.'" >'.$this->transactionUtil->num_f($row->total_custom_pay_7, true).'</span>';
                })
                ->editColumn('closed_at', function ($row) {
                    if ($row->status == 'close') {
                        return $this->productUtil->format_date($row->closed_at, true);
                    } else {
                        return '';
                    }
                })
                ->editColumn('created_at', function ($row) {
                    return $this->productUtil->format_date($row->created_at, true);
                })
                ->addColumn('total', function ($row) {
                    $total = $this->totalDoCaixa($row);

                    return '<span data-orig-value="'.$total.'" >'.$this->transactionUtil->num_f($total, true).'</span>';
                })
                ->addColumn('action', '<button type="button" data-href="{{action(\'App\Http\Controllers\CashRegisterController@show\', [$id])}}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max btn-modal" 
                    data-container=".view_register"><i class="fas fa-eye" aria-hidden="true"></i> @lang("messages.view")</button> @if($status != "close" && auth()->user()->can("close_cash_register"))<button type="button" data-href="{{action(\'App\Http\Controllers\CashRegisterController@getCloseRegister\', [$id])}}" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-xs tw-dw-btn-error tw-w-max btn-modal" 
                        data-container=".view_register"><i class="fas fa-window-close"></i> @lang("messages.close")</button> @endif')
                ->filterColumn('user_name', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(COALESCE(surname, ''), ' ', COALESCE(first_name, ''), ' ', COALESCE(last_name, ''), '<br>', COALESCE(u.email, '')) like ?", ["%{$keyword}%"]);
                })
                ->rawColumns(['action', 'user_name', 'total_card_payment', 'total_cheque_payment', 'total_cash_payment', 'total_bank_transfer_payment', 'total_other_payment', 'total_advance_payment', 'total_custom_pay_1', 'total_custom_pay_2', 'total_custom_pay_3', 'total_custom_pay_4', 'total_custom_pay_5', 'total_custom_pay_6', 'total_custom_pay_7', 'total'])
                ->make(true);
        }

        $users = User::forDropdown($business_id, false);
        $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);

        return view('report.register_report')
                    ->with(compact('users', 'payment_types'));
    }

    /** Formas de pagamento do caixa, na ordem das colunas da Blade. */
    private const FORMAS_DO_CAIXA = ['card', 'cheque', 'cash', 'bank_transfer', 'advance', 'custom_pay_1', 'custom_pay_2', 'custom_pay_3', 'custom_pay_4', 'custom_pay_5', 'custom_pay_6', 'custom_pay_7', 'other'];

    /**
     * Total de um caixa = soma das formas de pagamento. Usado pela coluna "Total" do DataTable da Blade
     * e pela tela nova (playbook sistema/07): uma conta só, nos dois lugares.
     */
    private function totalDoCaixa(object $row): float
    {
        // Mesma ordem da soma que a coluna fazia inline (outros antes de adiantamento): em ponto
        // flutuante a ordem pode mexer no último centavo.
        $total = 0.0;
        foreach (['card', 'cheque', 'cash', 'bank_transfer', 'other', 'advance', 'custom_pay_1', 'custom_pay_2', 'custom_pay_3', 'custom_pay_4', 'custom_pay_5', 'custom_pay_6', 'custom_pay_7'] as $forma) {
            $total += (float) ($row->{'total_'.$forma.'_payment'} ?? $row->{'total_'.$forma} ?? 0);
        }

        return $total;
    }

    /**
     * Tela nova do relatório de caixa: os mesmos caixas de registerReport, 25 por página na ordem do
     * DataTable da Blade (abertura, crescente), datas pelo mesmo format_date e o rodapé por coluna
     * somando só a página, como o footerCallback da Blade.
     */
    private function telaCaixa(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);
        $inicio = $this->dataIsoOu((string) $request->query('start_date', ''), '');
        $fim = $this->dataIsoOu((string) $request->query('end_date', ''), '');

        // registerReport lê user_id e status direto da request (os mesmos nomes da Blade).
        $consulta = $this->transactionUtil->registerReport($business_id, auth()->user()->permitted_locations(), $inicio, $fim, $request->query('user_id'))
            ->orderBy('cash_registers.created_at', 'asc')->orderBy('cash_registers.id', 'asc')->toBase();

        // A linha abre o fechamento do caixa (CashRegisterController@show, o mesmo detalhe que o botão "Ver"
        // da Blade abre), só para quem tem a permissão daquela tela.
        $podeVerFechamento = auth()->user()->can('view_cash_register');
        // A linha aberta leva à contagem daquele caixa (CashRegisterController@getCloseRegister), só para quem pode fechar.
        $podeFechar = auth()->user()->can('close_cash_register');

        $linha = function (\stdClass $r) use ($podeVerFechamento, $podeFechar): array {
            $valores = [];
            foreach (self::FORMAS_DO_CAIXA as $forma) {
                $valores[$forma] = (float) ($r->{'total_'.$forma.'_payment'} ?? $r->{'total_'.$forma} ?? 0);
            }

            return [
                'id' => (int) $r->id,
                'aberto_em' => (string) $this->productUtil->format_date($r->created_at, true),
                'fechado_em' => $r->status == 'close' ? (string) $this->productUtil->format_date($r->closed_at, true) : '',
                'local' => (string) ($r->location_name ?? ''),
                'usuario' => trim(str_replace('<br>', ' · ', (string) ($r->user_name ?? '')), ' ·'),
                'aberto' => $r->status != 'close',
                'comprovantes_cartao' => (int) ($r->total_card_slips ?? 0),
                'cheques' => (int) ($r->total_cheques ?? 0),
                'valores' => $valores,
                'total' => $this->totalDoCaixa($r),
                'fechamento_url' => $podeVerFechamento ? '/cash-register/'.(int) $r->id : null,
                'fechar_url' => $podeFechar && $r->status != 'close' ? '/cash-register/close-register/'.(int) $r->id : null,
            ];
        };

        $rotulos = [
            'card' => 'Cartão', 'cheque' => 'Cheque', 'cash' => 'Dinheiro', 'bank_transfer' => 'Transferência',
            'advance' => 'Adiantamento', 'other' => 'Outros',
        ];
        foreach (['custom_pay_1', 'custom_pay_2', 'custom_pay_3', 'custom_pay_4', 'custom_pay_5', 'custom_pay_6', 'custom_pay_7'] as $c) {
            $rotulos[$c] = (string) ($payment_types[$c] ?? $c);
        }

        // Exportar: os mesmos caixas, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('caixas',
                ['Abertura', 'Fechamento', 'Loja', 'Usuário', 'Comprovantes de cartão', 'Cheques', ...array_map(fn (string $f) => $rotulos[$f], self::FORMAS_DO_CAIXA), 'Total'],
                $consulta->get()->map($linha)->map(fn (array $l) => [
                    $l['aberto_em'], $l['aberto'] ? 'aberto' : $l['fechado_em'], $l['local'], $l['usuario'], $l['comprovantes_cartao'], $l['cheques'],
                    ...array_map(fn (string $f) => $this->dinheiroComoNaTela($l['valores'][$f], $request), self::FORMAS_DO_CAIXA), $this->dinheiroComoNaTela($l['total'], $request),
                ]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        // Rodapé como o footerCallback da Blade: cada coluna somada só nas linhas desta página.
        $rodape = [];
        foreach (self::FORMAS_DO_CAIXA as $forma) {
            $rodape[$forma] = (float) $linhas->sum(fn ($l) => $l['valores'][$forma]);
        }
        $rodape['total'] = (float) $linhas->sum('total');

        return Inertia::render('Relatorios/Caixa/Index', [
            'linhas' => $linhas,
            'rodape' => $rodape,
            'formas' => collect(self::FORMAS_DO_CAIXA)->map(fn ($f) => ['chave' => $f, 'rotulo' => $rotulos[$f]])->values(),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => [
                'user_id' => (string) $request->query('user_id', ''),
                'status' => in_array($request->query('status'), ['open', 'close'], true) ? (string) $request->query('status') : '',
                'start_date' => $inicio,
                'end_date' => $fim,
            ],
            'usuarios' => collect(User::forDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows sales representative report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function getSalesRepresentativeReport(Request $request)
    {
        if (! auth()->user()->can('sales_representative.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        $users = User::allUsersDropdown($business_id, false);
        $pessoas = $this->soAsProprias()->pessoas((int) $business_id, auth()->user());
        if ($pessoas !== null) {
            $users = collect($users)->filter(fn ($nome, $id) => $id === '' || in_array((int) $id, $pessoas, true));
        }
        $business_locations = BusinessLocation::forDropdown($business_id, true);

        $business_details = $this->businessUtil->getDetails($business_id);
        $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

        // Tela React (playbook comissoes/02), padrão desde que ganhou as quatro listas da clássica (2026-12-28); a clássica
        // fica em `?classico=1`. Totais e listas vêm dos MESMOS endpoints JSON da Blade (getSalesRepresentativeTotal*,
        // /sells, /expenses e /reports/sell-payment-report); a tela não calcula nada.
        if ($this->abreATelaNova($request)) {
            return Inertia::render('Report/SalesRepresentative/Index', [
                'vendedores' => collect($users)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => trim((string) $nome)])->values(),
                'locais' => collect(BusinessLocation::forDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
                'periodo' => [
                    'inicio' => (string) $request->session()->get('financial_year.start', now()->startOfYear()->toDateString()),
                    'fim' => (string) $request->session()->get('financial_year.end', now()->endOfYear()->toDateString()),
                ],
                'so_as_proprias' => $pessoas !== null,
                'base_comissao' => ($pos_settings['cmmsn_calculation_type'] ?? '') === 'payment_received' ? 'payment_received' : 'invoice_value',
                'regras' => app(\App\Services\Sells\RegrasDeComissao::class)->daEmpresa((int) $business_id),
                'pode_mudar_regras' => (bool) auth()->user()->can('business_settings.access'),
                'moeda' => [
                    'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                    'casas' => (int) $request->session()->get('business.currency_precision', 2),
                ],
            ]);
        }

        return view('report.sales_representative')
                ->with(compact('users', 'business_locations', 'pos_settings'));
    }

    /**
     * Shows sales representative total expense
     *
     * @return json
     */
    public function getSalesRepresentativeTotalExpense(Request $request)
    {
        if (! auth()->user()->can('sales_representative.view')) {
            abort(403, 'Unauthorized action.');
        }

        if ($request->ajax()) {
            $business_id = $request->session()->get('user.business_id');

            $filters = $request->only(['expense_for', 'location_id', 'start_date', 'end_date']);
            $filters['permitted_locations'] = auth()->user()->permitted_locations($business_id); // Tier 0: só locais do usuário

            // Quem abre todas as despesas continua vendo todas; os outros, as da pessoa e da equipe.
            $pessoas = auth()->user()->can('all_expense.access') ? null : $this->soAsProprias()->pessoas((int) $business_id, auth()->user());
            if ($pessoas !== null) {
                $filters['expense_for_pessoas'] = $pessoas;
            }

            $total_expense = $this->transactionUtil->getExpenseReport($business_id, $filters, 'total');

            return $total_expense;
        }
    }

    /**
     * Shows sales representative total sales
     *
     * @return json
     */
    public function getSalesRepresentativeTotalSell(Request $request)
    {
        if (! auth()->user()->can('sales_representative.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        //Return the details in ajax call
        if ($request->ajax()) {
            $start_date = $request->get('start_date');
            $end_date = $request->get('end_date');

            $location_id = $request->get('location_id');
            $created_by = $request->get('created_by');

            $lojas = \App\Services\Acesso\LojasPermitidas::de();
            $lojas = $lojas === [] ? [0] : $lojas; // lista vazia não limitaria nada nas duas somas abaixo
            $sell_details = $this->transactionUtil->getSellTotals($business_id, $start_date, $end_date, $location_id, $created_by, $lojas,
                $this->soAsProprias()->vendas((int) $business_id, auth()->user()));

            //Get Sell Return details
            $transaction_types = [
                'sell_return',
            ];
            $sell_return_details = $this->transactionUtil->getTransactionTotals(
                $business_id,
                $transaction_types,
                $start_date,
                $end_date,
                $location_id,
                $created_by,
                $lojas,
                $this->soAsProprias()->devolucoes((int) $business_id, auth()->user())
            );

            $total_sell_return = ! empty($sell_return_details['total_sell_return_exc_tax']) ? $sell_return_details['total_sell_return_exc_tax'] : 0;
            $total_sell = $sell_details['total_sell_exc_tax'] - $total_sell_return;

            return [
                'total_sell_exc_tax' => $sell_details['total_sell_exc_tax'],
                'total_sell_return_exc_tax' => $total_sell_return,
                'total_sell' => $total_sell,
            ];
        }
    }

    /**
     * Grava como a empresa conta a comissão (App\Services\Sells\RegrasDeComissao). Vale do próximo
     * cálculo em diante: folha e comissão já gravadas não mudam.
     */
    public function salvarRegrasDeComissao(Request $request)
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }
        $regras = $request->validate(array_fill_keys(\App\Services\Sells\RegrasDeComissao::CHAVES, ['required', 'boolean']));
        app(\App\Services\Sells\RegrasDeComissao::class)->salvar((int) $request->session()->get('user.business_id'), $regras);

        return back()->with('success', 'Regras da comissão salvas.');
    }

    /**
     * Shows sales representative total commission
     *
     * @return json
     */
    public function getSalesRepresentativeTotalCommission(Request $request)
    {
        if (! auth()->user()->can('sales_representative.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        //Return the details in ajax call
        if ($request->ajax()) {
            $start_date = $request->get('start_date');
            $end_date = $request->get('end_date');

            $location_id = $request->get('location_id');
            $commission_agent = $request->get('commission_agent');
            $pessoas = $this->soAsProprias()->pessoas((int) $business_id, auth()->user());
            abort_if($pessoas !== null && ! in_array((int) $commission_agent, $pessoas, true), 403, 'Você vê só a sua comissão e a da sua equipe.');

            $business_details = $this->businessUtil->getDetails($business_id);
            $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

            $commsn_calculation_type = empty($pos_settings['cmmsn_calculation_type']) || $pos_settings['cmmsn_calculation_type'] == 'invoice_value' ? 'invoice_value' : $pos_settings['cmmsn_calculation_type'];

            // Tier 0 (ADR 0093): User nao tem global scope de business — sem o where, um id de
            // vendedor de outra empresa devolvia o cmmsn_percent dele. Fora do negocio = 404.
            $commission_percentage = User::where('business_id', $business_id)
                ->findOrFail($commission_agent)->cmmsn_percent;

            // Simulação: a tela mostra quanto mudaria antes de a empresa ligar uma regra.
            $regras = null;
            if ($request->filled('simular')) {
                $regras = array_fill_keys(\App\Services\Sells\RegrasDeComissao::CHAVES, false);
                foreach (explode(',', (string) $request->get('simular')) as $chave) {
                    if (isset($regras[$chave])) {
                        $regras[$chave] = true;
                    }
                }
            }

            if ($commsn_calculation_type == 'payment_received') {
                $payment_details = $this->transactionUtil->getTotalPaymentWithCommission($business_id, $start_date, $end_date, $location_id, $commission_agent, $regras);

                //Get Commision
                $total_commission = $commission_percentage * $payment_details['total_payment_with_commission'] / 100;

                return ['total_payment_with_commission' => $payment_details['total_payment_with_commission'] ?? 0,
                    'total_commission' => $total_commission,
                    'commission_percentage' => $commission_percentage,
                ];
            }

            $sell_details = $this->transactionUtil->getTotalSellCommission($business_id, $start_date, $end_date, $location_id, $commission_agent, $regras);

            //Get Commision
            $total_commission = $commission_percentage * $sell_details['total_sales_with_commission'] / 100;

            return ['total_sales_with_commission' => $sell_details['total_sales_with_commission'],
                'total_commission' => $total_commission,
                'commission_percentage' => $commission_percentage,
            ];
        }
    }

    /**
     * Shows product stock expiry report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getStockExpiryReport(Request $request)
    {
        if (! auth()->user()->can('stock_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        //TODO:: Need to display reference number and edit expiry date button

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        if ($this->abreATelaNova($request)) {
            return $this->telaValidade($request, $business_id);
        }

        //Return the details in ajax call
        if ($request->ajax()) {
            $report = $this->consultaValidade($business_id, $request->only(self::FILTROS_VALIDADE));

            return Datatables::of($report)
                ->editColumn('product', function ($row) {
                    if ($row->product_type == 'variable') {
                        return $row->product.' - '.
                        $row->product_variation.' - '.$row->variation.' ('.$row->sub_sku.')';
                    } else {
                        return $row->product.' ('.$row->sku.')';
                    }
                })
                ->editColumn('mfg_date', function ($row) {
                    if (! empty($row->mfg_date)) {
                        return $this->productUtil->format_date($row->mfg_date);
                    } else {
                        return '--';
                    }
                })
                // ->editColumn('exp_date', function ($row) {
                //     if (!empty($row->exp_date)) {
                //         $carbon_exp = \Carbon::createFromFormat('Y-m-d', $row->exp_date);
                //         $carbon_now = \Carbon::now();
                //         if ($carbon_now->diffInDays($carbon_exp, false) >= 0) {
                //             return $this->productUtil->format_date($row->exp_date) . '<br><small>( <span class="time-to-now">' . $row->exp_date . '</span> )</small>';
                //         } else {
                //             return $this->productUtil->format_date($row->exp_date) . ' &nbsp; <span class="label label-danger no-print">' . __('report.expired') . '</span><span class="print_section">' . __('report.expired') . '</span><br><small>( <span class="time-from-now">' . $row->exp_date . '</span> )</small>';
                //         }
                //     } else {
                //         return '--';
                //     }
                // })
                ->editColumn('ref_no', function ($row) {
                    return '<button type="button" data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'show'], [$row->transaction_id])
                            .'" class="btn btn-link btn-modal" data-container=".view_modal"  >'.$row->ref_no.'</button>';
                })
                ->editColumn('stock_left', function ($row) {
                    return '<span data-is_quantity="true" class="display_currency stock_left" data-currency_symbol=false data-orig-value="'.$row->stock_left.'" data-unit="'.$row->unit.'" >'.$row->stock_left.'</span> '.$row->unit;
                })
                ->addColumn('edit', function ($row) {
                    $html = '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary stock_expiry_edit_btn" data-transaction_id="'.$row->transaction_id.'" data-purchase_line_id="'.$row->purchase_line_id.'"> <i class="fa fa-edit"></i> '.__('messages.edit').
                    '</button>';

                    if (! empty($row->exp_date)) {
                        $carbon_exp = \Carbon::createFromFormat('Y-m-d', $row->exp_date);
                        $carbon_now = \Carbon::now();
                        if ($carbon_now->diffInDays($carbon_exp, false) < 0) {
                            $html .= ' <button type="button" class="btn btn-warning btn-xs remove_from_stock_btn" data-href="'.action([\App\Http\Controllers\StockAdjustmentController::class, 'removeExpiredStock'], [$row->purchase_line_id]).'"> <i class="fa fa-trash"></i> '.__('lang_v1.remove_from_stock').
                            '</button>';
                        }
                    }

                    return $html;
                })
                ->rawColumns(['exp_date', 'ref_no', 'edit', 'stock_left'])
                ->make(true);
        }

        $categories = Category::forDropdown($business_id, 'product');
        $brands = Brands::forDropdown($business_id);
        $units = Unit::where('business_id', $business_id)
                            ->pluck('short_name', 'id');
        $business_locations = BusinessLocation::forDropdown($business_id, true);
        $view_stock_filter = [
            \Carbon::now()->subDay()->format('Y-m-d') => __('report.expired'),
            \Carbon::now()->addWeek()->format('Y-m-d') => __('report.expiring_in_1_week'),
            \Carbon::now()->addDays(15)->format('Y-m-d') => __('report.expiring_in_15_days'),
            \Carbon::now()->addMonth()->format('Y-m-d') => __('report.expiring_in_1_month'),
            \Carbon::now()->addMonths(3)->format('Y-m-d') => __('report.expiring_in_3_months'),
            \Carbon::now()->addMonths(6)->format('Y-m-d') => __('report.expiring_in_6_months'),
            \Carbon::now()->addYear()->format('Y-m-d') => __('report.expiring_in_1_year'),
        ];

        return view('report.stock_expiry_report')
                ->with(compact('categories', 'brands', 'units', 'business_locations', 'view_stock_filter'));
    }

    /** Filtros do relatório Validade de estoque — os mesmos nomes que o report.js manda. */
    private const FILTROS_VALIDADE = ['location_id', 'category_id', 'sub_category_id', 'brand_id', 'unit_id', 'exp_date_filter', 'only_mfg_products'];

    /**
     * Validade de estoque — a consulta do relatório (saldo por variação, validade e lote), usada pelo DataTable da
     * Blade e pela tela nova (playbook sistema/07). Corpo movido sem mudança de regra do ramo ajax().
     *
     * @param  array<string, mixed>  $filtros  FILTROS_VALIDADE
     */
    private function consultaValidade(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $query = PurchaseLine::leftjoin(
            'transactions as t',
            'purchase_lines.transaction_id',
            '=',
            't.id'
        )
                        ->leftjoin(
                            'products as p',
                            'purchase_lines.product_id',
                            '=',
                            'p.id'
                        )
                        ->leftjoin(
                            'variations as v',
                            'purchase_lines.variation_id',
                            '=',
                            'v.id'
                        )
                        ->leftjoin(
                            'product_variations as pv',
                            'v.product_variation_id',
                            '=',
                            'pv.id'
                        )
                        ->leftjoin('business_locations as l', 't.location_id', '=', 'l.id')
                        ->leftjoin('units as u', 'p.unit_id', '=', 'u.id')
                        ->where('t.business_id', $business_id)
                        //->whereNotNull('p.expiry_period')
                        //->whereNotNull('p.expiry_period_type')
                        //->whereNotNull('exp_date')
                        ->where('p.enable_stock', 1);
        // ->whereRaw('purchase_lines.quantity > purchase_lines.quantity_sold + quantity_adjusted + quantity_returned');

        $permitted_locations = auth()->user()->permitted_locations();

        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty(($filtros['location_id'] ?? null))) {
            $location_id = $filtros['location_id'];
            $query->where('t.location_id', $location_id)
                    //If filter by location then hide products not available in that location
                    ->join('product_locations as pl', 'pl.product_id', '=', 'p.id')
                    ->where(function ($q) use ($location_id) {
                        $q->where('pl.location_id', $location_id);
                    });
        }

        if (! empty(($filtros['category_id'] ?? null))) {
            $query->where('p.category_id', $filtros['category_id']);
        }
        if (! empty(($filtros['sub_category_id'] ?? null))) {
            $query->where('p.sub_category_id', $filtros['sub_category_id']);
        }
        if (! empty(($filtros['brand_id'] ?? null))) {
            $query->where('p.brand_id', $filtros['brand_id']);
        }
        if (! empty(($filtros['unit_id'] ?? null))) {
            $query->where('p.unit_id', $filtros['unit_id']);
        }
        if (! empty(($filtros['exp_date_filter'] ?? null))) {
            $query->whereDate('exp_date', '<=', $filtros['exp_date_filter']);
        }

        $only_mfg_products = ($filtros['only_mfg_products'] ?? 0);
        if (! empty($only_mfg_products)) {
            $query->where('t.type', 'production_purchase');
        }

        $report = $query->select(
            'p.name as product',
            'p.sku',
            'p.type as product_type',
            'v.name as variation',
            'v.sub_sku',
            'pv.name as product_variation',
            'l.name as location',
            'mfg_date',
            'exp_date',
            'u.short_name as unit',
            DB::raw('SUM(COALESCE(quantity, 0) - COALESCE(quantity_sold, 0) - COALESCE(quantity_adjusted, 0) - COALESCE(quantity_returned, 0)) as stock_left'),
            't.ref_no',
            't.id as transaction_id',
            'purchase_lines.id as purchase_line_id',
            'purchase_lines.lot_number'
        )
        ->having('stock_left', '>', 0)
        ->groupBy('purchase_lines.variation_id')
        ->groupBy('purchase_lines.exp_date')
        ->groupBy('purchase_lines.lot_number');

        return $report;
    }

    /**
     * Tela nova de Validade de estoque: as mesmas linhas da consulta acima, 25 por página na ordem do DataTable da
     * Blade (validade, crescente; desempate por variação e lote), e o rodapé da página como o da Blade (saldo somado
     * por unidade). Só leitura: o DataTable da Blade também não mostra as ações (a coluna "edit" está comentada no
     * report.js).
     */
    private function telaValidade(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filtros = $this->semProducaoSemModulo(array_filter($request->only(self::FILTROS_VALIDADE), fn ($v) => $v !== null && $v !== '' && $v !== '0'), $business_id);

        $consulta = $this->comBusca($this->consultaValidade($business_id, $filtros), $request, ['p.name', 'p.sku', 'v.sub_sku', 'purchase_lines.lot_number', 'l.name'])
            ->orderBy('exp_date', 'asc')->orderBy('purchase_lines.variation_id', 'asc')->orderBy('purchase_lines.lot_number', 'asc')->toBase();

        // "Hoje" no fuso do negócio: é ele que diz se o lote já venceu (o servidor pode estar em outro fuso).
        $fuso = (string) ($request->session()->get('business_timezone') ?: config('app.timezone'));
        $hoje = \Carbon\Carbon::now($fuso)->startOfDay();
        $diasParaVencer = fn ($exp): ?int => empty($exp) ? null
            : (int) round($hoje->diffInDays(\Carbon\Carbon::createFromFormat('Y-m-d', substr((string) $exp, 0, 10), $fuso)->startOfDay(), false));

        $linha = fn (\stdClass $r): array => [
            // Como a coluna da Blade: "produto (sku)", com a variação quando é produto variável.
            'produto' => $r->product_type == 'variable'
                ? $r->product.' - '.$r->product_variation.' - '.$r->variation.' ('.$r->sub_sku.')'
                : $r->product.' ('.$r->sku.')',
            'sku' => (string) $r->sku,
            'local' => (string) ($r->location ?? ''),
            'saldo' => (float) $r->stock_left,
            'unidade' => (string) ($r->unit ?? ''),
            'lote' => (string) ($r->lot_number ?? ''),
            'validade' => empty($r->exp_date) ? '' : (string) $this->productUtil->format_date($r->exp_date),
            'fabricacao' => empty($r->mfg_date) ? '--' : (string) $this->productUtil->format_date($r->mfg_date),
            // Dias até a validade: negativo = vencido há N dias, 0 = vence hoje. Sem validade = null.
            'dias_para_vencer' => $diasParaVencer($r->exp_date),
        ];

        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('validade-de-estoque', ['Produto', 'SKU', 'Loja', 'Saldo', 'Lote', 'Validade', 'Dias para vencer', 'Fabricação'],
                $consulta->get()->map($linha)->map(fn (array $l) => [$l['produto'], $l['sku'], $l['local'], $this->quantidadeComoNaTela($l['saldo'], $l['unidade']),
                    $l['lote'], $l['validade'], $l['dias_para_vencer'], $l['fabricacao'] === '--' ? '' : $l['fabricacao']]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        $porUnidade = [];
        foreach ($linhas->groupBy('unidade') as $unidade => $doGrupo) {
            $porUnidade[] = ['unidade' => (string) $unidade, 'saldo' => (float) $doGrupo->sum('saldo')];
        }

        $opcoes = fn ($lista) => collect($lista)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values();
        // As mesmas faixas do select "Ver estoque" da Blade (a data-limite é o valor).
        $faixas = [
            [\Carbon\Carbon::now()->subDay()->format('Y-m-d'), __('report.expired')],
            [\Carbon\Carbon::now()->addWeek()->format('Y-m-d'), __('report.expiring_in_1_week')],
            [\Carbon\Carbon::now()->addDays(15)->format('Y-m-d'), __('report.expiring_in_15_days')],
            [\Carbon\Carbon::now()->addMonth()->format('Y-m-d'), __('report.expiring_in_1_month')],
            [\Carbon\Carbon::now()->addMonths(3)->format('Y-m-d'), __('report.expiring_in_3_months')],
            [\Carbon\Carbon::now()->addMonths(6)->format('Y-m-d'), __('report.expiring_in_6_months')],
            [\Carbon\Carbon::now()->addYear()->format('Y-m-d'), __('report.expiring_in_1_year')],
        ];

        return Inertia::render('Relatorios/Validade/Index', [
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página.
            'rodape' => ['por_unidade' => $porUnidade],
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => [
                'location_id' => (string) ($filtros['location_id'] ?? ''),
                'category_id' => (string) ($filtros['category_id'] ?? ''),
                'brand_id' => (string) ($filtros['brand_id'] ?? ''),
                'unit_id' => (string) ($filtros['unit_id'] ?? ''),
                'exp_date_filter' => (string) ($filtros['exp_date_filter'] ?? ''),
                'sub_category_id' => (string) ($filtros['sub_category_id'] ?? ''),
                'only_mfg_products' => (string) ($filtros['only_mfg_products'] ?? ''),
                'q' => $this->buscaPedida($request),
            ],
            'subcategorias' => $this->subcategoriasDe($business_id, $filtros['category_id'] ?? null),
            'mostra_fabricacao' => $this->mostraFabricacao($business_id),
            'locais' => $opcoes(BusinessLocation::forDropdown($business_id, true)),
            'categorias' => $opcoes(Category::forDropdown($business_id, 'product')),
            'marcas' => $opcoes(Brands::forDropdown($business_id)),
            'unidades' => $opcoes(Unit::where('business_id', $business_id)->pluck('short_name', 'id')),
            'faixas' => collect($faixas)->map(fn ($f) => ['valor' => (string) $f[0], 'nome' => (string) $f[1]])->values(),
        ]);
    }

    /**
     * Shows product stock expiry report
     *
     * @return \Illuminate\Http\Response
     */
    public function getStockExpiryReportEditModal(Request $request, $purchase_line_id)
    {
        if (! auth()->user()->can('stock_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        //Return the details in ajax call
        if ($request->ajax()) {
            $purchase_line = PurchaseLine::join(
                'transactions as t',
                'purchase_lines.transaction_id',
                '=',
                't.id'
            )
                                ->join(
                                    'products as p',
                                    'purchase_lines.product_id',
                                    '=',
                                    'p.id'
                                )
                                ->where('purchase_lines.id', $purchase_line_id)
                                ->where('t.business_id', $business_id)
                                ->select(['purchase_lines.*', 'p.name', 't.ref_no'])
                                ->first();

            if (! empty($purchase_line)) {
                if (! empty($purchase_line->exp_date)) {
                    $purchase_line->exp_date = date('m/d/Y', strtotime($purchase_line->exp_date));
                }
            }

            return view('report.partials.stock_expiry_edit_modal')
                ->with(compact('purchase_line'));
        }
    }

    /**
     * Update product stock expiry report
     *
     * @return \Illuminate\Http\Response
     */
    public function updateStockExpiryReport(Request $request)
    {
        if (! auth()->user()->can('stock_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            //Return the details in ajax call
            if ($request->ajax()) {
                $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) $business_id, 'validade do lote', PurchaseLine::whereKey($request->input('purchase_line_id'))->value('transaction_id')); // UC-VLOJ-776
                if ($lojaAlheia !== null) {
                    return ['success' => 0, 'msg' => $lojaAlheia]; // @phpstan-ignore return.type (o mesmo formato das outras respostas desta ação)
                }
                DB::beginTransaction();

                $input = $request->only(['purchase_line_id', 'exp_date']);

                $purchase_line = PurchaseLine::join(
                    'transactions as t',
                    'purchase_lines.transaction_id',
                    '=',
                    't.id'
                )
                                    ->join(
                                        'products as p',
                                        'purchase_lines.product_id',
                                        '=',
                                        'p.id'
                                    )
                                    ->where('purchase_lines.id', $input['purchase_line_id'])
                                    ->where('t.business_id', $business_id)
                                    ->select(['purchase_lines.*', 'p.name', 't.ref_no'])
                                    ->first();

                if (! empty($purchase_line) && ! empty($input['exp_date'])) {
                    $purchase_line->exp_date = $this->productUtil->uf_date($input['exp_date']);
                    $purchase_line->save();
                }

                DB::commit();

                $output = ['success' => 1,
                    'msg' => __('lang_v1.updated_succesfully'),
                ];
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
     * Shows product stock expiry report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse
     */
    public function getCustomerGroup(Request $request)
    {
        if (! auth()->user()->can('contacts_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade.
        // React padrão ([W] 2026-12-17): a Blade só com `?classico=1`; o JSON do DataTable dela
        // (X-Requested-With sem X-Inertia) segue no ramo ajax() abaixo.
        if ($request->query('tela') === 'nova' || (! $request->has('classico') && (! $request->ajax() || $request->header('X-Inertia')))) {
            $filtros = [
                'customer_group_id' => (string) $request->query('customer_group_id', ''),
                'location_id' => (string) $request->query('location_id', ''),
                'start_date' => (string) $request->session()->get('financial_year.start', now()->startOfYear()->toDateString()),
                'end_date' => (string) $request->session()->get('financial_year.end', now()->endOfYear()->toDateString()),
            ];
            foreach (['start_date', 'end_date'] as $campo) {
                $iso = (string) $request->query($campo, '');
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso)) {
                    $filtros[$campo] = $iso;
                }
            }
            // toBase(): linhas como stdClass (SUM + CG.name não são atributos de Transaction).
            $linhas = $this->consultaGrupoDeClientes($business_id, $filtros)->toBase()->get()
                ->map(fn (\stdClass $r): array => ['grupo' => $r->name ?? null, 'total' => (float) ($r->total_sell ?? 0)])->values();
            // Participação de cada grupo na soma das linhas da tela (não pagina: é o total do período).
            $totalDoPeriodo = (float) $linhas->sum('total');
            $linhas = $linhas->map(fn (array $l) => $l + ['participacao' => $this->participacao($l['total'], $totalDoPeriodo)])->values();

            return Inertia::render('Relatorios/GruposClientes/Index', [
                'linhas' => $linhas,
                'total' => $totalDoPeriodo,
                'filtros' => $filtros,
                'grupos' => collect(CustomerGroup::forDropdown($business_id, false, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
                'locais' => collect(BusinessLocation::forDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
                'moeda' => [
                    'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                    'casas' => (int) $request->session()->get('business.currency_precision', 2),
                ],
            ]);
        }

        if ($request->ajax()) {
            $query = $this->consultaGrupoDeClientes($business_id, $request->only(['customer_group_id', 'location_id', 'start_date', 'end_date']));

            return Datatables::of($query)
                ->editColumn('total_sell', function ($row) {
                    return '<span class="display_currency" data-currency_symbol = true>'.$row->total_sell.'</span>';
                })
                ->rawColumns(['total_sell'])
                ->make(true);
        }

        $customer_group = CustomerGroup::forDropdown($business_id, false, true);
        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('report.customer_group')
            ->with(compact('customer_group', 'business_locations'));
    }

    /**
     * Vendas finais somadas por grupo de clientes — a consulta do relatório Grupos de clientes,
     * usada pelo DataTable da Blade e pela tela nova (playbook sistema/07).
     *
     * @param  array<string, mixed>  $filtros  customer_group_id, location_id, start_date, end_date
     */
    private function consultaGrupoDeClientes(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $query = Transaction::leftjoin('customer_groups AS CG', 'transactions.customer_group_id', '=', 'CG.id')
                    ->where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'sell')
                    ->where('transactions.status', 'final')
                    ->groupBy('transactions.customer_group_id')
                    ->select(DB::raw('SUM(final_total) as total_sell'), 'CG.name');

        if (! empty($filtros['customer_group_id'])) {
            $query->where('transactions.customer_group_id', $filtros['customer_group_id']);
        }

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! empty($filtros['location_id'])) {
            $query->where('transactions.location_id', $filtros['location_id']);
        }

        if (! empty($filtros['start_date']) && ! empty($filtros['end_date'])) {
            $query->whereBetween(DB::raw('date(transaction_date)'), [$filtros['start_date'], $filtros['end_date']]);
        }

        return $query;
    }

    /**
     * Shows product purchase report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getproductPurchaseReport(Request $request)
    {
        if (! auth()->user()->can('purchase_n_sell_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        if ($this->abreATelaNova($request)) {
            return $this->telaComprasPorProduto($request, $business_id);
        }

        if ($request->ajax()) {
            $query = $this->consultaComprasPorProduto($business_id, $request->only(self::FILTROS_COMPRAS_PRODUTO));
            $ve_custo = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve((int) $business_id);

            return Datatables::of($query)
                ->blacklist($ve_custo ? ['password'] : ['purchase_lines.purchase_price_inc_tax', 'unit_purchase_price', 'subtotal'])
                ->editColumn('product_name', function ($row) {
                    $product_name = $row->product_name;
                    if ($row->product_type == 'variable') {
                        $product_name .= ' - '.$row->product_variation.' - '.$row->variation_name;
                    }

                    return $product_name;
                })
                 ->editColumn('ref_no', function ($row) {
                     return '<a data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'show'], [$row->transaction_id])
                            .'" href="#" data-container=".view_modal" class="btn-modal">'.$row->ref_no.'</a>';
                 })
                 ->editColumn('purchase_qty', function ($row) {
                     return '<span data-is_quantity="true" class="display_currency purchase_qty" data-currency_symbol=false data-orig-value="'.(float) $row->purchase_qty.'" data-unit="'.$row->unit.'" >'.(float) $row->purchase_qty.'</span> '.$row->unit;
                 })
                 ->editColumn('quantity_adjusted', function ($row) {
                     return '<span data-is_quantity="true" class="display_currency quantity_adjusted" data-currency_symbol=false data-orig-value="'.(float) $row->quantity_adjusted.'" data-unit="'.$row->unit.'" >'.(float) $row->quantity_adjusted.'</span> '.$row->unit;
                 })
                 ->editColumn('subtotal', function ($row) use ($ve_custo) {
                     if (! $ve_custo) {
                         return '—';
                     }

                     return '<span class="row_subtotal"  
                     data-orig-value="'.$row->subtotal.'">'.
                     $this->transactionUtil->num_f($row->subtotal, true).'</span>';
                 })
                ->editColumn('transaction_date', '{{@format_date($transaction_date)}}')
                ->editColumn('unit_purchase_price', function ($row) use ($ve_custo) {
                    return ! $ve_custo ? '—' : $this->transactionUtil->num_f($row->unit_purchase_price, true);
                })
                ->editColumn('supplier', '@if(!empty($supplier_business_name)) {{$supplier_business_name}},<br>@endif {{$supplier}}')
                ->rawColumns(['ref_no', 'unit_purchase_price', 'subtotal', 'purchase_qty', 'quantity_adjusted', 'supplier'])
                ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown($business_id);
        $suppliers = Contact::suppliersDropdown($business_id);
        $brands = Brands::forDropdown($business_id);

        return view('report.product_purchase_report')
            ->with(compact('business_locations', 'suppliers', 'brands'));
    }

    /** Filtros do relatório Compras por produto — os mesmos nomes que o report.js manda. */
    private const FILTROS_COMPRAS_PRODUTO = ['variation_id', 'start_date', 'end_date', 'location_id', 'supplier_id', 'brand_id'];

    /**
     * Compras por produto — a consulta do relatório (uma linha por item de compra), usada pelo DataTable da
     * Blade e pela tela nova (playbook sistema/07). Corpo movido sem mudança de regra do ramo ajax().
     *
     * @param  array<string, mixed>  $filtros  FILTROS_COMPRAS_PRODUTO
     */
    private function consultaComprasPorProduto(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $variation_id = ($filtros['variation_id'] ?? null);
        $query = PurchaseLine::join(
            'transactions as t',
            'purchase_lines.transaction_id',
            '=',
            't.id'
                )
                ->join(
                    'variations as v',
                    'purchase_lines.variation_id',
                    '=',
                    'v.id'
                )
                ->join('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
                ->join('contacts as c', 't.contact_id', '=', 'c.id')
                ->join('products as p', 'pv.product_id', '=', 'p.id')
                ->leftjoin('units as u', 'p.unit_id', '=', 'u.id')
                ->where('t.business_id', $business_id)
                ->where('t.type', 'purchase')
                ->select(
                    'p.name as product_name',
                    'p.type as product_type',
                    'pv.name as product_variation',
                    'v.name as variation_name',
                    'v.sub_sku',
                    'c.name as supplier',
                    'c.supplier_business_name',
                    't.id as transaction_id',
                    't.ref_no',
                    't.transaction_date as transaction_date',
                    'purchase_lines.purchase_price_inc_tax as unit_purchase_price',
                    DB::raw('(purchase_lines.quantity - purchase_lines.quantity_returned) as purchase_qty'),
                    'purchase_lines.quantity_adjusted',
                    'u.short_name as unit',
                    DB::raw('((purchase_lines.quantity - purchase_lines.quantity_returned - purchase_lines.quantity_adjusted) * purchase_lines.purchase_price_inc_tax) as subtotal')
                )
                ->groupBy('purchase_lines.id');
        if (! empty($variation_id)) {
            $query->where('purchase_lines.variation_id', $variation_id);
        }
        $start_date = ($filtros['start_date'] ?? null);
        $end_date = ($filtros['end_date'] ?? null);
        if (! empty($start_date)) {
            $query->where(DB::raw('date(transaction_date)'), '>=', $start_date);
        }
        if (! empty($end_date)) {
            $query->where(DB::raw('date(transaction_date)'), '<=', $end_date);
        }

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        $location_id = ($filtros['location_id'] ?? null);
        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }

        $supplier_id = ($filtros['supplier_id'] ?? null);
        if (! empty($supplier_id)) {
            $query->where('t.contact_id', $supplier_id);
        }

        $brand_id = ($filtros['brand_id'] ?? null);
        if (! empty($brand_id)) {
            $query->where('p.brand_id', $brand_id);
        }

        return $query;
    }

    /**
     * Tela nova de Compras por produto: as mesmas linhas da consulta acima, 25 por página na ordem do DataTable
     * da Blade (ref. da compra, decrescente), e o rodapé da página como o da Blade (subtotal somado; quantidade
     * comprada e ajustada por unidade).
     */
    private function telaComprasPorProduto(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filtros = array_filter($request->only(self::FILTROS_COMPRAS_PRODUTO), fn ($v) => $v !== null && $v !== '');
        // Sem período = todas as compras, como a Blade (o campo de data dela nasce vazio).
        $filtros['start_date'] = $this->dataIsoOu((string) $request->query('start_date', ''), '');
        $filtros['end_date'] = $this->dataIsoOu((string) $request->query('end_date', ''), '');

        $ve_custo = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve($business_id);
        // A busca faz as vezes do campo "Buscar produto" da clássica.
        $consulta = $this->comBusca($this->consultaComprasPorProduto($business_id, $filtros), $request, ['p.name', 'v.sub_sku', 'c.name', 'c.supplier_business_name', 't.ref_no'])
            ->orderBy('t.ref_no', 'desc')->orderBy('purchase_lines.id', 'desc')->toBase();

        $linha = fn (\stdClass $r): array => [
            'produto' => $r->product_type == 'variable' ? $r->product_name.' - '.$r->product_variation.' - '.$r->variation_name : (string) $r->product_name,
            'sku' => (string) $r->sub_sku,
            'fornecedor' => trim((! empty($r->supplier_business_name) ? $r->supplier_business_name.', ' : '').$r->supplier),
            'compra' => (string) $r->ref_no,
            'compra_id' => (int) $r->transaction_id,
            'data' => (string) $this->productUtil->format_date($r->transaction_date),
            'quantidade' => (float) $r->purchase_qty,
            'ajustado' => (float) $r->quantity_adjusted,
            'preco_unitario' => $ve_custo ? (float) $r->unit_purchase_price : null,
            'subtotal' => $ve_custo ? (float) $r->subtotal : null,
            'unidade' => (string) ($r->unit ?? ''),
        ];

        // Exportar: as mesmas linhas, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('compras-por-produto',
                ['Produto', 'SKU', 'Fornecedor', 'Ref.', 'Data', 'Qtd.', 'Ajustado', 'Preço unit.', 'Subtotal'],
                $consulta->get()->map($linha)->map(fn (array $l) => [
                    $l['produto'], $l['sku'], $l['fornecedor'], $l['compra'], $l['data'], $this->quantidadeComoNaTela($l['quantidade'], $l['unidade']),
                    $this->quantidadeComoNaTela($l['ajustado'], $l['unidade']), ...array_map(fn (?float $v) => $v === null ? '' : $this->dinheiroComoNaTela($v, $request), [$l['preco_unitario'], $l['subtotal']]),
                ]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        $porUnidade = [];
        foreach ($linhas->groupBy('unidade') as $unidade => $doGrupo) {
            $porUnidade[] = ['unidade' => (string) $unidade, 'quantidade' => (float) $doGrupo->sum('quantidade'), 'ajustado' => (float) $doGrupo->sum('ajustado')];
        }

        return Inertia::render('Relatorios/ComprasProduto/Index', [
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página.
            'rodape' => ['subtotal' => $ve_custo ? (float) $linhas->sum('subtotal') : null, 'por_unidade' => $porUnidade],
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => [
                'supplier_id' => (string) ($filtros['supplier_id'] ?? ''),
                'location_id' => (string) ($filtros['location_id'] ?? ''),
                'brand_id' => (string) ($filtros['brand_id'] ?? ''),
                'start_date' => $filtros['start_date'],
                'end_date' => $filtros['end_date'],
                'q' => $this->buscaPedida($request),
            ],
            'fornecedores' => collect(Contact::suppliersDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'locais' => collect(BusinessLocation::forDropdown($business_id))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'marcas' => collect(Brands::forDropdown($business_id))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows product sell report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse
     */
    public function getproductSellReport(Request $request)
    {
        if (! auth()->user()->can('purchase_n_sell_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $custom_labels = json_decode(session('business.custom_labels'), true);

        $product_custom_field1 = !empty($custom_labels['product']['custom_field_1']) ? $custom_labels['product']['custom_field_1'] : '';
        $product_custom_field2 = !empty($custom_labels['product']['custom_field_2']) ? $custom_labels['product']['custom_field_2'] : '';

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        // React padrão: as cinco abas da clássica têm tela (2026-12-28); a clássica fica em `?classico=1`.
        if ($this->abreATelaNova($request)) {
            return $this->telaVendasPorProduto($request, $business_id, array_filter([1 => $product_custom_field1, 2 => $product_custom_field2]));
        }

        if ($request->ajax()) {
            $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);

            $query = $this->consultaVendasPorProduto($business_id, $request->only(self::FILTROS_VENDAS_PRODUTO));

            return Datatables::of($query)
                ->editColumn('product_name', function ($row) {
                    $product_name = $row->product_name;
                    if ($row->product_type == 'variable') {
                        $product_name .= ' - '.$row->product_variation.' - '.$row->variation_name;
                    }

                    return $product_name;
                })
                 ->editColumn('invoice_no', function ($row) {
                     return '<a data-href="'.action([\App\Http\Controllers\SellController::class, 'show'], [$row->transaction_id])
                            .'" href="#" data-container=".view_modal" class="btn-modal">'.$row->invoice_no.'</a>';
                 })
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->editColumn('unit_sale_price', function ($row) {
                    return '<span class="unit_sale_price" data-orig-value="'.$row->unit_sale_price.'">'.
                    $this->transactionUtil->num_f($row->unit_sale_price, true).'</span>';
                })
                ->editColumn('sell_qty', function ($row) {
                    //ignore child sell line of combo product
                    $class = is_null($row->parent_sell_line_id) ? 'sell_qty' : '';

                    return '<span class="'.$class.'"  data-orig-value="'.$row->sell_qty.'" 
                    data-unit="'.$row->unit.'" >'.
                    $this->transactionUtil->num_f($row->sell_qty, false, null, true).'</span> '.$row->unit;
                })
                 ->editColumn('subtotal', function ($row) {
                     //ignore child sell line of combo product
                     $class = is_null($row->parent_sell_line_id) ? 'row_subtotal' : '';

                     return '<span class="'.$class.'"  data-orig-value="'.$row->subtotal.'">'.
                    $this->transactionUtil->num_f($row->subtotal, true).'</span>';
                 })
                ->editColumn('unit_price', function ($row) {
                    return '<span class="unit_price" data-orig-value="'.$row->unit_price.'">'.
                    $this->transactionUtil->num_f($row->unit_price, true).'</span>';
                })
                ->editColumn('discount_amount', '
                    @if($discount_type == "percentage")
                        {{@num_format($discount_amount)}} %
                    @elseif($discount_type == "fixed")
                        {{@num_format($discount_amount)}}
                    @endif
                    ')
                ->editColumn('tax', function ($row) {
                    return $this->transactionUtil->num_f($row->item_tax, true)
                     .'<br>'.'<span data-orig-value="'.$row->item_tax.'" 
                     class="tax" data-unit="'.$row->tax.'"><small>('.$row->tax.')</small></span>';
                })
                ->addColumn('payment_methods', function ($row) use ($payment_types) {
                    $methods = array_unique($row->transaction->payment_lines->pluck('method')->toArray());
                    $count = count($methods);
                    $payment_method = '';
                    if ($count == 1) {
                        $payment_method = $payment_types[$methods[0]] ?? '';
                    } elseif ($count > 1) {
                        $payment_method = __('lang_v1.checkout_multi_pay');
                    }

                    $html = ! empty($payment_method) ? '<span class="payment-method" data-orig-value="'.$payment_method.'" data-status-name="'.$payment_method.'">'.$payment_method.'</span>' : '';

                    return $html;
                })
                ->editColumn('customer', '@if(!empty($supplier_business_name)) {{$supplier_business_name}},<br>@endif {{$customer}}')
                ->rawColumns(['invoice_no', 'unit_sale_price', 'subtotal', 'sell_qty', 'discount_amount', 'unit_price', 'tax', 'customer', 'payment_methods'])
                ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown($business_id);
        $customers = Contact::customersDropdown($business_id);
        $categories = Category::forDropdown($business_id, 'product');
        $brands = Brands::forDropdown($business_id);
        $customer_group = CustomerGroup::forDropdown($business_id, false, true);

        return view('report.product_sell_report')
            ->with(compact('business_locations', 'customers', 'categories', 'brands',
                'customer_group', 'product_custom_field1', 'product_custom_field2'));
    }

    private function soAsProprias(): \App\Services\Acesso\RelatoriosDeCadaUm
    {
        return app(\App\Services\Acesso\RelatoriosDeCadaUm::class);
    }

    /** Filtros do relatório Vendas por produto — os mesmos nomes que o report.js manda. */
    private const FILTROS_VENDAS_PRODUTO = ['variation_id', 'start_date', 'end_date', 'location_id', 'customer_id', 'customer_group_id', 'category_id', 'brand_id'];

    /**
     * Vendas por produto — a consulta do relatório (uma linha por item de venda finalizada), usada pelo DataTable
     * da Blade e pela tela nova (playbook sistema/07). Corpo movido sem mudança de regra do ramo ajax().
     *
     * @param  array<string, mixed>  $filtros  FILTROS_VENDAS_PRODUTO
     */
    private function consultaVendasPorProduto(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $variation_id = ($filtros['variation_id'] ?? null);
        $query = TransactionSellLine::join(
            'transactions as t',
            'transaction_sell_lines.transaction_id',
            '=',
            't.id'
        )
            ->join(
                'variations as v',
                'transaction_sell_lines.variation_id',
                '=',
                'v.id'
            )
            ->join('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
            ->join('contacts as c', 't.contact_id', '=', 'c.id')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->leftjoin('tax_rates', 'transaction_sell_lines.tax_id', '=', 'tax_rates.id')
            ->leftjoin('units as u', 'p.unit_id', '=', 'u.id')
            ->where('t.business_id', $business_id)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->with('transaction.payment_lines')
            ->select(
                'p.name as product_name',
                'p.type as product_type',
                'p.product_custom_field1 as product_custom_field1',
                'p.product_custom_field2 as product_custom_field2',
                'pv.name as product_variation',
                'v.name as variation_name',
                'v.sub_sku',
                'c.name as customer',
                'c.supplier_business_name',
                'c.contact_id',
                't.id as transaction_id',
                't.invoice_no',
                't.transaction_date as transaction_date',
                'transaction_sell_lines.unit_price_before_discount as unit_price',
                'transaction_sell_lines.unit_price_inc_tax as unit_sale_price',
                DB::raw('(transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) as sell_qty'),
                'transaction_sell_lines.line_discount_type as discount_type',
                'transaction_sell_lines.line_discount_amount as discount_amount',
                'transaction_sell_lines.item_tax',
                'tax_rates.name as tax',
                'u.short_name as unit',
                'transaction_sell_lines.parent_sell_line_id',
                DB::raw('((transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) * transaction_sell_lines.unit_price_inc_tax) as subtotal')
            )
            ->groupBy('transaction_sell_lines.id');

        if (! empty($variation_id)) {
            $query->where('transaction_sell_lines.variation_id', $variation_id);
        }
        $start_date = ($filtros['start_date'] ?? null);
        $end_date = ($filtros['end_date'] ?? null);
        if (! empty($start_date)) {
            $query->where('t.transaction_date', '>=', $start_date);
        }
        if (! empty($end_date)) {
            $query->where('t.transaction_date', '<=', $this->fimDoPeriodo((string) $end_date));
        }

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        $location_id = ($filtros['location_id'] ?? null);
        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }

        $customer_id = ($filtros['customer_id'] ?? null);
        if (! empty($customer_id)) {
            $query->where('t.contact_id', $customer_id);
        }

        $customer_group_id = ($filtros['customer_group_id'] ?? null);
        if (! empty($customer_group_id)) {
            $query->leftjoin('customer_groups AS CG', 'c.customer_group_id', '=', 'CG.id')
            ->where('CG.id', $customer_group_id);
        }

        $category_id = ($filtros['category_id'] ?? null);
        if (! empty($category_id)) {
            $query->where('p.category_id', $category_id);
        }

        $brand_id = ($filtros['brand_id'] ?? null);
        if (! empty($brand_id)) {
            $query->where('p.brand_id', $brand_id);
        }

        $query->tap($this->soAsProprias()->vendas($business_id, auth()->user(), 't'));

        return $query;
    }

    /**
     * Filtros das cinco leituras de Vendas por produto: os da consulta e os que a tela mostra e leva de uma aba para
     * a outra. Sem período = todas as vendas, como a Blade (o campo de data dela nasce vazio). Com período, o report.js
     * manda "YYYY-MM-DD HH:mm"; sem horário escolhido vale o padrão dele, 00:00 a 23:59.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function filtrosDaTelaVendasPorProduto(Request $request): array
    {
        $filtros = array_filter($request->only(self::FILTROS_VENDAS_PRODUTO), fn ($v) => $v !== null && $v !== '');
        $hora = fn (string $campo, string $padrao): string => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $request->query($campo, '')) ? (string) $request->query($campo) : $padrao;
        $inicio = $this->dataIsoOu((string) $request->query('start_date', ''), '');
        $fim = $this->dataIsoOu((string) $request->query('end_date', ''), '');
        $das = $hora('start_time', '00:00');
        $ate = $hora('end_time', '23:59');
        $filtros['start_date'] = $inicio === '' ? '' : $inicio.' '.$das;
        $filtros['end_date'] = $fim === '' ? '' : $fim.' '.$ate;

        $naTela = ['start_date' => $inicio, 'end_date' => $fim, 'start_time' => $das, 'end_time' => $ate, 'q' => $this->buscaPedida($request)];
        foreach (['customer_id', 'customer_group_id', 'location_id', 'category_id', 'brand_id'] as $campo) {
            $naTela[$campo] = (string) ($filtros[$campo] ?? '');
        }

        return [$filtros, $naTela];
    }

    /**
     * Tela nova de Vendas por produto: as mesmas linhas da consulta acima, 25 por página na ordem do DataTable
     * da Blade (nº da venda, decrescente), e o rodapé da página como o da Blade: subtotal e quantidade só das
     * linhas que não são filhas de combo; imposto (item_tax) somado por taxa em todas as linhas.
     *
     * @param  array<int, string>  $campos  rótulo dos campos personalizados 1 e 2 do produto que a empresa nomeou (os outros não aparecem, como na Blade)
     */
    private function telaVendasPorProduto(Request $request, int $business_id, array $campos = []): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$filtros, $naTela] = $this->filtrosDaTelaVendasPorProduto($request);

        $busca = ['p.name', 'v.sub_sku', 'c.name', 'c.supplier_business_name', 'c.contact_id', 't.invoice_no'];
        foreach (array_keys($campos) as $n) {
            $busca[] = 'p.product_custom_field'.$n;
        }
        $consulta = $this->comBusca($this->consultaVendasPorProduto($business_id, $filtros), $request, $busca)
            ->orderBy('t.invoice_no', 'desc')->orderBy('transaction_sell_lines.id', 'desc')->toBase();

        // Forma de pagamento como a coluna da Blade: uma forma = o nome dela; mais de uma = "pagamento múltiplo".
        $tipos = $this->transactionUtil->payment_types(null, true, $business_id);
        $data = 'H:i';
        if ($request->session()->get('business.time_format') != 24) {
            $data = 'h:i A';
        }
        $data = (string) $request->session()->get('business.date_format', config('constants.default_date_format', 'd/m/Y')).' '.$data;

        $montar = function (iterable $itens) use ($tipos, $data, $campos) {
            $formas = collect($itens)->pluck('transaction_id')->unique()->chunk(1000)
                ->flatMap(fn ($ids) => DB::table('transaction_payments')->whereIn('transaction_id', $ids->all())->get(['transaction_id', 'method']))
                ->groupBy('transaction_id')->map(fn ($p) => $p->pluck('method')->unique()->values());

            return collect($itens)->map(fn (\stdClass $r): array => [
                'produto' => $r->product_type == 'variable' ? $r->product_name.' - '.$r->product_variation.' - '.$r->variation_name : (string) $r->product_name,
                'sku' => (string) $r->sub_sku,
                'cliente' => trim((! empty($r->supplier_business_name) ? $r->supplier_business_name.', ' : '').$r->customer),
                'contato' => (string) $r->contact_id,
                'venda' => (string) $r->invoice_no,
                'venda_id' => (int) $r->transaction_id,
                'campos' => array_map(fn (int $n) => (string) $r->{'product_custom_field'.$n}, array_keys($campos)),
                // Mesma conta do @format_datetime da Blade.
                'data' => \Carbon\Carbon::createFromTimestamp(strtotime((string) $r->transaction_date))->format($data),
                'quantidade' => (float) $r->sell_qty,
                'unidade' => (string) ($r->unit ?? ''),
                'preco_unitario' => (float) $r->unit_price,
                'desconto_tipo' => (string) ($r->discount_type ?? ''),
                'desconto' => (float) $r->discount_amount,
                'imposto' => (float) $r->item_tax,
                'imposto_nome' => (string) ($r->tax ?? ''),
                'preco_com_imposto' => (float) $r->unit_sale_price,
                'subtotal' => (float) $r->subtotal,
                'pagamento' => $formas->get($r->transaction_id, collect())->count() > 1 ? (string) __('lang_v1.checkout_multi_pay') : (string) ($tipos[$formas->get($r->transaction_id, collect())->first()] ?? ''),
                // Linha filha de combo: aparece, mas fica fora do rodapé de quantidade e subtotal (como na Blade).
                'combo_filho' => ! is_null($r->parent_sell_line_id),
            ])->values();
        };

        // Exportar: as mesmas linhas, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            $dinheiro = fn (float $v) => $this->dinheiroComoNaTela($v, $request);

            return $this->csvDoRelatorio('vendas-por-produto',
                ['Produto', 'SKU', ...array_values($campos), 'Cliente', 'Código do cliente', 'Venda', 'Data', 'Qtd.', 'Preço unit.', 'Desconto', 'Imposto', 'Nome do imposto', 'Preço c/ imposto', 'Subtotal', 'Pagamento'],
                $montar($consulta->get())->map(fn (array $l) => [
                    $l['produto'], $l['sku'], ...$l['campos'], $l['cliente'], $l['contato'], $l['venda'], $l['data'], $this->quantidadeComoNaTela($l['quantidade'], $l['unidade']), $dinheiro($l['preco_unitario']),
                    match ($l['desconto_tipo']) { 'percentage' => $this->quantidadeComoNaTela($l['desconto'], '%'), 'fixed' => $this->quantidadeComoNaTela($l['desconto']), default => '' },
                    $dinheiro($l['imposto']), $l['imposto_nome'], $dinheiro($l['preco_com_imposto']), $dinheiro($l['subtotal']), $l['pagamento'],
                ]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = $montar($pagina->items());

        $principais = $linhas->where('combo_filho', false);
        $porUnidade = [];
        foreach ($principais->groupBy('unidade') as $unidade => $doGrupo) {
            $porUnidade[] = ['unidade' => (string) $unidade, 'quantidade' => (float) $doGrupo->sum('quantidade')];
        }
        $porImposto = [];
        foreach ($linhas->where('imposto', '!=', 0)->groupBy('imposto_nome') as $nome => $doGrupo) {
            $porImposto[] = ['imposto' => (string) $nome, 'valor' => (float) $doGrupo->sum('imposto')];
        }

        return Inertia::render('Relatorios/VendasProduto/Index', [
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página.
            'rodape' => ['subtotal' => (float) $principais->sum('subtotal'), 'por_unidade' => $porUnidade, 'por_imposto' => $porImposto],
            'campos' => array_values($campos),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $naTela,
            ...$this->opcoesVendasPorProduto($business_id),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows product purchase report with purchase details
     *
     * @return \Inertia\Response|\Illuminate\Http\JsonResponse|null
     */
    public function getproductSellReportWithPurchase(Request $request)
    {
        if (! auth()->user()->can('purchase_n_sell_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        if ($this->abreATelaNova($request)) {
            return $this->telaVendasComCompra($request, $business_id);
        }

        if ($request->ajax()) {
            $query = $this->consultaVendasComCompra($business_id, $request->only(self::FILTROS_VENDAS_PRODUTO));

            return Datatables::of($query)
                ->editColumn('product_name', function ($row) {
                    $product_name = $row->product_name;
                    if ($row->product_type == 'variable') {
                        $product_name .= ' - '.$row->product_variation.' - '.$row->variation_name;
                    }

                    return $product_name;
                })
                 ->editColumn('invoice_no', function ($row) {
                     return '<a data-href="'.action([\App\Http\Controllers\SellController::class, 'show'], [$row->transaction_id])
                            .'" href="#" data-container=".view_modal" class="btn-modal">'.$row->invoice_no.'</a>';
                 })
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->editColumn('unit_sale_price', function ($row) {
                    return '<span class="display_currency" data-currency_symbol = true>'.$row->unit_sale_price.'</span>';
                })
                ->editColumn('purchase_quantity', function ($row) {
                    return '<span data-is_quantity="true" class="display_currency purchase_quantity" data-currency_symbol=false data-orig-value="'.(float) $row->purchase_quantity.'" data-unit="'.$row->unit.'" >'.(float) $row->purchase_quantity.'</span> '.$row->unit;
                })
                ->editColumn('ref_no', '
                    @if($purchase_type == "opening_stock")
                        <i><small class="help-block">(@lang("lang_v1.opening_stock"))</small></i>
                    @else
                        {{$ref_no}}
                    @endif
                    ')
                ->editColumn('customer', '@if(!empty($supplier_business_name)) {{$supplier_business_name}},<br>@endif {{$customer}}')
                ->rawColumns(['invoice_no', 'purchase_quantity', 'ref_no', 'customer'])
                ->make(true);
        }

        // Este endpoint nunca teve Blade própria (é o DataTable de uma aba de product_sell_report): fora do ajax ele
        // sempre devolveu nada. O return explícito só deixa isso declarado — mesmo comportamento de antes.
        return null;
    }

    /**
     * Vendas por produto, aba "Detalhado com compra" — a consulta (uma linha por vínculo item de venda × item de
     * compra que o abasteceu), usada pelo DataTable da Blade e pela tela nova (playbook sistema/07). Corpo movido
     * sem mudança de regra do ramo ajax().
     *
     * @param  array<string, mixed>  $filtros  FILTROS_VENDAS_PRODUTO (a Blade manda os mesmos nos dois DataTables)
     */
    private function consultaVendasComCompra(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $variation_id = ($filtros['variation_id'] ?? null);
        $query = TransactionSellLine::join(
            'transactions as t',
            'transaction_sell_lines.transaction_id',
            '=',
            't.id'
        )
            ->join(
                'transaction_sell_lines_purchase_lines as tspl',
                'transaction_sell_lines.id',
                '=',
                'tspl.sell_line_id'
            )
            ->join(
                'purchase_lines as pl',
                'tspl.purchase_line_id',
                '=',
                'pl.id'
            )
            ->join(
                'transactions as purchase',
                'pl.transaction_id',
                '=',
                'purchase.id'
            )
            ->leftjoin('contacts as supplier', 'purchase.contact_id', '=', 'supplier.id')
            ->join(
                'variations as v',
                'transaction_sell_lines.variation_id',
                '=',
                'v.id'
            )
            ->join('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
            ->leftjoin('contacts as c', 't.contact_id', '=', 'c.id')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->leftjoin('units as u', 'p.unit_id', '=', 'u.id')
            ->where('t.business_id', $business_id)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->select(
                'p.name as product_name',
                'p.type as product_type',
                'pv.name as product_variation',
                'v.name as variation_name',
                'v.sub_sku',
                'c.name as customer',
                'c.supplier_business_name',
                't.id as transaction_id',
                't.invoice_no',
                't.transaction_date as transaction_date',
                'tspl.quantity as purchase_quantity',
                'u.short_name as unit',
                'supplier.name as supplier_name',
                'purchase.ref_no as ref_no',
                'purchase.type as purchase_type',
                'pl.lot_number'
            );

        if (! empty($variation_id)) {
            $query->where('transaction_sell_lines.variation_id', $variation_id);
        }
        $start_date = ($filtros['start_date'] ?? null);
        $end_date = ($filtros['end_date'] ?? null);
        if (! empty($start_date)) {
            $query->where('t.transaction_date', '>=', $start_date);
        }
        if (! empty($end_date)) {
            $query->where('t.transaction_date', '<=', $this->fimDoPeriodo((string) $end_date));
        }

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        $location_id = ($filtros['location_id'] ?? null);
        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }

        $customer_id = ($filtros['customer_id'] ?? null);
        if (! empty($customer_id)) {
            $query->where('t.contact_id', $customer_id);
        }
        $customer_group_id = ($filtros['customer_group_id'] ?? null);
        if (! empty($customer_group_id)) {
            $query->leftjoin('customer_groups AS CG', 'c.customer_group_id', '=', 'CG.id')
            ->where('CG.id', $customer_group_id);
        }

        $category_id = ($filtros['category_id'] ?? null);
        if (! empty($category_id)) {
            $query->where('p.category_id', $category_id);
        }

        $brand_id = ($filtros['brand_id'] ?? null);
        if (! empty($brand_id)) {
            $query->where('p.brand_id', $brand_id);
        }

        $query->tap($this->soAsProprias()->vendas($business_id, auth()->user(), 't'));

        return $query;
    }

    /**
     * Opções dos filtros das telas de Vendas por produto (as mesmas listas da Blade).
     *
     * @return array<string, bool|\Illuminate\Support\Collection<int, array{id: int, nome: string}>>
     */
    private function opcoesVendasPorProduto(int $business_id): array
    {
        $opcoes = fn ($lista) => collect($lista)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values();

        return [
            'clientes' => $opcoes(Contact::customersDropdown($business_id, false)),
            'grupos' => $opcoes(CustomerGroup::forDropdown($business_id, false, true)),
            'locais' => $opcoes(BusinessLocation::forDropdown($business_id)),
            'categorias' => $opcoes(Category::forDropdown($business_id, 'product')),
            'marcas' => $opcoes(Brands::forDropdown($business_id)),
            'so_as_proprias' => $this->soAsProprias()->limita($business_id, auth()->user()),
        ];
    }

    /**
     * Tela nova de Vendas por produto, aba "Detalhado com compra": as mesmas linhas da consulta acima, 25 por página
     * na ordem do DataTable da Blade (data da venda, decrescente). A Blade não tem rodapé nesta aba.
     */
    private function telaVendasComCompra(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$filtros, $naTela] = $this->filtrosDaTelaVendasPorProduto($request);

        $consulta = $this->comBusca($this->consultaVendasComCompra($business_id, $filtros), $request, ['p.name', 'v.sub_sku', 'c.name', 'c.supplier_business_name', 't.invoice_no', 'purchase.ref_no', 'pl.lot_number', 'supplier.name'])
            ->orderBy('t.transaction_date', 'desc')->orderBy('transaction_sell_lines.id', 'desc')->orderBy('tspl.id', 'desc')->toBase();

        $data = $request->session()->get('business.time_format') == 24 ? 'H:i' : 'h:i A';
        $data = (string) $request->session()->get('business.date_format', config('constants.default_date_format', 'd/m/Y')).' '.$data;

        $linha = fn (\stdClass $r): array => [
            'produto' => $r->product_type == 'variable' ? $r->product_name.' - '.$r->product_variation.' - '.$r->variation_name : (string) $r->product_name,
            'sku' => (string) $r->sub_sku,
            'cliente' => trim((! empty($r->supplier_business_name) ? $r->supplier_business_name.', ' : '').$r->customer),
            'venda' => (string) $r->invoice_no,
            'venda_id' => (int) $r->transaction_id,
            // Mesma conta do @format_datetime da Blade.
            'data' => \Carbon\Carbon::createFromTimestamp(strtotime((string) $r->transaction_date))->format($data),
            // Estoque inicial não tem ref. de compra: a Blade escreve "Estoque inicial" no lugar.
            'compra' => $r->purchase_type == 'opening_stock' ? (string) __('lang_v1.opening_stock') : (string) $r->ref_no,
            'estoque_inicial' => $r->purchase_type == 'opening_stock',
            'lote' => (string) ($r->lot_number ?? ''),
            'fornecedor' => (string) ($r->supplier_name ?? ''),
            'quantidade' => (float) $r->purchase_quantity,
            'unidade' => (string) ($r->unit ?? ''),
        ];
        // A coluna de lote só aparece com lote ligado no negócio, como na Blade.
        $lote = (bool) $request->session()->get('business.enable_lot_number');

        // Exportar: as mesmas linhas, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('vendas-por-produto-com-compra',
                ['Produto', 'SKU', 'Cliente', 'Venda', 'Data', 'Compra', ...($lote ? ['Lote'] : []), 'Fornecedor', 'Qtd.'],
                $consulta->get()->map($linha)->map(fn (array $l) => [
                    $l['produto'], $l['sku'], $l['cliente'], $l['venda'], $l['data'], $l['compra'], ...($lote ? [$l['lote']] : []), $l['fornecedor'], $this->quantidadeComoNaTela($l['quantidade'], $l['unidade']),
                ]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        return Inertia::render('Relatorios/VendasComCompra/Index', [
            'linhas' => $linhas,
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $naTela,
            'mostra_lote' => $lote,
            ...$this->opcoesVendasPorProduto($business_id),
        ]);
    }

    /**
     * Shows product lot report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getLotReport(Request $request)
    {
        if (! auth()->user()->can('stock_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        if ($this->abreATelaNova($request)) {
            return $this->telaLotes($request, $business_id);
        }

        //Return the details in ajax call
        if ($request->ajax()) {
            $products = $this->consultaLotes($business_id, $request->only(self::FILTROS_LOTES));

            return Datatables::of($products)
                ->editColumn('stock', function ($row) {
                    $stock = $row->stock ? $row->stock : 0;

                    return '<span data-is_quantity="true" class="display_currency total_stock" data-currency_symbol=false data-orig-value="'.(float) $stock.'" data-unit="'.$row->unit.'" >'.(float) $stock.'</span> '.$row->unit;
                })
                ->editColumn('product', function ($row) {
                    if ($row->variation_name != 'DUMMY') {
                        return $row->product.' ('.$row->variation_name.')';
                    } else {
                        return $row->product;
                    }
                })
                ->editColumn('total_sold', function ($row) {
                    if ($row->total_sold) {
                        return '<span data-is_quantity="true" class="display_currency total_sold" data-currency_symbol=false data-orig-value="'.(float) $row->total_sold.'" data-unit="'.$row->unit.'" >'.(float) $row->total_sold.'</span> '.$row->unit;
                    } else {
                        return '0'.' '.$row->unit;
                    }
                })
                ->editColumn('total_adjusted', function ($row) {
                    if ($row->total_adjusted) {
                        return '<span data-is_quantity="true" class="display_currency total_adjusted" data-currency_symbol=false data-orig-value="'.(float) $row->total_adjusted.'" data-unit="'.$row->unit.'" >'.(float) $row->total_adjusted.'</span> '.$row->unit;
                    } else {
                        return '0'.' '.$row->unit;
                    }
                })
                ->editColumn('exp_date', function ($row) {
                    if (! empty($row->exp_date)) {
                        $carbon_exp = \Carbon::createFromFormat('Y-m-d', $row->exp_date);
                        $carbon_now = \Carbon::now();
                        if ($carbon_now->diffInDays($carbon_exp, false) >= 0) {
                            return $this->productUtil->format_date($row->exp_date).'<br><small>( <span class="time-to-now">'.$row->exp_date.'</span> )</small>';
                        } else {
                            return $this->productUtil->format_date($row->exp_date).' &nbsp; <span class="label label-danger no-print">'.__('report.expired').'</span><span class="print_section">'.__('report.expired').'</span><br><small>( <span class="time-from-now">'.$row->exp_date.'</span> )</small>';
                        }
                    } else {
                        return '--';
                    }
                })
                ->removeColumn('unit')
                ->removeColumn('id')
                ->removeColumn('variation_name')
                ->rawColumns(['exp_date', 'stock', 'total_sold', 'total_adjusted'])
                ->make(true);
        }

        $categories = Category::forDropdown($business_id, 'product');
        $brands = Brands::forDropdown($business_id);
        $units = Unit::where('business_id', $business_id)
                            ->pluck('short_name', 'id');
        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('report.lot_report')
            ->with(compact('categories', 'brands', 'units', 'business_locations'));
    }

    /** Filtros do relatório de Lotes — os mesmos nomes que o report.js manda. */
    private const FILTROS_LOTES = \App\Services\Estoque\ConsultaDeLotes::FILTROS;

    /**
     * Lotes — a consulta do relatório (estoque, vendido e ajustado por lote), usada pelo DataTable da Blade e
     * pela tela nova (playbook sistema/07). Mora em ConsultaDeLotes desde o UC-PIDX-49: o painel do produto
     * lê os lotes pela mesma conta.
     *
     * @param  array<string, mixed>  $filtros  FILTROS_LOTES
     */
    private function consultaLotes(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        return app(\App\Services\Estoque\ConsultaDeLotes::class)->consulta($business_id, $filtros);
    }

    /**
     * Tela nova de Lotes: as mesmas linhas da consulta acima, 25 por página na ordem do DataTable da Blade
     * (SKU, crescente), e o rodapé por unidade somando só a página, como o __sum_stock da Blade.
     */
    private function telaLotes(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filtros = $this->semProducaoSemModulo(array_filter($request->only(self::FILTROS_LOTES), fn ($v) => $v !== null && $v !== '' && $v !== '0'), $business_id);

        // A linha agrupa variação × número do lote; o rastreio do rolo (US-COM-025) é por linha da compra.
        // Os ids vão juntos: o mesmo número pode vir em mais de uma compra. Só a tela nova lê esta coluna.
        $consulta = $this->comBusca($this->consultaLotes($business_id, $filtros), $request, ['products.name', 'v.sub_sku', 'pl.lot_number'])
            ->addSelect(DB::raw('GROUP_CONCAT(DISTINCT pl.id ORDER BY pl.id) as lote_ids'))
            ->orderBy('sub_sku', 'asc')->orderBy('pl.lot_number', 'asc')->toBase();

        $linha = fn (\stdClass $r): array => [
            'lote_ids' => array_map('intval', array_filter(explode(',', (string) $r->lote_ids))),
            'sku' => (string) $r->sub_sku,
            'produto' => $r->variation_name != 'DUMMY' ? $r->product.' ('.$r->variation_name.')' : (string) $r->product,
            'lote' => (string) $r->lot_number,
            'validade' => ! empty($r->exp_date) ? (string) $this->productUtil->format_date($r->exp_date) : '',
            'vencido' => ! empty($r->exp_date) && \Carbon::now()->diffInDays(\Carbon::createFromFormat('Y-m-d', $r->exp_date), false) < 0,
            'estoque' => (float) ($r->stock ?: 0),
            'vendido' => (float) $r->total_sold,
            'ajustado' => (float) $r->total_adjusted,
            'unidade' => (string) ($r->unit ?? ''),
        ];

        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('lotes', ['SKU', 'Produto', 'Lote', 'Validade', 'Estoque', 'Vendido', 'Ajustado'],
                $consulta->get()->map($linha)->map(fn (array $l) => [$l['sku'], $l['produto'], $l['lote'], $l['validade'],
                    ...array_map(fn (string $c) => $this->quantidadeComoNaTela($l[$c], $l['unidade']), ['estoque', 'vendido', 'ajustado'])]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        // Rodapé como o __sum_stock da Blade: cada quantidade somada por unidade, só nas linhas desta página.
        $rodape = [];
        foreach ($linhas->groupBy('unidade') as $unidade => $doGrupo) {
            $rodape[] = ['unidade' => (string) $unidade, 'estoque' => (float) $doGrupo->sum('estoque'), 'vendido' => (float) $doGrupo->sum('vendido'), 'ajustado' => (float) $doGrupo->sum('ajustado')];
        }

        // O botão Rastrear só aparece para quem o JSON aceita (LoteRastreioController): vê compras e tem o
        // Producao no pacote. A rota vem do módulo; sem ele carregado, nada de botão.
        $usuario = $request->user();
        $podeRastrear = \Illuminate\Support\Facades\Route::has('producao.lotes.rastreio')
            && $usuario->can('purchase.view')
            && ($usuario->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'producao_module'));

        return Inertia::render('Relatorios/Lotes/Index', [
            'linhas' => $linhas,
            'rodape' => $rodape,
            'podeRastrear' => $podeRastrear,
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => [
                'location_id' => (string) ($filtros['location_id'] ?? ''),
                'category_id' => (string) ($filtros['category_id'] ?? ''),
                'brand_id' => (string) ($filtros['brand_id'] ?? ''),
                'unit_id' => (string) ($filtros['unit_id'] ?? ''),
                'product_id' => (string) ($filtros['product_id'] ?? ''),
                'sub_category_id' => (string) ($filtros['sub_category_id'] ?? ''),
                'only_mfg_products' => (string) ($filtros['only_mfg_products'] ?? ''),
                'q' => $this->buscaPedida($request),
            ],
            'subcategorias' => $this->subcategoriasDe($business_id, $filtros['category_id'] ?? null),
            'mostra_fabricacao' => $this->mostraFabricacao($business_id),
            // UC-RLT-07: o nome do produto filtrado, para a etiqueta "Produto: …". Só da empresa do usuário.
            'produto' => ! empty($filtros['product_id'] ?? null)
                ? Product::where('business_id', $business_id)->where('id', (int) $filtros['product_id'])->value('name')
                : null,
            'locais' => collect(BusinessLocation::forDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'categorias' => collect(Category::forDropdown($business_id, 'product'))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'marcas' => collect(Brands::forDropdown($business_id))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'unidades' => Unit::where('business_id', $business_id)->pluck('short_name', 'id')
                ->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
        ]);
    }

    /**
     * Shows purchase payment report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function purchasePaymentReport(Request $request)
    {
        if (! auth()->user()->can('purchase_n_sell_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        if ($this->abreATelaNova($request)) {
            return $this->telaPagamentosDeCompra($request, $business_id);
        }

        if ($request->ajax()) {
            $query = $this->consultaPagamentosDeCompra($business_id, $request->only(self::FILTROS_PAGAMENTOS_COMPRA));

            $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);

            return Datatables::of($query)
                 ->editColumn('ref_no', function ($row) {
                     if (! empty($row->ref_no)) {
                         return '<a data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'show'], [$row->transaction_id])
                            .'" href="#" data-container=".view_modal" class="btn-modal">'.$row->ref_no.'</a>';
                     } else {
                         return '';
                     }
                 })
                ->editColumn('paid_on', '{{@format_datetime($paid_on)}}')
                ->editColumn('method', function ($row) use ($payment_types) {
                    $method = ! empty($payment_types[$row->method]) ? $payment_types[$row->method] : '';
                    if ($row->method == 'cheque') {
                        $method .= '<br>('.__('lang_v1.cheque_no').': '.$row->cheque_number.')';
                    } elseif ($row->method == 'card') {
                        $method .= '<br>('.__('lang_v1.card_transaction_no').': '.$row->card_transaction_number.')';
                    } elseif ($row->method == 'bank_transfer') {
                        $method .= '<br>('.__('lang_v1.bank_account_no').': '.$row->bank_account_number.')';
                    } elseif ($row->method == 'custom_pay_1') {
                        $method .= '<br>('.__('lang_v1.transaction_no').': '.$row->transaction_no.')';
                    } elseif ($row->method == 'custom_pay_2') {
                        $method .= '<br>('.__('lang_v1.transaction_no').': '.$row->transaction_no.')';
                    } elseif ($row->method == 'custom_pay_3') {
                        $method .= '<br>('.__('lang_v1.transaction_no').': '.$row->transaction_no.')';
                    }

                    return $method;
                })
                ->editColumn('amount', function ($row) {
                    return '<span class="paid-amount" data-orig-value="'.$row->amount.'">'.
                    $this->transactionUtil->num_f($row->amount, true).'</span>';
                })
                ->addColumn('action', '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary view_payment" data-href="{{ action([\App\Http\Controllers\TransactionPaymentController::class, \'viewPayment\'], [$DT_RowId]) }}">@lang("messages.view")
                    </button> @if(!empty($document))<a href="{{asset("/uploads/documents/" . $document)}}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-accent" download=""><i class="fa fa-download"></i> @lang("purchase.download_document")</a>@endif')
                ->rawColumns(['ref_no', 'amount', 'method', 'action', 'supplier'])
                ->make(true);
        }
        $business_locations = BusinessLocation::forDropdown($business_id);
        $suppliers = Contact::suppliersDropdown($business_id, false);

        return view('report.purchase_payment_report')
            ->with(compact('business_locations', 'suppliers'));
    }

    /** Filtros do relatório Pagamentos de compra — os mesmos nomes que o report.js manda. */
    private const FILTROS_PAGAMENTOS_COMPRA = ['supplier_id', 'location_id', 'start_date', 'end_date'];

    /**
     * Pagamentos de compra — a consulta do relatório, usada pelo DataTable da Blade e pela tela nova
     * (playbook sistema/07). Corpo movido sem mudança de regra do ramo ajax() de purchasePaymentReport.
     *
     * @param  array<string, mixed>  $filtros  FILTROS_PAGAMENTOS_COMPRA
     */
    private function consultaPagamentosDeCompra(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $supplier_id = (int) ($filtros['supplier_id'] ?? 0); // vai cru no SQL: só inteiro
        $contact_filter1 = ! empty($supplier_id) ? "AND t.contact_id=$supplier_id" : '';
        $contact_filter2 = ! empty($supplier_id) ? "AND transactions.contact_id=$supplier_id" : '';

        $location_id = ($filtros['location_id'] ?? null);

        $parent_payment_query_part = empty($location_id) ? 'AND transaction_payments.parent_id IS NULL' : '';

        $query = TransactionPayment::leftjoin('transactions as t', function ($join) use ($business_id) {
            $join->on('transaction_payments.transaction_id', '=', 't.id')
                ->where('t.business_id', $business_id)
                ->whereIn('t.type', ['purchase', 'opening_balance']);
        })
            ->where('transaction_payments.business_id', $business_id)
            ->where(function ($q) use ($business_id, $contact_filter1, $contact_filter2, $parent_payment_query_part) {
                $q->whereRaw("(transaction_payments.transaction_id IS NOT NULL AND t.type IN ('purchase', 'opening_balance')  $parent_payment_query_part $contact_filter1)")
                    ->orWhereRaw("EXISTS(SELECT * FROM transaction_payments as tp JOIN transactions ON tp.transaction_id = transactions.id WHERE transactions.type IN ('purchase', 'opening_balance') AND transactions.business_id = $business_id AND tp.parent_id=transaction_payments.id $contact_filter2)");
            })

            ->select(
                DB::raw("IF(transaction_payments.transaction_id IS NULL, 
                            (SELECT c.name FROM transactions as ts
                            JOIN contacts as c ON ts.contact_id=c.id 
                            WHERE ts.id=(
                                    SELECT tps.transaction_id FROM transaction_payments as tps
                                    WHERE tps.parent_id=transaction_payments.id LIMIT 1
                                )
                            ),
                            (SELECT CONCAT(COALESCE(c.supplier_business_name, ''), '<br>', c.name) FROM transactions as ts JOIN
                                contacts as c ON ts.contact_id=c.id
                                WHERE ts.id=t.id 
                            )
                        ) as supplier"),
                'transaction_payments.amount',
                'method',
                'paid_on',
                'transaction_payments.payment_ref_no',
                'transaction_payments.document',
                't.ref_no',
                't.id as transaction_id',
                'cheque_number',
                'card_transaction_number',
                'bank_account_number',
                'transaction_no',
                'transaction_payments.id as DT_RowId'
            )
            ->groupBy('transaction_payments.id');

        $start_date = ($filtros['start_date'] ?? null);
        $end_date = ($filtros['end_date'] ?? null);
        if (! empty($start_date)) {
            $query->where(DB::raw('date(paid_on)'), '>=', $start_date);
        }
        if (! empty($end_date)) {
            $query->where(DB::raw('date(paid_on)'), '<=', $end_date);
        }

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }

        return $query;
    }

    /**
     * Tela nova de Pagamentos de compra: as mesmas linhas da consulta acima, 25 por página, e o total
     * da página como o tfoot da Blade (sum_table_col da página).
     */
    private function telaPagamentosDeCompra(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);
        $filtros = array_filter($request->only(self::FILTROS_PAGAMENTOS_COMPRA), fn ($v) => $v !== null && $v !== '');
        // Sem período = todos os pagamentos, como a Blade (o campo de data dela nasce vazio).
        $filtros['start_date'] = $this->dataIsoOu((string) $request->query('start_date', ''), '');
        $filtros['end_date'] = $this->dataIsoOu((string) $request->query('end_date', ''), '');

        // Ordem por coluna (whitelist). Sem `ordem` na URL, a de sempre: pago em, mais recente primeiro.
        [$ordem, $direcao] = $this->ordemPedida($request, ['pago_em', 'valor'], 'pago_em', 'desc');
        $colunaDaOrdem = $ordem === 'valor' ? 'transaction_payments.amount' : 'paid_on';
        $semOrdem = fn () => $this->comBusca($this->consultaPagamentosDeCompra($business_id, $filtros), $request, ['transaction_payments.payment_ref_no', 't.ref_no']);
        $consulta = fn () => $semOrdem()
            ->orderBy($colunaDaOrdem, $direcao)->orderBy('transaction_payments.id', $direcao);

        $linha = fn (\stdClass $r): array => [
            'id' => (int) $r->DT_RowId,
            'ref' => (string) ($r->payment_ref_no ?? ''),
            'pago_em' => (string) $r->paid_on,
            'valor' => (float) $r->amount,
            'fornecedor' => trim(str_replace('<br>', ' · ', (string) ($r->supplier ?? '')), ' ·'),
            'forma' => (string) ($payment_types[$r->method] ?? ''),
            'forma_detalhe' => $this->detalheDaForma($r),
            'documento_url' => $this->documentoDoPagamento($r),
            'compra' => $r->ref_no,
            // Para a referência abrir a compra (/purchases/{id}); pagamento pai sem compra fica sem link.
            'compra_id' => empty($r->transaction_id) ? null : (int) $r->transaction_id,
        ];

        // Exportar: as mesmas linhas, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            $todas = $consulta()->toBase()->get()->map($linha);

            return $this->csvDoRelatorio('pagamentos-de-compra',
                ['Ref.', 'Pago em', 'Valor', 'Fornecedor', 'Forma', 'Compra'],
                $todas->map(fn (array $l) => [
                    $l['ref'], $this->dataHoraComoNaTela($l['pago_em']), $this->dinheiroComoNaTela($l['valor'], $request),
                    $l['fornecedor'], trim($l['forma'].' '.$l['forma_detalhe']), (string) ($l['compra'] ?? ''),
                ]));
        }

        $pagina = $consulta()->toBase()->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        return Inertia::render('Relatorios/PagamentosCompra/Index', [
            'linhas' => $linhas,
            // Como o tfoot da Blade (sum_table_col da página): soma só das linhas desta página.
            'total_pagina' => (float) $linhas->sum('valor'),
            // Total do período: a MESMA consulta somada em todas as páginas. Agregação: vai deferida.
            'total_periodo' => Inertia::defer(fn () => (float) DB::query()
                ->fromSub($semOrdem()->toBase(), 'pc')
                ->selectRaw('COALESCE(SUM(pc.amount), 0) as total')
                ->value('total')),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => [
                'supplier_id' => (string) ($filtros['supplier_id'] ?? ''),
                'location_id' => (string) ($filtros['location_id'] ?? ''),
                'start_date' => $filtros['start_date'],
                'end_date' => $filtros['end_date'],
                'ordem' => $ordem,
                'direcao' => $direcao,
                'q' => $this->buscaPedida($request),
            ],
            'fornecedores' => collect(Contact::suppliersDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'locais' => collect(BusinessLocation::forDropdown($business_id))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows sell payment report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function sellPaymentReport(Request $request)
    {
        if (! auth()->user()->can('purchase_n_sell_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        if ($this->abreATelaNova($request)) {
            return $this->telaPagamentosDeVenda($request, $business_id, $payment_types);
        }

        if ($request->ajax()) {
            $query = $this->consultaPagamentosDeVenda($business_id, $request->only(self::FILTROS_PAGAMENTOS_VENDA));

            return Datatables::of($query)
                 ->editColumn('invoice_no', function ($row) {
                     if (! empty($row->transaction_id)) {
                         return '<a data-href="'.action([\App\Http\Controllers\SellController::class, 'show'], [$row->transaction_id])
                            .'" href="#" data-container=".view_modal" class="btn-modal">'.$row->invoice_no.'</a>';
                     } else {
                         return '';
                     }
                 })
                ->editColumn('paid_on', '{{@format_datetime($paid_on)}}')
                ->editColumn('method', function ($row) use ($payment_types) {
                    $method = ! empty($payment_types[$row->method]) ? $payment_types[$row->method] : '';
                    if ($row->method == 'cheque') {
                        $method .= '<br>('.__('lang_v1.cheque_no').': '.$row->cheque_number.')';
                    } elseif ($row->method == 'card') {
                        $method .= '<br>('.__('lang_v1.card_transaction_no').': '.$row->card_transaction_number.')';
                    } elseif ($row->method == 'bank_transfer') {
                        $method .= '<br>('.__('lang_v1.bank_account_no').': '.$row->bank_account_number.')';
                    } elseif ($row->method == 'custom_pay_1') {
                        $method .= '<br>('.__('lang_v1.transaction_no').': '.$row->transaction_no.')';
                    } elseif ($row->method == 'custom_pay_2') {
                        $method .= '<br>('.__('lang_v1.transaction_no').': '.$row->transaction_no.')';
                    } elseif ($row->method == 'custom_pay_3') {
                        $method .= '<br>('.__('lang_v1.transaction_no').': '.$row->transaction_no.')';
                    }
                    if ($row->is_return == 1) {
                        $method .= '<br><small>('.__('lang_v1.change_return').')</small>';
                    }

                    return $method;
                })
                ->editColumn('amount', function ($row) {
                    $amount = $row->is_return == 1 ? -1 * $row->amount : $row->amount;

                    return '<span class="paid-amount" data-orig-value="'.$amount.'" 
                    >'.$this->transactionUtil->num_f($amount, true).'</span>';
                })
                ->addColumn('action', '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary view_payment" data-href="{{ action([\App\Http\Controllers\TransactionPaymentController::class, \'viewPayment\'], [$DT_RowId]) }}">@lang("messages.view")
                    </button> @if(!empty($document))<a href="{{asset("/uploads/documents/" . $document)}}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-accent" download=""><i class="fa fa-download"></i> @lang("purchase.download_document")</a>@endif')
                ->rawColumns(['invoice_no', 'amount', 'method', 'action', 'customer'])
                ->make(true);
        }
        $business_locations = BusinessLocation::forDropdown($business_id);
        $customers = Contact::customersDropdown($business_id, false);
        $customer_groups = CustomerGroup::forDropdown($business_id, false, true);

        return view('report.sell_payment_report')
            ->with(compact('business_locations', 'customers', 'payment_types', 'customer_groups'));
    }

    /** Filtros do relatório Pagamentos de venda — os mesmos nomes que o report.js manda. */
    private const FILTROS_PAGAMENTOS_VENDA = ['supplier_id', 'location_id', 'start_date', 'end_date', 'customer_group_id', 'commission_agent', 'payment_types'];

    /**
     * Pagamentos de venda — a consulta do relatório, usada pelo DataTable da Blade e pela tela nova
     * (playbook sistema/07). Corpo movido sem mudança de regra do ramo ajax() de sellPaymentReport.
     *
     * @param  array<string, mixed>  $filtros  FILTROS_PAGAMENTOS_VENDA (commission_agent vale só por estar presente, como o $request->has de antes)
     */
    private function consultaPagamentosDeVenda(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $customer_id = (int) ($filtros['supplier_id'] ?? 0); // vai cru no SQL: só inteiro
        $contact_filter1 = ! empty($customer_id) ? "AND t.contact_id=$customer_id" : '';
        $contact_filter2 = ! empty($customer_id) ? "AND transactions.contact_id=$customer_id" : '';

        $location_id = ($filtros['location_id'] ?? null);
        // Quem só vê as próprias: o recebimento de várias vendas de uma vez não é de venda nenhuma (`t` vazio), então conta a
        // parte de cada venda, como já é quando se filtra a loja. Pedindo a própria comissão (ou a da equipe), o filtro já é o limite.
        $proprias = $this->soAsProprias()->pessoas($business_id, auth()->user());
        $parent_payment_query_part = empty($location_id) && $proprias === null ? 'AND transaction_payments.parent_id IS NULL' : '';

        $query = TransactionPayment::leftjoin('transactions as t', function ($join) use ($business_id) {
            $join->on('transaction_payments.transaction_id', '=', 't.id')
                ->where('t.business_id', $business_id)
                ->whereIn('t.type', ['sell', 'opening_balance']);
        })
            ->leftjoin('contacts as c', 't.contact_id', '=', 'c.id')
            ->leftjoin('customer_groups AS CG', 'c.customer_group_id', '=', 'CG.id')
            ->where('transaction_payments.business_id', $business_id)
            ->where(function ($q) use ($business_id, $contact_filter1, $contact_filter2, $parent_payment_query_part) {
                $q->whereRaw("(transaction_payments.transaction_id IS NOT NULL AND t.type IN ('sell', 'opening_balance') $parent_payment_query_part $contact_filter1)")
                    ->orWhereRaw("EXISTS(SELECT * FROM transaction_payments as tp JOIN transactions ON tp.transaction_id = transactions.id WHERE transactions.type IN ('sell', 'opening_balance') AND transactions.business_id = $business_id AND tp.parent_id=transaction_payments.id $contact_filter2)");
            })
            ->select(
                DB::raw("IF(transaction_payments.transaction_id IS NULL, 
                            (SELECT c.name FROM transactions as ts
                            JOIN contacts as c ON ts.contact_id=c.id 
                            WHERE ts.id=(
                                    SELECT tps.transaction_id FROM transaction_payments as tps
                                    WHERE tps.parent_id=transaction_payments.id LIMIT 1
                                )
                            ),
                            (SELECT CONCAT(COALESCE(CONCAT(c.supplier_business_name, '<br>'), ''), c.name) FROM transactions as ts JOIN
                                contacts as c ON ts.contact_id=c.id
                                WHERE ts.id=t.id 
                            )
                        ) as customer"),
                'transaction_payments.amount',
                'transaction_payments.is_return',
                'method',
                'paid_on',
                'transaction_payments.payment_ref_no',
                'transaction_payments.document',
                'transaction_payments.transaction_no',
                't.invoice_no',
                't.id as transaction_id',
                'cheque_number',
                'card_transaction_number',
                'bank_account_number',
                'transaction_payments.id as DT_RowId',
                'CG.name as customer_group'
            )
            ->groupBy('transaction_payments.id');

        $start_date = ($filtros['start_date'] ?? null);
        $end_date = ($filtros['end_date'] ?? null);
        if (! empty($start_date)) {
            $query->where(DB::raw('date(paid_on)'), '>=', $start_date);
        }
        if (! empty($end_date)) {
            $query->where(DB::raw('date(paid_on)'), '<=', $end_date);
        }

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty($filtros['customer_group_id'] ?? null)) {
            $query->where('CG.id', $filtros['customer_group_id']);
        }

        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }
        if (array_key_exists('commission_agent', $filtros)) {
            $query->where('t.commission_agent', $filtros['commission_agent']);
        }

        if (! empty($filtros['payment_types'] ?? null)) {
            $query->where('transaction_payments.method', $filtros['payment_types']);
        }

        if ($proprias !== null) {
            $query->whereNotNull('transaction_payments.transaction_id');
            if (! in_array((int) ($filtros['commission_agent'] ?? 0), $proprias, true)) {
                $query->tap($this->soAsProprias()->vendas($business_id, auth()->user(), 't'));
            }
        }

        return $query;
    }

    /**
     * Tela nova de Pagamentos de venda: as mesmas linhas da consulta acima, 25 por página, com o valor
     * já com sinal (troco devolvido = negativo, como o DataTable) e o total da página como o tfoot da Blade.
     *
     * @param  array<string, string>  $payment_types
     */
    private function telaPagamentosDeVenda(Request $request, int $business_id, array $payment_types): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filtros = array_filter($request->only(self::FILTROS_PAGAMENTOS_VENDA), fn ($v) => $v !== null && $v !== '');
        // Sem período = todos os pagamentos, como a Blade (o campo de data dela nasce vazio).
        $filtros['start_date'] = $this->dataIsoOu((string) $request->query('start_date', ''), '');
        $filtros['end_date'] = $this->dataIsoOu((string) $request->query('end_date', ''), '');

        // Ordem por coluna (whitelist). Sem `ordem` na URL, a de sempre: pago em, mais recente primeiro.
        [$ordem, $direcao] = $this->ordemPedida($request, ['pago_em', 'valor'], 'pago_em', 'desc');
        $colunaDaOrdem = $ordem === 'valor'
            ? DB::raw('IF(transaction_payments.is_return = 1, -1 * transaction_payments.amount, transaction_payments.amount)')
            : 'paid_on';
        $semOrdem = fn () => $this->comBusca($this->consultaPagamentosDeVenda($business_id, $filtros), $request, ['transaction_payments.payment_ref_no', 't.invoice_no', 'c.name', 'c.supplier_business_name']);
        $consulta = fn () => $semOrdem()
            ->orderBy($colunaDaOrdem, $direcao)->orderBy('transaction_payments.id', $direcao);

        $linha = fn (\stdClass $r): array => [
            'id' => (int) $r->DT_RowId,
            'ref' => (string) ($r->payment_ref_no ?? ''),
            'pago_em' => (string) $r->paid_on,
            'valor' => (float) ((int) $r->is_return === 1 ? -1 * $r->amount : $r->amount),
            'cliente' => trim(str_replace('<br>', ' · ', (string) ($r->customer ?? ''))),
            'grupo' => $r->customer_group,
            'forma' => (string) ($payment_types[$r->method] ?? ''),
            'forma_detalhe' => $this->detalheDaForma($r),
            'documento_url' => $this->documentoDoPagamento($r),
            'troco' => (int) $r->is_return === 1,
            'venda' => $r->invoice_no,
            // Para o número da venda abrir a venda (/sells/{id}); pagamento pai sem venda fica sem link.
            'venda_id' => empty($r->transaction_id) ? null : (int) $r->transaction_id,
        ];

        // Exportar: as mesmas linhas, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            $todas = $consulta()->toBase()->get()->map($linha);

            return $this->csvDoRelatorio('pagamentos-de-venda',
                ['Ref.', 'Pago em', 'Valor', 'Cliente', 'Grupo', 'Forma', 'Venda'],
                $todas->map(fn (array $l) => [
                    $l['ref'], $this->dataHoraComoNaTela($l['pago_em']), $this->dinheiroComoNaTela($l['valor'], $request),
                    $l['cliente'], (string) ($l['grupo'] ?? ''), trim($l['forma'].' '.$l['forma_detalhe']).($l['troco'] ? ' (troco)' : ''), (string) ($l['venda'] ?? ''),
                ]));
        }

        $pagina = $consulta()->toBase()->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        return Inertia::render('Relatorios/PagamentosVenda/Index', [
            'linhas' => $linhas,
            // Como o tfoot da Blade (sum_table_col da página): soma só das linhas desta página.
            'total_pagina' => (float) $linhas->sum('valor'),
            // Total do período: a MESMA consulta e a MESMA conta da linha (troco negativo), somadas em
            // todas as páginas. Agregação: vai deferida.
            'total_periodo' => Inertia::defer(fn () => (float) DB::query()
                ->fromSub($semOrdem()->toBase(), 'pv')
                ->selectRaw('COALESCE(SUM(IF(pv.is_return = 1, -1 * pv.amount, pv.amount)), 0) as total')
                ->value('total')),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => [
                'supplier_id' => (string) ($filtros['supplier_id'] ?? ''),
                'location_id' => (string) ($filtros['location_id'] ?? ''),
                'customer_group_id' => (string) ($filtros['customer_group_id'] ?? ''),
                'payment_types' => (string) ($filtros['payment_types'] ?? ''),
                'start_date' => $filtros['start_date'],
                'end_date' => $filtros['end_date'],
                'ordem' => $ordem,
                'direcao' => $direcao,
                'q' => $this->buscaPedida($request),
            ],
            'clientes' => collect(Contact::customersDropdown($business_id, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'locais' => collect(BusinessLocation::forDropdown($business_id))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'grupos' => collect(CustomerGroup::forDropdown($business_id, false, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'formas' => collect($payment_types)->map(fn ($nome, $id) => ['id' => (string) $id, 'nome' => (string) $nome])->values(),
            'so_as_proprias' => $this->soAsProprias()->limita($business_id, auth()->user()),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /** Data em ISO (Y-m-d) da query, ou o padrão. */
    private function dataIsoOu(string $iso, string $padrao): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso) ? $iso : $padrao;
    }

    /**
     * Fim do período, inclusivo, para comparar com `transaction_date` (DATETIME). Dia sem hora vira o fim do dia e
     * hora sem segundos vira o fim do minuto; data com segundos passa igual. Antes, `<= 'AAAA-MM-DD'` parava na
     * meia-noite e deixava o último dia inteiro de fora (Clientes e fornecedores, GST de venda e de compra, que
     * recebem só a data), e `<= 'AAAA-MM-DD 23:59'` deixava o último minuto (as abas de Vendas por produto).
     * ADR 0482, "corte do último dia do período".
     */
    private function fimDoPeriodo(string $fim): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) {
            return $fim.' 23:59:59';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $fim)) {
            return $fim.':59';
        }

        return $fim;
    }

    /**
     * Shows tables report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getTableReport(Request $request)
    {
        if (! auth()->user()->can('purchase_n_sell_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        if ($this->abreATelaNova($request)) {
            return $this->telaMesas($request, $business_id);
        }

        if ($request->ajax()) {
            $query = $this->consultaMesas($business_id, $request->only(['location_id', 'start_date', 'end_date']));

            return Datatables::of($query)
                ->editColumn('total_sell', function ($row) {
                    return '<span class="display_currency" data-currency_symbol="true">'.$row->total_sell.'</span>';
                })
                ->rawColumns(['total_sell'])
                ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('report.table_report')
            ->with(compact('business_locations'));
    }

    /**
     * Relatório por mesa — a consulta (total vendido por mesa), usada pelo DataTable da Blade e pela tela nova
     * (playbook sistema/07). Só os locais que o usuário pode ver (Tier 0, mesmo desenho do #8986): 'all' = todos;
     * lista vazia = nada (o whereIn vazio do Laravel vira "0 = 1").
     *
     * @param  array<string, mixed>  $filtros  location_id, start_date, end_date
     */
    private function consultaMesas(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $query = ResTable::leftjoin('transactions AS T', 'T.res_table_id', '=', 'res_tables.id')
                    ->where('T.business_id', $business_id)
                    ->where('T.type', 'sell')
                    ->where('T.status', 'final')
                    ->groupBy('res_tables.id')
                    ->select(DB::raw('SUM(final_total) as total_sell'), 'res_tables.name as table');

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('T.location_id', $permitted_locations);
        }

        $location_id = ($filtros['location_id'] ?? null);
        if (! empty($location_id)) {
            $query->where('T.location_id', $location_id);
        }

        $start_date = ($filtros['start_date'] ?? null);
        $end_date = ($filtros['end_date'] ?? null);

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereBetween(DB::raw('date(transaction_date)'), [$start_date, $end_date]);
        }

        return $query;
    }

    /**
     * Tela nova do relatório por mesa: as mesmas linhas, 25 por página na ordem do DataTable da Blade (nome da mesa,
     * crescente). Período padrão = mês corrente, como o daterangepicker da Blade. A Blade não tem rodapé.
     */
    private function telaMesas(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filtros = [
            'location_id' => (string) $request->query('location_id', ''),
            'start_date' => $this->dataIsoOu((string) $request->query('start_date', ''), now()->startOfMonth()->toDateString()),
            'end_date' => $this->dataIsoOu((string) $request->query('end_date', ''), now()->endOfMonth()->toDateString()),
        ];

        $consulta = $this->consultaMesas($business_id, $filtros)
            ->addSelect('res_tables.id as mesa_id')
            ->orderBy('res_tables.name', 'asc')->orderBy('res_tables.id', 'asc')->toBase();
        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('vendas-por-mesa', ['Mesa', 'Total vendido'],
                $consulta->get()->map(fn (\stdClass $r) => [(string) $r->table, $this->dinheiroComoNaTela((float) $r->total_sell, $request)]));
        }
        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map(fn (\stdClass $r): array => [
            'id' => (int) $r->mesa_id,
            'mesa' => (string) $r->table,
            'total' => (float) $r->total_sell,
        ])->values();

        return Inertia::render('Relatorios/Mesas/Index', [
            'linhas' => $linhas,
            // A tela pagina: o total do período soma TODAS as mesas do filtro (a mesma consulta), e a
            // participação de cada mesa desta página é sobre ele. Agregação: vai deferida.
            'periodo' => Inertia::defer(function () use ($business_id, $filtros, $linhas) {
                $total = (float) DB::query()->fromSub($this->consultaMesas($business_id, $filtros)->toBase(), 'm')
                    ->selectRaw('COALESCE(SUM(m.total_sell), 0) as total')->value('total');

                return [
                    'total' => $total,
                    'participacao' => $linhas->mapWithKeys(fn (array $l) => [(string) $l['id'] => $this->participacao($l['total'], $total)])->all(),
                ];
            }),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $filtros,
            'locais' => collect(BusinessLocation::forDropdown($business_id, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows service staff report
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function getServiceStaffReport(Request $request)
    {
        if (! auth()->user()->can('sales_representative.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        if ($this->abreATelaNova($request)) {
            return $this->telaAtendentes($request, (int) $business_id);
        }

        $business_locations = BusinessLocation::forDropdown($business_id, true);

        $waiters = $this->transactionUtil->serviceStaffDropdown($business_id);

        return view('report.service_staff_report')
            ->with(compact('business_locations', 'waiters'));
    }

    /**
     * Shows product sell report grouped by date
     *
     * @return \Inertia\Response|\Illuminate\Http\JsonResponse|null
     */
    public function getproductSellGroupedReport(Request $request)
    {
        if (! auth()->user()->can('purchase_n_sell_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React (playbook sistema/07). Vem ANTES do ajax(): a visita Inertia manda
        // X-Requested-With. As linhas saem da MESMA consulta do DataTable da Blade, paginadas no servidor.
        if ($this->abreATelaNova($request)) {
            return $this->telaVendasAgrupado($request, $business_id);
        }

        if ($request->ajax()) {
            $query = $this->consultaVendasAgrupado($business_id, $request->only(self::FILTROS_VENDAS_PRODUTO));

            return Datatables::of($query)
                ->editColumn('product_name', function ($row) {
                    $product_name = $row->product_name;
                    if ($row->product_type == 'variable') {
                        $product_name .= ' - '.$row->product_variation.' - '.$row->variation_name;
                    }

                    return $product_name;
                })
                ->editColumn('transaction_date', '{{@format_date($formated_date)}}')
                ->editColumn('total_qty_sold', function ($row) {
                    return '<span data-is_quantity="true" class="display_currency sell_qty" data-currency_symbol=false data-orig-value="'.(float) $row->total_qty_sold.'" data-unit="'.$row->unit.'" >'.(float) $row->total_qty_sold.'</span> '.$row->unit;
                })
                ->editColumn('current_stock', function ($row) {
                    if ($row->enable_stock) {
                        return '<span data-is_quantity="true" class="display_currency current_stock" data-currency_symbol=false data-orig-value="'.(float) $row->current_stock.'" data-unit="'.$row->unit.'" >'.(float) $row->current_stock.'</span> '.$row->unit;
                    } else {
                        return '';
                    }
                })
                 ->editColumn('subtotal', function ($row) {
                     $class = is_null($row->parent_sell_line_id) ? 'row_subtotal' : '';

                     return '<span class="'.$class.'" data-orig-value="'.$row->subtotal.'">'.
                     $this->transactionUtil->num_f($row->subtotal, true).'</span>';
                 })

                ->rawColumns(['current_stock', 'subtotal', 'total_qty_sold'])
                ->make(true);
        }

        // Endpoint sem Blade própria (é o DataTable de uma aba de product_sell_report): fora do ajax sempre devolveu
        // nada. O return explícito só declara isso — mesmo comportamento de antes.
        return null;
    }

    /**
     * Vendas por produto, aba "Agrupado" — a consulta (uma linha por variação por dia), usada pelo DataTable da Blade
     * e pela tela nova (playbook sistema/07). Corpo movido sem mudança de regra do ramo ajax(), incluindo o filtro de
     * local do estoque atual (que antes era montado no topo do método).
     *
     * @param  array<string, mixed>  $filtros  FILTROS_VENDAS_PRODUTO (a Blade manda os mesmos nos três DataTables)
     */
    private function consultaVendasAgrupado(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $location_id = ($filtros['location_id'] ?? null);

        $vld_str = '';
        if (! empty($location_id)) {
            $vld_str = 'AND vld.location_id='.(int) $location_id; // id da request vai cru no SQL: só inteiro
        }

        $variation_id = ($filtros['variation_id'] ?? null);
        $query = TransactionSellLine::join(
            'transactions as t',
            'transaction_sell_lines.transaction_id',
            '=',
            't.id'
        )
            ->join(
                'variations as v',
                'transaction_sell_lines.variation_id',
                '=',
                'v.id'
            )
            ->join('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->leftjoin('units as u', 'p.unit_id', '=', 'u.id')
            ->where('t.business_id', $business_id)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->select(
                'p.name as product_name',
                'p.enable_stock',
                'p.type as product_type',
                'pv.name as product_variation',
                'v.name as variation_name',
                'v.sub_sku',
                't.id as transaction_id',
                't.transaction_date as transaction_date',
                'transaction_sell_lines.parent_sell_line_id',
                DB::raw('DATE_FORMAT(t.transaction_date, "%Y-%m-%d") as formated_date'),
                DB::raw("(SELECT SUM(vld.qty_available) FROM variation_location_details as vld WHERE vld.variation_id=v.id $vld_str) as current_stock"),
                DB::raw('SUM(transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) as total_qty_sold'),
                'u.short_name as unit',
                DB::raw('SUM((transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) * transaction_sell_lines.unit_price_inc_tax) as subtotal')
            )
            ->groupBy('v.id')
            ->groupBy('formated_date');

        if (! empty($variation_id)) {
            $query->where('transaction_sell_lines.variation_id', $variation_id);
        }
        $start_date = ($filtros['start_date'] ?? null);
        $end_date = ($filtros['end_date'] ?? null);
        if (! empty($start_date)) {
            $query->where('t.transaction_date', '>=', $start_date);
        }
        if (! empty($end_date)) {
            $query->where('t.transaction_date', '<=', $this->fimDoPeriodo((string) $end_date));
        }

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }

        $customer_id = ($filtros['customer_id'] ?? null);
        if (! empty($customer_id)) {
            $query->where('t.contact_id', $customer_id);
        }

        $customer_group_id = ($filtros['customer_group_id'] ?? null);
        if (! empty($customer_group_id)) {
            $query->leftjoin('contacts AS c', 't.contact_id', '=', 'c.id')
                ->leftjoin('customer_groups AS CG', 'c.customer_group_id', '=', 'CG.id')
            ->where('CG.id', $customer_group_id);
        }

        $category_id = ($filtros['category_id'] ?? null);
        if (! empty($category_id)) {
            $query->where('p.category_id', $category_id);
        }

        $brand_id = ($filtros['brand_id'] ?? null);
        if (! empty($brand_id)) {
            $query->where('p.brand_id', $brand_id);
        }

        $query->tap($this->soAsProprias()->vendas($business_id, auth()->user(), 't'));

        return $query;
    }

    /**
     * Tela nova de Vendas por produto, aba "Agrupado": as mesmas linhas (variação × dia), 25 por página na ordem do
     * DataTable da Blade (SKU, decrescente; desempate pelo dia, decrescente). O rodapé da página é o da Blade:
     * quantidade somada por unidade em todas as linhas; subtotal só das linhas que a Blade marca (parent_sell_line_id
     * nulo na linha agregada — a mesma regra do editColumn dela, preservada como está).
     */
    private function telaVendasAgrupado(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$filtros, $naTela] = $this->filtrosDaTelaVendasPorProduto($request);

        $consulta = $this->comBusca($this->consultaVendasAgrupado($business_id, $filtros), $request, ['p.name', 'v.sub_sku'])
            ->orderBy('v.sub_sku', 'desc')->orderBy('formated_date', 'desc')->toBase();

        $linha = fn (\stdClass $r): array => [
            'produto' => $r->product_type == 'variable' ? $r->product_name.' - '.$r->product_variation.' - '.$r->variation_name : (string) $r->product_name,
            'sku' => (string) $r->sub_sku,
            // Mesma conta do @format_date da Blade.
            'data' => \Carbon\Carbon::createFromTimestamp(strtotime((string) $r->formated_date))->format((string) $request->session()->get('business.date_format', config('constants.default_date_format', 'd/m/Y'))),
            // Produto sem controle de estoque: a Blade deixa a célula vazia.
            'estoque_atual' => $r->enable_stock ? (float) $r->current_stock : null,
            'quantidade' => (float) $r->total_qty_sold,
            'unidade' => (string) ($r->unit ?? ''),
            'subtotal' => (float) $r->subtotal,
            'no_rodape' => is_null($r->parent_sell_line_id),
        ];

        // Exportar: as mesmas linhas, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('vendas-por-produto-por-dia', ['Produto', 'SKU', 'Data', 'Estoque atual', 'Qtd. vendida', 'Subtotal'],
                $consulta->get()->map($linha)->map(fn (array $l) => [
                    $l['produto'], $l['sku'], $l['data'], $l['estoque_atual'] === null ? '' : $this->quantidadeComoNaTela($l['estoque_atual'], $l['unidade']),
                    $this->quantidadeComoNaTela($l['quantidade'], $l['unidade']), $this->dinheiroComoNaTela($l['subtotal'], $request),
                ]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        $porUnidade = [];
        foreach ($linhas->groupBy('unidade') as $unidade => $doGrupo) {
            $porUnidade[] = ['unidade' => (string) $unidade, 'quantidade' => (float) $doGrupo->sum('quantidade')];
        }

        return Inertia::render('Relatorios/VendasAgrupado/Index', [
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página.
            'rodape' => ['subtotal' => (float) $linhas->where('no_rodape', true)->sum('subtotal'), 'por_unidade' => $porUnidade],
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $naTela,
            ...$this->opcoesVendasPorProduto($business_id),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Vendas por produto somadas por categoria ou por marca (abas "Por categoria" e "Por marca" da clássica)
     *
     * @return \Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse|null
     */
    public function productSellReportBy(Request $request)
    {
        if (! auth()->user()->can('purchase_n_sell_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Tela React. Vem ANTES do ajax(): a visita Inertia manda X-Requested-With.
        if ($this->abreATelaNova($request)) {
            return $this->telaVendasPorGrupo($request, $business_id);
        }

        if ($request->ajax()) {
            $query = $this->somaPorGrupo(
                $this->consultaVendasPorGrupo($business_id, $request->only(self::FILTROS_VENDAS_PRODUTO)),
                (string) $request->get('group_by', ''), $request->get('location_id', null)
            );

            return Datatables::of($query)
                ->editColumn('category_name', '{{$category_name ?? __("lang_v1.uncategorized")}}')
                ->editColumn('brand_name', '{{$brand_name ?? __("lang_v1.no_brand")}}')
                ->editColumn('total_qty_sold', function ($row) {
                    return '<span data-is_quantity="true" class="display_currency sell_qty" data-currency_symbol=false data-orig-value="'.(float) $row->total_qty_sold.'" data-unit="" >'.(float) $row->total_qty_sold.'</span> '.$row->unit;
                })
                ->editColumn('current_stock', function ($row) {
                    return '<span data-is_quantity="true" class="display_currency current_stock" data-currency_symbol=false data-orig-value="'.(float) $row->current_stock.'" data-unit="">'.(float) $row->current_stock.'</span> ';
                })
                 ->editColumn('subtotal', function ($row) {
                     $class = is_null($row->parent_sell_line_id) ? 'row_subtotal' : '';

                     return '<span class="'.$class.'" data-orig-value="'.$row->subtotal.'">'
                    .$this->transactionUtil->num_f($row->subtotal, true).'</span>';
                 })

                ->rawColumns(['current_stock', 'subtotal', 'total_qty_sold', 'category_name'])
                ->make(true);
        }

        // Endereço sem Blade própria (é o DataTable de duas abas de product_sell_report): só `?classico=1` chega aqui.
        return null;
    }

    /**
     * Vendas por categoria ou marca — os itens de venda finalizada com os filtros do relatório, ainda sem somar. Corpo
     * movido sem mudança de regra do ramo ajax() de productSellReportBy.
     *
     * @param  array<string, mixed>  $filtros  FILTROS_VENDAS_PRODUTO (a clássica não manda variation_id nestas abas)
     */
    private function consultaVendasPorGrupo(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $query = TransactionSellLine::join('transactions as t', 'transaction_sell_lines.transaction_id', '=', 't.id')
            ->leftjoin('products as p', 'transaction_sell_lines.product_id', '=', 'p.id')
            ->leftjoin('categories as cat', 'p.category_id', '=', 'cat.id')
            ->leftjoin('brands as b', 'p.brand_id', '=', 'b.id')
            ->where('t.business_id', $business_id)
            ->where('t.type', 'sell')
            ->where('t.status', 'final');

        $start_date = ($filtros['start_date'] ?? null);
        $end_date = ($filtros['end_date'] ?? null);
        if (! empty($start_date)) {
            $query->where('t.transaction_date', '>=', $start_date);
        }
        if (! empty($end_date)) {
            $query->where('t.transaction_date', '<=', $this->fimDoPeriodo((string) $end_date));
        }

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty($filtros['customer_group_id'] ?? null)) {
            $query->leftjoin('contacts AS c', 't.contact_id', '=', 'c.id')
                ->leftjoin('customer_groups AS CG', 'c.customer_group_id', '=', 'CG.id')
                ->where('CG.id', $filtros['customer_group_id']);
        }

        foreach (['location_id' => 't.location_id', 'customer_id' => 't.contact_id', 'category_id' => 'p.category_id', 'brand_id' => 'p.brand_id'] as $filtro => $coluna) {
            if (! empty($filtros[$filtro] ?? null)) {
                $query->where($coluna, $filtros[$filtro]);
            }
        }

        $query->tap($this->soAsProprias()->vendas($business_id, auth()->user(), 't'));

        return $query;
    }

    /** Soma por categoria ou marca. As mesmas colunas de sempre: a clássica lê todas. */
    private function somaPorGrupo(\Illuminate\Database\Eloquent\Builder $query, string $por, mixed $location_id): \Illuminate\Database\Eloquent\Builder
    {
        $vld_str = empty($location_id) ? '' : 'AND vld.location_id='.(int) $location_id; // id da request vai cru no SQL: só inteiro
        $query->select(
            'b.name as brand_name',
            'cat.name as category_name',
            DB::raw("(SELECT SUM(vld.qty_available) FROM variation_location_details as vld WHERE vld.variation_id=transaction_sell_lines.variation_id $vld_str) as current_stock"),
            DB::raw('SUM(transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) as total_qty_sold'),
            DB::raw('SUM((transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) * transaction_sell_lines.unit_price_inc_tax) as subtotal'),
            'transaction_sell_lines.parent_sell_line_id'
        );
        if ($por == 'category') {
            $query->groupBy('cat.id');
        } elseif ($por == 'brand') {
            $query->groupBy('b.id');
        }

        return $query;
    }

    /**
     * Tela nova das abas "Por categoria" e "Por marca": quantidade, subtotal e rodapé iguais aos da clássica. O estoque
     * é a única coluna diferente, de propósito: a clássica mostra o saldo de UM dos produtos vendidos do grupo (a
     * subconsulta dela não soma), e aqui é a soma do saldo de todos os produtos do grupo vendidos no filtro, nas lojas
     * que a pessoa pode ver.
     */
    private function telaVendasPorGrupo(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$filtros, $naTela] = $this->filtrosDaTelaVendasPorProduto($request);
        $por = $request->query('group_by') === 'brand' ? 'brand' : 'category';
        [$id, $nome, $semNome] = $por === 'brand' ? ['b.id', 'b.name', __('lang_v1.no_brand')] : ['cat.id', 'cat.name', __('lang_v1.uncategorized')];
        $itens = fn () => $this->comBusca($this->consultaVendasPorGrupo($business_id, $filtros), $request, ['p.name', 'p.sku']);

        $local = $filtros['location_id'] ?? null;
        $lojas = auth()->user()->permitted_locations();
        $estoque = DB::query()
            ->fromSub($itens()->select(DB::raw("COALESCE($id, 0) as grupo"), 'transaction_sell_lines.variation_id')->distinct()->toBase(), 'vendidos')
            ->join('variation_location_details as vld', 'vld.variation_id', '=', 'vendidos.variation_id')
            ->when(! empty($local), fn ($q) => $q->where('vld.location_id', $local))
            ->when($lojas != 'all', fn ($q) => $q->whereIn('vld.location_id', $lojas))
            ->groupBy('vendidos.grupo')
            ->pluck(DB::raw('SUM(vld.qty_available) as saldo'), 'vendidos.grupo');

        $consulta = $this->somaPorGrupo($itens(), $por, $local)
            ->addSelect(DB::raw("COALESCE($id, 0) as grupo"))
            ->orderBy($nome)->orderBy($id)->toBase();

        $linha = fn (\stdClass $r): array => [
            'id' => (int) $r->grupo,
            'nome' => (string) (($por === 'brand' ? $r->brand_name : $r->category_name) ?? $semNome),
            'estoque' => (float) ($estoque[$r->grupo] ?? 0),
            'quantidade' => (float) $r->total_qty_sold,
            'subtotal' => (float) $r->subtotal,
            'no_rodape' => is_null($r->parent_sell_line_id),
        ];

        // Exportar: as mesmas linhas, os mesmos filtros e a mesma ordem, sem paginar.
        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio($por === 'brand' ? 'vendas-por-marca' : 'vendas-por-categoria', [$por === 'brand' ? 'Marca' : 'Categoria', 'Estoque atual', 'Qtd. vendida', 'Subtotal'],
                $consulta->get()->map($linha)->map(fn (array $l) => [
                    $l['nome'], $this->quantidadeComoNaTela($l['estoque']), $this->quantidadeComoNaTela($l['quantidade']), $this->dinheiroComoNaTela($l['subtotal'], $request),
                ]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        return Inertia::render('Relatorios/VendasPorGrupo/Index', [
            'por' => $por === 'brand' ? 'marca' : 'categoria',
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página, e o subtotal só das que ela marca.
            'rodape' => [
                'estoque' => (float) $linhas->sum('estoque'),
                'quantidade' => (float) $linhas->sum('quantidade'),
                'subtotal' => (float) $linhas->where('no_rodape', true)->sum('subtotal'),
            ],
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $naTela,
            ...$this->opcoesVendasPorProduto($business_id),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows product stock details and allows to adjust mismatch
     *
     * @return \Illuminate\Http\Response
     */
    public function productStockDetails()
    {
        if (! auth()->user()->can('report.stock_details')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $variation_id = request()->get('variation_id', null);
        // UC-PFIX-05: o local da URL é lido como número, como no ajuste logo abaixo (UC-PFIX-04).
        $location_id = request()->input('location_id');
        $location_id = is_scalar($location_id) ? (int) $location_id : 0;

        $location = null;
        $stock_details = [];
        // UC-PFIX-06: local fora dos permitidos do usuário segue como local nenhum, igual à lista da tela.
        if (! empty($location_id) && ! auth()->user()->can_access_this_location($location_id, $business_id)) {
            $location_id = 0;
        }

        if ($location_id > 0) {
            $location = BusinessLocation::where('business_id', $business_id)
                                        ->where('id', $location_id)
                                        ->first();
            // Local que não é da empresa não entra na conta: a tela abre como sem local escolhido.
            if ($location !== null) {
                $stock_details = $this->productUtil->getVariationStockMisMatch($business_id, $variation_id, $location_id);
            }
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        return view('report.product_stock_details')
            ->with(compact('stock_details', 'business_locations', 'location'));
    }

    /**
     * Adjusts stock availability mismatch if found
     *
     * @return \Illuminate\Http\Response
     */
    /**
     * Reconcilia o saldo de UM par variação × local (botão "Fix" do relatório).
     *
     * ⚠️ MUTAÇÃO DE ESTOQUE — o gate NÃO é o do relatório de propósito (US-GOV-059).
     * Até 2026-08-08 este método e o `productStockDetails()` (leitura) dividiam
     * `report.stock_details`. Um nome que diz "relatório" autorizando escrita de saldo
     * é armadilha: quem marcasse o checkbox achando que concedeu leitura concederia
     * mutação junto. Leitura e mutação foram separadas.
     *
     * `stock.adjust_mismatch` fica DELIBERADAMENTE NÃO DECLARADA na tela de papéis —
     * logo o `Gate::before` a resolve como "só admin", que é exatamente a semântica
     * de hoje (ninguém possui `report.stock_details` em produção: medido, 0 roles).
     * Declará-la tornaria concedível uma escrita que (a) roda em GET sem CSRF,
     * (b) SOBRESCREVE o saldo em vez de movimentar e (c) não deixa rastro no kardex
     * (`AR-PROD-064` exige origem + usuário em cada movimento). Enquanto esses três
     * backlogs estiverem abertos, ampliar quem pode chamá-la é decisão [W] — não
     * efeito colateral de declarar um checkbox.
     *
     * Backlogs abertos: `memory/requisitos/Produto/_telas/ajuste-estoque-relatorio.casos.md`
     */
    public function adjustProductStock()
    {
        if (! auth()->user()->can('stock.adjust_mismatch')) {
            abort(403, 'Unauthorized action.');
        }

        if (! empty(request()->input('variation_id'))
            && ! empty(request()->input('location_id'))
            && request()->has('stock')) {
            $business_id = request()->session()->get('user.business_id');

            // UC-PFIX-04: o saldo gravado é a conta do servidor, como número. O `stock` da URL é texto
            // de máquina ("12.125") e o num_uf o lia como milhar: 12,125 virava 12.125.
            $variation_id = (int) request()->input('variation_id');
            $location_id = (int) request()->input('location_id');
            // UC-PFIX-06: o ajuste só grava em local que o usuário pode ver, o mesmo que a lista da tela oferece.
            if (! auth()->user()->can_access_this_location($location_id, $business_id)) {
                abort(403, 'Unauthorized action.');
            }
            $calculado = $this->productUtil->getVariationStockMisMatch($business_id, $variation_id, $location_id)->first();
            if ($calculado !== null) {
                $this->productUtil->fixVariationStockMisMatch($business_id, $variation_id, $location_id, (float) $calculado->total_stock_calculated);
            }
        }

        return redirect()->back()->with(['status' => [
            'success' => 1,
            'msg' => __('lang_v1.updated_succesfully'),
        ]]);
    }

    /**
     * Retrieves line orders/sales
     *
     * @return \Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function serviceStaffLineOrders()
    {
        // A mesma permissão da página da Blade que mostra esta aba (getServiceStaffReport). O JSON não conferia
        // permissão nenhuma: qualquer usuário logado do negócio o lia direto.
        if (! auth()->user()->can('sales_representative.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // Tela React (playbook sistema/07).
        if ($this->abreATelaNova(request())) {
            return $this->telaItensPorAtendente(request(), $business_id);
        }

        $query = $this->consultaItensPorAtendente($business_id, request()->only(['service_staff_id', 'location_id', 'start_date', 'end_date']));

        $datatable = Datatables::of($query)
            ->editColumn('product_name', function ($row) {
                $name = $row->product_name;
                if ($row->product_type == 'variable') {
                    $name .= ' - '.$row->product_variation_name.' - '.$row->variation_name;
                }

                return $name;
            })
            ->editColumn(
                'unit_price_inc_tax',
                '<span class="display_currency unit_price_inc_tax" data-currency_symbol="true" data-orig-value="{{$unit_price_inc_tax}}">{{$unit_price_inc_tax}}</span>'
            )
            ->editColumn(
                'item_tax',
                '<span class="display_currency item_tax" data-currency_symbol="true" data-orig-value="{{$item_tax}}">{{$item_tax}}</span>'
            )
            ->editColumn(
                'quantity',
                '<span class="display_currency quantity" data-unit="{{$unit}}" data-currency_symbol="false" data-orig-value="{{$quantity}}">{{$quantity}}</span> {{$unit}}'
            )
            ->editColumn(
                'unit_price_before_discount',
                '<span class="display_currency unit_price_before_discount" data-currency_symbol="true" data-orig-value="{{$unit_price_before_discount}}">{{$unit_price_before_discount}}</span>'
            )
            ->addColumn(
                'total',
                '<span class="display_currency total" data-currency_symbol="true" data-orig-value="{{$unit_price_inc_tax * $quantity}}">{{$unit_price_inc_tax * $quantity}}</span>'
            )
            ->editColumn(
                'line_discount_amount',
                function ($row) {
                    $discount = ! empty($row->line_discount_amount) ? $row->line_discount_amount : 0;

                    if (! empty($discount) && $row->line_discount_type == 'percentage') {
                        $discount = $row->unit_price_before_discount * ($discount / 100);
                    }

                    return '<span class="display_currency total-discount" data-currency_symbol="true" data-orig-value="'.$discount.'">'.$discount.'</span>';
                }
            )
            ->editColumn('transaction_date', '{{@format_date($transaction_date)}}')

            ->rawColumns(['line_discount_amount', 'unit_price_before_discount', 'item_tax', 'unit_price_inc_tax', 'item_tax', 'quantity', 'total'])
                  ->make(true);

        return $datatable;
    }

    /**
     * Equipe de serviço, aba "itens por atendente" — a consulta (uma linha por item vendido com atendente), usada pelo
     * DataTable da Blade e pela tela nova (playbook sistema/07). Só dos locais permitidos do usuário.
     *
     * @param  array<string, mixed>  $filtros  service_staff_id, location_id, start_date, end_date
     */
    private function consultaItensPorAtendente(int $business_id, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $query = TransactionSellLine::leftJoin('transactions as t', 't.id', '=', 'transaction_sell_lines.transaction_id')
                ->leftJoin('variations as v', 'transaction_sell_lines.variation_id', '=', 'v.id')
                ->leftJoin('products as p', 'v.product_id', '=', 'p.id')
                ->leftJoin('units as u', 'p.unit_id', '=', 'u.id')
                ->leftJoin('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
                ->leftJoin('users as ss', 'ss.id', '=', 'transaction_sell_lines.res_service_staff_id')
                ->leftjoin(
                    'business_locations AS bl',
                    't.location_id',
                    '=',
                    'bl.id'
                )
                ->where('t.business_id', $business_id)
                ->where('t.type', 'sell')
                ->where('t.status', 'final')
                ->whereNotNull('transaction_sell_lines.res_service_staff_id');

        // Só os locais que o usuário pode ver (Tier 0, mesmo desenho do #8986): 'all' = todos; lista vazia = nada
        // (o whereIn vazio do Laravel vira "0 = 1").
        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty(($filtros['service_staff_id'] ?? null))) {
            $query->where('transaction_sell_lines.res_service_staff_id', $filtros['service_staff_id']);
        }

        if (array_key_exists('location_id', $filtros)) {
            $location_id = $filtros['location_id'];
            if (! empty($location_id)) {
                $query->where('t.location_id', $location_id);
            }
        }

        if (! empty(($filtros['start_date'] ?? null)) && ! empty(($filtros['end_date'] ?? null))) {
            $start = $filtros['start_date'];
            $end = $filtros['end_date'];
            $query->whereDate('t.transaction_date', '>=', $start)
                        ->whereDate('t.transaction_date', '<=', $end);
        }

        $query->select(
            'p.name as product_name',
            'p.type as product_type',
            'v.name as variation_name',
            'pv.name as product_variation_name',
            'u.short_name as unit',
            't.id as transaction_id',
            'bl.name as business_location',
            't.transaction_date',
            't.invoice_no',
            'transaction_sell_lines.quantity',
            'transaction_sell_lines.unit_price_before_discount',
            'transaction_sell_lines.line_discount_type',
            'transaction_sell_lines.line_discount_amount',
            'transaction_sell_lines.item_tax',
            'transaction_sell_lines.unit_price_inc_tax',
            DB::raw('TRIM(CONCAT(COALESCE(ss.first_name, ""), " ", COALESCE(ss.last_name, ""))) as service_staff')
        );

        return $query;
    }

    /**
     * Tela nova da aba "itens por atendente": as mesmas linhas, 25 por página na ordem do DataTable da Blade (data da
     * venda, decrescente). Desconto e total com a mesma conta das colunas da Blade (desconto percentual = preço antes
     * do desconto × % ÷ 100; total = preço com imposto × quantidade). Rodapé da página como o da Blade.
     */
    private function telaItensPorAtendente(Request $request, int $business_id): \Inertia\Response|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filtros = [
            'service_staff_id' => (string) $request->query('service_staff_id', ''),
            'location_id' => (string) $request->query('location_id', ''),
            // Período padrão = mês corrente, como o daterangepicker da Blade.
            'start_date' => $this->dataIsoOu((string) $request->query('start_date', ''), now()->startOfMonth()->toDateString()),
            'end_date' => $this->dataIsoOu((string) $request->query('end_date', ''), now()->endOfMonth()->toDateString()),
        ];

        $consulta = $this->consultaItensPorAtendente($business_id, $filtros)
            ->orderBy('t.transaction_date', 'desc')->orderBy('transaction_sell_lines.id', 'desc')->toBase();

        $linha = function (\stdClass $r): array {
            $desconto = ! empty($r->line_discount_amount) ? (float) $r->line_discount_amount : 0.0;
            if (! empty($desconto) && $r->line_discount_type == 'percentage') {
                $desconto = (float) $r->unit_price_before_discount * ($desconto / 100);
            }

            return [
                'data' => (string) $this->productUtil->format_date($r->transaction_date),
                'venda' => (string) $r->invoice_no,
                'venda_id' => (int) $r->transaction_id,
                'atendente' => (string) $r->service_staff,
                'produto' => $r->product_type == 'variable' ? $r->product_name.' - '.$r->product_variation_name.' - '.$r->variation_name : (string) $r->product_name,
                'quantidade' => (float) $r->quantity,
                'unidade' => (string) ($r->unit ?? ''),
                'preco' => (float) $r->unit_price_before_discount,
                'desconto' => $desconto,
                'imposto' => (float) $r->item_tax,
                'preco_com_imposto' => (float) $r->unit_price_inc_tax,
                'total' => (float) $r->unit_price_inc_tax * (float) $r->quantity,
            ];
        };

        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('itens-por-atendente', ['Data', 'Venda', 'Atendente', 'Produto', 'Qtd.', 'Preço', 'Desconto', 'Imposto', 'Preço com imposto', 'Total'],
                $consulta->get()->map($linha)->map(fn (array $l) => [$l['data'], $l['venda'], $l['atendente'], $l['produto'], $this->quantidadeComoNaTela($l['quantidade'], $l['unidade']),
                    ...array_map(fn (string $c) => $this->dinheiroComoNaTela($l[$c], $request), ['preco', 'desconto', 'imposto', 'preco_com_imposto', 'total'])]));
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();

        $porUnidade = [];
        foreach ($linhas->groupBy('unidade') as $unidade => $doGrupo) {
            $porUnidade[] = ['unidade' => (string) $unidade, 'quantidade' => (float) $doGrupo->sum('quantidade')];
        }

        return Inertia::render('Relatorios/ItensPorAtendente/Index', [
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página.
            'rodape' => [
                'por_unidade' => $porUnidade,
                'preco' => (float) $linhas->sum('preco'),
                'desconto' => (float) $linhas->sum('desconto'),
                'imposto' => (float) $linhas->sum('imposto'),
                'preco_com_imposto' => (float) $linhas->sum('preco_com_imposto'),
                'total' => (float) $linhas->sum('total'),
            ],
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $filtros,
            'atendentes' => collect($this->transactionUtil->serviceStaffDropdown($business_id))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'locais' => collect(BusinessLocation::forDropdown($business_id, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Lists profit by product, category, brand, location, invoice and date
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function getProfit($by = null)
    {
        // Só quem vê o relatório de lucro e prejuízo: as abas dessa página são o único consumidor. O endpoint não
        // conferia permissão nenhuma.
        if (! auth()->user()->can('profit_loss_report.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // Tela React (playbook sistema/07): as mesmas abas, com a mesma consulta (consultaLucro) e a mesma conta
        // do lucro por linha (lucroDaLinha). A permissão acima vale para as duas.
        if (request()->query('tela') === 'nova') {
            return $this->telaLucroAbas(request(), (int) $business_id, (string) ($by ?: 'product'));
        }

        $query = $this->consultaLucro((int) $business_id, (string) $by, request()->only(['location_id', 'start_date', 'end_date']));

        if ($by == 'day') {
            $results = $query->addSelect(DB::raw('DAYNAME(sale.transaction_date) as day'))
                ->groupBy(DB::raw('DAYOFWEEK(sale.transaction_date)'))
                ->get();

            $profits = [];
            foreach ($results as $result) {
                $profits[strtolower($result->day)] = $result->gross_profit;
            }
            $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

            return view('report.partials.profit_by_day')->with(compact('profits', 'days'));
        }

        $datatable = Datatables::of($query);

        if (in_array($by, ['invoice'])) {
            $datatable->editColumn('gross_profit', function ($row) {
                $profit = $this->lucroDaLinha($row, 'invoice');
                $html = '<span class="gross-profit" data-orig-value="'.$profit.'" >'.$this->transactionUtil->num_f($profit, true).'</span>';

                return $html;
            });
        } else {
            $datatable->editColumn(
                'gross_profit',
                function ($row) {
                    return '<span class="gross-profit" data-orig-value="'.$row->gross_profit.'">'.$this->transactionUtil->num_f($row->gross_profit, true).'</span>';
                });
        }

        if ($by == 'category') {
            $datatable->editColumn(
                'category',
                '{{$category ?? __("lang_v1.uncategorized")}}'
            );
        }
        if ($by == 'brand') {
            $datatable->editColumn(
                'brand',
                '{{$brand ?? __("report.others")}}'
            );
        }

        if ($by == 'date') {
            $datatable->editColumn('transaction_date', '{{@format_date($transaction_date)}}');
        }

        if ($by == 'product') {
            $datatable->filterColumn(
                 'product',
                 function ($query, $keyword) {
                     // Termo de busca por binding: antes ia cru na string do SQL (injeção).
                     $query->whereRaw("IF(P.type='variable', CONCAT(P.name, ' - ', PV.name, ' - ', V.name, ' (', V.sub_sku, ')'), CONCAT(P.name, ' (', P.sku, ')')) LIKE ?", ["%{$keyword}%"]);
                 });
        }
        $raw_columns = ['gross_profit'];

        if ($by == 'customer') {
            $datatable->editColumn('customer', '@if(!empty($supplier_business_name)) {{$supplier_business_name}}, <br> @endif {{$customer}}');
            $raw_columns[] = 'customer';
        }

        if ($by == 'invoice') {
            $datatable->editColumn('invoice_no', function ($row) {
                return '<a data-href="'.action([\App\Http\Controllers\SellController::class, 'show'], [$row->transaction_id])
                            .'" href="#" data-container=".view_modal" class="btn-modal">'.$row->invoice_no.'</a>';
            });
            $raw_columns[] = 'invoice_no';
        }

        return $datatable->rawColumns($raw_columns)
                  ->make(true);
    }

    /**
     * Lucro por produto / categoria / marca / local / venda / data / cliente — a consulta das abas da página de lucro e
     * prejuízo (lucro bruto por item, inclusive a conta do combo), usada pelo DataTable da Blade e pela tela nova
     * (playbook sistema/07). Corpo movido sem mudança de getProfit (a aba "por dia" agrupa por cima desta consulta).
     *
     * @param  array<string, mixed>  $filtros  location_id, start_date, end_date
     * @return \Illuminate\Database\Eloquent\Builder<\App\TransactionSellLine>
     */
    private function consultaLucro(int $business_id, string $by, array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $query = TransactionSellLine::join('transactions as sale', 'transaction_sell_lines.transaction_id', '=', 'sale.id')
            ->leftjoin('transaction_sell_lines_purchase_lines as TSPL', 'transaction_sell_lines.id', '=', 'TSPL.sell_line_id')
            ->leftjoin(
                'purchase_lines as PL',
                'TSPL.purchase_line_id',
                '=',
                'PL.id'
            )
            ->where('sale.type', 'sell')
            ->where('sale.status', 'final')
            ->join('products as P', 'transaction_sell_lines.product_id', '=', 'P.id')
            ->where('sale.business_id', $business_id)
            ->where('transaction_sell_lines.children_type', '!=', 'combo');
        // P-154 — bonificação não é venda lucrativa (mesmo critério do lucro bruto do core).
        \App\Transaction::filtrarSemBonificacao($query, 'sale.sub_type');
        //If type combo: find childrens, sale price parent - get PP of childrens
        $query->select(DB::raw('SUM(IF (TSPL.id IS NULL AND P.type="combo", ( 
            SELECT Sum((tspl2.quantity - tspl2.qty_returned) * (tsl.unit_price_inc_tax - pl2.purchase_price_inc_tax)) AS total
                FROM transaction_sell_lines AS tsl
                    JOIN transaction_sell_lines_purchase_lines AS tspl2
                ON tsl.id=tspl2.sell_line_id 
                JOIN purchase_lines AS pl2 
                ON tspl2.purchase_line_id = pl2.id 
                WHERE tsl.parent_sell_line_id = transaction_sell_lines.id), IF(P.enable_stock=0,(transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) * transaction_sell_lines.unit_price_inc_tax,   
                (TSPL.quantity - TSPL.qty_returned) * (transaction_sell_lines.unit_price_inc_tax - PL.purchase_price_inc_tax)) )) AS gross_profit')
            );

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('sale.location_id', $permitted_locations);
        }

        if (! empty($filtros['location_id'] ?? null)) {
            $query->where('sale.location_id', $filtros['location_id']);
        }

        if (! empty($filtros['start_date'] ?? null) && ! empty($filtros['end_date'] ?? null)) {
            $start = $filtros['start_date'];
            $end = $filtros['end_date'];
            $query->whereDate('sale.transaction_date', '>=', $start)
                        ->whereDate('sale.transaction_date', '<=', $end);
        }

        if ($by == 'product') {
            $query->join('variations as V', 'transaction_sell_lines.variation_id', '=', 'V.id')
                ->leftJoin('product_variations as PV', 'PV.id', '=', 'V.product_variation_id')
                ->addSelect(DB::raw("IF(P.type='variable', CONCAT(P.name, ' - ', PV.name, ' - ', V.name, ' (', V.sub_sku, ')'), CONCAT(P.name, ' (', P.sku, ')')) as product"))
                ->groupBy('V.id');
        }

        if ($by == 'category') {
            $query->join('variations as V', 'transaction_sell_lines.variation_id', '=', 'V.id')
                ->leftJoin('categories as C', 'C.id', '=', 'P.category_id')
                ->addSelect('C.name as category')
                ->groupBy('C.id');
        }

        if ($by == 'brand') {
            $query->join('variations as V', 'transaction_sell_lines.variation_id', '=', 'V.id')
                ->leftJoin('brands as B', 'B.id', '=', 'P.brand_id')
                ->addSelect('B.name as brand')
                ->groupBy('B.id');
        }

        if ($by == 'location') {
            $query->join('business_locations as L', 'sale.location_id', '=', 'L.id')
                ->addSelect('L.name as location')
                ->groupBy('L.id');
        }

        if ($by == 'invoice') {
            $query->addSelect(
                'sale.invoice_no',
                'sale.id as transaction_id',
                'sale.discount_type',
                'sale.discount_amount',
                'sale.total_before_tax'
            )
                ->groupBy('sale.invoice_no');
        }

        if ($by == 'date') {
            $query->addSelect('sale.transaction_date')
                ->groupBy(DB::raw('DATE(sale.transaction_date)'));
        }

        if ($by == 'customer') {
            $query->join('contacts as CU', 'sale.contact_id', '=', 'CU.id')
            ->addSelect('CU.name as customer', 'CU.supplier_business_name')
                ->groupBy('sale.contact_id');
        }

        return $query;
    }

    /**
     * Lucro de uma linha da aba: na aba "por venda" desconta o desconto da venda (percentual sobre o total sem
     * imposto, ou fixo) — a conta que o editColumn do DataTable fazia, movida sem mudança.
     */
    private function lucroDaLinha(object $row, string $by): float
    {
        if ($by !== 'invoice') {
            return (float) $row->gross_profit;
        }

        $discount = $row->discount_amount;
        if ($row->discount_type == 'percentage') {
            $discount = ($row->discount_amount * $row->total_before_tax) / 100;
        }

        return (float) ($row->gross_profit - $discount);
    }

    /**
     * Tela nova das abas de lucro: a aba escolhida, 25 por página na ordem do DataTable da Blade (a coluna da aba,
     * crescente), com o lucro de cada linha pela mesma conta (lucroDaLinha) e o rodapé somando a página. A aba "por
     * dia" traz os sete dias, como o partial da Blade. Período padrão = ano fiscal atual.
     */
    private function telaLucroAbas(Request $request, int $business_id, string $by): \Inertia\Response
    {
        $abas = ['product', 'category', 'brand', 'location', 'invoice', 'date', 'customer', 'day'];
        $by = in_array($by, $abas, true) ? $by : 'product';
        $fy = $this->businessUtil->getCurrentFinancialYear($business_id);
        $filtros = [
            'location_id' => (string) $request->query('location_id', ''),
            'start_date' => $this->dataIsoOu((string) $request->query('start_date', ''), (string) $fy['start']),
            'end_date' => $this->dataIsoOu((string) $request->query('end_date', ''), (string) $fy['end']),
        ];
        $query = $this->consultaLucro($business_id, $by, $filtros);

        if ($by === 'day') {
            // Como a aba da Blade: os sete dias, com zero onde não houve venda.
            $porDia = [];
            foreach ($query->addSelect(DB::raw('DAYNAME(sale.transaction_date) as day'))->groupBy(DB::raw('DAYOFWEEK(sale.transaction_date)'))->toBase()->get() as $r) {
                $porDia[strtolower((string) $r->day)] = (float) $r->gross_profit;
            }
            $linhas = collect(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'])
                ->map(fn (string $d) => ['rotulo' => (string) __('lang_v1.'.$d), 'lucro' => $porDia[$d] ?? 0.0])->values();
            $paginacao = ['atual' => 1, 'ultima' => 1, 'total' => 7];
        } else {
            $ordem = ['product' => 'product', 'category' => 'C.name', 'brand' => 'B.name', 'location' => 'L.name',
                'invoice' => 'sale.invoice_no', 'date' => 'sale.transaction_date', 'customer' => 'CU.name'][$by];
            $pagina = $query->orderBy($ordem, 'asc')->toBase()->paginate(25)->withQueryString();
            $linhas = collect($pagina->items())->map(fn (\stdClass $r): array => [
                'rotulo' => match ($by) {
                    'product' => (string) $r->product,
                    'category' => (string) ($r->category ?? __('lang_v1.uncategorized')),
                    'brand' => (string) ($r->brand ?? __('report.others')),
                    'location' => (string) $r->location,
                    'invoice' => (string) $r->invoice_no,
                    'date' => (string) $this->productUtil->format_date($r->transaction_date),
                    default => trim((! empty($r->supplier_business_name) ? $r->supplier_business_name.', ' : '').$r->customer),
                },
                'lucro' => $this->lucroDaLinha($r, $by),
            ])->values();
            $paginacao = ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()];
        }

        return Inertia::render('Relatorios/LucroAbas/Index', [
            'aba' => $by,
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página.
            'rodape' => ['lucro' => (float) $linhas->sum('lucro')],
            'paginacao' => $paginacao,
            'filtros' => $filtros,
            'locais' => collect(BusinessLocation::forDropdown($business_id, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Shows items report from sell purchase mapping table
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function itemsReport()
    {
        $business_id = request()->session()->get('user.business_id');

        if ($this->abreATelaNova(request())) {
            return $this->telaItens(request(), (int) $business_id);
        }

        if (request()->ajax()) {
            $query = $this->consultaItens((int) $business_id, request()->only(self::FILTROS_ITENS));

            $ve_custo = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve((int) $business_id);

            return Datatables::of($query)
                ->blacklist($ve_custo ? ['password'] : ['PL.purchase_price_inc_tax', 'purchase_price', 'stock_adjustment_price', 'selling_price'])
                ->removeColumn(...($ve_custo ? [] : ['stock_adjustment_price']))
                ->editColumn('product_name', function ($row) {
                    $product_name = $row->product_name;
                    if ($row->product_type == 'variable') {
                        $product_name .= ' - '.$row->product_variation.' - '.$row->variation_name;
                    }

                    return $product_name;
                })
                ->editColumn('purchase_date', '{{@format_datetime($purchase_date)}}')
                ->editColumn('purchase_ref_no', function ($row) {
                    $html = $row->purchase_type == 'purchase' ? '<a data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'show'], [$row->purchase_id])
                            .'" href="#" data-container=".view_modal" class="btn-modal">'.$row->purchase_ref_no.'</a>' : $row->purchase_ref_no;
                    if ($row->purchase_type == 'opening_stock') {
                        $html .= '('.__('lang_v1.opening_stock').')';
                    }

                    return $html;
                })
                ->editColumn('purchase_price', function ($row) use ($ve_custo) {
                    return ! $ve_custo ? '—' : '<span 
                    class="purchase_price" data-orig-value="'.$row->purchase_price.'">'.
                    $this->transactionUtil->num_f($row->purchase_price, true).'</span>';
                })
                ->editColumn('sell_date', '@if(!empty($sell_line_id)) {{@format_datetime($sell_date)}} @else {{@format_datetime($stock_adjustment_date)}} @endif')

                ->editColumn('sale_invoice_no', function ($row) {
                    $invoice_no = ! empty($row->sell_line_id) ? $row->sale_invoice_no : $row->stock_adjustment_ref_no.'<br><small>('.__('stock_adjustment.stock_adjustment').'</small)>';

                    return $invoice_no;
                })
                ->editColumn('quantity', function ($row) {
                    $html = '<span data-is_quantity="true" class="display_currency quantity" data-currency_symbol=false data-orig-value="'.(float) $row->quantity.'" data-unit="'.$row->unit.'" >'.(float) $row->quantity.'</span> '.$row->unit;

                    if (empty($row->sell_line_id)) {
                        $html .= '<br><small>('.__('stock_adjustment.stock_adjustment').'</small)>';
                    }
                    if ($row->qty_returned > 0) {
                        $html .= '<small><i>(<span data-is_quantity="true" class="display_currency" data-currency_symbol=false>'.(float) $row->quantity.'</span> '.$row->unit.' '.__('lang_v1.returned').')</i></small>';
                    }

                    return $html;
                })
                 ->editColumn('selling_price', function ($row) use ($ve_custo) {
                     // No ajuste, na transferência e na fabricação, este preço é o de compra.
                     if (! $ve_custo && $row->saida !== 'sell') {
                         return '—';
                     }
                     $selling_price = ! empty($row->sell_line_id) ? $row->selling_price : $row->stock_adjustment_price;

                     return '<span class="row_selling_price" data-orig-value="'.$selling_price.
                      '">'.$this->transactionUtil->num_f($selling_price, true).'</span>';
                 })

                 ->addColumn('subtotal', function ($row) use ($ve_custo) {
                     if (! $ve_custo && $row->saida !== 'sell') {
                         return '—';
                     }
                     $selling_price = ! empty($row->sell_line_id) ? $row->selling_price : $row->stock_adjustment_price;
                     $subtotal = $selling_price * $row->quantity;

                     return '<span class="row_subtotal" data-orig-value="'.$subtotal.'">'.
                     $this->transactionUtil->num_f($subtotal, true).'</span>';
                 })
                 ->editColumn('supplier', '@if(!empty($supplier_business_name))
                 {{$supplier_business_name}},<br> @endif {{$supplier}}')
                 ->editColumn('customer', '@if(!empty($customer_business_name))
                 {{$customer_business_name}},<br> @endif {{$customer}}')
                ->filterColumn('sale_invoice_no', function ($query, $keyword) {
                    $query->where('sale.invoice_no', 'like', ["%{$keyword}%"])
                          ->orWhere('stock_adjustment.ref_no', 'like', ["%{$keyword}%"]);
                })

                ->rawColumns(['subtotal', 'selling_price', 'quantity', 'purchase_price', 'sale_invoice_no', 'purchase_ref_no', 'supplier', 'customer'])
                ->make(true);
        }

        $suppliers = Contact::suppliersDropdown($business_id, false);
        $customers = Contact::customersDropdown($business_id, false);
        $business_locations = BusinessLocation::forDropdown($business_id);

        return view('report.items_report')->with(compact('suppliers', 'customers', 'business_locations'));
    }

    /**
     * Shows purchase report
     *
     * @return \Illuminate\Http\Response
     */
    public function purchaseReport()
    {
        if ((! auth()->user()->can('purchase.view') && ! auth()->user()->can('purchase.create') && ! auth()->user()->can('view_own_purchase')) || empty(config('constants.show_report_606'))) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');
        if (request()->ajax()) {
            $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);
            $purchases = Transaction::leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')
                    ->join(
                        'business_locations AS BS',
                        'transactions.location_id',
                        '=',
                        'BS.id'
                    )
                    ->leftJoin(
                        'transaction_payments AS TP',
                        'transactions.id',
                        '=',
                        'TP.transaction_id'
                    )
                    ->where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'purchase')
                    ->with(['payment_lines'])
                    ->select(
                        'transactions.id',
                        'transactions.ref_no',
                        'contacts.name',
                        'contacts.contact_id',
                        'final_total',
                        'total_before_tax',
                        'discount_amount',
                        'discount_type',
                        'tax_amount',
                        DB::raw('DATE_FORMAT(transaction_date, "%Y/%m") as purchase_year_month'),
                        DB::raw('DATE_FORMAT(transaction_date, "%d") as purchase_day')
                    )
                    ->groupBy('transactions.id');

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

            return Datatables::of($purchases)
                ->removeColumn('id')
                ->editColumn(
                    'final_total',
                    '<span class="display_currency final_total" data-currency_symbol="true" data-orig-value="{{$final_total}}">{{$final_total}}</span>'
                )
                ->editColumn(
                    'total_before_tax',
                    '<span class="display_currency total_before_tax" data-currency_symbol="true" data-orig-value="{{$total_before_tax}}">{{$total_before_tax}}</span>'
                )
                ->editColumn(
                    'tax_amount',
                    '<span class="display_currency tax_amount" data-currency_symbol="true" data-orig-value="{{$tax_amount}}">{{$tax_amount}}</span>'
                )
                ->editColumn(
                    'discount_amount',
                    function ($row) {
                        $discount = ! empty($row->discount_amount) ? $row->discount_amount : 0;

                        if (! empty($discount) && $row->discount_type == 'percentage') {
                            $discount = $row->total_before_tax * ($discount / 100);
                        }

                        return '<span class="display_currency total-discount" data-currency_symbol="true" data-orig-value="'.$discount.'">'.$discount.'</span>';
                    }
                )
                ->addColumn('payment_year_month', function ($row) {
                    $year_month = '';
                    if (! empty($row->payment_lines->first())) {
                        $year_month = \Carbon::parse($row->payment_lines->first()->paid_on)->format('Y/m');
                    }

                    return $year_month;
                })
                ->addColumn('payment_day', function ($row) {
                    $payment_day = '';
                    if (! empty($row->payment_lines->first())) {
                        $payment_day = \Carbon::parse($row->payment_lines->first()->paid_on)->format('d');
                    }

                    return $payment_day;
                })
                ->addColumn('payment_method', function ($row) use ($payment_types) {
                    $methods = array_unique($row->payment_lines->pluck('method')->toArray());
                    $count = count($methods);
                    $payment_method = '';
                    if ($count == 1) {
                        $payment_method = $payment_types[$methods[0]];
                    } elseif ($count > 1) {
                        $payment_method = __('lang_v1.checkout_multi_pay');
                    }

                    $html = ! empty($payment_method) ? '<span class="payment-method" data-orig-value="'.$payment_method.'" data-status-name="'.$payment_method.'">'.$payment_method.'</span>' : '';

                    return $html;
                })
                ->setRowAttr([
                    'data-href' => function ($row) {
                        if (auth()->user()->can('purchase.view')) {
                            return  action([\App\Http\Controllers\PurchaseController::class, 'show'], [$row->id]);
                        } else {
                            return '';
                        }
                    }, ])
                ->rawColumns(['final_total', 'total_before_tax', 'tax_amount', 'discount_amount', 'payment_method'])
                ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown($business_id);
        $suppliers = Contact::suppliersDropdown($business_id, false);
        $orderStatuses = $this->productUtil->orderStatuses();

        return view('report.purchase_report')
            ->with(compact('business_locations', 'suppliers', 'orderStatuses'));
    }

    /**
     * Shows sale report
     *
     * @return \Illuminate\Http\Response
     */
    public function saleReport()
    {
        if ((! auth()->user()->can('sell.view') && ! auth()->user()->can('sell.create') && ! auth()->user()->can('direct_sell.access') && ! auth()->user()->can('view_own_sell_only')) || empty(config('constants.show_report_607'))) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $business_locations = BusinessLocation::forDropdown($business_id, false);
        $customers = Contact::customersDropdown($business_id, false);

        return view('report.sale_report')
            ->with(compact('business_locations', 'customers'));
    }

    /**
     * Calculates stock values
     *
     * @return array
     */
    public function getStockValue()
    {
        // O resumo do topo do relatório de estoque é valor do estoque: a Blade só o mostra a quem tem stock_report.view E
        // view_product_stock_value (stock_report.blade.php, bloco @can). O endpoint não conferia nenhuma das duas.
        // Único chamador: get_stock_value() em public/js/report.js, só na página de estoque; sem handler global de erro,
        // o 403 é silencioso para quem não tem a 2ª permissão (os campos nem existem na tela dele).
        if (! auth()->user()->can('stock_report.view') || ! app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veValorDoEstoque()) {
            abort(403, 'Unauthorized action.');
        }

        return $this->resumoDoEstoque((int) request()->session()->get('user.business_id'), request()->input('location_id'), request()->all());
    }

    /**
     * Resumo do estoque (pela compra, pela venda, lucro potencial e margem), pedido pela clássica e pela tela nova.
     * Corpo movido de getStockValue sem mudança de conta.
     *
     * @param  mixed  $location_id
     * @param  array<string, mixed>  $entrada  category_id, sub_category_id, brand_id, unit_id
     * @return array<string, float|int>
     */
    private function resumoDoEstoque(int $business_id, $location_id, array $entrada): array
    {
        $end_date = \Carbon::now()->format('Y-m-d');
        $filters = array_intersect_key($entrada, array_flip(['category_id', 'sub_category_id', 'brand_id', 'unit_id']));

        $permitted_locations = auth()->user()->permitted_locations();
        //Get Closing stock
        $closing_stock_by_pp = $this->transactionUtil->getOpeningClosingStock(
            $business_id,
            $end_date,
            $location_id,
            false,
            false,
            $filters,
            $permitted_locations
        );
        $closing_stock_by_sp = $this->transactionUtil->getOpeningClosingStock(
            $business_id,
            $end_date,
            $location_id,
            false,
            true,
            $filters,
            $permitted_locations
        );
        $potential_profit = $closing_stock_by_sp - $closing_stock_by_pp;
        $profit_margin = empty($closing_stock_by_sp) ? 0 : ($potential_profit / $closing_stock_by_sp) * 100;

        return [
            'closing_stock_by_pp' => $closing_stock_by_pp,
            'closing_stock_by_sp' => $closing_stock_by_sp,
            'potential_profit' => $potential_profit,
            'profit_margin' => $profit_margin,
        ];
    }

    public function activityLog()
    {
        $business_id = request()->session()->get('user.business_id');
        $transaction_types = [
            'contact' => __('report.contact'),
            'user' => __('report.user'),
            'sell' => __('sale.sale'),
            'purchase' => __('lang_v1.purchase'),
            'sales_order' => __('lang_v1.sales_order'),
            'purchase_order' => __('lang_v1.purchase_order'),
            'sell_return' => __('lang_v1.sell_return'),
            'purchase_return' => __('lang_v1.purchase_return'),
            'sell_transfer' => __('lang_v1.stock_transfer'),
            'stock_adjustment' => __('stock_adjustment.stock_adjustment'),
            'expense' => __('lang_v1.expense'),
        ];

        if (request()->ajax()) {
            $activities = Activity::with(['subject'])
                                ->leftjoin('users as u', 'u.id', '=', 'activity_log.causer_id')
                                ->where('activity_log.business_id', $business_id)
                                ->select(
                                    'activity_log.*',
                                    DB::raw("CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) as created_by")
                                );

            if (! empty(request()->start_date) && ! empty(request()->end_date)) {
                $start = request()->start_date;
                $end = request()->end_date;
                $activities->whereDate('activity_log.created_at', '>=', $start)
                            ->whereDate('activity_log.created_at', '<=', $end);
            }

            if (! empty(request()->user_id)) {
                $activities->where('causer_id', request()->user_id);
            }

            $subject_type = request()->subject_type;
            if (! empty($subject_type)) {
                if ($subject_type == 'contact') {
                    $activities->where('subject_type', \App\Contact::class);
                } elseif ($subject_type == 'user') {
                    $activities->where('subject_type', \App\User::class);
                } elseif (in_array($subject_type, ['sell', 'purchase',
                    'sales_order', 'purchase_order', 'sell_return', 'purchase_return', 'sell_transfer', 'expense', 'purchase_order', ])) {
                    $activities->where('subject_type', \App\Transaction::class);
                    $activities->whereHasMorph('subject', Transaction::class, function ($q) use ($subject_type) {
                        $q->where('type', $subject_type);
                    });
                }
            }

            $sell_statuses = Transaction::sell_statuses();
            $sales_order_statuses = Transaction::sales_order_statuses(true);
            $purchase_statuses = $this->transactionUtil->orderStatuses();
            $shipping_statuses = $this->transactionUtil->shipping_statuses();

            $statuses = array_merge($sell_statuses, $sales_order_statuses, $purchase_statuses);

            return Datatables::of($activities)
                            ->editColumn('created_at', '{{@format_datetime($created_at)}}')
                            ->editColumn('created_by', fn ($row) => ($por = \App\Observers\ActivityCauserKindObserver::feitoPor($row)) !== null ? 'Suporte · '.$por.', na conta de '.trim((string) $row->created_by) : $row->created_by)
                            ->addColumn('subject_type', function ($row) use ($transaction_types) {
                                $subject_type = '';
                                if ($row->subject_type == \App\Contact::class) {
                                    $subject_type = __('contact.contact');
                                } elseif ($row->subject_type == \App\User::class) {
                                    $subject_type = __('report.user');
                                } elseif ($row->subject_type == \App\Transaction::class && ! empty($row->subject->type)) {
                                    $subject_type = isset($transaction_types[$row->subject->type]) ? $transaction_types[$row->subject->type] : '';
                                } elseif (($row->subject_type == \App\TransactionPayment::class)) {
                                    $subject_type = __('lang_v1.payment');
                                }

                                return $subject_type;
                            })
                            ->addColumn('note', function ($row) use ($statuses, $shipping_statuses) {
                                $html = '';
                                if (! empty($row->subject->ref_no)) {
                                    $html .= __('purchase.ref_no').': '.$row->subject->ref_no.'<br>';
                                }
                                if (! empty($row->subject->invoice_no)) {
                                    $html .= __('sale.invoice_no').': '.$row->subject->invoice_no.'<br>';
                                }
                                if ($row->subject_type == \App\Transaction::class && ! empty($row->subject) && in_array($row->subject->type, ['sell', 'purchase'])) {
                                    $html .= view('sale_pos.partials.activity_row', ['activity' => $row, 'statuses' => $statuses, 'shipping_statuses' => $shipping_statuses])->render();
                                } else {
                                    $update_note = $row->getExtraProperty('update_note');
                                    if (! empty($update_note) && ! is_array($update_note)) {
                                        $html .= $update_note;
                                    }
                                }

                                if ($row->description == 'contact_deleted') {
                                    $html .= $row->getExtraProperty('supplier_business_name') ?? '';
                                    $html .= '<br>';
                                }

                                if (! empty($row->getExtraProperty('name'))) {
                                    $html .= __('user.name').': '.$row->getExtraProperty('name').'<br>';
                                }

                                if (! empty($row->getExtraProperty('id'))) {
                                    $html .= 'id: '.$row->getExtraProperty('id').'<br>';
                                }
                                if (! empty($row->getExtraProperty('invoice_no'))) {
                                    $html .= __('sale.invoice_no').': '.$row->getExtraProperty('invoice_no');
                                }

                                if (! empty($row->getExtraProperty('ref_no'))) {
                                    $html .= __('purchase.ref_no').': '.$row->getExtraProperty('ref_no');
                                }

                                return $html;
                            })
                            ->filterColumn('created_by', function ($query, $keyword) {
                                $query->whereRaw("CONCAT(COALESCE(surname, ''), ' ', COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) like ?", ["%{$keyword}%"]);
                            })
                            ->editColumn('description', function ($row) {
                                return __('lang_v1.'.$row->description);
                            })
                            ->rawColumns(['note'])
                            ->make(true);
        }

        $users = User::allUsersDropdown($business_id, false);

        return view('report.activity_log')->with(compact('users', 'transaction_types'));
    }

    public function gstSalesReport(Request $request)
    {
        if (! auth()->user()->can('tax_report.view') || empty(config('constants.enable_gst_report_india'))) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $taxes = TaxRate::where('business_id', $business_id)
                        ->where('is_tax_group', 0)
                        ->select(['id', 'name', 'amount'])
                        ->get()
                        ->toArray();

        if ($request->ajax()) {
            $query = TransactionSellLine::join(
                'transactions as t',
                'transaction_sell_lines.transaction_id',
                '=',
                't.id'
            )
                ->join('contacts as c', 't.contact_id', '=', 'c.id')
                ->join('products as p', 'transaction_sell_lines.product_id', '=', 'p.id')
                ->leftjoin('categories as cat', 'p.category_id', '=', 'cat.id')
                ->leftjoin('tax_rates as tr', 'transaction_sell_lines.tax_id', '=', 'tr.id')
                ->leftjoin('units as u', 'p.unit_id', '=', 'u.id')
                ->where('t.business_id', $business_id)
                ->where('t.type', 'sell')
                ->where('t.status', 'final')
                ->select(
                    'c.name as customer',
                    'c.supplier_business_name',
                    'c.contact_id',
                    'c.tax_number',
                    'cat.short_code',
                    't.id as transaction_id',
                    't.invoice_no',
                    't.transaction_date as transaction_date',
                    'transaction_sell_lines.unit_price_before_discount as unit_price',
                    'transaction_sell_lines.unit_price as unit_price_after_discount',
                    DB::raw('(transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) as sell_qty'),
                    'transaction_sell_lines.line_discount_type as discount_type',
                    'transaction_sell_lines.line_discount_amount as discount_amount',
                    'transaction_sell_lines.item_tax',
                    'tr.amount as tax_percent',
                    'tr.is_tax_group',
                    'transaction_sell_lines.tax_id',
                    'u.short_name as unit',
                    'transaction_sell_lines.parent_sell_line_id',
                    DB::raw('((transaction_sell_lines.quantity- transaction_sell_lines.quantity_returned) * transaction_sell_lines.unit_price_inc_tax) as line_total'),
                )
                ->groupBy('transaction_sell_lines.id');

            $start_date = $request->get('start_date');
            $end_date = $request->get('end_date');
            if (! empty($start_date) && ! empty($end_date)) {
                $query->where('t.transaction_date', '>=', $start_date)
                    ->where('t.transaction_date', '<=', $this->fimDoPeriodo((string) $end_date));
            }

            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $query->whereIn('t.location_id', $permitted_locations);
            }

            $location_id = $request->get('location_id', null);
            if (! empty($location_id)) {
                $query->where('t.location_id', $location_id);
            }

            $customer_id = $request->get('customer_id', null);
            if (! empty($customer_id)) {
                $query->where('t.contact_id', $customer_id);
            }

            $datatable = Datatables::of($query);

            $raw_cols = ['invoice_no', 'taxable_value', 'discount_amount', 'unit_price', 'tax', 'customer', 'line_total'];
            $group_taxes_array = TaxRate::groupTaxes($business_id);
            $group_taxes = [];
            foreach ($group_taxes_array as $group_tax) {
                foreach ($group_tax['sub_taxes'] as $sub_tax) {
                    $group_taxes[$group_tax->id]['sub_taxes'][$sub_tax->id] = $sub_tax;
                }
            }
            foreach ($taxes as $tax) {
                $col = 'tax_'.$tax['id'];
                $raw_cols[] = $col;
                $datatable->addColumn($col, function ($row) use ($tax, $col, $group_taxes) {
                    $sub_tax_share = 0;
                    if ($row->is_tax_group == 1 && array_key_exists($tax['id'], $group_taxes[$row->tax_id]['sub_taxes'])) {
                        $sub_tax_share = $this->transactionUtil->calc_percentage($row->unit_price_after_discount, $group_taxes[$row->tax_id]['sub_taxes'][$tax['id']]->amount) * $row->sell_qty;
                    }

                    if ($sub_tax_share > 0) {
                        //ignore child sell line of combo product
                        $class = is_null($row->parent_sell_line_id) ? $col : '';

                        return '<span class="'.$class.'" data-orig-value="'.$sub_tax_share.'">'.$this->transactionUtil->num_f($sub_tax_share).'</span>';
                    } else {
                        return '';
                    }
                });
            }

            return $datatable->addColumn('taxable_value', function ($row) {
                $taxable_value = $row->unit_price_after_discount * $row->sell_qty;
                //ignore child sell line of combo product
                $class = is_null($row->parent_sell_line_id) ? 'taxable_value' : '';

                return '<span class="'.$class.'"data-orig-value="'.$taxable_value.'">'.$this->transactionUtil->num_f($taxable_value).'</span>';
            })
                 ->editColumn('invoice_no', function ($row) {
                     return '<a data-href="'.action([\App\Http\Controllers\SellController::class, 'show'], [$row->transaction_id])
                            .'" href="#" data-container=".view_modal" class="btn-modal">'.$row->invoice_no.'</a>';
                 })
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->editColumn('sell_qty', function ($row) {
                    return $this->transactionUtil->num_f($row->sell_qty, false, null, true).' '.$row->unit;
                })
                ->editColumn('unit_price', function ($row) {
                    return '<span data-orig-value="'.$row->unit_price.'">'.$this->transactionUtil->num_f($row->unit_price).'</span>';
                })
                ->editColumn('line_total', function ($row) {
                    return '<span data-orig-value="'.$row->line_total.'">'.$this->transactionUtil->num_f($row->line_total).'</span>';
                })
                ->editColumn(
                    'discount_amount',
                    function ($row) {
                        $discount = ! empty($row->discount_amount) ? $row->discount_amount : 0;

                        if (! empty($discount) && $row->discount_type == 'percentage') {
                            $discount = $row->unit_price * ($discount / 100);
                        }

                        return $this->transactionUtil->num_f($discount);
                    }
                )
                ->editColumn('tax_percent', '@if(!empty($tax_percent)){{@num_format($tax_percent)}}% @endif
                    ')
                ->editColumn('customer', '@if(!empty($supplier_business_name)) {{$supplier_business_name}},<br>@endif {{$customer}}')
                ->rawColumns($raw_cols)
                ->make(true);
        }

        $customers = Contact::customersDropdown($business_id);

        return view('report.gst_sales_report')->with(compact('customers', 'taxes'));
    }

    public function gstPurchaseReport(Request $request)
    {
        if (! auth()->user()->can('tax_report.view') || empty(config('constants.enable_gst_report_india'))) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $taxes = TaxRate::where('business_id', $business_id)
                        ->where('is_tax_group', 0)
                        ->select(['id', 'name', 'amount'])
                        ->get()
                        ->toArray();

        if ($request->ajax()) {
            $query = PurchaseLine::join(
                'transactions as t',
                'purchase_lines.transaction_id',
                '=',
                't.id'
            )
                ->join('contacts as c', 't.contact_id', '=', 'c.id')
                ->join('products as p', 'purchase_lines.product_id', '=', 'p.id')
                ->leftjoin('categories as cat', 'p.category_id', '=', 'cat.id')
                ->leftjoin('tax_rates as tr', 'purchase_lines.tax_id', '=', 'tr.id')
                ->leftjoin('units as u', 'p.unit_id', '=', 'u.id')
                ->where('t.business_id', $business_id)
                ->where('t.type', 'purchase')
                ->where('t.status', 'received')
                ->select(
                    'c.name as supplier',
                    'c.supplier_business_name',
                    'c.contact_id',
                    'c.tax_number',
                    'cat.short_code',
                    't.id as transaction_id',
                    't.ref_no',
                    't.transaction_date as transaction_date',
                    'purchase_lines.pp_without_discount as unit_price',
                    'purchase_lines.purchase_price as unit_price_after_discount',
                    DB::raw('(purchase_lines.quantity - purchase_lines.quantity_returned) as purchase_qty'),
                    'purchase_lines.discount_percent',
                    'purchase_lines.item_tax',
                    'tr.amount as tax_percent',
                    'tr.is_tax_group',
                    'purchase_lines.tax_id',
                    'u.short_name as unit',
                    DB::raw('((purchase_lines.quantity- purchase_lines.quantity_returned) * purchase_lines.purchase_price_inc_tax) as line_total')
                )
                ->groupBy('purchase_lines.id');

            $start_date = $request->get('start_date');
            $end_date = $request->get('end_date');
            if (! empty($start_date) && ! empty($end_date)) {
                $query->where('t.transaction_date', '>=', $start_date)
                    ->where('t.transaction_date', '<=', $this->fimDoPeriodo((string) $end_date));
            }

            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $query->whereIn('t.location_id', $permitted_locations);
            }

            $location_id = $request->get('location_id', null);
            if (! empty($location_id)) {
                $query->where('t.location_id', $location_id);
            }

            $supplier_id = $request->get('supplier_id', null);
            if (! empty($supplier_id)) {
                $query->where('t.contact_id', $supplier_id);
            }

            $datatable = Datatables::of($query);

            $raw_cols = ['ref_no', 'taxable_value', 'discount_amount', 'unit_price', 'tax', 'supplier', 'line_total'];
            $group_taxes_array = TaxRate::groupTaxes($business_id);
            $group_taxes = [];
            foreach ($group_taxes_array as $group_tax) {
                foreach ($group_tax['sub_taxes'] as $sub_tax) {
                    $group_taxes[$group_tax->id]['sub_taxes'][$sub_tax->id] = $sub_tax;
                }
            }
            foreach ($taxes as $tax) {
                $col = 'tax_'.$tax['id'];
                $raw_cols[] = $col;
                $datatable->addColumn($col, function ($row) use ($tax, $group_taxes) {
                    $sub_tax_share = 0;
                    if ($row->is_tax_group == 1 && array_key_exists($tax['id'], $group_taxes[$row->tax_id]['sub_taxes'])) {
                        $sub_tax_share = $this->transactionUtil->calc_percentage($row->unit_price_after_discount, $group_taxes[$row->tax_id]['sub_taxes'][$tax['id']]->amount) * $row->purchase_qty;
                    }

                    if ($sub_tax_share > 0) {
                        return '<span data-orig-value="'.$sub_tax_share.'">'.$this->transactionUtil->num_f($sub_tax_share).'</span>';
                    } else {
                        return '';
                    }
                });
            }

            return $datatable->addColumn('taxable_value', function ($row) {
                $taxable_value = $row->unit_price_after_discount * $row->purchase_qty;

                return '<span class="taxable_value"data-orig-value="'.$taxable_value.'">'.$this->transactionUtil->num_f($taxable_value).'</span>';
            })
                 ->editColumn('ref_no', function ($row) {
                     return '<a data-href="'.action([\App\Http\Controllers\PurchaseController::class, 'show'], [$row->transaction_id])
                            .'" href="#" data-container=".view_modal" class="btn-modal">'.$row->ref_no.'</a>';
                 })
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->editColumn('purchase_qty', function ($row) {
                    return $this->transactionUtil->num_f($row->purchase_qty, false, null, true).' '.$row->unit;
                })
                ->editColumn('unit_price', function ($row) {
                    return '<span data-orig-value="'.$row->unit_price.'">'.$this->transactionUtil->num_f($row->unit_price).'</span>';
                })
                ->editColumn('line_total', function ($row) {
                    return '<span data-orig-value="'.$row->line_total.'">'.$this->transactionUtil->num_f($row->line_total).'</span>';
                })
                ->addColumn(
                    'discount_amount',
                    function ($row) {
                        $discount = ! empty($row->discount_percent) ? $row->discount_percent : 0;

                        if (! empty($discount)) {
                            $discount = $row->unit_price * ($discount / 100);
                        }

                        return $this->transactionUtil->num_f($discount);
                    }
                )
                ->editColumn('tax_percent', '@if(!empty($tax_percent)){{@num_format($tax_percent)}}% @endif
                    ')
                ->editColumn('supplier', '@if(!empty($supplier_business_name)) {{$supplier_business_name}},<br>@endif {{$supplier}}')
                ->rawColumns($raw_cols)
                ->make(true);
        }

        $suppliers = Contact::suppliersDropdown($business_id);

        return view('report.gst_purchase_report')->with(compact('suppliers', 'taxes'));
    }
}
