<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Contact;
use App\Events\TransactionPaymentDeleted;
use App\Transaction;
use App\TransactionSellLine;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ContactUtil;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Spatie\Activitylog\Models\Activity;
use Yajra\DataTables\Facades\DataTables;

class SellReturnController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $productUtil;

    protected $transactionUtil;

    protected $contactUtil;

    protected $businessUtil;

    protected $moduleUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(ProductUtil $productUtil, TransactionUtil $transactionUtil, ContactUtil $contactUtil, BusinessUtil $businessUtil, ModuleUtil $moduleUtil)
    {
        $this->productUtil = $productUtil;
        $this->transactionUtil = $transactionUtil;
        $this->contactUtil = $contactUtil;
        $this->businessUtil = $businessUtil;
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // MWART dual (thread 03 de venda-menu, PR 1 de 2): visita Inertia → React; carga
        // completa de página → Blade (cutover F5 é humano). TEM de vir ANTES do ajax():
        // o cliente Inertia manda X-Inertia E X-Requested-With, e o ramo ajax() devolveria
        // o JSON do DataTable no lugar da página.
        // Cutover por empresa no GET comum: flag `mwart.vendas_sell_return_index` (nasce
        // desligada). AJAX sem X-Inertia segue no DataTable abaixo mesmo com a flag ligada.
        if (\App\Support\Mwart::telaReact('vendas_sell_return_index', (int) $business_id)) {
            return $this->inertiaIndex((int) $business_id);
        }

        if (request()->ajax()) {
            $sells = Transaction::leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')

                    ->join(
                        'business_locations AS bl',
                        'transactions.location_id',
                        '=',
                        'bl.id'
                    )
                    ->join(
                        'transactions as T1',
                        'transactions.return_parent_id',
                        '=',
                        'T1.id'
                    )
                    ->leftJoin(
                        'transaction_payments AS TP',
                        'transactions.id',
                        '=',
                        'TP.transaction_id'
                    )
                    ->where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'sell_return')
                    ->where('transactions.status', 'final')
                    ->select(
                        'transactions.id',
                        'transactions.transaction_date',
                        'transactions.invoice_no',
                        'contacts.name',
                        'contacts.supplier_business_name',
                        'transactions.final_total',
                        'transactions.payment_status',
                        'bl.name as business_location',
                        'T1.invoice_no as parent_sale',
                        'T1.id as parent_sale_id',
                        DB::raw('SUM(TP.amount) as amount_paid')
                    );

            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $sells->whereIn('transactions.location_id', $permitted_locations);
            }

            if (! auth()->user()->can('access_sell_return') && auth()->user()->can('access_own_sell_return')) {
                $sells->where('transactions.created_by', request()->session()->get('user.id'));
            }

            //Add condition for created_by,used in sales representative sales report
            if (request()->has('created_by')) {
                $created_by = request()->get('created_by');
                if (! empty($created_by)) {
                    $sells->where('transactions.created_by', $created_by);
                }
            }

            //Add condition for location,used in sales representative expense report
            if (request()->has('location_id')) {
                $location_id = request()->get('location_id');
                if (! empty($location_id)) {
                    $sells->where('transactions.location_id', $location_id);
                }
            }

            if (! empty(request()->customer_id)) {
                $customer_id = request()->customer_id;
                $sells->where('contacts.id', $customer_id);
            }
            if (! empty(request()->start_date) && ! empty(request()->end_date)) {
                $start = request()->start_date;
                $end = request()->end_date;
                $sells->whereDate('transactions.transaction_date', '>=', $start)
                        ->whereDate('transactions.transaction_date', '<=', $end);
            }

            $sells->groupBy('transactions.id');

            return Datatables::of($sells)
                ->addColumn(
                    'action',
                    '<div class="btn-group">
                    <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info tw-w-max dropdown-toggle" 
                        data-toggle="dropdown" aria-expanded="false">'.
                        __('messages.actions').
                        '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right" role="menu">
                        <li><a href="#" class="btn-modal" data-container=".view_modal" data-href="{{action(\'App\Http\Controllers\SellReturnController@show\', [$parent_sale_id])}}"><i class="fas fa-eye" aria-hidden="true"></i> @lang("messages.view")</a></li>
                        <li><a href="{{action(\'App\Http\Controllers\SellReturnController@add\', [$parent_sale_id])}}" ><i class="fa fa-edit" aria-hidden="true"></i> @lang("messages.edit")</a></li>
                        <li><a href="{{action(\'App\Http\Controllers\SellReturnController@destroy\', [$id])}}" class="delete_sell_return" ><i class="fa fa-trash" aria-hidden="true"></i> @lang("messages.delete")</a></li>
                        <li><a href="#" class="print-invoice" data-href="{{action(\'App\Http\Controllers\SellReturnController@printInvoice\', [$id])}}"><i class="fa fa-print" aria-hidden="true"></i> @lang("messages.print")</a></li>

                    @if($payment_status != "paid")
                        <li><a href="{{action(\'App\Http\Controllers\TransactionPaymentController@addPayment\', [$id])}}" class="add_payment_modal"><i class="fas fa-money-bill-alt"></i> @lang("purchase.add_payment")</a></li>
                    @endif

                    <li><a href="{{action(\'App\Http\Controllers\TransactionPaymentController@show\', [$id])}}" class="view_payment_modal"><i class="fas fa-money-bill-alt"></i> @lang("purchase.view_payments")</a></li>
                    </ul>
                    </div>'
                )
                ->removeColumn('id')
                ->editColumn(
                    'final_total',
                    '<span class="display_currency final_total" data-currency_symbol="true" data-orig-value="{{$final_total}}">{{$final_total}}</span>'
                )
                ->editColumn('parent_sale', function ($row) {
                    return '<button type="button" class="btn btn-link btn-modal" data-container=".view_modal" data-href="'.action([\App\Http\Controllers\SellController::class, 'show'], [$row->parent_sale_id]).'">'.$row->parent_sale.'</button>';
                })
                ->editColumn('name', '@if(!empty($supplier_business_name)) {{$supplier_business_name}}, <br> @endif {{$name}}')
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->editColumn(
                    'payment_status',
                    '<a href="{{ action([\App\Http\Controllers\TransactionPaymentController::class, \'show\'], [$id])}}" class="view_payment_modal payment-status payment-status-label" data-orig-value="{{$payment_status}}" data-status-name="{{__(\'lang_v1.\' . $payment_status)}}"><span class="label @payment_status($payment_status)">{{__(\'lang_v1.\' . $payment_status)}}</span></a>'
                )
                ->addColumn('payment_due', function ($row) {
                    $due = $row->final_total - $row->amount_paid;

                    return '<span class="display_currency payment_due" data-currency_symbol="true" data-orig-value="'.$due.'">'.$due.'</sapn>';
                })
                ->setRowAttr([
                    'data-href' => function ($row) {
                        if (auth()->user()->can('sell.view')) {
                            return  action([\App\Http\Controllers\SellReturnController::class, 'show'], [$row->parent_sale_id]);
                        } else {
                            return '';
                        }
                    }, ])
                ->rawColumns(['final_total', 'action', 'parent_sale', 'payment_status', 'payment_due', 'name'])
                ->make(true);
        }
        $business_locations = BusinessLocation::forDropdown($business_id, false);
        $customers = Contact::customersDropdown($business_id, false);

        $sales_representative = User::forDropdown($business_id, false, false, true);

        return view('sell_return.index')->with(compact('business_locations', 'customers', 'sales_representative'));
    }

    /** Linhas por página da lista React (paginação no servidor, DataTable shared). */
    private const INERTIA_POR_PAGINA = 25;

    /**
     * Lista de devoluções em React (`SellReturn/Index`). Só LEITURA: não muda cálculo de valor
     * nem estoque. Casos: resources/js/Pages/SellReturn/Index.casos.md (UC-SRIDX-*).
     */
    private function inertiaIndex(int $business_id)
    {
        $user = auth()->user();

        return Inertia::render('SellReturn/Index', [
            'kpis' => Inertia::defer(fn () => $this->inertiaKpis($business_id), 'lista'),
            'devolucoes' => Inertia::defer(fn () => $this->inertiaLinhas($business_id), 'lista'),
            'filtros' => [
                'q' => trim((string) request()->query('q', '')),
                'sort' => (string) request()->query('sort', ''),
                'dir' => request()->query('dir') === 'asc' ? 'asc' : 'desc',
            ],
            'permissions' => [
                'ver_todas' => $user->can('access_sell_return'),
                'ver_proprias' => $user->can('access_own_sell_return'),
            ],
        ]);
    }

    /**
     * Mesmo escopo do DataTable legado: business da sessão, devolução final com venda de
     * origem, local permitido e "só as minhas" para quem tem apenas access_own_sell_return.
     */
    private function inertiaBaseQuery(int $business_id)
    {
        $query = Transaction::join('business_locations AS bl', 'transactions.location_id', '=', 'bl.id')
            ->join('transactions as T1', 'transactions.return_parent_id', '=', 'T1.id')
            ->where('transactions.business_id', $business_id)
            ->where('transactions.type', 'sell_return')
            ->where('transactions.status', 'final');

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! auth()->user()->can('access_sell_return') && auth()->user()->can('access_own_sell_return')) {
            $query->where('transactions.created_by', request()->session()->get('user.id'));
        }

        return $query;
    }

    /** Contagens e soma de leitura — o mesmo final_total que o DataTable exibe. */
    private function inertiaKpis(int $business_id): array
    {
        $inicioMes = now()->startOfMonth()->toDateString();
        $fimMes = now()->endOfMonth()->toDateString();

        $doMes = fn () => $this->inertiaBaseQuery($business_id)
            ->whereDate('transactions.transaction_date', '>=', $inicioMes)
            ->whereDate('transactions.transaction_date', '<=', $fimMes);

        return [
            'com_saldo' => (int) $this->inertiaBaseQuery($business_id)
                ->where('transactions.payment_status', '!=', 'paid')
                ->count(),
            'no_mes' => (int) $doMes()->count(),
            'valor_mes' => (float) $doMes()->sum('transactions.final_total'),
        ];
    }

    /**
     * Colunas que a lista sabe ordenar no servidor (`?sort=&dir=` do DataTable). Fora desta lista,
     * fica a ordem padrão: mais recentes primeiro.
     */
    private function inertiaOrdem(): array
    {
        return [
            'numero' => 'transactions.invoice_no',
            'data' => 'transactions.transaction_date',
            'venda_numero' => 'T1.invoice_no',
            'cliente' => DB::raw("COALESCE(NULLIF(contacts.supplier_business_name, ''), contacts.name)"),
            'local' => 'bl.name',
            'total' => 'transactions.final_total',
            'pago' => 'valor_pago',
            'situacao_pagamento' => 'transactions.payment_status',
        ];
    }

    private function inertiaLinhas(int $business_id)
    {
        // Onda 0 (roteiro Devolução V3.2): a busca (`?q=`) e a ordenação (`?sort=&dir=`) que o
        // DataTable manda eram ignoradas — a lista não filtrava nem ordenava. Agora o servidor faz.
        $q = trim((string) request()->query('q', ''));
        $sort = (string) request()->query('sort', '');
        $dir = request()->query('dir') === 'asc' ? 'asc' : 'desc';
        $ordem = $this->inertiaOrdem();

        $query = $this->inertiaBaseQuery($business_id)
            ->leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')
            ->select(
                'transactions.id',
                'transactions.transaction_date',
                'transactions.invoice_no',
                'transactions.final_total',
                'transactions.payment_status',
                'contacts.name as contato_nome',
                'contacts.supplier_business_name as contato_empresa',
                'bl.name as local',
                'T1.id as venda_id',
                'T1.invoice_no as venda_invoice_no',
                DB::raw('(SELECT COALESCE(SUM(TP.amount), 0) FROM transaction_payments TP WHERE TP.transaction_id = transactions.id) as valor_pago')
            );

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                $w->where('transactions.invoice_no', 'like', $like)
                    ->orWhere('T1.invoice_no', 'like', $like)
                    ->orWhere('contacts.name', 'like', $like)
                    ->orWhere('contacts.supplier_business_name', 'like', $like);
            });
        }

        if (isset($ordem[$sort])) {
            $query->orderBy($ordem[$sort], $dir);
        }

        return $query
            ->orderByDesc('transactions.transaction_date')
            ->orderByDesc('transactions.id')
            ->paginate(self::INERTIA_POR_PAGINA)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => (int) $r->id,
                'data' => (string) $r->transaction_date,
                'numero' => (string) $r->invoice_no,
                'venda_id' => (int) $r->venda_id,
                'venda_numero' => (string) $r->venda_invoice_no,
                'cliente' => $r->contato_empresa ?: $r->contato_nome,
                'local' => (string) $r->local,
                'situacao_pagamento' => (string) $r->payment_status,
                'total' => (float) $r->final_total,
                'pago' => (float) $r->valor_pago,
            ]);
    }

    /**
     * "+ Nova devolução" (`GET /sell-return/create` → `SellReturn/Create`): a etapa 1 do
     * protótipo Devolução V3.2 — "Origem da devolução", escolher a venda finalizada que volta.
     * Só LEITURA: lista vendas e manda para o registro que já existe (`/sell-return/add/{id}`).
     * Não grava, não calcula valor, não mexe em estoque.
     *
     * Escopo (o mesmo de validateInvoiceToReturn, que é quem acha a venda pelo número no
     * caminho Blade): business da sessão, venda final, locais permitidos e "só as minhas" para
     * quem não tem direct_sell.access mas tem view_own_sell_only (ADR 0093).
     * Casos: resources/js/Pages/SellReturn/Create.casos.md (UC-SRCRE-*).
     */
    public function create()
    {
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) request()->session()->get('user.business_id');
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse();
        }

        $nota = (string) request()->query('nota', 'todas');
        if (! in_array($nota, ['todas', 'nfe', 'sem'], true)) {
            $nota = 'todas';
        }
        $q = trim((string) request()->query('q', ''));

        return Inertia::render('SellReturn/Create', [
            'vendas' => Inertia::defer(fn () => $this->origemVendas($business_id, $nota, $q), 'origem'),
            'filtros' => ['nota' => $nota, 'q' => $q],
        ]);
    }

    /** Vendas finalizadas que podem originar a devolução, a mais recente primeiro. */
    private function origemVendas(int $business_id, string $nota, string $q)
    {
        $temNfe = \Illuminate\Support\Facades\Schema::hasTable('nfe_emissoes');
        // A nota da venda: emissão autorizada ligada à venda, da MESMA empresa.
        $nfeDaVenda = fn ($sub) => $sub->from('nfe_emissoes as ne')
            ->whereColumn('ne.transaction_id', 'transactions.id')
            ->where('ne.business_id', $business_id)
            ->where('ne.status', 'autorizada');

        $query = Transaction::leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')
            ->where('transactions.business_id', $business_id)
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final');

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }
        if (! auth()->user()->can('direct_sell.access') && auth()->user()->can('view_own_sell_only')) {
            $query->where('transactions.created_by', auth()->user()->id);
        }

        if ($temNfe && $nota === 'nfe') {
            $query->whereExists(fn ($sub) => $nfeDaVenda($sub->select(DB::raw(1))));
        } elseif ($temNfe && $nota === 'sem') {
            $query->whereNotExists(fn ($sub) => $nfeDaVenda($sub->select(DB::raw(1))));
        } elseif (! $temNfe && $nota === 'nfe') {
            $query->whereRaw('1 = 0');
        }

        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(function ($w) use ($like, $q, $temNfe, $nfeDaVenda) {
                $w->where('transactions.invoice_no', 'like', $like)
                    ->orWhere('contacts.name', 'like', $like)
                    ->orWhere('contacts.supplier_business_name', 'like', $like);
                if ($temNfe && ctype_digit($q)) {
                    $w->orWhereExists(fn ($sub) => $nfeDaVenda($sub->select(DB::raw(1)))->where('ne.numero', (int) $q));
                }
            });
        }

        $colunas = [
            'transactions.id',
            'transactions.invoice_no',
            'transactions.transaction_date',
            'transactions.final_total',
            'transactions.contact_id',
            'contacts.name as contato_nome',
            'contacts.supplier_business_name as contato_empresa',
            'contacts.tax_number as contato_documento',
            'contacts.state as contato_uf',
            DB::raw("(SELECT R.invoice_no FROM transactions R WHERE R.return_parent_id = transactions.id AND R.type = 'sell_return' AND R.business_id = {$business_id} ORDER BY R.id DESC LIMIT 1) as devolucao_numero"),
        ];
        if ($temNfe) {
            $colunas[] = DB::raw("(SELECT ne.numero FROM nfe_emissoes ne WHERE ne.transaction_id = transactions.id AND ne.business_id = {$business_id} AND ne.status = 'autorizada' ORDER BY ne.id DESC LIMIT 1) as nfe_numero");
            $colunas[] = DB::raw("(SELECT ne.modelo FROM nfe_emissoes ne WHERE ne.transaction_id = transactions.id AND ne.business_id = {$business_id} AND ne.status = 'autorizada' ORDER BY ne.id DESC LIMIT 1) as nfe_modelo");
        }

        return $query->select($colunas)
            ->orderByDesc('transactions.transaction_date')
            ->orderByDesc('transactions.id')
            ->paginate(self::INERTIA_POR_PAGINA)
            ->withQueryString()
            // As colunas vêm de join/subselect e não são atributos declarados do Model:
            // lidas por getAttribute() para o larastan enxergar o tipo.
            ->through(fn (Transaction $r) => [
                'id' => (int) $r->getAttribute('id'),
                'numero' => (string) $r->getAttribute('invoice_no'),
                'data' => (string) $r->getAttribute('transaction_date'),
                // A tela só junta numa mesma devolução vendas do MESMO cliente.
                'contato_id' => $r->getAttribute('contact_id') === null ? null : (int) $r->getAttribute('contact_id'),
                'cliente' => $r->getAttribute('contato_empresa') ?: $r->getAttribute('contato_nome'),
                'documento' => $r->getAttribute('contato_documento') ?: null,
                'uf' => $r->getAttribute('contato_uf') ?: null,
                'nota' => empty($r->getAttribute('nfe_numero')) ? null : [
                    'numero' => (string) $r->getAttribute('nfe_numero'),
                    'tipo' => ((string) ($r->getAttribute('nfe_modelo') ?? '55')) === '65' ? 'NFC-e' : 'NF-e',
                ],
                'devolucao_numero' => $r->getAttribute('devolucao_numero') ?: null,
                'total' => (float) $r->getAttribute('final_total'),
            ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function add($id)
    {
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        //Check if subscribed or not
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse();
        }

        // MWART dual (thread 03 de venda-menu, PR 2 de 2): visita Inertia → React
        // (SellReturn/Add); carga completa de página → Blade abaixo, intacta. A Page grava
        // pelo MESMO store() sem mudar a regra de cálculo: ela só monta o payload que o
        // form Blade monta. Casos: resources/js/Pages/SellReturn/Add.casos.md (UC-SRADD-*).
        // Virada por empresa no GET comum: flag `mwart.vendas_sell_return_add` (nasce desligada).
        if (\App\Support\Mwart::telaReact('vendas_sell_return_add', (int) $business_id)) {
            return $this->inertiaAdd((int) $business_id, (int) $id);
        }

        $sell = Transaction::where('business_id', $business_id)
                            ->with(['sell_lines', 'location', 'return_parent', 'contact', 'tax', 'sell_lines.sub_unit', 'sell_lines.product', 'sell_lines.product.unit'])
                            ->find($id);

        foreach ($sell->sell_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_sell_line = $this->transactionUtil->recalculateSellLineTotals($business_id, $value);
                $sell->sell_lines[$key] = $formated_sell_line;
            }

            $sell->sell_lines[$key]->formatted_qty = $this->transactionUtil->num_f($value->quantity, false, null, true);
        }

        return view('sell_return.add')
            ->with(compact('sell'));
    }

    /**
     * Registro de devolução em React (`SellReturn/Add`). Só LEITURA aqui: a gravação é o
     * store() de sempre. A venda é buscada com o escopo do business da sessão; de outra
     * empresa (ou id que não é venda) responde 404 já na carga inicial (ADR 0093).
     */
    private function inertiaAdd(int $business_id, int $id)
    {
        $existe = Transaction::where('business_id', $business_id)
            ->where('type', 'sell')
            ->where('id', $id)
            ->exists();
        if (! $existe) {
            abort(404);
        }

        return Inertia::render('SellReturn/Add', [
            'venda' => Inertia::defer(fn () => $this->inertiaAddVenda($business_id, $id), 'venda'),
        ]);
    }

    /**
     * Os mesmos valores que sell_return/add.blade.php põe no form, já como TEXTO no formato
     * da empresa (as mesmas expressões das diretivas @num_format / @format_quantity /
     * @format_datetime). A Page envia esses textos sem reformatar: o store() recebe a mesma
     * coisa pelos dois caminhos.
     */
    private function inertiaAddVenda(int $business_id, int $id): array
    {
        // Mesmas relações que o ramo Blade carrega. As relações do núcleo UltimatePOS não
        // declaram tipo de retorno e o larastan não as enxerga (mesmos erros já no baseline
        // para add()/show()); por isso a leitura vai por getRelationValue() e a carga, numa
        // linha só, com o ignore pontual.
        // @phpstan-ignore-next-line
        $sell = Transaction::where('business_id', $business_id)->with(['sell_lines', 'location', 'return_parent', 'contact', 'tax', 'sell_lines.sub_unit', 'sell_lines.product', 'sell_lines.product.unit', 'sell_lines.variations.product_variation'])->findOrFail($id);
        $devolucao = $sell->getRelationValue('return_parent');
        $contato = $sell->getRelationValue('contact');
        $local = $sell->getRelationValue('location');
        $imposto = $sell->getRelationValue('tax');

        $sep_dec = session('currency')['decimal_separator'] ?? ',';
        $sep_mil = session('currency')['thousand_separator'] ?? '.';
        $num = fn ($v) => number_format((float) $v, (int) session('business.currency_precision', 2), $sep_dec, $sep_mil);
        $qtd = fn ($v) => number_format((float) $v, (int) session('business.quantity_precision', 2), $sep_dec, $sep_mil);

        $linhas = [];
        foreach ($sell->getRelationValue('sell_lines') as $sell_line) {
            if (! empty($sell_line->sub_unit_id)) {
                $sell_line = $this->transactionUtil->recalculateSellLineTotals($business_id, $sell_line);
            }
            $unidade = ! empty($sell_line->sub_unit) ? $sell_line->sub_unit : $sell_line->product->unit;
            $nome = $sell_line->product->name;
            if ($sell_line->product->type == 'variable' && ! empty($sell_line->variations)) {
                $nome .= ' - '.($sell_line->variations->product_variation->name ?? '').' - '.$sell_line->variations->name;
            }

            $linhas[] = [
                'sell_line_id' => (int) $sell_line->id,
                'produto' => $nome,
                'sku' => $sell_line->variations->sub_sku ?? null,
                'unidade' => (string) ($unidade->short_name ?? ''),
                'permite_decimal' => (int) ($unidade->allow_decimal ?? 1) !== 0,
                'quantidade_vendida' => (float) $sell_line->quantity,
                'quantidade_vendida_txt' => $this->transactionUtil->num_f($sell_line->quantity, false, null, true),
                'quantidade_devolvida_txt' => $qtd($sell_line->quantity_returned),
                'preco_unitario_txt' => $num($sell_line->unit_price_inc_tax),
            ];
        }

        $data = ! empty($devolucao->transaction_date) ? (string) $devolucao->transaction_date : 'now';
        $formato_hora = session('business.time_format') == 24 ? 'H:i' : 'h:i A';

        return [
            'id' => (int) $sell->id,
            'numero' => (string) $sell->invoice_no,
            'data' => (string) $sell->getAttribute('transaction_date'),
            'cliente' => $contato->name ?? null,
            // US-VEST-021 — vale-troca só para cliente cadastrado: o saldo do "Cliente padrão" seria de todos.
            'cliente_aceita_vale' => ! empty($contato) && ! (bool) $contato->is_default,
            'local' => $local->name ?? null,
            'devolucao' => empty($devolucao) ? null : ['id' => (int) $devolucao->id, 'numero' => (string) $devolucao->invoice_no],
            'numero_devolucao_txt' => $devolucao->invoice_no ?? '',
            'data_devolucao_txt' => \Carbon\Carbon::createFromTimestamp((int) strtotime($data))
                ->format(session('business.date_format', config('constants.default_date_format', 'd/m/Y')).' '.$formato_hora),
            'tax_id' => $sell->tax_id,
            'imposto' => empty($imposto) ? null : ['nome' => (string) $imposto->name, 'percentual' => (float) $imposto->amount],
            'desconto_tipo' => (string) (! empty($devolucao->discount_type) ? $devolucao->discount_type : $sell->discount_type),
            'desconto_valor_txt' => $num(! empty($devolucao->discount_amount) ? $devolucao->discount_amount : $sell->discount_amount),
            'linhas' => $linhas,
            'nota' => $this->inertiaNotaDaVenda($business_id, (int) $sell->id),
            'nfe_devolucao' => $this->inertiaNfeDevolucao($business_id, $devolucao),
        ];
    }

    /**
     * A nota fiscal da venda (emissão autorizada, da MESMA empresa) — mesma regra do filtro
     * "Com NF-e / Sem nota" de /sell-return/create (origemVendas). Null = venda sem nota: a tela
     * mostra o retorno ao estoque sem documento fiscal (protótipo Devolução V3.2, venda sem nota).
     *
     * @return array{numero:string, tipo:string}|null
     */
    private function inertiaNotaDaVenda(int $business_id, int $vendaId): ?array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('nfe_emissoes')) {
            return null;
        }
        $nota = DB::table('nfe_emissoes')
            ->where('business_id', $business_id)
            ->where('transaction_id', $vendaId)
            ->where('status', 'autorizada')
            ->orderByDesc('id')
            ->first(['numero', 'modelo']);

        return $nota === null ? null : [
            'numero' => (string) $nota->numero,
            'tipo' => ((string) ($nota->modelo ?? '55')) === '65' ? 'NFC-e' : 'NF-e',
        ];
    }

    /**
     * Onda 1 do protótipo Devolução V3.2 (RUNBOOK-sell-return-add §6.2): se a devolução salva pode
     * virar NF-e de devolução. Null esconde a seção na tela: flag desligada, sem permissão fiscal
     * ou devolução ainda não salva. A resposta usa a MESMA checagem da rota de emissão
     * (DevolucaoService::planoDaDevolucaoDeVenda), então a tela nunca promete o que a rota recusa.
     *
     * @return array{disponivel:bool, motivo:?string, itens:int, nota_origem:?string, devolucao_id:int}|null
     */
    private function inertiaNfeDevolucao(int $business_id, $devolucao): ?array
    {
        if (empty($devolucao)
            || ! class_exists(\Modules\NfeBrasil\Services\DevolucaoService::class)
            || ! \Modules\NfeBrasil\Services\DevolucaoService::ligadaPara($business_id)) {
            return null;
        }
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.acoes')) {
            return null;
        }

        $base = ['devolucao_id' => (int) $devolucao->id, 'itens' => 0, 'nota_origem' => null];
        try {
            $plano = app(\Modules\NfeBrasil\Services\DevolucaoService::class)
                ->planoDaDevolucaoDeVenda($business_id, (int) $devolucao->id);
        } catch (\RuntimeException $e) {
            return $base + ['disponivel' => false, 'motivo' => $e->getMessage()];
        }

        $origem = \Modules\NfeBrasil\Models\NfeEmissao::where('business_id', $business_id)
            ->where('id', $plano['origem_id'])
            ->first(['numero', 'serie']);

        return [
            'devolucao_id' => (int) $devolucao->id,
            'itens' => count($plano['itens']),
            'nota_origem' => $origem === null ? null : "{$origem->numero} série {$origem->serie}",
            'disponivel' => true,
            'motivo' => null,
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
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $input = $request->except('_token');

            if (! empty($input['products'])) {
                $business_id = $request->session()->get('user.business_id');

                //Check if subscribed or not
                if (! $this->moduleUtil->isSubscribed($business_id)) {
                    return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\SellReturnController::class, 'index']));
                }

                $user_id = $request->session()->get('user.id');

                DB::beginTransaction();

                $sell_return = $this->transactionUtil->addSellReturn($input, $business_id, $user_id);

                $receipt = $this->receiptContent($business_id, $sell_return->location_id, $sell_return->id);

                DB::commit();

                $output = ['success' => 1,
                    'msg' => __('lang_v1.success'),
                    'receipt' => $receipt,
                ];
            }
        } catch (\Exception $e) {
            DB::rollBack();

            if (get_class($e) == \App\Exceptions\PurchaseSellMismatch::class
                || $e instanceof \App\Exceptions\SellReturnExceedsSold) {
                // Regra de negócio, não falha: a mensagem é pro operador (CU-DEV-08).
                $msg = $e->getMessage();
            } else {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
                $msg = __('messages.something_went_wrong');
            }

            $output = ['success' => 0,
                'msg' => $msg,
            ];
        }

        return $output;
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $query = Transaction::where('business_id', $business_id)
                                ->where('id', $id)
                                ->with(
                                    'contact',
                                    'return_parent',
                                    'tax',
                                    'sell_lines',
                                    'sell_lines.product',
                                    'sell_lines.variations',
                                    'sell_lines.sub_unit',
                                    'sell_lines.product',
                                    'sell_lines.product.unit',
                                    'location'
                                );

        // Onda 0: era `$sells`, variável que não existe aqui — quem só vê as próprias caía em erro.
        if (! auth()->user()->can('access_sell_return') && auth()->user()->can('access_own_sell_return')) {
            $query->where('created_by', request()->session()->get('user.id'));
        }
        $sell = $query->first();

        foreach ($sell->sell_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_sell_line = $this->transactionUtil->recalculateSellLineTotals($business_id, $value);
                $sell->sell_lines[$key] = $formated_sell_line;
            }
        }

        $sell_taxes = [];
        if (! empty($sell->return_parent->tax)) {
            if ($sell->return_parent->tax->is_tax_group) {
                $sell_taxes = $this->transactionUtil->sumGroupTaxDetails($this->transactionUtil->groupTaxDetails($sell->return_parent->tax, $sell->return_parent->tax_amount));
            } else {
                $sell_taxes[$sell->return_parent->tax->name] = $sell->return_parent->tax_amount;
            }
        }

        $total_discount = 0;
        if ($sell->return_parent->discount_type == 'fixed') {
            $total_discount = $sell->return_parent->discount_amount;
        } elseif ($sell->return_parent->discount_type == 'percentage') {
            $discount_percent = $sell->return_parent->discount_amount;
            if ($discount_percent == 100) {
                $total_discount = $sell->return_parent->total_before_tax;
            } else {
                $total_after_discount = $sell->return_parent->final_total - $sell->return_parent->tax_amount;
                $total_before_discount = $total_after_discount * 100 / (100 - $discount_percent);
                $total_discount = $total_before_discount - $total_after_discount;
            }
        }

        $activities = Activity::forSubject($sell->return_parent)
           ->with(['causer', 'subject'])
           ->latest()
           ->get();

        return view('sell_return.show')
            ->with(compact('sell', 'sell_taxes', 'total_discount', 'activities'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');
                //Begin transaction
                DB::beginTransaction();

                $query = Transaction::where('id', $id)
                    ->where('business_id', $business_id)
                    ->where('type', 'sell_return')
                    ->with(['sell_lines', 'payment_lines']);

                // Onda 0: era `$sells`, variável que não existe aqui — quem só vê as próprias caía em erro.
                if (! auth()->user()->can('access_sell_return') && auth()->user()->can('access_own_sell_return')) {
                    $query->where('created_by', request()->session()->get('user.id'));
                }
                $sell_return = $query->first();

                if (! empty($sell_return)) {
                    // Onda 0: com NF-e de devolução valendo, excluir devolveria o estoque e a nota
                    // continuaria autorizada. Cancele a NF-e de devolução no Fiscal antes.
                    if ($this->transactionUtil->vendaTemNfeDeDevolucao((int) $business_id, (int) $sell_return->return_parent_id)) {
                        throw new \App\Exceptions\SellReturnExceedsSold(
                            'Esta devolução já tem NF-e de devolução e não pode ser excluída. Cancele a NF-e de devolução no Fiscal antes.'
                        );
                    }

                    $sell_lines = TransactionSellLine::where('transaction_id',
                                                $sell_return->return_parent_id)
                                        ->get();

                    $transaction_payments = $sell_return->payment_lines;

                    foreach ($sell_lines as $sell_line) {
                        if ($sell_line->quantity_returned > 0) {
                            $quantity = 0;
                            $quantity_before = $this->transactionUtil->num_f($sell_line->quantity_returned);

                            $sell_line->quantity_returned = 0;
                            $sell_line->save();

                            //update quantity sold in corresponding purchase lines
                            $this->transactionUtil->updateQuantitySoldFromSellLine($sell_line, 0, $quantity_before);

                            // Update quantity in variation location details
                            $this->productUtil->updateProductQuantity($sell_return->location_id, $sell_line->product_id, $sell_line->variation_id, 0, $quantity_before);
                        }
                    }

                    $sell_return->delete();
                    foreach ($transaction_payments as $payment) {
                        event(new TransactionPaymentDeleted($payment));
                    }
                }

                DB::commit();
                $output = ['success' => 1,
                    'msg' => __('lang_v1.success'),
                ];
            } catch (\Exception $e) {
                DB::rollBack();

                if (get_class($e) == \App\Exceptions\PurchaseSellMismatch::class
                    || $e instanceof \App\Exceptions\SellReturnExceedsSold) {
                    $msg = $e->getMessage();
                } else {
                    \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
                    $msg = __('messages.something_went_wrong');
                }

                $output = ['success' => 0,
                    'msg' => $msg,
                ];
            }

            return $output;
        }
    }

    /**
     * Returns the content for the receipt
     *
     * @param  int  $business_id
     * @param  int  $location_id
     * @param  int  $transaction_id
     * @param  string  $printer_type = null
     * @return array
     */
    private function receiptContent(
        $business_id,
        $location_id,
        $transaction_id,
        $printer_type = null
    ) {
        $output = ['is_enabled' => false,
            'print_type' => 'browser',
            'html_content' => null,
            'printer_config' => [],
            'data' => [],
        ];

        $business_details = $this->businessUtil->getDetails($business_id);
        $location_details = BusinessLocation::find($location_id);

        //Check if printing of invoice is enabled or not.
        if ($location_details->print_receipt_on_invoice == 1) {
            //If enabled, get print type.
            $output['is_enabled'] = true;

            $invoice_layout = $this->businessUtil->invoiceLayout($business_id, $location_details->invoice_layout_id);

            //Check if printer setting is provided.
            $receipt_printer_type = is_null($printer_type) ? $location_details->receipt_printer_type : $printer_type;

            $receipt_details = $this->transactionUtil->getReceiptDetails($transaction_id, $location_id, $invoice_layout, $business_details, $location_details, $receipt_printer_type);

            //If print type browser - return the content, printer - return printer config data, and invoice format config
            $output['print_title'] = $receipt_details->invoice_no;
            if ($receipt_printer_type == 'printer') {
                $output['print_type'] = 'printer';
                $output['printer_config'] = $this->businessUtil->printerConfig($business_id, $location_details->printer_id);
                $output['data'] = $receipt_details;
            } else {
                $output['html_content'] = view('sell_return.receipt', compact('receipt_details'))->render();
            }
        }

        return $output;
    }

    /**
     * Prints invoice for sell
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function printInvoice(Request $request, $transaction_id)
    {
        if (request()->ajax()) {
            try {
                $output = ['success' => 0,
                    'msg' => trans('messages.something_went_wrong'),
                ];

                $business_id = $request->session()->get('user.business_id');

                $transaction = Transaction::where('business_id', $business_id)
                                ->where('id', $transaction_id)
                                ->first();

                if (empty($transaction)) {
                    return $output;
                }

                $receipt = $this->receiptContent($business_id, $transaction->location_id, $transaction_id, 'browser');

                if (! empty($receipt)) {
                    $output = ['success' => 1, 'receipt' => $receipt];
                }
            } catch (\Exception $e) {
                $output = ['success' => 0,
                    'msg' => trans('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    /**
     * Function to validate sell for sell return
     */
    public function validateInvoiceToReturn($invoice_no)
    {
        if (! auth()->user()->can('sell.create') && ! auth()->user()->can('direct_sell.access') && ! auth()->user()->can('view_own_sell_only')) {
            return ['success' => 0,
                'msg' => trans('lang_v1.permission_denied'),
            ];
        }

        $business_id = request()->session()->get('user.business_id');
        $query = Transaction::where('business_id', $business_id)
                            ->where('invoice_no', $invoice_no);

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! auth()->user()->can('direct_sell.access') && auth()->user()->can('view_own_sell_only')) {
            $query->where('created_by', auth()->user()->id);
        }

        $sell = $query->first();

        if (empty($sell)) {
            return ['success' => 0,
                'msg' => trans('lang_v1.sell_not_found'),
            ];
        }

        return ['success' => 1,
            'redirect_url' => action([\App\Http\Controllers\SellReturnController::class, 'add'], [$sell->id]),
        ];
    }

    /**
     * Vale-troca (US-VEST-021) — POST /sell-return/{id}/vale-troca.
     *
     * O valor em aberto da devolução vira saldo de Adiantamento do cliente, que o caixa aceita
     * como forma de pagamento. Quem só vê as próprias devoluções só credita as suas.
     * Tier 0: a devolução é buscada no business da sessão (ValeTrocaService).
     */
    public function valeTroca(Request $request, int $id)
    {
        $user = auth()->user();
        $businessId = (int) $request->session()->get('user.business_id');
        if (! $user->can('access_sell_return')) {
            $propria = $user->can('access_own_sell_return') && Transaction::where('business_id', $businessId)
                ->where('type', 'sell_return')->where('id', $id)->where('created_by', $user->id)->exists();
            if (! $propria) {
                abort(403, 'Unauthorized action.');
            }
        }

        try {
            $r = app(\App\Services\Sells\ValeTrocaService::class)->creditar($businessId, $id, (int) $user->id);
        } catch (\App\Services\Sells\ValeTrocaException $e) {
            $status = $e->codigo === 'nao_encontrada' ? 404 : 422;

            return response()->json(['erro' => $e->codigo, 'mensagem' => $e->getMessage()], $status);
        }

        return response()->json($r);
    }

    /**
     * Prévia financeira — POST /sell-return/previa-financeira/{vendaId} (UC-SRADD-09).
     *
     * Só leitura: recebe o mesmo `products[]`/desconto que a tela vai postar no store() e diz
     * quanto a devolução abate do título da venda e quanto vira crédito do cliente, antes de
     * salvar. A conta é a do servidor (App\Services\Sells\PreviaFinanceiraDevolucao), não a da
     * tela. Mesma permissão do add(); venda de outra empresa → 404 (ADR 0093).
     */
    public function previaFinanceira(Request $request, int $vendaId)
    {
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        $r = app(\App\Services\Sells\PreviaFinanceiraDevolucao::class)->calcular(
            (int) $request->session()->get('user.business_id'),
            $vendaId,
            (array) $request->input('products', []),
            $request->input('discount_type'),
            $request->input('discount_amount'),
        );
        if ($r === null) {
            abort(404);
        }

        return response()->json($r);
    }

    /**
     * Vale-troca pela venda — POST /sell-return/vale-troca-da-venda/{vendaId}.
     *
     * A tela de registro (SellReturn/Add) salva pelo `store()`, que não devolve o id da devolução
     * (e o charter da tela não deixa mexer nele). Cada venda tem uma devolução só, então ela é
     * achada pela venda de origem, na empresa da sessão, e segue o mesmo caminho do valeTroca().
     */
    public function valeTrocaDaVenda(Request $request, int $vendaId)
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $devolucaoId = (int) Transaction::where('business_id', $businessId)->where('type', 'sell_return')
            ->where('return_parent_id', $vendaId)->value('id');
        if ($devolucaoId === 0) {
            return response()->json(['erro' => 'nao_encontrada', 'mensagem' => 'Devolução não encontrada.'], 404);
        }

        return $this->valeTroca($request, $devolucaoId);
    }
}
