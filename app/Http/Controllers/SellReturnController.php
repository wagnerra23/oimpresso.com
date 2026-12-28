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
     * Lista de devoluções de venda. Desde a onda 1, passo 4 (ADR 0465, decisão 8: "troca tudo,
     * sem flag"), a lista é a das ocorrências em /vendas/devolucoes, que mostra também a situação
     * do pagamento ao cliente, o vale-troca, a impressão e a NF-e de devolução. O endereço antigo
     * só leva para lá. Saíram a lista Blade, o DataTable e a flag mwart.vendas_sell_return_index.
     */
    public function index()
    {
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        return redirect()->route('vendas.devolucoes.index');
    }

    /** Linhas por página da escolha da venda (paginação no servidor, DataTable shared). */
    private const INERTIA_POR_PAGINA = 25;

    /**
     * "+ Nova devolução" (`GET /sell-return/create` → `SellReturn/Create`): a etapa 1 do
     * protótipo Devolução V3.2 — "Origem da devolução", escolher a venda finalizada que volta.
     * Só LEITURA: lista vendas e manda para o registro das ocorrências (`/vendas/devolucoes/venda/{id}`).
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

        // Onda 8 (Devolução V3.2): com a consignação ligada, o filtro "Consignação" lista as remessas com
        // unidades em poder do revendedor; "Fazer acerto" abre o acerto (/vendas/consignacoes/{id}/acerto).
        $consignacao = \App\Domain\Devolucao\Services\ConsignacaoDaVenda::ligadaPara($business_id);
        $nota = (string) request()->query('nota', 'todas');
        if (! in_array($nota, $consignacao ? ['todas', 'nfe', 'sem', 'consig'] : ['todas', 'nfe', 'sem'], true)) {
            $nota = 'todas';
        }
        $q = trim((string) request()->query('q', ''));

        return Inertia::render('SellReturn/Create', [
            'vendas' => Inertia::defer(fn () => $nota === 'consig' ? null : $this->origemVendas($business_id, $nota, $q), 'origem'),
            'remessas' => Inertia::defer(fn () => $nota === 'consig' ? $this->remessasEmPoder($business_id, $q) : [], 'origem'),
            'filtros' => ['nota' => $nota, 'q' => $q],
            'consignacao' => $consignacao,
            // Onda 9: painel "Não é devolução?" (chave DEVOLUCAO_DESVIOS, desligada = null). Só informa.
            'desvios' => app(\App\Domain\Devolucao\Services\DesviosDaDevolucao::class)
                ->paraTela($business_id, \App\Domain\Devolucao\Services\DesviosDaDevolucao::MODO_VENDA, auth()->user()),
        ]);
    }

    /**
     * Onda 8: remessas em consignação abertas (com unidades em poder do revendedor), dos locais
     * permitidos ao usuário. Só leitura.
     *
     * @return list<array{id:int, numero:string, revendedor:string, rota:?string, saida_em:string, em_poder:float, valor_em_poder:float, acertos:int}>
     */
    private function remessasEmPoder(int $business_id, string $q): array
    {
        $query = \Illuminate\Support\Facades\DB::table('consignacao_remessas as r')
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'r.contact_id')->where('c.business_id', '=', $business_id))
            ->where('r.business_id', $business_id)
            ->where('r.tipo', 'consignacao') // a condicional da loja tem tela própria
            ->where('r.estado', 'aberta');
        $permitidos = auth()->user()->permitted_locations($business_id);
        if ($permitidos !== 'all') {
            $query->whereIn('r.location_id', array_map('intval', (array) $permitidos));
        }
        if ($q !== '') {
            $like = '%'.addcslashes(mb_substr($q, 0, 60), '%_\\').'%';
            $query->where(fn ($w) => $w->where('r.numero', 'like', $like)->orWhere('c.name', 'like', $like)
                ->orWhere('c.supplier_business_name', 'like', $like)->orWhere('r.rota', 'like', $like));
        }

        return $query->orderByDesc('r.id')->limit(100)->get([
            'r.id', 'r.numero', 'r.rota', 'r.saida_em', 'c.name as contato_nome', 'c.supplier_business_name as contato_empresa',
            \Illuminate\Support\Facades\DB::raw('(SELECT COALESCE(SUM(i.quantidade - i.quantidade_vendida - i.quantidade_devolvida), 0) FROM consignacao_remessa_itens i WHERE i.remessa_id = r.id AND i.business_id = r.business_id) as em_poder'),
            \Illuminate\Support\Facades\DB::raw('(SELECT COALESCE(SUM((i.quantidade - i.quantidade_vendida - i.quantidade_devolvida) * i.preco_unitario), 0) FROM consignacao_remessa_itens i WHERE i.remessa_id = r.id AND i.business_id = r.business_id) as valor_em_poder'),
            \Illuminate\Support\Facades\DB::raw("(SELECT COUNT(*) FROM devolucao_ocorrencias o WHERE o.consignacao_remessa_id = r.id AND o.business_id = r.business_id AND o.area = 'consig' AND o.estado <> 'cancelada') as acertos"),
        ])->map(fn ($r) => [
            'id' => (int) $r->id,
            'numero' => (string) $r->numero,
            'revendedor' => (string) ($r->contato_empresa ?: $r->contato_nome),
            'rota' => $r->rota,
            'saida_em' => (string) $r->saida_em,
            'em_poder' => round((float) $r->em_poder, 4),
            'valor_em_poder' => round((float) $r->valor_em_poder, 2),
            'acertos' => (int) $r->acertos,
        ])->values()->all();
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
            $query->whereIn('transactions.created_by', \App\Services\Acesso\Alcance::equipe(auth()->user()->id));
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
     * Registro de devolução de uma venda. Desde a onda 1, passo 4 (ADR 0465, decisão 8), o
     * registro é o das ocorrências (/vendas/devolucoes/venda/{id}): saldo por linha, motivo e
     * depósito por item, prévia financeira, vale-troca e rascunho no servidor. O endereço antigo
     * só leva para lá, com a fila de vendas (`?fila=`). Saíram o formulário Blade, a tela
     * SellReturn/Add e a flag mwart.vendas_sell_return_add. O store() segue como adaptador
     * (addSellReturn → OcorrenciaDevolucaoVenda) para quem ainda posta nele.
     */
    public function add($id)
    {
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        $parametros = ['venda' => (int) $id];
        $fila = request()->query('fila');
        if (is_string($fila) && $fila !== '') {
            $parametros['fila'] = $fila;
        }

        return redirect()->route('vendas.devolucoes.registrar', $parametros);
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
        // UC-VLOJ-22: a devolução entra na loja da venda, que tem de ser do usuário (chave `conferir_loja_ao_gravar`).
        $empresa = (int) $request->session()->get('user.business_id');
        app(\App\Services\Loja\LojaDoUsuario::class)->exigir($empresa, 'devolução de venda',
            Transaction::where('business_id', $empresa)->whereKey($request->input('transaction_id'))->value('location_id'));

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

                $sell_return = $this->transactionUtil->addSellReturn($input, $business_id, $user_id, true, 'tela');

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
        if ($sell === null) {
            // CU-DEV-07: devolução de outro usuário para quem só vê as próprias = negativa explícita
            // (antes caía em erro 500 no `$sell->sell_lines`); inexistente ou de outra empresa = 404.
            $existeNaEmpresa = Transaction::where('business_id', $business_id)->where('id', $id)->exists();
            abort($existeNaEmpresa ? 403 : 404);
        }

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
     * @return array<string, mixed>|void
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('access_sell_return') && ! auth()->user()->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');
                $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) $business_id, 'excluir devolução de venda', $id); // UC-VLOJ-641
                if ($lojaAlheia !== null) {
                    return ['success' => 0, 'msg' => $lojaAlheia];
                }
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

                    // ADR 0465 (onda 1, passo 2): excluir a devolução = cancelar todas as ocorrências
                    // efetivadas da venda. O serviço desfaz a quantidade devolvida e o estoque pelas
                    // mesmas funções de antes, exclui o sell_return e avisa a exclusão dos pagamentos.
                    app(\App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda::class)->excluirDevolucao(
                        (int) $business_id,
                        (int) $sell_return->id,
                        'Devolução excluída pela tela de devoluções.'
                    );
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
            $query->whereIn('created_by', \App\Services\Acesso\Alcance::equipe(auth()->user()->id));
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

        $devolucao = Transaction::where('business_id', $businessId)->where('type', 'sell_return')->whereKey($id)->first(['location_id', 'return_parent_id']);
        // UC-VLOJ-776: a troca de peça de outra loja (chave própria) segue podendo creditar.
        if ($devolucao !== null && ! app(\App\Services\Loja\TrocaDeOutraLoja::class)->liberada($businessId, (int) $devolucao->return_parent_id)
            && ($recusa = app(\App\Services\Loja\LojaDoUsuario::class)->recusa($businessId, 'vale-troca', $devolucao->location_id)) !== null) {
            return response()->json(['erro' => 'loja', 'mensagem' => $recusa], 403);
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
