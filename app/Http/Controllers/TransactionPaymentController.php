<?php

namespace App\Http\Controllers;

use App\Contact;
use App\Events\TransactionPaymentAdded;
use App\Events\TransactionPaymentUpdated;
use App\Exceptions\AdvanceBalanceNotAvailable;
use App\Exceptions\PagamentoNaoAceito;
use App\Services\Loja\CobrancaDoAtraso;
use App\Services\Loja\LojaException;
use App\Services\Loja\RecebimentoDaDivida;
use App\Services\Pessoas\LojasDaPessoa;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Support\EnvioUnico;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use Datatables;
use DB;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TransactionPaymentController extends Controller
{
    protected $transactionUtil;

    protected $moduleUtil;

    /**
     * Constructor
     *
     * @param  TransactionUtil  $transactionUtil
     * @return void
     */
    public function __construct(TransactionUtil $transactionUtil, ModuleUtil $moduleUtil)
    {
        $this->transactionUtil = $transactionUtil;
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $transaction_id = $request->input('transaction_id');
        $chave = $request->input('idempotency_key');
        // Fora do try de propósito: o 403 não vira "algo deu errado".
        $conta = Transaction::where('business_id', $business_id)->find($transaction_id);
        $this->exigirPermissao('receber', $conta);
        $dispensar = CobrancaDoAtraso::dispensa($request, $business_id); // sem a permissão, 403
        $output = EnvioUnico::ocupar('pagamento', $business_id, $chave)
            ? $this->gravarPagamento($request, $business_id, $transaction_id, $conta, $dispensar)
            : ['success' => true, 'msg' => 'Este pagamento já foi enviado. Confira a lista de pagamentos.'];

        return redirect()->back()->with(['status' => $output]);
    }

    /** @return array{success: bool, msg: string} */
    private function gravarPagamento(Request $request, int $business_id, mixed $transaction_id, ?Transaction $conta, bool $dispensar = false): array
    {
        // Lidas antes de abrir a transação: a primeira leitura dentro dela fixa a foto do banco (UC-VLOJ-623).
        PagamentoDaVendaPeloFinanceiro::temTitulos();
        $travaCliente = $request->input('method') == 'advance' || app(CobrancaDoAtraso::class)->ligada($business_id);
        if ($request->input('method') == 'advance' && $conta !== null) {
            app(\App\Domain\Devolucao\Services\CreditoDoCliente::class)->vencerDoCliente($business_id, (int) $conta->contact_id);
        }
        try {
            DB::beginTransaction();

            // US-FIN-096: trava o contato (se é adiantamento), a conta e os títulos dela, nesta ordem, antes de ler
            // quanto falta. Dois pedidos ao mesmo tempo entram em fila, e o segundo vê o que o primeiro gravou.
            // Com multa e juros a fila também começa pelo contato, como no recebimento pela ficha.
            if ($conta !== null) {
                CobrancaDoAtraso::entrarNaFila($conta, $travaCliente);
            }
            $financeiro = app(PagamentoDaVendaPeloFinanceiro::class);
            $transaction = Transaction::where('business_id', $business_id)->with(['contact'])->findOrFail($transaction_id);

            $transaction_before = $transaction->replicate();

            if ($transaction->payment_status == 'paid') {
                throw new PagamentoNaoAceito(__('purchase.amount_already_paid'));
            }

            $inputs = $request->only(['amount', 'method', 'note', 'card_number', 'card_holder_name',
                'card_transaction_number', 'card_type', 'card_month', 'card_year', 'card_security',
                'cheque_number', 'bank_account_number', ]);
            $inputs['paid_on'] = $this->transactionUtil->uf_date($request->input('paid_on'), true);
            $inputs['transaction_id'] = $transaction->id;
            $inputs['amount'] = $this->transactionUtil->num_uf($inputs['amount']);
            $inputs['created_by'] = auth()->user()->id;
            $inputs['payment_for'] = $transaction->contact_id;

            if ($inputs['method'] == 'custom_pay_1') {
                $inputs['transaction_no'] = $request->input('transaction_no_1');
            } elseif ($inputs['method'] == 'custom_pay_2') {
                $inputs['transaction_no'] = $request->input('transaction_no_2');
            } elseif ($inputs['method'] == 'custom_pay_3') {
                $inputs['transaction_no'] = $request->input('transaction_no_3');
            }

            if (! empty($request->input('account_id')) && $inputs['method'] != 'advance') {
                $inputs['account_id'] = $request->input('account_id');
            }

            // Quem recebe a mais de propósito usa a ficha do cliente: lá o excedente vira saldo dele.
            // UC-VLOJ-592: na parcela vencida, o que entrou paga primeiro a multa e os juros da loja; o limite é do principal.
            $acrescimo = app(CobrancaDoAtraso::class)
                ->doPagamento($transaction, (float) $inputs['amount'], substr((string) $inputs['paid_on'], 0, 10), $dispensar, $inputs['note'] ?? null);
            $this->conferirValor($acrescimo['amount'] ?? $inputs['amount'], $financeiro->falta($business_id, (int) $transaction->id, $transaction->final_total), $transaction);

            $prefix_type = 'purchase_payment';
            if (in_array($transaction->type, ['sell', 'sell_return'])) {
                $prefix_type = 'sell_payment';
            } elseif (in_array($transaction->type, ['expense', 'expense_refund'])) {
                $prefix_type = 'expense_payment';
            }

            \App\Account::exigirDaEmpresa($inputs['account_id'] ?? null, $transaction->business_id);

            $ref_count = $this->transactionUtil->setAndGetReferenceCount($prefix_type);
            //Generate reference number
            $inputs['payment_ref_no'] = $this->transactionUtil->generateReferenceNumber($prefix_type, $ref_count);

            $inputs['business_id'] = $request->session()->get('business.id');
            $inputs['document'] = $this->transactionUtil->uploadFile($request, 'document', 'documents');

            //Pay from advance balance
            $contact_balance = ! empty($transaction->contact) ? $transaction->contact->balance : 0;
            if ($inputs['method'] == 'advance' && $inputs['amount'] > $contact_balance) {
                throw new AdvanceBalanceNotAvailable(__('lang_v1.required_advance_balance_not_available'));
            }

            $tp = TransactionPayment::create(($acrescimo ?? []) + $inputs);
            if ($acrescimo !== null) {
                CobrancaDoAtraso::marcar($tp);
            }

            if (! empty($request->input('denominations'))) {
                $this->transactionUtil->addCashDenominations($tp, $request->input('denominations'));
            }

            $inputs['transaction_type'] = $transaction->type;
            event(new TransactionPaymentAdded($tp, $inputs));

            //update payment status
            $payment_status = $this->transactionUtil->updatePaymentStatus($transaction_id, $transaction->final_total);
            $transaction->payment_status = $payment_status;

            $this->transactionUtil->activityLog($transaction, 'payment_edited', $transaction_before);
            app(\App\Services\Sells\DinheiroNaGaveta::class)->daConta($tp, $transaction, (int) auth()->id()); // UC-VLOJ-596 e US-FIN-104: uma vez só

            DB::commit();

            $output = ['success' => true,
                'msg' => __('purchase.payment_added_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            EnvioUnico::devolver('pagamento', $business_id, $request->input('idempotency_key'));
            $msg = __('messages.something_went_wrong');

            if ($e instanceof AdvanceBalanceNotAvailable || $e instanceof PagamentoNaoAceito || $e instanceof LojaException) {
                $msg = $e->getMessage();
            } else {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            }

            $output = ['success' => false,
                'msg' => $msg,
            ];
        }

        return $output;
    }

    /**
     * US-FIN-096: a permissão é a do tipo da conta. Antes bastava uma das quatro, e quem só via as próprias despesas
     * recebia venda e pagava compra. "Ver as próprias despesas" vale para as que a lista de Despesas mostra à pessoa (as
     * que ela lançou e as que são para ela). A folha segue como antes; adiantamento e saldo de abertura pedem a de venda ou compra.
     *
     * @param  'receber'|'editar'|'apagar'  $acao
     */
    private function exigirPermissao(string $acao, ?Transaction $transaction): void
    {
        $user = auth()->user();
        $venda = ['receber' => 'sell.payments', 'editar' => 'edit_sell_payment', 'apagar' => 'delete_sell_payment'][$acao];
        $compra = ['receber' => 'purchase.payments', 'editar' => 'edit_purchase_payment', 'apagar' => 'delete_purchase_payment'][$acao];

        $pode = match ((string) $transaction?->getAttribute('type')) {
            'sell', 'sell_return' => $user->can($venda),
            // Pedido, ajuste, transferência, estoque inicial e ordem valem preço de compra: não é quem recebe de cliente que os abre.
            'purchase', 'purchase_return', 'purchase_order', 'purchase_requisition', 'purchase_transfer', 'sell_transfer', 'stock_adjustment', 'opening_stock', 'production_purchase', 'production_sell' => $user->can($compra),
            'expense', 'expense_refund' => $user->can('all_expense.access')
                || ($user->can('view_own_expense') && in_array((int) $user->id, [(int) $transaction->created_by, (int) $transaction->expense_for], true)),
            'payroll' => $user->can($venda) || $user->can($compra) || $user->can('all_expense.access') || $user->can('view_own_expense'),
            default => $user->can($venda) || $user->can($compra),
        };
        abort_unless($pode, 403, 'Unauthorized action.');
        // US-FIN-107: com "contas só da própria loja", a venda ou a compra de outra loja não é dela.
        abort_if($transaction !== null && LojasDaPessoa::deOutra($transaction), 403, 'Esta conta é de outra loja.');
        $this->exigirLoja($acao, $transaction);
    }

    /**
     * UC-VLOJ-640: com a chave `conferir_loja_ao_gravar`, quem só tem a loja A não recebe, edita nem apaga pagamento de conta da
     * loja B. Saldo de abertura fica de fora: a dívida antiga é da cliente com a empresa, não de uma loja.
     */
    private function exigirLoja(string $acao, ?Transaction $transaction): void
    {
        if ($transaction === null || empty($transaction->location_id) || $transaction->getAttribute('type') === 'opening_balance') {
            return;
        }
        app(\App\Services\Loja\LojaDoUsuario::class)->exigir((int) $transaction->business_id, $acao.' pagamento', $transaction->location_id);
    }

    /**
     * US-FIN-096: o limite que só existia no navegador. Em centavos.
     *
     * @throws PagamentoNaoAceito
     */
    private function conferirValor(mixed $valor, int $falta, Transaction $transaction): void
    {
        $centavos = (int) round(((float) $valor) * 100);
        if ($centavos <= 0) {
            throw new PagamentoNaoAceito('Informe um valor maior que zero.');
        }
        if ($centavos <= $falta) {
            return;
        }
        throw new PagamentoNaoAceito($falta > 0
            ? 'O valor passa do que falta nesta conta: '.$this->transactionUtil->num_f($falta / 100, true).'.'
            : ($this->avisoDeAgrupamento($transaction) ?? 'Esta conta não tem valor em aberto.'));
    }

    /** A conta agrupada se recebe na parcela do agrupamento, senão o cliente pagaria aqui e seguiria devendo lá. */
    private function avisoDeAgrupamento(Transaction $transaction): ?string
    {
        return app(PagamentoDaVendaPeloFinanceiro::class)->ondeReceber((int) $transaction->business_id, (int) $transaction->id);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! (auth()->user()->can('sell.payments') || auth()->user()->can('purchase.payments'))) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            // Escopo da empresa (ADR 0093), como no viewPayment().
            $transaction = Transaction::where('business_id', request()->session()->get('user.business_id'))
                                        ->with(['contact', 'business', 'transaction_for'])
                                        ->findOrFail($id);
            $payments_query = TransactionPayment::where('transaction_id', $id);

            $accounts_enabled = false;
            if ($this->moduleUtil->isModuleEnabled('account')) {
                $accounts_enabled = true;
                $payments_query->with(['payment_account']);
            }

            $payments = $payments_query->get();
            $location_id = ! empty($transaction->location_id) ? $transaction->location_id : null;
            $payment_types = $this->transactionUtil->payment_types($location_id, true);

            return view('transaction_payment.show_payments')
                    ->with(compact('transaction', 'payments', 'payment_types', 'accounts_enabled'));
        }
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (! auth()->user()->can('edit_purchase_payment') && ! auth()->user()->can('edit_sell_payment')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $payment_line = TransactionPayment::with(['denominations'])->where('method', '!=', 'advance')->findOrFail($id);

            $transaction = Transaction::where('id', $payment_line->transaction_id)
                                        ->where('business_id', $business_id)
                                        ->with(['contact', 'location'])
                                        ->first();
            abort_if($transaction === null, 404); // pagamento de outra empresa, ou sem conta
            $this->exigirLoja('editar', $transaction);

            $payment_types = $this->formasParaRegistrar($this->transactionUtil->payment_types($transaction->location), (int) $business_id, $transaction->type, $payment_line->method);

            //Accounts
            $accounts = $this->moduleUtil->accountsDropdown($business_id, true, false, true);

            return view('transaction_payment.edit_payment_row')
                        ->with(compact('transaction', 'payment_types', 'payment_line', 'accounts'));
        }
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
        if (! auth()->user()->can('edit_purchase_payment') && ! auth()->user()->can('edit_sell_payment') && ! auth()->user()->can('all_expense.access') && ! auth()->user()->can('view_own_expense')) {
            abort(403, 'Unauthorized action.');
        }

        // Tier 0 (ADR 0093): a venda do pagamento tem de ser da empresa da sessão ANTES de
        // qualquer escrita. Antes deste ponto o `update()` ajustava e salvava o adiantamento-pai
        // e as cédulas sem conferir a empresa — um PUT sobre pagamento de OUTRA empresa mudava o
        // adiantamento dela (500,00 -> 410,00, run 38569047207, UC-TPEDT-07) e só depois quebrava
        // com `Error` (venda null), que o `catch (\Exception)` não pega. Fica fora do try de
        // propósito: o 404 não pode ser engolido como "something went wrong".
        $business_id = request()->session()->get('user.business_id');
        $payment = TransactionPayment::where('method', '!=', 'advance')->findOrFail($id);
        $transaction = Transaction::where('business_id', $business_id)
                            ->find($payment->transaction_id);
        if (empty($transaction)) {
            abort(404);
        }
        $this->exigirPermissao('editar', $transaction);

        $travaCliente = app(CobrancaDoAtraso::class)->ligada((int) $business_id);
        try {
            $inputs = $request->only(['amount', 'method', 'note', 'card_number', 'card_holder_name',
                'card_transaction_number', 'card_type', 'card_month', 'card_year', 'card_security',
                'cheque_number', 'bank_account_number', ]);
            // uf_datetime_input aceita o ISO do <input type="datetime-local"> da tela React
            // (/payments/v2/{id}/edit) e, fora disso, o formato da empresa que o modal Blade manda.
            // Com uf_date() o ISO dava Carbon "Trailing data" e a tela não salvava (UC-TPEDT-05).
            $inputs['paid_on'] = $this->transactionUtil->comOsSegundos(
                $this->transactionUtil->uf_datetime_input($request->input('paid_on')), $payment->getRawOriginal('paid_on'));
            $inputs['amount'] = $this->transactionUtil->num_uf($inputs['amount']);

            if ($inputs['method'] == 'custom_pay_1') {
                $inputs['transaction_no'] = $request->input('transaction_no_1');
            } elseif ($inputs['method'] == 'custom_pay_2') {
                $inputs['transaction_no'] = $request->input('transaction_no_2');
            } elseif ($inputs['method'] == 'custom_pay_3') {
                $inputs['transaction_no'] = $request->input('transaction_no_3');
            }

            if (! empty($request->input('account_id'))) {
                $inputs['account_id'] = $request->input('account_id');
            }

            $transaction_before = $transaction->replicate();
            $document_name = $this->transactionUtil->uploadFile($request, 'document', 'documents');
            if (! empty($document_name)) {
                $inputs['document'] = $document_name;
            }

            PagamentoDaVendaPeloFinanceiro::temTitulos(); // antes da transação: ver o motivo lá
            DB::beginTransaction();

            // US-FIN-096: mesma fila e mesmo limite de receber. O valor antigo deste pagamento volta para a conta antes
            // de comparar, e um pagamento antigo que já passava do total ainda pode ser corrigido para menos.
            $financeiro = app(PagamentoDaVendaPeloFinanceiro::class);
            CobrancaDoAtraso::entrarNaFila($transaction, $travaCliente);
            $payment->refresh();
            if ($inputs['method'] === 'advance') { // UC-VLOJ-645: a tela não oferece, e aqui o saldo não sairia
                throw new PagamentoNaoAceito('Para usar o crédito do cliente, apague este pagamento e receba de novo pelo saldo.');
            }
            $recusa = app(CobrancaDoAtraso::class)->recusaAoMudar($transaction, $payment, (float) $inputs['amount'], substr((string) $inputs['paid_on'], 0, 10));
            if ($recusa !== null) {
                throw new PagamentoNaoAceito($recusa);
            }
            $recusa = app(\App\Services\Sells\ExclusaoDoRecebimento::class)->recusaAoEditar((int) $business_id, $payment, (float) $inputs['amount'], (string) $inputs['method']);
            if ($recusa !== null) { // UC-VLOJ-811
                throw new PagamentoNaoAceito($recusa);
            }
            $antigo = (int) round(((float) $payment->amount) * 100);
            $this->conferirValor($inputs['amount'], $payment->is_return
                ? PHP_INT_MAX
                : max($antigo, $antigo + $financeiro->falta((int) $business_id, (int) $transaction->id, $transaction->final_total)), $transaction);

            \App\Account::exigirDaEmpresa($inputs['account_id'] ?? null, $business_id);

            if (! empty($request->input('denominations'))) {
                $this->transactionUtil->updateCashDenominations($payment, $request->input('denominations'));
            }

            //Update parent payment if exists — mesma fórmula de antes, agora dentro da transação
            //de banco e só depois da checagem de empresa acima.
            //O pai é lido sem filtro de empresa de propósito: só se chega aqui a partir de um filho
            //cuja venda já foi provada da empresa acima, e filtrar por business_id pularia em silêncio
            //o ajuste de adiantamentos antigos com business_id nulo (backfill de 2018 via created_user).
            if (! empty($payment->parent_id)) {
                $parent_payment = TransactionPayment::find($payment->parent_id);
                $parent_payment->amount = $parent_payment->amount - ($payment->amount - $inputs['amount']);

                $parent_payment->save();
            }

            $turno = app(\App\Services\Sells\TurnoDoCaixa::class);
            $pago_antes = $turno->pagoPorForma($transaction);
            $como_era = clone $payment;

            $payment->update($inputs);

            // UC-SCAIXA-20: a venda que está no turno do caixa acerta o turno.
            if ($transaction->type === 'sell') {
                $turno->acertar($transaction, $pago_antes, (int) auth()->id(), [$como_era]);
            }

            //update payment status
            $payment_status = $this->transactionUtil->updatePaymentStatus($payment->transaction_id);
            $transaction->payment_status = $payment_status;

            $this->transactionUtil->activityLog($transaction, 'payment_edited', $transaction_before);

            DB::commit();

            //event
            event(new TransactionPaymentUpdated($payment, $transaction->type));

            $output = ['success' => true,
                'msg' => __('purchase.payment_updated_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            if (! $e instanceof PagamentoNaoAceito) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            }

            $output = ['success' => false,
                'msg' => $e instanceof PagamentoNaoAceito ? $e->getMessage() : __('messages.something_went_wrong'),
            ];
        }

        // Sem `errors` na página, a tela React lê a volta como "salvo", sai para a lista e perde o que a pessoa digitou.
        $recusaNaTela = ! $output['success'] && $request->hasHeader('X-Inertia');

        return $recusaNaTela
            ? redirect()->back()->withErrors(['msg' => \App\Support\MotivoDaRecusa::noLugarDe($output['msg']) ?? $output['msg']])
            : redirect()->back()->with(['status' => $output]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('delete_purchase_payment') && ! auth()->user()->can('delete_sell_payment') && ! auth()->user()->can('all_expense.access') && ! auth()->user()->can('view_own_expense')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            // Tier 0 (ADR 0093): o pagamento tem de ser da empresa da sessão ANTES de qualquer
            // escrita. Antes deste ponto o `destroy()` apagava pelo id puro: um DELETE sobre
            // pagamento de OUTRA empresa removia a linha e recalculava a venda dela (medido no
            // CT 100 em 2026-10-14: 200 `success:true`, linha apagada). Pagamento de venda pertence
            // à empresa da venda; adiantamento (sem venda) carrega o próprio `business_id`.
            // Fora do try de propósito: o 404 não pode ser engolido como "something went wrong".
            $business_id = request()->session()->get('user.business_id');
            $payment = TransactionPayment::findOrFail($id);
            $transaction = empty($payment->transaction_id) ? null
                : Transaction::where('business_id', $business_id)->find($payment->transaction_id);
            $pertence = ! empty($payment->transaction_id)
                ? $transaction !== null
                : (int) $payment->business_id === (int) $business_id;
            if (! $pertence) {
                abort(404);
            }
            $this->exigirPermissao('apagar', $transaction);
            // Quem só vê as próprias vendas não mexe no recebimento das outras (a mesma regra da lista e da gaveta).
            $alheia = fn (?Transaction $conta): bool => $conta?->getAttribute('type') === 'sell' && ! Transaction::whereKey($conta->id)->queAListaMostraPara(auth()->user())->exists();
            abort_if($alheia($transaction), 404);
            // O recebimento da ficha apaga junto as partes dele: todas têm de ser de loja da pessoa.
            $contas = Transaction::where('business_id', $business_id)->whereIn('id', TransactionPayment::where('parent_id', $payment->id)->select('transaction_id'))->get();
            foreach ($contas as $conta) {
                abort_if($alheia($conta), 404);
                $this->exigirLoja('apagar', $conta);
            }
            $exclusao = app(\App\Services\Sells\ExclusaoDoRecebimento::class);
            PagamentoDaVendaPeloFinanceiro::temTitulos(); // antes da transação: ver o motivo lá

            try {
                DB::beginTransaction();
                $payment = $exclusao->travar((int) $business_id, $payment, array_values(array_map('intval', [...$contas->pluck('id')->all(), ...($transaction === null ? [] : [$transaction->id])])));
                if ($payment === null) {
                    throw new PagamentoNaoAceito(\App\Services\Sells\ExclusaoDoRecebimento::JA_SAIU);
                }
                $recusa = $exclusao->recusa((int) $business_id, $payment, $transaction?->getAttribute('type') === 'sell');
                if ($recusa !== null) {
                    throw new PagamentoNaoAceito($recusa);
                }

                // Com `parent_id` e sem conta é a parcela de um acordo (UC-VLOJ-632): não mexe no saldo da cliente.
                if (! empty($payment->transaction_id) || ! empty($payment->parent_id)) {
                    TransactionPayment::deletePayment($payment);
                } else { //advance payment
                    $adjusted_payments = TransactionPayment::where('parent_id',
                                                $payment->id)
                                                ->get();

                    $total_adjusted_amount = $adjusted_payments->sum('amount');

                    //Get customer advance share from payment and deduct from advance balance
                    $total_customer_advance = $payment->amount - $total_adjusted_amount;
                    if ($total_customer_advance > 0) {
                        $this->transactionUtil->updateContactBalance($payment->payment_for, $total_customer_advance, 'deduct');
                    }

                    //Delete all child payments
                    foreach ($adjusted_payments as $adjusted_payment) {
                        //Make parent payment null as it will get deleted
                        $adjusted_payment->parent_id = null;
                        TransactionPayment::deletePayment($adjusted_payment);
                    }

                    //Delete advance payment
                    TransactionPayment::deletePayment($payment);
                }
                if ($transaction?->getAttribute('type') === 'sell') {
                    $exclusao->trocoSemRecebimento((int) $transaction->id, (string) $payment->getRawOriginal('method'));
                }

                DB::commit();

                $output = ['success' => true,
                    'msg' => __('purchase.payment_deleted_success'),
                ];
            } catch (PagamentoNaoAceito|\Illuminate\Validation\ValidationException $e) {
                DB::rollBack();

                // A recusa diz o motivo: mês fechado, dinheiro do banco, troco, folha, já excluído.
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

    /**
     * Adds new payment to the given transaction.
     *
     * @param  int  $transaction_id
     * @return \Illuminate\Http\Response
     */
    public function addPayment($transaction_id)
    {
        if (! auth()->user()->can('purchase.payments') && ! auth()->user()->can('sell.payments') && ! auth()->user()->can('all_expense.access') && ! auth()->user()->can('view_own_expense')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $transaction = Transaction::where('business_id', $business_id)
                                        ->with(['contact', 'location'])
                                        ->findOrFail($transaction_id);
            $this->exigirPermissao('receber', $transaction);
            if ((string) $transaction->getAttribute('type') === 'sell_return') {
                return $this->devolucaoDeVendaMudouDeLugar();
            }
            // US-FIN-096: o que falta já desconta o que o Financeiro recebeu, compensou ou agrupou.
            $falta = app(PagamentoDaVendaPeloFinanceiro::class)->falta((int) $business_id, (int) $transaction->id, $transaction->final_total);
            $agrupada = $transaction->payment_status != 'paid' && $falta <= 0 ? $this->avisoDeAgrupamento($transaction) : null;
            if ($agrupada !== null) {
                $output = ['status' => 'paid',
                    'view' => '',
                    'msg' => $agrupada, ];
            } elseif ($transaction->payment_status != 'paid') {
                $show_advance = in_array($transaction->type, ['sell', 'purchase']) ? true : false;
                $payment_types = $this->formasParaRegistrar($this->transactionUtil->payment_types($transaction->location, $show_advance), (int) $business_id, $transaction->type);

                $amount = max(0, $falta) / 100;

                // UC-VLOJ-592: na venda vencida, o valor proposto leva a multa e os juros da loja.
                $atraso = null;
                if ($transaction->type === 'sell' && ! empty($transaction->contact_id) && app(CobrancaDoAtraso::class)->ligada((int) $business_id)) {
                    $devido = CobrancaDoAtraso::resumo(app(CobrancaDoAtraso::class)->parcelas((int) $business_id, (int) $transaction->contact_id, now()->toDateString(), (int) $transaction->id));
                    if ($devido['multa'] + $devido['juros'] > 0) {
                        $atraso = $devido;
                        $amount = $devido['total'];
                    }
                }

                $amount_formated = $this->transactionUtil->num_f($amount);

                $payment_line = new TransactionPayment();
                $payment_line->amount = $amount;
                $payment_line->method = 'cash';
                $payment_line->paid_on = \Carbon::now()->toDateTimeString();

                //Accounts
                $accounts = $this->moduleUtil->accountsDropdown($business_id, true, false, true);

                $view = view('transaction_payment.payment_row')
                ->with(compact('transaction', 'payment_types', 'payment_line', 'amount_formated', 'accounts', 'atraso'))->render();

                $output = ['status' => 'due',
                    'view' => $view, ];
            } else {
                $output = ['status' => 'paid',
                    'view' => '',
                    'msg' => __('purchase.amount_already_paid'),  ];
            }

            return json_encode($output);
        }
    }

    /**
     * As formas das janelas que registram ou editam pagamento. A vaga 3 sem nome só aparece no pagamento que já a usa (UC-S19). No
     * dinheiro da venda, as vagas 1 e 2 sem nome são PIX e Boleto, como na venda nova (UC-S16); em compra e despesa, como estavam.
     *
     * @param  array<string, string>  $tipos
     * @return array<string, string>
     */
    private function formasParaRegistrar(array $tipos, int $businessId, ?string $tipoDaConta, ?string $gravada = null): array
    {
        $formas = app(\App\Services\Sells\FormaDePagamento::class);

        return $tipoDaConta === 'sell'
            ? $formas->nomesParaEscolher($tipos, $businessId, [$gravada])
            : $formas->semVagaTresSemNome($tipos, $businessId, [$gravada]);
    }

    /**
     * Devolução V3.2, onda 3: o modal antigo de pagar devolução de venda foi aposentado. O
     * reembolso (dinheiro, PIX, transferência...) é feito na gaveta de Vendas › Devoluções, que
     * desconta o que já está abatido na venda e grava a escolha da ocorrência.
     */
    private function devolucaoDeVendaMudouDeLugar(): \Illuminate\Http\Response
    {
        $url = e(url('/vendas/devolucoes'));

        return response('<div class="modal-dialog" role="document"><div class="modal-content">'
            .'<div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>'
            .'<h4 class="modal-title">Pagar devolução</h4></div>'
            .'<div class="modal-body"><p>O reembolso da devolução de venda agora é feito em <a href="'.$url.'">Vendas › Devoluções</a>, na gaveta da devolução.</p></div>'
            .'<div class="modal-footer"><a class="btn btn-primary" href="'.$url.'">Abrir Devoluções</a></div>'
            .'</div></div>');
    }

    /**
     * Shows contact's payment due modal
     *
     * @param  int  $contact_id
     * @return mixed
     */
    public function getPayContactDue($contact_id)
    {
        if (! (auth()->user()->can('sell.payments') || auth()->user()->can('purchase.payments'))) {
            abort(403, 'Unauthorized action.');
        }

        // Ficha da cliente (React): só os números, e a tela monta a janela. O modal Blade segue abaixo.
        if (request()->wantsJson()) {
            abort_unless(auth()->user()->can('sell.payments'), 403);
            $business_id = (int) request()->session()->get('user.business_id');
            $contato = Contact::where('business_id', $business_id)->findOrFail($contact_id);
            $em = request()->validate(['em' => ['nullable', 'date_format:Y-m-d']])['em'] ?? now()->toDateString();

            return response()->json(app(RecebimentoDaDivida::class)->resumo($business_id, (int) $contato->id, $em) + [
                'formas' => $this->formasParaRegistrar($this->transactionUtil->payment_types(null, false, $business_id), $business_id, 'sell'),
                'pode_dispensar' => app(CobrancaDoAtraso::class)->ligada($business_id) && auth()->user()->can(CobrancaDoAtraso::PERMISSAO_DISPENSAR),
            ]);
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $due_payment_type = request()->input('type');
            $this->exigirPermissao('receber', new Transaction(['type' => $due_payment_type]));
            if ($due_payment_type == 'sell_return') {
                return $this->devolucaoDeVendaMudouDeLugar();
            }
            Contact::where('business_id', $business_id)->findOrFail($contact_id);
            $query = Contact::where('contacts.id', $contact_id)
                            ->leftjoin('transactions AS t', fn ($j) => $j->on('contacts.id', '=', 't.contact_id')->whereRaw(LojasDaPessoa::sql('t')));
            if ($due_payment_type == 'purchase') {
                $query->select(
                    DB::raw("SUM(IF(t.type = 'purchase', final_total, 0)) as total_purchase"),
                    DB::raw("SUM(IF(t.type = 'purchase', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as total_paid"),
                    'contacts.name',
                    'contacts.supplier_business_name',
                    'contacts.id as contact_id'
                    );
            } elseif ($due_payment_type == 'purchase_return') {
                $query->select(
                    DB::raw("SUM(IF(t.type = 'purchase_return', final_total, 0)) as total_purchase_return"),
                    DB::raw("SUM(IF(t.type = 'purchase_return', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as total_return_paid"),
                    'contacts.name',
                    'contacts.supplier_business_name',
                    'contacts.id as contact_id'
                    );
            } elseif ($due_payment_type == 'sell') {
                $query->select(
                    DB::raw("SUM(IF(t.type = 'sell' AND t.status = 'final', final_total, 0)) as total_invoice"),
                    DB::raw("SUM(IF(t.type = 'sell' AND t.status = 'final', (SELECT SUM(IF(is_return = 1,-1*amount,amount)) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as total_paid"),
                    'contacts.name',
                    'contacts.supplier_business_name',
                    'contacts.id as contact_id'
                );
            } elseif ($due_payment_type == 'sell_return') {
                $query->select(
                    DB::raw("SUM(IF(t.type = 'sell_return', final_total, 0)) as total_sell_return"),
                    DB::raw("SUM(IF(t.type = 'sell_return', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as total_return_paid"),
                    'contacts.name',
                    'contacts.supplier_business_name',
                    'contacts.id as contact_id'
                    );
            }

            //Query for opening balance details
            $query->addSelect(
                DB::raw("SUM(IF(t.type = 'opening_balance', final_total, 0)) as opening_balance"),
                DB::raw("SUM(IF(t.type = 'opening_balance', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as opening_balance_paid")
            );
            $contact_details = $query->first();

            if (in_array($due_payment_type, ['sell', 'purchase'], true)) {
                $contact_details->setAttribute('total_paid', (float) $contact_details->getAttribute('total_paid')
                    + $this->recebidoAMaisNoFinanceiro((int) $business_id, (int) $contact_id, $due_payment_type));
            }

            $payment_line = new TransactionPayment();
            if ($due_payment_type == 'purchase') {
                $contact_details->total_purchase = empty($contact_details->total_purchase) ? 0 : $contact_details->total_purchase;
                $payment_line->amount = $contact_details->total_purchase -
                                    $contact_details->total_paid;
            } elseif ($due_payment_type == 'purchase_return') {
                $payment_line->amount = $contact_details->total_purchase_return -
                                    $contact_details->total_return_paid;
            } elseif ($due_payment_type == 'sell') {
                $contact_details->total_invoice = empty($contact_details->total_invoice) ? 0 : $contact_details->total_invoice;

                $payment_line->amount = $contact_details->total_invoice -
                                    $contact_details->total_paid;
            } elseif ($due_payment_type == 'sell_return') {
                $payment_line->amount = $contact_details->total_sell_return -
                                    $contact_details->total_return_paid;
            }

            //If opening balance due exists add to payment amount
            $contact_details->opening_balance = ! empty($contact_details->opening_balance) ? $contact_details->opening_balance : 0;
            $contact_details->opening_balance_paid = ! empty($contact_details->opening_balance_paid) ? $contact_details->opening_balance_paid : 0;
            $ob_due = $contact_details->opening_balance - $contact_details->opening_balance_paid;
            if ($ob_due > 0) {
                $payment_line->amount += $ob_due;
            }

            // UC-VLOJ-590: com a cobrança de atraso ligada, o valor proposto é o devido hoje, com multa e juros.
            $atraso = null;
            if ($due_payment_type == 'sell' && app(CobrancaDoAtraso::class)->ligada((int) $business_id)) {
                $atraso = app(RecebimentoDaDivida::class)->resumo((int) $business_id, (int) $contact_id, now()->toDateString());
                $payment_line->amount = $atraso['total'];
            }

            $amount_formated = $this->transactionUtil->num_f($payment_line->amount);

            $contact_details->total_paid = empty($contact_details->total_paid) ? 0 : $contact_details->total_paid;

            $payment_line->method = 'cash';
            $payment_line->paid_on = \Carbon::now()->toDateTimeString();

            $payment_types = $this->formasParaRegistrar($this->transactionUtil->payment_types(null, false, $business_id), (int) $business_id, $due_payment_type);

            //Accounts
            $accounts = $this->moduleUtil->accountsDropdown($business_id, true);

            return view('transaction_payment.pay_supplier_due_modal')
                        ->with(compact('contact_details', 'payment_types', 'payment_line', 'due_payment_type', 'ob_due', 'amount_formated', 'accounts', 'atraso'));
        }
    }

    /**
     * US-FIN-096: quanto as vendas (ou compras) do contato têm recebido no Financeiro além do que está nos pagamentos
     * delas. Sem isto a janela pedia de novo o que o contato já pagou por lá.
     */
    private function recebidoAMaisNoFinanceiro(int $business_id, int $contact_id, string $tipo): float
    {
        $contas = DB::table('transactions as t')->where('t.business_id', $business_id)->where('t.contact_id', $contact_id)->whereRaw(LojasDaPessoa::sql('t'))
            ->where('t.type', $tipo)->when($tipo === 'sell', fn ($q) => $q->where('t.status', 'final'))
            ->selectRaw('t.id, t.final_total, COALESCE((SELECT SUM(IF(is_return = 1, -amount, amount)) FROM transaction_payments WHERE transaction_id = t.id), 0) AS pago')
            ->get();
        $centavos = fn ($v): int => (int) round(((float) $v) * 100);
        $saldos = $contas->mapWithKeys(fn ($c) => [(int) $c->id => $centavos($c->final_total) - $centavos($c->pago)])->all();
        $faltam = app(PagamentoDaVendaPeloFinanceiro::class)->saldos($business_id, $saldos,
            $contas->mapWithKeys(fn ($c) => [(int) $c->id => $centavos($c->final_total)])->all());

        return (array_sum($saldos) - array_sum($faltam)) / 100;
    }

    /**
     * Adds Payments for Contact due
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function postPayContactDue(Request $request)
    {
        if (! (auth()->user()->can('sell.payments') || auth()->user()->can('purchase.payments'))) {
            abort(403, 'Unauthorized action.');
        }
        $this->exigirPermissao('receber', new Transaction(['type' => $request->input('due_payment_type')]));
        $empresa = (int) $request->session()->get('user.business_id');
        $chave = $request->input('idempotency_key');
        if (! $request->attributes->getBoolean('envio_unico')) {
            // Sem a permissão, 403. Antes da transação do envio único: ler a chave dentro dela fixaria a foto do banco antes da fila.
            CobrancaDoAtraso::dispensa($request, $empresa);
            PagamentoDaVendaPeloFinanceiro::temTitulos(); // idem: a resposta fica guardada para a pergunta lá embaixo
        }

        // A janela da ficha manda uma chave por tentativa: clique duplo ou reenvio recebe uma vez só (UC-VLOJ-605).
        if ($request->wantsJson() && ! $request->attributes->getBoolean('envio_unico')) {
            $request->attributes->set('envio_unico', true);

            return app(\App\Services\Loja\EnvioUnico::class)->rodar($request, 'divida.receber', function () use ($request): \Illuminate\Http\JsonResponse {
                $resposta = $this->postPayContactDue($request);
                assert($resposta instanceof \Illuminate\Http\JsonResponse); // quem pede JSON recebe JSON

                return $resposta;
            });
        }

        if ($request->input('due_payment_type') == 'sell_return') {
            // Devolução V3.2, onda 3: o reembolso da devolução de venda é feito na gaveta nova.
            $output = ['success' => false,
                'msg' => 'O reembolso da devolução de venda agora é feito em Vendas › Devoluções, na gaveta da devolução.',
            ];
        } elseif (! EnvioUnico::ocupar('pagamento_do_contato', $empresa, $chave)) {
            $output = ['success' => true, 'msg' => 'Este pagamento já foi enviado. Confira a lista de pagamentos.'];
        } else {
            PagamentoDaVendaPeloFinanceiro::temTitulos(); // antes da transação: ver o motivo lá
            try {
                DB::beginTransaction();

                $business_id = request()->session()->get('business.id');
                $tp = $this->transactionUtil->payContact($request);
                // UC-VLOJ-761: a dívida do cliente pode já ter sido lançada no turno, conta por conta; não lança de novo.
                $tipo = $request->input('due_payment_type') ?: (\App\Contact::where('business_id', $empresa)->whereKey($request->input('contact_id'))->value('type') === 'supplier' ? 'purchase' : 'sell');
                app(\App\Services\Sells\DinheiroNaGaveta::class)->daFicha($tp, $tipo === 'sell' && $request->input('is_reverse') != 1, (int) auth()->id()); // US-FIN-104

                $pos_settings = ! empty(session()->get('business.pos_settings')) ? json_decode(session()->get('business.pos_settings'), true) : [];
                $enable_cash_denomination_for_payment_methods = ! empty($pos_settings['enable_cash_denomination_for_payment_methods']) ? $pos_settings['enable_cash_denomination_for_payment_methods'] : [];
                //add cash denomination
                if (in_array($tp->method, $enable_cash_denomination_for_payment_methods) && ! empty($request->input('denominations')) && ! empty($pos_settings['enable_cash_denomination_on']) && $pos_settings['enable_cash_denomination_on'] == 'all_screens') {
                    $denominations = [];

                    foreach ($request->input('denominations') as $key => $value) {
                        if (! empty($value)) {
                            $denominations[] = [
                                'business_id' => $business_id,
                                'amount' => $key,
                                'total_count' => $value,
                            ];
                        }
                    }

                    if (! empty($denominations)) {
                        $tp->denominations()->createMany($denominations);
                    }
                }

                DB::commit();
                $output = ['success' => true,
                    'msg' => __('purchase.payment_added_success'),
                ];
            } catch (\Exception $e) {
                DB::rollBack();
                EnvioUnico::devolver('pagamento_do_contato', $empresa, $chave);
                $recusado = $e instanceof PagamentoNaoAceito || $e instanceof LojaException;
                if (! $recusado) {
                    \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
                }

                $output = ['success' => false,
                    'msg' => $recusado ? $e->getMessage() : __('messages.something_went_wrong'),
                ];
            }
        }

        if ($request->wantsJson()) {
            return response()->json($output, $output['success'] ? 200 : 422);
        }

        return redirect()->back()->with(['status' => $output]);
    }

    /**
     * view details of single..,
     * payment.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function viewPayment($payment_id)
    {
        if (! (auth()->user()->can('sell.payments') ||
                auth()->user()->can('purchase.payments') ||
                auth()->user()->can('edit_sell_payment') ||
                auth()->user()->can('delete_sell_payment') ||
                auth()->user()->can('edit_purchase_payment') ||
                auth()->user()->can('delete_purchase_payment')
            )) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('business.id');
            $single_payment_line = TransactionPayment::findOrFail($payment_id);

            // Tier 0 (ADR 0093): só abre pagamento da empresa da sessão. Antes deste ponto o
            // modal de outra empresa era renderizado (medido no CT 100 em 2026-10-14: 200 com o
            // número de referência do pagamento alheio na resposta). Pagamento de venda pertence à
            // empresa da venda; adiantamento (sem venda) carrega o próprio `business_id`.
            $pertence = ! empty($single_payment_line->transaction_id)
                ? Transaction::where('business_id', $business_id)->where('id', $single_payment_line->transaction_id)->exists()
                : (int) $single_payment_line->business_id === (int) $business_id;
            if (! $pertence) {
                abort(404);
            }

            $transaction = null;
            if (! empty($single_payment_line->transaction_id)) {
                $transaction = Transaction::where('business_id', $business_id)
                                ->where('id', $single_payment_line->transaction_id)
                                ->with(['contact', 'location', 'transaction_for'])
                                ->first();
            } else {
                $child_payment = TransactionPayment::where('business_id', $business_id)
                        ->where('parent_id', $payment_id)
                        ->with(['transaction', 'transaction.contact', 'transaction.location', 'transaction.transaction_for'])
                        ->first();
                $transaction = ! empty($child_payment) ? $child_payment->transaction : null;
            }

            $payment_types = $this->transactionUtil->payment_types(null, false, $business_id);

            return view('transaction_payment.single_payment_view')
                    ->with(compact('single_payment_line', 'transaction', 'payment_types'));
        }
    }

    /**
     * Retrieves all the child payments of a parent payments
     * payment.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function showChildPayments($payment_id)
    {
        if (! (auth()->user()->can('sell.payments') ||
                auth()->user()->can('purchase.payments') ||
                auth()->user()->can('edit_sell_payment') ||
                auth()->user()->can('delete_sell_payment') ||
                auth()->user()->can('edit_purchase_payment') ||
                auth()->user()->can('delete_purchase_payment')
            )) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('business.id');

            $child_payments = TransactionPayment::where('business_id', $business_id)
                                                    ->where('parent_id', $payment_id)
                                                    ->with(['transaction', 'transaction.contact'])
                                                    ->get();

            $payment_types = $this->transactionUtil->payment_types(null, false, $business_id);

            return view('transaction_payment.show_child_payments')
                    ->with(compact('child_payments', 'payment_types'));
        }
    }

    /**
     * Retrieves list of all opening balance payments.
     *
     * @param  int  $contact_id
     * @return \Illuminate\Http\Response
     */
    public function getOpeningBalancePayments($contact_id)
    {
        if (! (auth()->user()->can('sell.payments') ||
                auth()->user()->can('purchase.payments') ||
                auth()->user()->can('edit_sell_payment') ||
                auth()->user()->can('delete_sell_payment') ||
                auth()->user()->can('edit_purchase_payment') ||
                auth()->user()->can('delete_purchase_payment')
            )) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('business.id');
        if (request()->ajax()) {
            $query = TransactionPayment::leftjoin('transactions as t', 'transaction_payments.transaction_id', '=', 't.id')
                ->where('t.business_id', $business_id)
                ->where('t.type', 'opening_balance')
                ->where('t.contact_id', $contact_id)
                ->where('transaction_payments.business_id', $business_id)
                ->select(
                    'transaction_payments.amount',
                    'method',
                    'paid_on',
                    'transaction_payments.payment_ref_no',
                    'transaction_payments.document',
                    'transaction_payments.id',
                    'cheque_number',
                    'card_transaction_number',
                    'bank_account_number'
                )
                ->groupBy('transaction_payments.id');

            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $query->whereIn('t.location_id', $permitted_locations);
            }

            return Datatables::of($query)
                ->editColumn('paid_on', '{{@format_datetime($paid_on)}}')
                ->editColumn('method', function ($row) {
                    $method = __('lang_v1.'.$row->method);
                    if ($row->method == 'cheque') {
                        $method .= '<br>('.__('lang_v1.cheque_no').': '.$row->cheque_number.')';
                    } elseif ($row->method == 'card') {
                        $method .= '<br>('.__('lang_v1.card_transaction_no').': '.$row->card_transaction_number.')';
                    } elseif ($row->method == 'bank_transfer') {
                        $method .= '<br>('.__('lang_v1.bank_account_no').': '.$row->bank_account_number.')';
                    } elseif ($row->method == 'custom_pay_1') {
                        $method = __('lang_v1.custom_payment_1').'<br>('.__('lang_v1.transaction_no').': '.$row->transaction_no.')';
                    } elseif ($row->method == 'custom_pay_2') {
                        $method = __('lang_v1.custom_payment_2').'<br>('.__('lang_v1.transaction_no').': '.$row->transaction_no.')';
                    } elseif ($row->method == 'custom_pay_3') {
                        $method = __('lang_v1.custom_payment_3').'<br>('.__('lang_v1.transaction_no').': '.$row->transaction_no.')';
                    }

                    return $method;
                })
                ->editColumn('amount', function ($row) {
                    return '<span class="display_currency paid-amount" data-orig-value="'.$row->amount.'" data-currency_symbol = true>'.$row->amount.'</span>';
                })
                ->addColumn('action', '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary view_payment" data-href="{{ action([\App\Http\Controllers\TransactionPaymentController::class, \'viewPayment\'], [$id]) }}"><i class="fas fa-eye"></i> @lang("messages.view")
                    </button> <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info edit_payment" 
                    data-href="{{action([\App\Http\Controllers\TransactionPaymentController::class, \'edit\'], [$id]) }}"><i class="glyphicon glyphicon-edit"></i> @lang("messages.edit")</button>
                    &nbsp; <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-error delete_payment" 
                    data-href="{{ action([\App\Http\Controllers\TransactionPaymentController::class, \'destroy\'], [$id]) }}"
                    ><i class="fa fa-trash" aria-hidden="true"></i> @lang("messages.delete")</button> @if(!empty($document))<a href="{{asset("/uploads/documents/" . $document)}}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-accent" download=""><i class="fa fa-download"></i> @lang("purchase.download_document")</a>@endif')
                ->rawColumns(['amount', 'method', 'action'])
                ->make(true);
        }
    }

    /* ====================================================================
     | MWART · *Inertia() paralelos — Wave Blade T1 Migration B (2026-05-17)
     | Coexiste com Blade legacy em /payments. Rotas /payments/v2.
     | Multi-tenant Tier 0 (ADR 0093) via Transaction.business_id.
     * ==================================================================== */

    /**
     * Lista pagamentos (Inertia) — full page com KPIs deferred.
     *
     * Filtros suportados (query string):
     *   - tipo: recebido | pago | null (default null = todos)
     *   - status: paid | partial | due | null
     *   - from, to: Y-m-d (default últimos 30d quando nenhum filtro)
     */
    public function indexInertia(Request $request)
    {
        if (! (auth()->user()->can('sell.payments') || auth()->user()->can('purchase.payments'))) {
            abort(403, 'Unauthorized action.');
        }

        $businessId = (int) $request->session()->get('user.business_id');

        $filtros = [
            'tipo'   => $request->query('tipo'),    // recebido | pago | null
            'status' => $request->query('status'),  // paid | partial | due | null
            'from'   => $request->query('from'),
            'to'     => $request->query('to'),
        ];

        $base = TransactionPayment::query()
            ->join('transactions as t', 'transaction_payments.transaction_id', '=', 't.id')
            ->leftJoin('contacts as c', 't.contact_id', '=', 'c.id')
            ->where('t.business_id', $businessId)
            ->where('transaction_payments.business_id', $businessId)
            ->tap(\App\Services\Acesso\LojasPermitidas::limite('t.location_id'));

        if ($filtros['tipo'] === 'recebido') {
            $base->whereIn('t.type', ['sell', 'sell_return', 'opening_balance']);
        } elseif ($filtros['tipo'] === 'pago') {
            $base->whereIn('t.type', ['purchase', 'purchase_return', 'expense', 'expense_refund']);
        }
        if (in_array($filtros['status'], ['paid', 'partial', 'due'], true)) {
            $base->where('t.payment_status', $filtros['status']);
        }
        if (! empty($filtros['from'])) {
            $base->whereDate('transaction_payments.paid_on', '>=', $filtros['from']);
        }
        if (! empty($filtros['to'])) {
            $base->whereDate('transaction_payments.paid_on', '<=', $filtros['to']);
        }

        $pagamentos = (clone $base)
            ->select(
                'transaction_payments.id',
                'transaction_payments.amount',
                'transaction_payments.method',
                'transaction_payments.paid_on',
                'transaction_payments.payment_ref_no',
                't.id as transaction_id',
                't.ref_no as transaction_ref_no',
                't.type as transaction_type',
                't.payment_status',
                'c.name as contact_name',
                'c.type as contact_type'
            )
            ->orderByDesc('transaction_payments.paid_on')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('TransactionPayment/Index', [
            'pagamentos' => $pagamentos,
            'filtros'    => $filtros,
            // KPIs deferred — pattern Wave 17 D6 (RUNBOOK-inertia-defer-pattern.md)
            'kpis' => Inertia::defer(function () use ($businessId) {
                $sinceMs = now()->subDays(30);

                $recebido30d = (float) TransactionPayment::query()
                    ->join('transactions as t', 'transaction_payments.transaction_id', '=', 't.id')
                    ->where('t.business_id', $businessId)
                    ->tap(\App\Services\Acesso\LojasPermitidas::limite('t.location_id'))
                    ->whereIn('t.type', ['sell', 'sell_return', 'opening_balance'])
                    ->where('transaction_payments.paid_on', '>=', $sinceMs)
                    ->sum('transaction_payments.amount');

                $pago30d = (float) TransactionPayment::query()
                    ->join('transactions as t', 'transaction_payments.transaction_id', '=', 't.id')
                    ->where('t.business_id', $businessId)
                    ->tap(\App\Services\Acesso\LojasPermitidas::limite('t.location_id'))
                    ->whereIn('t.type', ['purchase', 'purchase_return', 'expense', 'expense_refund'])
                    ->where('transaction_payments.paid_on', '>=', $sinceMs)
                    ->sum('transaction_payments.amount');

                $pendentesCount = Transaction::where('business_id', $businessId)
                    ->tap(\App\Services\Acesso\LojasPermitidas::limite())
                    ->whereIn('payment_status', ['due', 'partial'])
                    ->count();

                return [
                    'recebido_30d'    => $recebido30d,
                    'pago_30d'        => $pago30d,
                    'pendentes_count' => $pendentesCount,
                ];
            }),
        ]);
    }

    /**
     * Edit pagamento (Inertia full page).
     *
     * Coexiste com Blade `edit()` modal AJAX.
     * Submit POST reusa `update($request, $id)` existente — redireciona /payments/v2.
     */
    public function editInertia($id)
    {
        if (! auth()->user()->can('edit_purchase_payment') && ! auth()->user()->can('edit_sell_payment')) {
            abort(403, 'Unauthorized action.');
        }

        $businessId = (int) request()->session()->get('user.business_id');

        $paymentLine = TransactionPayment::with(['denominations'])
            ->where('method', '!=', 'advance')
            ->findOrFail($id);

        $transaction = Transaction::where('id', $paymentLine->transaction_id)
            ->where('business_id', $businessId)
            ->with(['contact', 'location'])
            ->first();

        if (empty($transaction)) {
            // Multi-tenant cross-tenant: pagamento existe mas Transaction não pertence a este business
            abort(404);
        }
        $this->exigirLoja('editar', $transaction);

        $paymentTypes = $this->formasParaRegistrar($this->transactionUtil->payment_types($transaction->location), $businessId, $transaction->type, $paymentLine->method);
        $accounts     = $this->moduleUtil->accountsDropdown($businessId, true, false, true);

        return Inertia::render('TransactionPayment/Edit', [
            'payment_line'  => $paymentLine,
            'transaction'   => $transaction,
            'payment_types' => $paymentTypes,
            'accounts'      => $accounts,
        ]);
    }

    /**
     * Show pagamento (Inertia full page) — equivalente a `viewPayment()` modal.
     */
    public function showInertia($id)
    {
        if (! (auth()->user()->can('sell.payments') ||
                auth()->user()->can('purchase.payments') ||
                auth()->user()->can('edit_sell_payment') ||
                auth()->user()->can('delete_sell_payment') ||
                auth()->user()->can('edit_purchase_payment') ||
                auth()->user()->can('delete_purchase_payment')
            )) {
            abort(403, 'Unauthorized action.');
        }

        $businessId = (int) request()->session()->get('business.id');

        $singlePaymentLine = TransactionPayment::findOrFail($id);

        $transaction = null;
        if (! empty($singlePaymentLine->transaction_id)) {
            $transaction = Transaction::where('id', $singlePaymentLine->transaction_id)
                ->where('business_id', $businessId)
                ->with(['contact', 'location', 'transaction_for'])
                ->first();
        } else {
            $childPayment = TransactionPayment::where('business_id', $businessId)
                ->where('parent_id', $id)
                ->with(['transaction', 'transaction.contact', 'transaction.location', 'transaction.transaction_for'])
                ->first();
            $transaction = ! empty($childPayment) ? $childPayment->transaction : null;
        }

        // Multi-tenant Tier 0 (ADR 0093): pagamento pertencente a outro business retorna 404
        if (empty($transaction)) {
            abort(404);
        }

        $paymentTypes = $this->transactionUtil->payment_types(null, false, $businessId);

        return Inertia::render('TransactionPayment/Show', [
            'single_payment_line' => $singlePaymentLine,
            'transaction'         => $transaction,
            'payment_types'       => $paymentTypes,
        ]);
    }
}
