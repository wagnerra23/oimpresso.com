<?php
/* LICENSE: This source file belongs to The Web Fosters. The customer
 * is provided a licence to use it.
 * Permission is hereby granted, to any person obtaining the licence of this
 * software and associated documentation files (the "Software"), to use the
 * Software for personal or business purpose ONLY. The Software cannot be
 * copied, published, distribute, sublicense, and/or sell copies of the
 * Software, and to permit persons to whom the Software is furnished to do so,
 * subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. THE AUTHOR CAN FIX
 * ISSUES ON INTIMATION. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS
 * BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION
 * OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH
 * THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
 *
 * @author     The Web Fosters <thewebfosters@gmail.com>
 * @owner      The Web Fosters <thewebfosters@gmail.com>
 * @copyright  2018 The Web Fosters
 * @license    As attached in zip file.
 */

namespace App\Http\Controllers;

use App\Account;
use App\Brands;
use App\Business;
use App\BusinessLocation;
use App\Category;
use App\Contact;
use App\CustomerGroup;
use App\InvoiceLayout;
use App\InvoiceScheme;
use App\Media;
use App\Product;
use App\SellingPriceGroup;
use App\TaxRate;
use App\Transaction;
use App\TransactionPayment;
use App\TransactionSellLine;
use App\TypesOfService;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\CashRegisterUtil;
use App\Utils\ContactUtil;
use App\Utils\ModuleUtil;
use App\Utils\NotificationUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Variation;
use App\Warranty;
use Illuminate\Http\Request;
use App\Services\Sells\VendaOffline;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Razorpay\Api\Api;
use Stripe\Charge;
use Stripe\Stripe;
use Yajra\DataTables\Facades\DataTables;
use App\Events\SellCreatedOrModified;
use Inertia\Inertia;

class SellPosController extends Controller
{
    use \App\Http\Controllers\Concerns\OpcoesReparo;

    /**
     * All Utils instance.
     */
    protected $contactUtil;

    protected $productUtil;

    protected $businessUtil;

    protected $transactionUtil;

    protected $cashRegisterUtil;

    protected $moduleUtil;

    protected $notificationUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(
        ContactUtil $contactUtil,
        ProductUtil $productUtil,
        BusinessUtil $businessUtil,
        TransactionUtil $transactionUtil,
        CashRegisterUtil $cashRegisterUtil,
        ModuleUtil $moduleUtil,
        NotificationUtil $notificationUtil
    ) {
        $this->contactUtil = $contactUtil;
        $this->productUtil = $productUtil;
        $this->businessUtil = $businessUtil;
        $this->transactionUtil = $transactionUtil;
        $this->cashRegisterUtil = $cashRegisterUtil;
        $this->moduleUtil = $moduleUtil;
        $this->notificationUtil = $notificationUtil;

        $this->dummyPaymentLine = ['method' => 'cash', 'amount' => 0, 'note' => '', 'card_transaction_number' => '', 'card_number' => '', 'card_type' => '', 'card_holder_name' => '', 'card_month' => '', 'card_year' => '', 'card_security' => '', 'cheque_number' => '', 'bank_account_number' => '',
            'is_return' => 0, 'transaction_no' => ''];
    }

    /**
     * A venda em português (UC-S16). Fica fora do construtor: os testes do cartão montam esta classe com um dublê, que
     * recusa qualquer chamada feita enquanto ele ainda está sendo construído.
     *
     * @return array<int, array{middleware: mixed, options: array<string, mixed>}>
     */
    public function getMiddleware()
    {
        return [...parent::getMiddleware(), ['middleware' => \App\Http\Middleware\VendaEmPortugues::class.':create', 'options' => []]];
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response|\Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function index()
    {
        if (!auth()->user()->can('sell.view') && !auth()->user()->can('sell.create')) {
            abort(403, 'Unauthorized action.');
        }

        // Thread 01 (playbook venda-menu) — branch dual MWART, igual ao Sells/Drafts: o cliente
        // Inertia recebe a Page React; o GET comum segue no Blade (cutover F5 é humano).
        // Nenhuma prop cara aqui: as linhas e os totais do rodapé vêm do endpoint que já existe
        // (`/sells-list-json?is_direct_sale=0`, SellController@inertiaList), pedidos pela Page.
        // Cutover por empresa no GET comum: flag `mwart.vendas_pos_index` (nasce desligada).
        if (\App\Support\Mwart::telaReact('vendas_pos_index')) {
            $user = auth()->user();

            return Inertia::render('Sells/Pos/Index', [
                'permissions' => [
                    'create' => $user->can('sell.create'),
                    'update' => $user->can('sell.update'),
                    'delete' => $user->can('sell.delete'),
                    'payments' => $user->can('sell.payments') || $user->can('edit_sell_payment'),
                    'print' => $user->can('print_invoice'),
                    // As outras ações da linha na tela antiga (SellController@index, coluna Ação).
                    'editPayment' => ! $user->can('sell.update') && $user->can('edit_pos_payment'),
                    'shipping' => $this->businessUtil->is_admin($user) || $user->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping']),
                    'return' => $user->can('access_sell_return') || $user->can('access_own_sell_return'),
                    'list' => $user->can('sell.view'),
                    'export' => $user->can('view_export_buttons'),
                ],
                'urls' => [
                    'list' => '/sells-list-json',
                    'create' => '/pos/create',
                    'clientes' => '/sells/pos-clientes',
                ],
            ] + app(\App\Services\Sells\ListaDoPos::class)->paraATela((int) request()->session()->get('user.business_id')));
        }

        $business_id = request()->session()->get('user.business_id');

        $business_locations = BusinessLocation::forDropdown($business_id, false);
        $customers = Contact::customersDropdown($business_id, false);

        $sales_representative = User::forDropdown($business_id, false, false, true);

        $is_cmsn_agent_enabled = request()->session()->get('business.sales_cmsn_agnt');
        $commission_agents = [];
        if (!empty($is_cmsn_agent_enabled)) {
            $commission_agents = User::forDropdown($business_id, false, true, true);
        }

        $is_tables_enabled = $this->transactionUtil->isModuleEnabled('tables');
        $is_service_staff_enabled = $this->transactionUtil->isModuleEnabled('service_staff');

        //Service staff filter
        $service_staffs = null;
        if ($is_service_staff_enabled) {
            $service_staffs = $this->productUtil->serviceStaffDropdown($business_id);
        }

        $is_types_service_enabled = $this->moduleUtil->isModuleEnabled('types_of_service');

        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        return view('sale_pos.index')->with(compact('business_locations', 'customers', 'sales_representative', 'is_cmsn_agent_enabled', 'commission_agents', 'service_staffs', 'is_tables_enabled', 'is_service_staff_enabled', 'is_types_service_enabled', 'shipping_statuses'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');

        if (!(auth()->user()->can('superadmin') || auth()->user()->can('sell.create') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && auth()->user()->can('repair.create')))) {
            abort(403, 'Unauthorized action.');
        }

        //Check if subscribed or not, then check for users quota
        if (!$this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\HomeController::class, 'index']));
        } elseif (!$this->moduleUtil->isQuotaAvailable('invoices', $business_id)) {
            return $this->moduleUtil->quotaExpiredResponse('invoices', $business_id, action([\App\Http\Controllers\SellPosController::class, 'index']));
        }

        //like:repair
        $sub_type = request()->get('sub_type');

        //Check if there is a open register, if no then redirect to Create Register screen.
        if ($this->cashRegisterUtil->countOpenedRegister() == 0) {
            return redirect()->action([\App\Http\Controllers\CashRegisterController::class, 'create'], ['sub_type' => $sub_type]);
        }

        $register_details = $this->cashRegisterUtil->getCurrentCashRegister(auth()->user()->id);

        $walk_in_customer = $this->contactUtil->getWalkInCustomer($business_id);

        $business_details = $this->businessUtil->getDetails($business_id);
        $taxes = TaxRate::forBusinessDropdown($business_id, true, true);

        $payment_lines[] = $this->dummyPaymentLine;

        $default_location = !empty($register_details->location_id) ? BusinessLocation::findOrFail($register_details->location_id) : null;

        $business_locations = BusinessLocation::forDropdown($business_id, false, true);
        $bl_attributes = $business_locations['attributes'];
        $business_locations = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->soOsQueVendem((int) $business_id, $business_locations['locations']); // US-ESTOQUE-020

        //set first location as default locaton
        if (empty($default_location)) {
            foreach ($business_locations as $id => $name) {
                $default_location = BusinessLocation::findOrFail($id);
                break;
            }
        }

        $payment_types = $this->productUtil->payment_types(null, true, $business_id);

        //Shortcuts
        $shortcuts = json_decode($business_details->keyboard_shortcuts, true);

        $commsn_agnt_setting = $business_details->sales_cmsn_agnt;
        $commission_agent = [];
        if ($commsn_agnt_setting == 'user') {
            $commission_agent = User::forDropdown($business_id, false);
        } elseif ($commsn_agnt_setting == 'cmsn_agnt') {
            $commission_agent = User::saleCommissionAgentsDropdown($business_id, false);
        }

        //If brands, category are enabled then send else false.
        $categories = (request()->session()->get('business.enable_category') == 1) ? Category::catAndSubCategories($business_id) : false;
        $brands = (request()->session()->get('business.enable_brand') == 1) ? Brands::forDropdown($business_id)
            ->prepend(__('lang_v1.all_brands'), 'all') : false;

        $change_return = $this->dummyPaymentLine;

        $types = Contact::getContactTypes();
        $customer_groups = CustomerGroup::forDropdown($business_id);

        //Accounts
        $accounts = [];
        if ($this->moduleUtil->isModuleEnabled('account')) {
            $accounts = Account::forDropdown($business_id, true, false, true);
        }

        //Selling Price Group Dropdown
        $price_groups = SellingPriceGroup::forDropdown($business_id);

        $default_price_group_id = !empty($default_location->selling_price_group_id) && array_key_exists($default_location->selling_price_group_id, $price_groups) ? $default_location->selling_price_group_id : null;

        //Types of service
        $types_of_service = [];
        if ($this->moduleUtil->isModuleEnabled('types_of_service')) {
            $types_of_service = TypesOfService::forDropdown($business_id);
        }

        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        // format_now_local pra evitar shift +3h intencional do format_date.
        $default_datetime = $this->businessUtil->format_now_local(true);

        $featured_products = !empty($default_location) ? $default_location->getFeaturedProducts() : [];

        //pos screen view from module
        $pos_module_data = $this->moduleUtil->getModuleData('get_pos_screen_view', ['sub_type' => $sub_type, 'job_sheet_id' => request()->get('job_sheet_id')]);
        $invoice_layouts = InvoiceLayout::forDropdown($business_id);

        $invoice_schemes = InvoiceScheme::forDropdown($business_id);
        $default_invoice_schemes = InvoiceScheme::getDefault($business_id);

        $edit_discount = auth()->user()->can('edit_product_discount_from_pos_screen');
        $edit_price = auth()->user()->can('edit_product_price_from_pos_screen');

        //Added check because $users is of no use if enable_contact_assign if false
        $users = config('constants.enable_contact_assign') ? User::forDropdown($business_id, false, false, false, true) : [];

        // US-SELL-090: empresa que ligou a frente de caixa; link com parâmetro (reparo, cliente escolhido, `completa=1`) segue na venda completa.
        $frente = app(\App\Services\Loja\FrenteDeCaixa::class);
        if ($frente->abre((int) $business_id, request()->query())) {
            return Inertia::render('Sells/Pos/FrenteDeCaixa', [
                'lojas' => collect($business_locations)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
                'lojaInicial' => $default_location === null ? null : (int) $default_location->id,
                'consumidor' => \App\Services\Loja\ArquivosDaTela::clienteDaTela($walk_in_customer),
                'formas' => app(\App\Services\Sells\FormaDePagamento::class)->nomesParaEscolher($payment_types, (int) $business_id),
                'categorias' => is_array($categories) ? array_map(fn (array $c) => ['id' => (int) $c['id'], 'nome' => (string) $c['name']], array_values($categories)) : [],
                'marcas' => collect($brands ?: [])->except('all')->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
                'vendedoras' => collect($commission_agent)->filter(fn ($nome, $id) => (int) $id > 0)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
                'tabelaInicial' => $default_price_group_id === null ? null : (int) $default_price_group_id,
                'precoDaLoja' => app(\App\Services\Loja\PrecoDaLojaNaTela::class)->props((int) $business_id, $bl_attributes),
                'descontosDaLoja' => app(\App\Services\Loja\DescontosDaLoja::class)->props((int) $business_id),
                'pixNoCaixa' => app(\App\Services\Loja\PixNoCaixa::class)->ligado((int) $business_id) ? ['podeLiberar' => auth()->user()->can('sell.delete')] : null,
                'vendaSemInternet' => VendaOffline::pelaLoja((int) $business_id),
                'crediario' => app(\App\Services\Loja\Crediario::class)->props((int) $business_id),
                'vendeSemSaldo' => ! empty(((array) json_decode((string) request()->session()->get('business.pos_settings'), true))['allow_overselling']),
                'vendaSalva' => $frente->vendaSalva((int) $business_id, (int) session('venda_salva')),
                'permissoes' => [
                    'desconto' => $edit_discount,
                    'receber' => auth()->user()->can('sell.payments'),
                    'trocar' => auth()->user()->canAny(['access_sell_return', 'access_own_sell_return']),
                    'despesa' => auth()->user()->can('expense.add'),
                    'caixa' => auth()->user()->can('close_cash_register'),
                    'movimentar' => auth()->user()->can('close_cash_register')
                        && ! empty(app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->daEmpresa((int) $business_id)['caixa_movimentos']),
                    'cliente' => auth()->user()->can('customer.create'),
                    'imprimir' => auth()->user()->can('print_invoice'),
                ],
            ]);
        }

        // Nova venda abre a tela React `Sells/Create` (V2). A Blade de criação foi
        // apagada em 2026-12-17 por decisão [W] ("Apagar agora"): a flag `useV2SellsCreate`
        // valia `true` para todas as empresas desde 2026-05-27 (fallback do FeatureFlagService),
        // então a ramificação Blade não era alcançável. Decisão [W] 2026-12-17: a V2 vira o PDV
        // de balcão; o cadastro e a edição passam para a V3 no cutover (US-SELL-009).
        return Inertia::render('Sells/Create', [
            'businessLocations'    => $business_locations,
            'blAttributes'         => $bl_attributes,
            'defaultLocation'      => $default_location,
            'walkInCustomer'       => \App\Services\Loja\ArquivosDaTela::clienteDaTela($walk_in_customer),
            'paymentTypes'         => app(\App\Services\Sells\FormaDePagamento::class)->nomesParaEscolher($payment_types, (int) $business_id),
            'invoiceSchemes'       => $invoice_schemes,
            'defaultInvoiceScheme' => $default_invoice_schemes,
            'invoiceLayouts'       => $invoice_layouts,
            // TaxRate::forBusinessDropdown(business_id, true, true) retorna
            // ['tax_rates' => Collection<id,name>, 'attributes' => array<id, attrs>].
            // Frontend espera Record<id, name> simples.
            'taxes'                => is_array($taxes) && isset($taxes['tax_rates'])
                ? $taxes['tax_rates']
                : $taxes,
            'priceGroups'          => $price_groups,
            'defaultPriceGroupId'  => $default_price_group_id,
            // Regras da loja `tabela_por_loja` e `promocao_no_caixa` (null com as duas desligadas).
            'precoDaLoja'          => app(\App\Services\Loja\PrecoDaLojaNaTela::class)->props((int) $business_id, $bl_attributes),
            // UC-V459: a busca mostra o nome que a empresa deu ao campo personalizado.
            'nomesDosCampos'       => \App\Domain\Produto\NomesDosCampos::daBusca(),
            // US-SELL-078: a tela pede o ICMS-ST só quando a empresa pode ter.
            'icmsStNaVenda'        => \App\Services\Sells\IcmsStDaVenda::podeTer((int) $business_id),
            'descontosDaLoja'      => app(\App\Services\Loja\DescontosDaLoja::class)->props((int) $business_id),
            'pedidoPorGrade'       => app(\App\Services\Loja\PedidoPorGrade::class)->props((int) $business_id),
            // UC-FNFE-144: campo "Pedido do cliente", só com a função do Fiscal ligada.
            'pedidoDoCliente'      => \Modules\NfeBrasil\Services\Venda\PedidoDoCliente::campo((int) $business_id) !== null,
            'valePresente'         => app(\App\Services\Loja\ValePresente::class)->ligada((int) $business_id),
            'balcaoDePecas'        => app(\App\Services\Suprimentos\Balcao\TelaDoBalcao::class)->props((int) $business_id),
            'pixNoCaixa'           => app(\App\Services\Loja\PixNoCaixa::class)->ligado((int) $business_id) ? ['podeLiberar' => auth()->user()->can('sell.delete')] : null,
            'vendaSemInternet'     => VendaOffline::pelaLoja((int) $business_id),
            'pecaDeOutraLoja'      => app(\App\Services\Loja\SeparacaoDaLoja::class)->ligada((int) $business_id),
            // Venda em parcelas com carnê (null com a chave `crediario` desligada).
            'crediario'            => app(\App\Services\Loja\Crediario::class)->props((int) $business_id),
            'shippingStatuses'     => $shipping_statuses,
            // UC-SIDX-60 — a tela React lê e grava a data no formato fixo d/m/Y H:i
            // (`toDatetimeLocal`/`fromDatetimeLocal` em Sells/Create.tsx e o parse explícito
            // `d/m/Y H:i` do store). Mandar no `date_format` da empresa trocava dia e mês em
            // empresa m/d/Y: "12/14/2026" virava fevereiro de 2027 e a venda sumia de "Hoje".
            // A Blade segue recebendo `$default_datetime` no formato da empresa.
            'defaultDatetime'      => \Carbon::now()->format('d/m/Y H:i'),
            'commissionAgents'     => $commission_agent,
            'customerGroups'       => $customer_groups,
            'accounts'             => $accounts,
            'typesOfService'       => $types_of_service,
            'categories'           => $categories,
            'brands'               => $brands,
            'shortcuts'            => $shortcuts,
            'featuredProducts'     => $featured_products,
            'users'                => $users,
            'permissions'          => [
                'editDiscount' => $edit_discount,
                'editPrice'    => $edit_price,
            ],
            // US-SELL-079 — resgate de pontos de fidelidade (null = escondido).
            'pontosFidelidade'     => \App\Services\Sells\ResgatePontosFidelidade::propsDaTela((int) $business_id),
            'subType'              => $sub_type,
            // Reparo como tipo de venda (UC-S05): as opções que o POS Blade já monta via
            // getModuleData('get_pos_screen_view') e o React descartava. Sem query nova.
            'repairPos'            => $this->repairPosProps($pos_module_data, $default_price_group_id),
            // US-SELL-080 — cliente/produto/origem vindos da query, só do business da sessão.
            // null = sem parâmetros (a tela de sempre).
            'prefill'              => app(\App\Services\Sells\VendaPreenchida::class)->paraTela(
                (int) $business_id,
                request()->query(),
                !empty($default_location->id) ? (int) $default_location->id : null,
                $default_price_group_id !== null ? (int) $default_price_group_id : null,
            ),
        ]);
    }

    /**
     * Opções da seção "Reparo" do Sells/Create (UC-S05). Formata o `view_data` que o
     * `Modules\Repair\...\DataController::get_pos_screen_view` já devolve pro POS Blade —
     * esse método só entrega quando o sub_type é `repair` e o módulo está na assinatura,
     * então `null` aqui = não é venda de reparo. Os dados já vêm escopados por business_id.
     */
    private function repairPosProps($pos_module_data, $defaultPriceGroupId = null): ?array
    {
        $d = $pos_module_data['Repair']['view_data'] ?? null;
        if (empty($d)) {
            return null;
        }

        return $this->opcoesReparo($d) + [
            'osOrigem' => $this->repairOsOrigem($d, $defaultPriceGroupId),
        ];
    }

    /**
     * Venda aberta a partir de uma OS (UC-S07): `/pos/create?sub_type=repair&job_sheet_id=N`,
     * o link "Adicionar fatura" da listagem de OS. O provider do Repair já carrega a OS
     * (escopada por business) e as peças usadas (só variação + quantidade).
     *
     * VALOR — cada peça entra pelo MESMO preço que o React daria se o operador a adicionasse
     * à mão: o `ProductUtil::filterProduct` com o grupo de preço com que a venda abre
     * (`defaultPriceGroupId`), e `variation_group_price ?? selling_price` — a regra do
     * `precoDaBusca.ts` que o autocomplete aplica desde o #8455. O cliente da OS vai junto com o grupo de preço
     * dele; o React aplica pelo próprio `handleCustomerSelect`, que reprecifica como faria na
     * mão. Peça que o filterProduct não acha (outro business, fora do local) NÃO entra calada:
     * vai em `pecasNaoEncontradas` para a tela avisar.
     */
    private function repairOsOrigem(array $d, $priceGroupId = null): ?array
    {
        $os = $d['job_sheet'] ?? null;
        if (empty($os) || empty($os->id)) {
            return null;
        }

        $bizId = (int) $os->business_id;
        $locationId = $os->location_id !== null ? (int) $os->location_id : null;

        $pecas = [];
        $naoEncontradas = [];
        foreach (($d['parts'] ?? []) as $variationId => $parte) {
            $subSku = (string) \App\Variation::whereKey($variationId)->value('sub_sku');
            $linha = $subSku === '' ? null : $this->productUtil
                ->filterProduct($bizId, $subSku, $locationId, null, $priceGroupId, [], ['sub_sku'], false, 'exact')
                ->firstWhere('variation_id', (int) $variationId);

            if ($linha === null) {
                $naoEncontradas[] = (string) ($parte['variation_name'] ?? $variationId);

                continue;
            }

            $pecas[] = [
                'product_id' => (int) $linha->product_id,
                'variation_id' => (int) $linha->variation_id,
                'name' => (string) $linha->name,
                // Produto simples tem uma variação só, com o nome-placeholder 'DUMMY' do ProductUtil.
                'variation' => $linha->variation !== 'DUMMY' ? (string) $linha->variation : null,
                'sku' => (string) $linha->sub_sku,
                'quantity' => (float) ($parte['quantity'] ?? 1),
                // Mesma regra do precoDaBusca.ts (#8455): preço do grupo se houver, senão o base.
                'unit_price' => (float) ($linha->variation_group_price ?? $linha->selling_price),
            ];
        }

        // Defeitos: a OS guarda o que o form mandou — JSON do Tagify (Blade) ou texto (React).
        $defeitosBrutos = (string) $os->defects;
        $tagify = json_decode($defeitosBrutos, true);
        $defeitos = is_array($tagify)
            ? array_map(fn ($t) => is_array($t) ? (string) ($t['value'] ?? '') : (string) $t, $tagify)
            : explode(',', $defeitosBrutos);

        $cliente = \App\Contact::where('contacts.business_id', $bizId)
            ->leftJoin('customer_groups as cg', 'cg.id', '=', 'contacts.customer_group_id')
            ->where('contacts.id', $os->contact_id)
            ->first(['contacts.id', 'contacts.name', 'contacts.supplier_business_name', 'contacts.pay_term_number',
                'contacts.pay_term_type', 'contacts.shipping_address', 'cg.selling_price_group_id']);

        return [
            'job_sheet_id' => (int) $os->id,
            'job_sheet_no' => (string) $os->job_sheet_no,
            'location_id' => $locationId,
            'cliente' => $cliente === null ? null : [
                'id' => (int) $cliente->id,
                'text' => (string) ($cliente->supplier_business_name ?: $cliente->name),
                'pay_term_number' => $cliente->pay_term_number,
                'pay_term_type' => $cliente->pay_term_type,
                'shipping_address' => $cliente->shipping_address,
                'selling_price_group_id' => $cliente->getAttribute('selling_price_group_id') !== null
                    ? (int) $cliente->getAttribute('selling_price_group_id') : null,
            ],
            'reparo' => [
                'repair_status_id' => (int) $os->status_id,
                'repair_brand_id' => $os->brand_id !== null ? (int) $os->brand_id : null,
                'repair_device_id' => $os->device_id !== null ? (int) $os->device_id : null,
                'repair_model_id' => $os->device_model_id !== null ? (int) $os->device_model_id : null,
                'repair_serial_no' => (string) $os->serial_no,
                'repair_due_date' => $os->delivery_date ? \Carbon\Carbon::parse($os->delivery_date)->format('Y-m-d\TH:i') : '',
                'repair_security_pwd' => (string) $os->security_pwd,
                'repair_security_pattern' => (string) $os->security_pattern,
                'checklist' => is_array($os->checklist) ? $os->checklist : (object) [],
                'defeitos' => array_values(array_filter(array_map('trim', $defeitos), fn ($v) => $v !== '')),
            ],
            'pecas' => $pecas,
            'pecasNaoEncontradas' => $naoEncontradas,
        ];
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response|\Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse|array<string, mixed>
     */
    public function store(Request $request)
    {
        if (!auth()->user()->can('sell.create') && !auth()->user()->can('direct_sell.access') && !auth()->user()->can('so.create')) {
            abort(403, 'Unauthorized action.');
        }

        // P-026 — sinal mínimo da venda (vem do cliente; o vendedor pode trocar). Vazio = segue cliente/empresa.
        $request->validate(['sinal_minimo_pct' => ['nullable', 'numeric', 'min:0', 'max:100']]);
        // Venda V3 (UC-V400): a tela marca a origem para a venda nascer no pipeline FSM. Só esse
        // valor é aceito; sem a marca (Sells/Create, PDV, offline) nada muda.
        $request->validate(['origem_tela' => ['nullable', 'string', 'in:'.\App\Services\Sells\IniciarPipelineVendaV3::ORIGEM.','.\App\Services\Loja\FrenteDeCaixa::ORIGEM]]);

        $is_direct_sale = false;
        if (!empty($request->input('is_direct_sale'))) {
            $is_direct_sale = true;
        }

        //Check if there is a open register, if no then redirect to Create Register screen.
        if (!$is_direct_sale && $this->cashRegisterUtil->countOpenedRegister() == 0) {
            return redirect()->action([\App\Http\Controllers\CashRegisterController::class, 'create']);
        }

        // US-SELL-090: da frente de caixa a venda volta para a frente de caixa. O CPF é conferido antes de gravar qualquer coisa.
        $daFrente = app(\App\Services\Loja\FrenteDeCaixa::class)->veioDaqui((int) $request->session()->get('user.business_id'), $request->only('origem_tela'));
        $cpfNaNota = null;
        if ($daFrente && $request->filled('cpf_nota')) {
            try {
                $cpfNaNota = \App\Services\Loja\PedidoDoTerminal::cpf((string) $request->input('cpf_nota'));
            } catch (\App\Services\Loja\LojaException $e) {
                return back()->withErrors(['cpf_nota' => $e->getMessage()]);
            }
        }
        $voltaParaAFrente = fn (int $id, array $status) => redirect()->action([self::class, 'create'])->with('status', $status)->with('venda_salva', $id);

        // US-SELL-054: venda feita sem internet e reenviada pelo caixa. Com a flag
        // desligada `chave()` devolve null e nada abaixo muda.
        $offlineBiz = (int) $request->session()->get('user.business_id');
        $offlineUuid = VendaOffline::chave($request, $offlineBiz);

        // UC-VLOJ-20: vendedora só grava em loja sua (chave `conferir_loja_ao_gravar`). Recusa na forma de quem pediu.
        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusa($offlineBiz, 'venda', $request->input('location_id'));
        if ($lojaAlheia !== null) {
            if ($request->filled('offline_uuid')) {
                return response()->json(VendaOffline::resposta(false, null, $lojaAlheia), 422);
            }
            $output = ['success' => 0, 'msg' => $lojaAlheia];

            return $is_direct_sale ? back()->withErrors(['venda' => $lojaAlheia])->with('status', $output) : $output;
        }

        try {
            if ($offlineUuid && ($jaGravada = VendaOffline::jaRecebida($offlineBiz, $offlineUuid))) {
                return response()->json(VendaOffline::resposta(true, $jaGravada, trans('sale.pos_sale_added'), true));
            }
            // UC-VLOJ-714: servidor lento gravou e não respondeu, e a pessoa salvou de novo a mesma venda.
            $envioUuid = VendaOffline::chaveDoEnvio($request, $offlineBiz);
            if ($envioUuid && ($jaGravada = VendaOffline::jaRecebida($offlineBiz, $envioUuid))) {
                if ($daFrente) {
                    return $voltaParaAFrente($jaGravada, ['success' => 1]);
                }

                return redirect()->action([\App\Http\Controllers\SellController::class, 'index'])->with('status', ['success' => 1, 'msg' => trans('sale.pos_sale_added')]);
            }

            $input = \App\Services\Sells\AlcadaDaVenda::comPercentualDigitado($request->except('_token', 'offline_uuid', 'offline_vendida_em', 'offline_ha_segundos', 'envio_uuid', 'data_automatica')); // UC-VALC-09

            // sub_type é TIPO de venda, nunca texto livre: o TransactionUtil grava o que vier.
            // Aceitos: reparo (UC-S03) e bonificação (P-154, UC-SBON-01). Outro valor vira
            // venda comum. O tipo não entra em valor nem em estoque.
            if (! in_array($input['sub_type'] ?? null, ['repair', 'bonificacao'], true)) {
                unset($input['sub_type']);
            }

            $input['is_quotation'] = 0;
            //status is send as quotation from Add sales screen.
            if ($input['status'] == 'quotation') {
                $input['status'] = 'draft';
                $input['is_quotation'] = 1;
                $input['sub_status'] = 'quotation';
            } elseif ($input['status'] == 'proforma') {
                $input['status'] = 'draft';
                $input['sub_status'] = 'proforma';
            }

            //Add change return
            $change_return = $this->dummyPaymentLine;
            if (!empty($input['payment']['change_return'])) {
                $change_return = $input['payment']['change_return'];
                unset($input['payment']['change_return']);
            }

            // UC-VLOJ-221: o vale-presente entra como pagamento nas conferências abaixo (fiado, atraso, troco); quem baixa o
            // saldo é ValePresente::pagarVenda, dentro da transação.
            $valePresente = app(\App\Services\Loja\ValePresente::class);
            try {
                $valesPresente = $offlineUuid ? [] : $valePresente->doPedido($offlineBiz, $input, fn ($v) => (float) $this->transactionUtil->num_uf($v ?? 0));
            } catch (\App\Services\Loja\ValePresenteException $e) {
                $output = ['success' => 0, 'msg' => $e->getMessage()];

                return $is_direct_sale ? back()->withErrors(['venda' => $e->getMessage()])->with('status', $output) : $output;
            }
            foreach ($valesPresente as $v) {
                $input['payment'][] = ['method' => \App\Services\Loja\ValePresente::FORMA, 'amount' => $v['valor']];
            }

            //Check Customer credit limit
            $is_credit_limit_exeeded = $this->transactionUtil->isCustomerCreditLimitExeeded($input);

            if ($is_credit_limit_exeeded !== false) {
                $credit_limit_amount = app(\App\Services\Acesso\CamposSensiveis::class)->limiteNoAviso($this->transactionUtil->num_f($is_credit_limit_exeeded, true));
                $output = ['success' => 0,
                    'msg' => __('lang_v1.cutomer_credit_limit_exeeded', ['credit_limit' => $credit_limit_amount]),
                ];
                if (!$is_direct_sale) {
                    return $output;
                } else {
                    // Venda BLOQUEADA (limite de crédito): voltar pra tela de
                    // criação preservando o que o operador fez, em vez de jogar
                    // ele pra lista e perder a venda. Ver bloco final do store.
                    return back()
                        ->withErrors(['venda' => $output['msg']])
                        ->with('status', $output);
                }
            }

            // UC-VLOJ-08: a mesma porta do limite, para quem está com parcela vencida (chave por empresa).
            $atraso = app(\App\Services\Loja\BloqueioPorAtraso::class)->recusa((int) $request->session()->get('user.business_id'), $input);
            if ($atraso !== null) {
                $output = ['success' => 0, 'msg' => $atraso];

                return $is_direct_sale ? back()->withErrors(['venda' => $atraso])->with('status', $output) : $output;
            }

            if (!empty($input['products'])) {
                $business_id = $request->session()->get('user.business_id');

                //Check if subscribed or not, then check for users quota
                if (!$this->moduleUtil->isSubscribed($business_id)) {
                    return $this->moduleUtil->expiredResponse();
                } elseif (!$this->moduleUtil->isQuotaAvailable('invoices', $business_id)) {
                    return $this->moduleUtil->quotaExpiredResponse('invoices', $business_id, action([\App\Http\Controllers\SellPosController::class, 'index']));
                }

                $user_id = $request->session()->get('user.id');

                // UC-VLOJ-502: o preço por quantidade que a grade da venda declarou é refeito no servidor (chave desligada, nada é olhado).
                $recusaDaFaixa = $offlineUuid ? null : app(\App\Services\Loja\PedidoPorGrade::class)->recusa((int) $business_id, $input, fn ($v) => (float) $this->productUtil->num_uf($v ?? 0));
                if ($recusaDaFaixa !== null) {
                    $output = ['success' => 0, 'msg' => $recusaDaFaixa];

                    return $is_direct_sale ? back()->withErrors(['venda' => $recusaDaFaixa])->with('status', $output) : $output;
                }

                // UC-VLOJ-200 a 214: leve N pague M e cupom, refeitos no servidor e conferidos com o que a tela mostrou.
                $descontosDaLoja = app(\App\Services\Loja\DescontosDaLoja::class);
                $daLoja = $offlineUuid ? null : $descontosDaLoja->naVenda((int) $business_id, $input, fn ($v) => (float) $this->productUtil->num_uf($v ?? 0));
                if ($daLoja !== null && $daLoja['recusa'] !== null) {
                    $output = ['success' => 0, 'msg' => $daLoja['recusa']];

                    return $is_direct_sale ? back()->withErrors(['venda' => $daLoja['recusa']])->with('status', $output) : $output;
                }
                $input = $daLoja['input'] ?? $input;

                $discount = ['discount_type' => $input['discount_type'],
                    'discount_amount' => $input['discount_amount'],
                ];
                $invoice_total = $this->productUtil->calculateInvoiceTotal($input['products'], $input['tax_rate_id'], $discount);

                // US-SELL-079 — resgate de pontos: o servidor confere pontos e valor (antes só o JS da Blade conferia).
                $resgate = app(\App\Services\Sells\ResgatePontosFidelidade::class)->conferir(
                    (int) $business_id, isset($input['contact_id']) ? (int) $input['contact_id'] : null,
                    $input['rp_redeemed'] ?? 0, $input['rp_redeemed_amount'] ?? 0, (float) ($invoice_total['final_total'] ?? 0),
                );
                $input['rp_redeemed'] = $resgate['pontos'];
                $input['rp_redeemed_amount'] = $resgate['valor'];

                // Regra da loja `promocao_no_caixa`: a linha vendida pelo preço da promoção guarda qual foi (desligada, nada muda).
                $promocaoNoCaixa = app(\App\Services\Loja\PromocaoNoCaixa::class);
                $input['products'] = $promocaoNoCaixa->marcar((int) $business_id, $input['products'],
                    $promocaoNoCaixa->naVenda((int) $business_id, $input), fn ($v) => (float) $this->productUtil->num_uf($v ?? 0));

                // UC-V471 — número digitado na V3: com permissão e sem repetir.
                $recusaDoNumero = app(\App\Services\Sells\NumeroDaVendaV3::class)->recusa(auth()->user(), (int) $business_id, $input);
                if ($recusaDoNumero !== null) {
                    return back()->withErrors(['venda' => $recusaDoNumero])->with('status', ['success' => 0, 'msg' => $recusaDoNumero]);
                }

                // UC-VALC-01..04 — total, teto de desconto e preço conferidos no servidor. A venda feita sem internet
                // já aconteceu no balcão: entra como foi.
                $recusa = app(\App\Services\Sells\AlcadaDaVenda::class)->recusa(auth()->user(), (int) $business_id, $daLoja['paraAlcada'] ?? $input);
                // UC-VLOJ-370: não recusa, mas o que passou do limite fica escrito na venda para a gerente ver.
                if ($offlineUuid && $recusa !== null) {
                    if (VendaOffline::pelaLoja((int) $business_id)) {
                        $input['staff_note'] = trim(($input['staff_note'] ?? '')."\nVendida sem internet. ".$recusa);
                    }
                    $recusa = null;
                }
                // UC-VLOJ-235: recusada só pelo limite de desconto, a gerente pode liberar esta venda no próprio aviso.
                $liberacao = $recusa === null ? null : app(\App\Services\Loja\LiberacaoDaGerente::class)
                    ->conferir(auth()->user(), (int) $business_id, $daLoja['paraAlcada'] ?? $input, $recusa, $request->session());
                $recusa = $liberacao['recusa'] ?? null;
                if ($recusa !== null) {
                    $output = ['success' => 0, 'msg' => $recusa];
                    $avisos = array_filter(['venda' => $recusa, 'precisa_da_gerente' => $liberacao['pedido'] ?? null]);

                    return $is_direct_sale ? back()->withErrors($avisos)->with('status', $output) : $output;
                }

                // UC-VLOJ-372: Pix do caixa só conclui com a confirmação do banco.
                $pixNoCaixa = app(\App\Services\Loja\PixNoCaixa::class);
                $emNumero = fn ($v) => (float) $this->transactionUtil->num_uf($v ?? 0);
                if ($offlineUuid && ($semBanco = $pixNoCaixa->recusaSemInternet((int) $business_id, $input, $emNumero)) !== null) {
                    return response()->json(VendaOffline::resposta(false, null, $semBanco), 422); // UC-VLOJ-540
                }
                $recusaDoPix = $offlineUuid ? null : $pixNoCaixa->recusa(auth()->user(), (int) $business_id, $input, $emNumero);
                if ($recusaDoPix !== null) {
                    $output = ['success' => 0, 'msg' => $recusaDoPix];

                    return $is_direct_sale ? back()->withErrors(['venda' => $recusaDoPix])->with('status', $output) : $output;
                }
                $avisoDoPix = $offlineUuid ? null : $pixNoCaixa->aviso(auth()->user(), (int) $business_id, $input, $emNumero);
                if ($avisoDoPix !== null) {
                    $input['staff_note'] = trim(($input['staff_note'] ?? '')."\n".$avisoDoPix);
                }

                $contadores = $this->transactionUtil->contadoresDaVenda((int) $business_id, $input['location_id'] ?? null, $input['status'], $request->input('invoice_scheme_id'), $input['type'] ?? null); // UC-VNUM-03
                $saldos = $input['status'] !== 'final' ? [] : $this->productUtil->saldosDoPedido(array_merge($this->productUtil->variacoesDoPedido($input['products']),
                    $this->transactionUtil->insumosDoPedido((int) $business_id, $input['products'])), [$input['location_id'] ?? null]);
                \App\Support\GravacaoSimultanea::abrir(function () use ($business_id, $input, $contadores, $saldos) {
                    app(\App\Services\Sells\ReservaDaOsNaVenda::class)->travar((int) $business_id, $input['repair_job_sheet_id'] ?? null); // UC-JSP-12: a OS antes do saldo
                    $this->transactionUtil->travarContadores($contadores);
                    $this->productUtil->travarSaldosLidos($saldos);
                });

                // R9 (2026-05-28) — diagnóstico drift +2h47 Larissa session log
                // 2026-05-27. Quando transaction_date chega vazio, fallback
                // Carbon::now() sobrescreve com hora do MOMENTO do submit (não
                // da abertura). Frontend agora envia guard, mas legacy Blade
                // pos_form pode mandar vazio em casos edge. Loga pra rastrear.
                if (empty($request->input('transaction_date'))) {
                    \Log::warning('SellPosController@store transaction_date vazio — fallback Carbon::now()', [
                        'business_id' => $business_id ?? null,
                        'user_id' => $user_id ?? null,
                        'is_direct_sale' => $is_direct_sale ?? null,
                        'has_payload_key' => $request->has('transaction_date'),
                        'raw_value' => json_encode($request->input('transaction_date')),
                    ]);
                    $input['transaction_date'] = \Carbon::now();
                } else {
                    // 2026-06-04 (Wagner) — a venda gravava com transaction_date inválido e
                    // SUMIA da consulta (que filtra por data). Causa: o form Inertia
                    // (/sells/create) envia SEMPRE "d/m/Y H:i" (guard R9), mas uf_date()
                    // parseia com o date_format do business — se o business usa OUTRO
                    // formato (ex: Martinho), o uf_date mis-parseia / devolve vazio e a
                    // data grava nula/0000.
                    // Fix: quando o valor bate o padrão d/m/Y H:i do Inertia, parsear
                    // explícito com Carbon (independente do date_format). Só cai no uf_date
                    // legacy (POS Blade) quando NÃO é o formato do Inertia.
                    $rawDate = (string) $request->input('transaction_date');
                    $parsedDate = null;
                    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})\s+(\d{2}):(\d{2})#', $rawDate, $m)) {
                        try {
                            $parsedDate = \Carbon::createFromFormat(
                                'd/m/Y H:i',
                                "{$m[1]}/{$m[2]}/{$m[3]} {$m[4]}:{$m[5]}"
                            );
                        } catch (\Throwable $e) {
                            $parsedDate = null;
                        }
                    } else {
                        try {
                            $parsedDate = $this->productUtil->uf_date($rawDate, true);
                        } catch (\Throwable $e) {
                            $parsedDate = null;
                        }
                    }
                    if (empty($parsedDate) || strtotime((string) $parsedDate) === false) {
                        \Log::warning('SellPosController@store transaction_date não-parseável — fallback Carbon::now()', [
                            'business_id' => $business_id ?? null,
                            'raw_value' => json_encode($rawDate),
                        ]);
                        $parsedDate = \Carbon::now();
                    }
                    $input['transaction_date'] = $parsedDate;
                }
                // UC-VLOJ-713: a venda guardada sem internet entra na hora em que foi feita, pelo relógio do servidor.
                $input['transaction_date'] = ($offlineUuid ? VendaOffline::feitaEm($request) : VendaOffline::horaDaTelaGuardada($request, $offlineBiz)) ?? $input['transaction_date'];
                if ($is_direct_sale) {
                    $input['is_direct_sale'] = 1;
                }

                //Set commission agent
                $input['commission_agent'] = !empty($request->input('commission_agent')) ? $request->input('commission_agent') : null;
                $commsn_agnt_setting = $request->session()->get('business.sales_cmsn_agnt');
                if ($commsn_agnt_setting == 'logged_in_user') {
                    $input['commission_agent'] = $user_id;
                }

                if (isset($input['exchange_rate']) && $this->transactionUtil->num_uf($input['exchange_rate']) == 0) {
                    $input['exchange_rate'] = 1;
                }

                //Customer group details
                $contact_id = $request->get('contact_id', null);
                $cg = $this->contactUtil->getCustomerGroup($business_id, $contact_id);
                $input['customer_group_id'] = (empty($cg) || empty($cg->id)) ? null : $cg->id;

                //set selling price group id
                $price_group_id = $request->has('price_group') ? $request->input('price_group') : null;

                //If default price group for the location exists
                $price_group_id = $price_group_id == 0 && $request->has('default_price_group') ? $request->input('default_price_group') : $price_group_id;

                $input['is_suspend'] = isset($input['is_suspend']) && 1 == $input['is_suspend'] ? 1 : 0;
                if ($input['is_suspend']) {
                    $input['sale_note'] = !empty($input['additional_notes']) ? $input['additional_notes'] : null;
                }

                //Generate reference number
                if (!empty($input['is_recurring'])) {
                    //Update reference count
                    $ref_count = $this->transactionUtil->setAndGetReferenceCount('subscription');
                    $input['subscription_no'] = $this->transactionUtil->generateReferenceNumber('subscription', $ref_count);
                }

                if (!empty($request->input('invoice_scheme_id'))) {
                    $input['invoice_scheme_id'] = $request->input('invoice_scheme_id');
                }

                //Types of service
                if ($this->moduleUtil->isModuleEnabled('types_of_service')) {
                    $input['types_of_service_id'] = $request->input('types_of_service_id');
                    $price_group_id = !empty($request->input('types_of_service_price_group')) ? $request->input('types_of_service_price_group') : $price_group_id;
                    $input['packing_charge'] = !empty($request->input('packing_charge')) ?
                    $this->transactionUtil->num_uf($request->input('packing_charge')) : 0;
                    $input['packing_charge_type'] = $request->input('packing_charge_type');
                    $input['service_custom_field_1'] = !empty($request->input('service_custom_field_1')) ?
                    $request->input('service_custom_field_1') : null;
                    $input['service_custom_field_2'] = !empty($request->input('service_custom_field_2')) ?
                    $request->input('service_custom_field_2') : null;
                    $input['service_custom_field_3'] = !empty($request->input('service_custom_field_3')) ?
                    $request->input('service_custom_field_3') : null;
                    $input['service_custom_field_4'] = !empty($request->input('service_custom_field_4')) ?
                    $request->input('service_custom_field_4') : null;
                    $input['service_custom_field_5'] = !empty($request->input('service_custom_field_5')) ?
                    $request->input('service_custom_field_5') : null;
                    $input['service_custom_field_6'] = !empty($request->input('service_custom_field_6')) ?
                    $request->input('service_custom_field_6') : null;
                }

                if ($request->input('additional_expense_value_1') != '') {
                    $input['additional_expense_key_1'] = $request->input('additional_expense_key_1');
                    $input['additional_expense_value_1'] = $request->input('additional_expense_value_1');
                }

                if ($request->input('additional_expense_value_2') != '') {
                    $input['additional_expense_key_2'] = $request->input('additional_expense_key_2');
                    $input['additional_expense_value_2'] = $request->input('additional_expense_value_2');
                }

                if ($request->input('additional_expense_value_3') != '') {
                    $input['additional_expense_key_3'] = $request->input('additional_expense_key_3');
                    $input['additional_expense_value_3'] = $request->input('additional_expense_value_3');
                }

                if ($request->input('additional_expense_value_4') != '') {
                    $input['additional_expense_key_4'] = $request->input('additional_expense_key_4');
                    $input['additional_expense_value_4'] = $request->input('additional_expense_value_4');
                }

                $input['selling_price_group_id'] = $price_group_id;

                if ($this->transactionUtil->isModuleEnabled('tables')) {
                    $input['res_table_id'] = request()->get('res_table_id');
                }
                if ($this->transactionUtil->isModuleEnabled('service_staff')) {
                    $input['res_waiter_id'] = request()->get('res_waiter_id');
                }

                if ($this->transactionUtil->isModuleEnabled('kitchen')) {
                    $input['is_kitchen_order'] = request()->get('is_kitchen_order');
                }

                //upload document
                $input['document'] = $this->transactionUtil->uploadFile($request, 'sell_document', 'documents');

                $transaction = $this->transactionUtil->createSellTransaction($business_id, $input, $invoice_total, $user_id);

                // P-026 — o sinal combinado na tela vale para as OS desta venda (SinalDaOrdem::minimo).
                if ($request->filled('sinal_minimo_pct') && \Illuminate\Support\Facades\Schema::hasColumn('transactions', 'sinal_minimo_pct')) {
                    DB::table('transactions')->where('id', $transaction->id)->where('business_id', $business_id)
                        ->update(['sinal_minimo_pct' => round((float) $request->input('sinal_minimo_pct'), 2)]);
                }

                if ($cpfNaNota !== null) {
                    DB::table('transactions')->where('id', $transaction->id)->where('business_id', $business_id)->update(['cpf_nota' => $cpfNaNota]);
                }

                // US-SELL-080 — origem da venda (ex.: fisio_pacote:12). Só o formato <modulo>:<id>;
                // não entra em valor nem estoque.
                \App\Services\Sells\VendaPreenchida::gravarOrigem((int) $business_id, (int) $transaction->id, $request->input('origem'));

                $pixNoCaixa->usar($transaction, $offlineUuid ? [] : $input);
                if ($offlineUuid) {
                    VendaOffline::registrar($business_id, $offlineUuid, (int) $transaction->id, $request->input('offline_vendida_em'));
                } elseif ($envioUuid) {
                    VendaOffline::registrar((int) $business_id, $envioUuid, (int) $transaction->id, null);
                }

                //Upload Shipping documents
                Media::uploadMedia($business_id, $transaction, $request, 'shipping_documents', false, 'shipping_document');

                $transaction->saidaJaFeita = (bool) $offlineUuid; // vendida sem internet já aconteceu no balcão (US-ESTOQUE-093)
                // UC-MODIF-16: o insumo do adicional baixa já na gravação das linhas; o saldo dele é lido antes disso.
                $separacao = app(\App\Services\Loja\SeparacaoDaLoja::class);
                $variacoes = $this->productUtil->variacoesDoPedido($input['products']);
                $insumos = $input['status'] == 'final' ? $this->transactionUtil->insumosDoPedido((int) $business_id, $input['products']) : [];
                $antesDosInsumos = $separacao->antesDosInsumos((int) $business_id, (int) $input['location_id'], $insumos, $variacoes);

                $this->transactionUtil->createOrUpdateSellLines($transaction, $input['products'], $input['location_id']);
                if ($daLoja !== null) {
                    $descontosDaLoja->registrar($transaction, $daLoja);
                }
                if (($liberacao['liberacao'] ?? null) !== null) {
                    app(\App\Services\Loja\LiberacaoDaGerente::class)->gastar($transaction, $liberacao['liberacao']);
                }

                // US-SELL-078 ([W] 2026-10-26): o total já traz o ICMS-ST que a tela mostrou;
                // recalcula pela mesma conta da NF-e e recusa se divergir (a transação volta).
                app(\App\Services\Sells\IcmsStDaVenda::class)->conferirEGravar($transaction, (string) $request->input('icms_st_valor', '0'));

                $change_return['amount'] = $input['change_return'] ?? 0;
                $change_return['is_return'] = 1;

                $input['payment'][] = $change_return;

                // UC-SCAIXA-18: o que a tela mostra como "Troco" sai do dinheiro recebido.
                if ($input['status'] == 'final') {
                    $input['payment'] = \App\Services\Sells\TurnoDoCaixa::semTroco($input['payment'], (float) $transaction->final_total, fn ($v) => $this->transactionUtil->num_uf($v));
                }

                $input['payment'] = array_filter($input['payment'], fn ($p) => ($p['method'] ?? null) !== \App\Services\Loja\ValePresente::FORMA);

                $is_credit_sale = isset($input['is_credit_sale']) && $input['is_credit_sale'] == 1 ? true : false;

                if (!$transaction->is_suspend && !empty($input['payment']) && !$is_credit_sale) {
                    $this->transactionUtil->createOrUpdatePaymentLines($transaction, $input['payment']);
                }
                $valePresente->pagarVenda($transaction, $valesPresente, (int) $user_id);

                //Check for final and do some processing.
                if ($input['status'] == 'final') {
                    if (!$is_direct_sale) {
                        //set service staff timer
                        foreach ($input['products'] as $product_line) {
                            if (!empty($product_line['res_service_staff_id'])) {
                                $product = Product::find($product_line['product_id']);

                                if (!empty($product->preparation_time_in_minutes)) {
                                    $service_staff = User::find($product_line['res_service_staff_id']);

                                    $base_time = \Carbon::parse($transaction->transaction_date);

                                    //if already assigned set base time as available_at
                                    if (!empty($service_staff->available_at) && \Carbon::parse($service_staff->available_at)->gt(\Carbon::now())) {
                                        $base_time = \Carbon::parse($service_staff->available_at);
                                    }

                                    $total_minutes = $product->preparation_time_in_minutes * $this->transactionUtil->num_uf($product_line['quantity']);

                                    $service_staff->available_at = $base_time->addMinutes($total_minutes);
                                    $service_staff->save();
                                }
                            }
                        }
                    }
                    // UC-VLOJ-408: peça que sai de outra loja da rede (chave `peca_de_outra_loja`). Desligada, não faz nada.
                    app(\App\Services\Loja\SeparacaoDaLoja::class)->naVenda($transaction, $input['products'], \App\Services\Sells\VendaPreenchida::origem($request->input('origem')),
                        $request->input('saida_modo'), fn ($v) => (float) $this->productUtil->num_uf($v ?? 0), (int) $user_id);
                    //update product stock
                    $this->productUtil->travarSaldos($variacoes, [$input['location_id']]); // UC-VLOJ-25
                    $guardadas = $separacao->guardadas((int) $business_id, (int) $input['location_id'], array_values(array_unique(array_merge($variacoes, $insumos))), (int) $transaction->id, (int) ($input['repair_job_sheet_id'] ?? 0), $antesDosInsumos); // UC-VLOJ-532 · US-SELL-088
                    foreach ($input['products'] as $product) {
                        $decrease_qty = $this->productUtil
                            ->num_uf($product['quantity']);
                        if (!empty($product['base_unit_multiplier'])) {
                            $decrease_qty = $decrease_qty * $product['base_unit_multiplier'];
                        }

                        if ($product['enable_stock']) {
                            $this->productUtil->decreaseProductQuantity(
                                $product['product_id'],
                                $product['variation_id'],
                                $input['location_id'],
                                $decrease_qty
                            );
                        }

                        if ($product['product_type'] == 'combo') {
                            //Decrease quantity of combo as well.
                            $this->productUtil
                                ->decreaseProductQuantityCombo(
                                    $product['combo'],
                                    $input['location_id']
                                );
                        }
                    }

                    $separacao->conferirGuardadas($guardadas);

                    //Add payments to Cash Register
                    if (!$is_direct_sale && !$transaction->is_suspend && !empty($input['payment']) && !$is_credit_sale) {
                        $this->cashRegisterUtil->addSellPayments($transaction, $input['payment']);
                    } elseif ($is_direct_sale && !$is_credit_sale) {
                        // UC-SCAIXA-16: a venda da tela entra no turno aberto de quem vendeu.
                        app(\App\Services\Sells\TurnoDoCaixa::class)->registrarVenda($transaction, (int) $user_id);
                    }

                    //Update payment status
                    $payment_status = $this->transactionUtil->updatePaymentStatus($transaction->id, $transaction->final_total);

                    $transaction->payment_status = $payment_status;

                    if ($request->session()->get('business.enable_rp') == 1) {
                        $redeemed = !empty($input['rp_redeemed']) ? $input['rp_redeemed'] : 0;
                        $this->transactionUtil->updateCustomerRewardPoints($contact_id, $transaction->rp_earned, 0, $redeemed);
                    }

                    //Allocate the quantity from purchase and add mapping of
                    //purchase & sell lines in
                    //transaction_sell_lines_purchase_lines table
                    $business_details = $this->businessUtil->getDetails($business_id);
                    $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

                    $business = ['id' => $business_id,
                        'accounting_method' => $request->session()->get('business.accounting_method'),
                        'location_id' => $input['location_id'],
                        'pos_settings' => $pos_settings,
                    ];
                    $this->transactionUtil->mapPurchaseSell($business, $transaction->sell_lines, 'purchase');

                    //Auto send notification
                    $whatsapp_link = $this->notificationUtil->autoSendNotification($business_id, 'new_sale', $transaction, $transaction->contact);
                }

                if (!empty($transaction->sales_order_ids)) {
                    $this->transactionUtil->updateSalesOrderStatus($transaction->sales_order_ids);
                }

                // Venda V3 (UC-V400/V401): entra no pipeline FSM no estágio do InitialStageResolver,
                // dentro da mesma transação — se o início falhar, a venda não fica gravada pela metade.
                if ($request->input('origem_tela') === \App\Services\Sells\IniciarPipelineVendaV3::ORIGEM) {
                    // US-SELL-081 (UC-V417): medidas e produção de cada linha, antes do pipeline, que
                    // pode abrir a OS lendo-as.
                    app(\App\Services\Sells\MedidasDaLinhaV3::class)->gravar($transaction, $input['products'], $request->input('producao_linhas'));
                    // UC-V436: parcelas A RECEBER → um título por parcela. Não fecha no total = a venda volta.
                    app(\App\Services\Sells\PlanoDeParcelasDaVenda::class)->gravar($transaction, $request->input('parcelas_plano'));
                    app(\App\Services\Sells\IniciarPipelineVendaV3::class)->iniciar($transaction, (int) $user_id);
                    // UC-V466: a venda que já nasce fechada é aprovada aqui, e as OS abrem depois do commit.
                    app(\App\Services\Sells\AprovarOrcamentoConvertidoV3::class)->aprovarSeNasceuFechada($transaction, auth()->user());
                } else {
                    // Crediário no balcão (chave `crediario`): parcelas e quem retirou. Desligada, não faz nada.
                    app(\App\Services\Loja\Crediario::class)->gravarDaVenda($transaction, $request->input('parcelas_plano'), $request->input('retirado_por'));
                    app(\App\Services\Suprimentos\Balcao\CascoDaVenda::class)->gravarDaVenda($transaction, $request->input('casco'), (int) $user_id); // US-AP-018
                }

                $this->moduleUtil->getModuleData('after_sale_saved', ['transaction' => $transaction, 'input' => $input]);

                Media::uploadMedia($business_id, $transaction, $request, 'documents');

                $this->transactionUtil->activityLog($transaction, 'added');

                DB::commit();

                SellCreatedOrModified::dispatch($transaction);

                if ($request->input('is_save_and_print') == 1) {
                    $url = $this->transactionUtil->getInvoiceUrl($transaction->id, $business_id);

                    return redirect()->to($url . '?print_on_load=true');
                }

                $msg = trans('sale.pos_sale_added');
                $receipt = '';
                $invoice_layout_id = $request->input('invoice_layout_id');
                $print_invoice = false;
                if (!$is_direct_sale) {
                    if ($input['status'] == 'draft') {
                        $msg = trans('sale.draft_added');

                        if ($input['is_quotation'] == 1) {
                            $msg = trans('lang_v1.quotation_added');
                            $print_invoice = true;
                        }
                    } elseif ($input['status'] == 'final') {
                        $print_invoice = true;
                    }
                }

                if ($transaction->is_suspend == 1 && empty($pos_settings['print_on_suspend'])) {
                    $print_invoice = false;
                }

                if (!auth()->user()->can('print_invoice')) {
                    $print_invoice = false;
                }

                if ($print_invoice) {
                    $receipt = $this->receiptContent($business_id, $input['location_id'], $transaction->id, null, false, true, $invoice_layout_id);
                }

                // UC-SEDIT-48 e UC-SCAIXA-31. A venda feita sem internet responde como antes.
                $avisos = $offlineUuid ? [] : array_filter([
                    app(\App\Services\Suprimentos\SeriesDaVenda::class)->aviso((int) $transaction->id),
                    $is_direct_sale && !$is_credit_sale ? app(\App\Services\Sells\TurnoDoCaixa::class)->avisoSemCaixa($transaction, (int) $user_id) : null,
                    $is_direct_sale && !$is_credit_sale ? app(\App\Services\Sells\TurnoDoCaixa::class)->avisoCaixaDeOutroDia($transaction, (int) $user_id) : null, // UC-SCAIXA-32
                ]);
                $output = $this->comAvisoDaSerie(['success' => 1, 'msg' => $msg, 'receipt' => $receipt], $avisos === [] ? null : implode(' ', $avisos));

                if (!empty($whatsapp_link)) {
                    $output['whatsapp_link'] = $whatsapp_link;
                }
            } else {
                $output = ['success' => 0,
                    'msg' => trans('messages.something_went_wrong'),
                ];
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());
            $msg = \App\Support\GravacaoSimultanea::mensagemDe($e) ?? trans('messages.something_went_wrong');
            $itemVariationId = null;

            if ($e instanceof \App\Exceptions\PurchaseSellMismatch) {
                $msg = $e->getMessage();
                // Variação do produto que falhou → o frontend contorna a linha.
                $itemVariationId = $e->variationId;
                $motivoNaLinha = $e->naLinha;
            }
            if ($e instanceof \App\Services\Sells\ResgatePontosException || $e instanceof \App\Services\Loja\LojaException) {
                $msg = $e->getMessage();
            }
            if ($e instanceof \App\Exceptions\AdvanceBalanceNotAvailable) {
                $msg = $e->getMessage();
            }
            if ($e instanceof \App\Services\Sells\IcmsStDivergenteException || $e instanceof \App\Services\Sells\PrecoDaGraficaMudouException) {
                $msg = $e->getMessage();
            }
            if ($e instanceof \App\Services\Sells\PlanoDeParcelasInvalido || $e instanceof \App\Services\Sells\CupomEsgotadoException
                || $e instanceof \App\Services\Loja\ValePresenteException || $e instanceof \App\Services\Loja\LiberacaoUsadaException
                || $e instanceof \App\Services\Loja\LojaException) {
                $msg = $e->getMessage();
            }

            $output = ['success' => 0,
                'msg' => $msg,
            ];
            if ($itemVariationId !== null) {
                $output['item_variation_id'] = $itemVariationId;
            }
        }

        // UC-VLOJ-714: as duas chegaram juntas; a chave única barrou esta, e a outra gravou a venda.
        if (! empty($envioUuid) && $output['success'] === 0 && ($jaGravada = VendaOffline::jaRecebida($offlineBiz, $envioUuid))) {
            if ($daFrente) {
                return $voltaParaAFrente($jaGravada, ['success' => 1]);
            }

            return redirect()->action([\App\Http\Controllers\SellController::class, 'index'])->with('status', ['success' => 1, 'msg' => trans('sale.pos_sale_added')]);
        }

        if ($offlineUuid) {
            $gravada = $output['success'] === 1 && isset($transaction) ? (int) $transaction->id : null;

            return response()->json(VendaOffline::resposta($output['success'] === 1, $gravada, $output['msg']));
        }

        if (!$is_direct_sale) {
            return $output;
        } else {
            // 2026-06-04 (Wagner) — venda BLOQUEADA (success:0): voltar pra tela
            // de criação preservando o carrinho. O Inertia preserva o estado do
            // form em resposta de erro (withErrors) e dispara onError → toast
            // com o motivo — assim o operador corrige (crédito/pagamento/estoque)
            // e salva de novo SEM perder a venda. Antes redirecionava pra lista
            // e perdia tudo. with('status') mantém a msg pro form Blade legado.
            if ($output['success'] === 0) {
                // 'venda' = erro geral (toast). 'item.{variation_id}' = erro NO
                // produto específico → o frontend contorna a linha exata do
                // carrinho (estoque/compra insuficiente). Ver Sells/Create.tsx.
                $errors = ['venda' => $output['msg']];
                $itemVarId = $output['item_variation_id'] ?? null;
                if ($itemVarId) {
                    // Mensagem CONCISA na linha (o produto/SKU já aparece ali);
                    // o detalhe completo vai no toast geral ('venda').
                    $errors['item.' . $itemVarId] = $motivoNaLinha ?? 'Estoque/compra insuficiente para a quantidade vendida.';
                }

                return back()
                    ->withErrors($errors)
                    ->with('status', $output);
            }
            if ($daFrente) {
                // A conclusão da tela já diz que gravou; o aviso solto só vem quando traz outra coisa (caixa fechado, série).
                return $voltaParaAFrente((int) $transaction->id, $output['msg'] === trans('sale.pos_sale_added') ? ['success' => 1] : $output);
            }
            if ($input['status'] == 'draft') {
                if (isset($input['is_quotation']) && $input['is_quotation'] == 1) {
                    return $this->depoisDeGravarOrcamento($request, (int) ($transaction->id ?? 0), $output);
                } else {
                    return redirect()
                        ->action([\App\Http\Controllers\SellController::class, 'getDrafts'])
                        ->with('status', $output);
                }
            } elseif ($input['status'] == 'quotation') {
                return $this->depoisDeGravarOrcamento($request, (int) ($transaction->id ?? 0), $output);
            } elseif (isset($input['type']) && $input['type'] == 'sales_order') {
                return redirect()
                    ->action([\App\Http\Controllers\SalesOrderController::class, 'index'])
                    ->with('status', $output);
            } else {
                if (!empty($input['sub_type']) && $input['sub_type'] == 'repair') {
                    // `?? 0`: o PDV React não tem o checkbox de etiqueta. Sem a chave, o
                    // acesso direto virava ErrorException DEPOIS do commit — venda gravada,
                    // resposta 500. (UC-S03, Sells/Create.casos.md)
                    $redirect_url = ($input['print_label'] ?? 0) == 1 ? action([\Modules\Repair\Http\Controllers\RepairController::class, 'printLabel'], [$transaction->id]) : action([\Modules\Repair\Http\Controllers\RepairController::class, 'index']);

                    return redirect($redirect_url)
                        ->with('status', $output);
                }

                // UC-V463: no balcão, a próxima venda começa ali mesmo, com o papel da que saiu à mão.
                if ($request->input('origem_tela') === \App\Services\Sells\IniciarPipelineVendaV3::ORIGEM && auth()->user()->can('sell.create')) {
                    return redirect()
                        ->action([\App\Http\Controllers\SellsV3Controller::class, 'create'])
                        // A faixa da tela já diz que gravou, com o número; o aviso solto só vem quando traz outra coisa.
                        ->with('status', $output['msg'] === trans('sale.pos_sale_added') ? ['success' => 1] : $output)
                        ->with('venda_salva', (int) $transaction->id);
                }

                return redirect()
                    ->action([\App\Http\Controllers\SellController::class, 'index'])
                    ->with('status', $output);
            }
        }
    }

    /**
     * UC-SEDIT-48 · junta à mensagem o aviso do número não registrado; `aviso` faz a tela mostrar em amarelo.
     *
     * @param  array<string, mixed>  $output
     * @return array<string, mixed>
     */
    private function comAvisoDaSerie(array $output, ?string $aviso): array
    {
        return $aviso === null ? $output : ['msg' => rtrim((string) $output['msg'], '. ').'. '.$aviso, 'aviso' => true] + $output;
    }

    /**
     * Orçamento gravado pela Venda V3 fica aberto na própria V3, com o PDF e o envio à mão (UC-V448).
     * As outras telas, a gravação que falhou e quem não altera venda voltam à lista de cotações.
     */
    private function depoisDeGravarOrcamento(Request $request, int $id, array $output)
    {
        if ($id > 0 && $output['success'] === 1
            && $request->input('origem_tela') === \App\Services\Sells\IniciarPipelineVendaV3::ORIGEM
            && auth()->user()->can('direct_sell.update')) {
            return redirect()
                ->action([\App\Http\Controllers\SellsV3Controller::class, 'editar'], [$id])
                ->with('status', $output)
                ->with('orcamento_salvo', $id);
        }

        return redirect()
            ->action([\App\Http\Controllers\SellController::class, 'getQuotations'])
            ->with('status', $output);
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
        $printer_type = null,
        $is_package_slip = false,
        $from_pos_screen = true,
        $invoice_layout_id = null,
        $is_delivery_note = false
    ) {
        $output = ['is_enabled' => false,
            'print_type' => 'browser',
            'html_content' => null,
            'printer_config' => [],
            'data' => [],
        ];

        $business_details = $this->businessUtil->getDetails($business_id);
        $location_details = BusinessLocation::find($location_id);

        if ($from_pos_screen && $location_details->print_receipt_on_invoice != 1) {
            return $output;
        }
        //Check if printing of invoice is enabled or not.
        //If enabled, get print type.
        $output['is_enabled'] = true;

        $invoice_layout_id = !empty($invoice_layout_id) ? $invoice_layout_id : $location_details->invoice_layout_id;
        $invoice_layout = $this->businessUtil->invoiceLayout($business_id, $invoice_layout_id);

        //Check if printer setting is provided.
        $receipt_printer_type = is_null($printer_type) ? $location_details->receipt_printer_type : $printer_type;

        $receipt_details = $this->transactionUtil->getReceiptDetails($transaction_id, $location_id, $invoice_layout, $business_details, $location_details, $receipt_printer_type);

        $currency_details = [
            'symbol' => $business_details->currency_symbol,
            'thousand_separator' => $business_details->thousand_separator,
            'decimal_separator' => $business_details->decimal_separator,
        ];
        $receipt_details->currency = $currency_details;

        if ($is_package_slip) {
            $output['html_content'] = view('sale_pos.receipts.packing_slip', compact('receipt_details'))->render();

            return $output;
        }

        if ($is_delivery_note) {
            $output['html_content'] = view('sale_pos.receipts.delivery_note', compact('receipt_details'))->render();

            return $output;
        }

        $output['print_title'] = $receipt_details->invoice_no;
        //If print type browser - return the content, printer - return printer config data, and invoice format config
        if ($receipt_printer_type == 'printer') {
            $output['print_type'] = 'printer';
            $output['printer_config'] = $this->businessUtil->printerConfig($business_id, $location_details->printer_id);
            $output['data'] = $receipt_details;
        } else {
            $layout = !empty($receipt_details->design) ? 'sale_pos.receipts.' . $receipt_details->design : 'sale_pos.receipts.classic';

            $output['html_content'] = view($layout, compact('receipt_details'))->render();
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
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');

        if (!(auth()->user()->can('superadmin') || auth()->user()->can('sell.update')
            || auth()->user()->can('edit_pos_payment')
            || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') &&
                auth()->user()->can('repair.update')))) {
            abort(403, 'Unauthorized action.');
        }

        //Check if the transaction can be edited or not.
        $edit_days = request()->session()->get('business.transaction_edit_days');
        if (!$this->transactionUtil->canBeEdited($id, $edit_days)) {
            return \App\Support\VoltaDaRecusa::com(__('messages.transaction_edit_not_allowed', ['days' => $edit_days]), '/sells');
        }

        //Check if there is a open register, if no then redirect to Create Register screen.
        if ($this->cashRegisterUtil->countOpenedRegister() == 0) {
            return redirect()->action([\App\Http\Controllers\CashRegisterController::class, 'create']);
        }

        //Check if return exist then not allowed
        if ($this->transactionUtil->isReturnExist($id)) {
            return \App\Support\VoltaDaRecusa::com(__('lang_v1.return_exist'), '/sells');
        }

        $walk_in_customer = $this->contactUtil->getWalkInCustomer($business_id);

        $business_details = $this->businessUtil->getDetails($business_id);

        $taxes = TaxRate::forBusinessDropdown($business_id, true, true);

        $transaction = Transaction::where('business_id', $business_id)
            ->where('type', 'sell')
            ->with(['price_group', 'types_of_service'])
            ->findorfail($id);

        $location_id = $transaction->location_id;
        $business_location = BusinessLocation::find($location_id);
        $payment_types = $this->productUtil->payment_types($business_location, true);
        $location_printer_type = $business_location->receipt_printer_type;
        $sell_details = TransactionSellLine::join(
            'products AS p',
            'transaction_sell_lines.product_id',
            '=',
            'p.id'
        )
            ->join(
                'variations AS variations',
                'transaction_sell_lines.variation_id',
                '=',
                'variations.id'
            )
            ->join(
                'product_variations AS pv',
                'variations.product_variation_id',
                '=',
                'pv.id'
            )
            ->leftjoin('variation_location_details AS vld', function ($join) use ($location_id) {
                $join->on('variations.id', '=', 'vld.variation_id')
                    ->where('vld.location_id', '=', $location_id);
            })
            ->leftjoin('units', 'units.id', '=', 'p.unit_id')
            ->leftjoin('units as u', 'p.secondary_unit_id', '=', 'u.id')
            ->where('transaction_sell_lines.transaction_id', $id)
            ->with(['warranties'])
            ->select(
                DB::raw("IF(pv.is_dummy = 0, CONCAT(p.name, ' (', pv.name, ':',variations.name, ')'), p.name) AS product_name"),
                'p.id as product_id',
                'p.enable_stock',
                'p.image as product_image',
                'p.name as product_actual_name',
                'p.type as product_type',
                'pv.name as product_variation_name',
                'pv.is_dummy as is_dummy',
                'variations.name as variation_name',
                'variations.sub_sku',
                'p.barcode_type',
                'p.enable_sr_no',
                'variations.id as variation_id',
                'units.short_name as unit',
                'units.allow_decimal as unit_allow_decimal',
                'u.short_name as second_unit',
                'transaction_sell_lines.secondary_unit_quantity',
                'transaction_sell_lines.tax_id as tax_id',
                'transaction_sell_lines.item_tax as item_tax',
                'transaction_sell_lines.unit_price as default_sell_price',
                'transaction_sell_lines.unit_price_before_discount as unit_price_before_discount',
                'transaction_sell_lines.unit_price_inc_tax as sell_price_inc_tax',
                'transaction_sell_lines.id as transaction_sell_lines_id',
                'transaction_sell_lines.id',
                'transaction_sell_lines.quantity as quantity_ordered',
                'transaction_sell_lines.sell_line_note as sell_line_note',
                'transaction_sell_lines.parent_sell_line_id',
                'transaction_sell_lines.lot_no_line_id',
                'transaction_sell_lines.line_discount_type',
                'transaction_sell_lines.line_discount_amount',
                'transaction_sell_lines.res_service_staff_id',
                'units.id as unit_id',
                'transaction_sell_lines.sub_unit_id',

                //qty_available not added when negative to avoid max quanity getting decreased in edit and showing error in max quantity validation
                DB::raw('IF(vld.qty_available > 0, vld.qty_available + transaction_sell_lines.quantity, transaction_sell_lines.quantity) AS qty_available')
            )
            ->get();
        if (!empty($sell_details)) {
            foreach ($sell_details as $key => $value) {
                $variation = Variation::with('media')->findOrFail($value->variation_id);
                $sell_details[$key]->media = $variation->media;

                //If modifier or combo sell line then unset
                if (!empty($sell_details[$key]->parent_sell_line_id)) {
                    unset($sell_details[$key]);
                } else {
                    if ($transaction->status != 'final') {
                        $actual_qty_avlbl = $value->qty_available - $value->quantity_ordered;
                        $sell_details[$key]->qty_available = $actual_qty_avlbl;
                        $value->qty_available = $actual_qty_avlbl;
                    }

                    $sell_details[$key]->formatted_qty_available = $this->productUtil->num_f($value->qty_available, false, null, true);

                    //Add available lot numbers for dropdown to sell lines
                    $lot_numbers = [];
                    if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
                        $lot_number_obj = $this->transactionUtil->getLotNumbersFromVariation($value->variation_id, $business_id, $location_id);
                        foreach ($lot_number_obj as $lot_number) {
                            //If lot number is selected added ordered quantity to lot quantity available
                            if ($value->lot_no_line_id == $lot_number->purchase_line_id) {
                                $lot_number->qty_available += $value->quantity_ordered;
                            }

                            $lot_number->qty_formated = $this->productUtil->num_f($lot_number->qty_available);
                            $lot_numbers[] = $lot_number;
                        }
                    }
                    $sell_details[$key]->lot_numbers = $lot_numbers;

                    if (!empty($value->sub_unit_id)) {
                        $value = $this->productUtil->changeSellLineUnit($business_id, $value);
                        $sell_details[$key] = $value;
                    }

                    $sell_details[$key]->formatted_qty_available = $this->productUtil->num_f($value->qty_available, false, null, true);

                    if ($this->transactionUtil->isModuleEnabled('modifiers')) {
                        //Add modifier details to sel line details
                        $sell_line_modifiers = TransactionSellLine::where('parent_sell_line_id', $sell_details[$key]->transaction_sell_lines_id)
                            ->where('children_type', 'modifier')
                            ->get();
                        $modifiers_ids = [];
                        if (count($sell_line_modifiers) > 0) {
                            $sell_details[$key]->modifiers = $sell_line_modifiers;
                            foreach ($sell_line_modifiers as $sell_line_modifier) {
                                $modifiers_ids[] = $sell_line_modifier->variation_id;
                            }
                        }
                        $sell_details[$key]->modifiers_ids = $modifiers_ids;

                        //add product modifier sets for edit
                        $this_product = Product::find($sell_details[$key]->product_id);
                        if (count($this_product->modifier_sets) > 0) {
                            $sell_details[$key]->product_ms = $this_product->modifier_sets;
                        }
                    }

                    //Get details of combo items
                    if ($sell_details[$key]->product_type == 'combo') {
                        $sell_line_combos = TransactionSellLine::where('parent_sell_line_id', $sell_details[$key]->transaction_sell_lines_id)
                            ->where('children_type', 'combo')
                            ->get()
                            ->toArray();
                        if (!empty($sell_line_combos)) {
                            $sell_details[$key]->combo_products = $sell_line_combos;
                        }

                        //calculate quantity available if combo product
                        $combo_variations = [];
                        foreach ($sell_line_combos as $combo_line) {
                            $combo_variations[] = [
                                'variation_id' => $combo_line['variation_id'],
                                'quantity' => $combo_line['quantity'] / $sell_details[$key]->quantity_ordered,
                                'unit_id' => null,
                            ];
                        }
                        $sell_details[$key]->qty_available =
                        $this->productUtil->calculateComboQuantity($location_id, $combo_variations);

                        if ($transaction->status == 'final') {
                            $sell_details[$key]->qty_available = $sell_details[$key]->qty_available + $sell_details[$key]->quantity_ordered;
                        }

                        $sell_details[$key]->formatted_qty_available = $this->productUtil->num_f($sell_details[$key]->qty_available, false, null, true);
                    }
                }
            }
        }

        $featured_products = $business_location->getFeaturedProducts();

        $payment_lines = $this->transactionUtil->getPaymentDetails($id);
        $payment_types = app(\App\Services\Sells\FormaDePagamento::class)
            ->semVagaTresSemNome($payment_types, (int) $business_id, [...array_column($payment_lines, 'method'), $transaction->getAttribute('prefer_payment_method')]);
        //If no payment lines found then add dummy payment line.
        if (empty($payment_lines)) {
            $payment_lines[] = $this->dummyPaymentLine;
        }

        $shortcuts = json_decode($business_details->keyboard_shortcuts, true);

        $pos_settings = (array) json_decode((string) $business_details->pos_settings, true) + $this->businessUtil->defaultPosSettings(); // configuração salva pela metade não derruba a tela

        $commsn_agnt_setting = $business_details->sales_cmsn_agnt;
        $commission_agent = [];
        if ($commsn_agnt_setting == 'user') {
            $commission_agent = User::forDropdown($business_id, false);
        } elseif ($commsn_agnt_setting == 'cmsn_agnt') {
            $commission_agent = User::saleCommissionAgentsDropdown($business_id, false);
        }

        //If brands, category are enabled then send else false.
        $categories = (request()->session()->get('business.enable_category') == 1) ? Category::catAndSubCategories($business_id) : false;
        $brands = (request()->session()->get('business.enable_brand') == 1) ? Brands::forDropdown($business_id)
            ->prepend(__('lang_v1.all_brands'), 'all') : false;

        $change_return = $this->dummyPaymentLine;

        $types = [];
        if (auth()->user()->can('supplier.create')) {
            $types['supplier'] = __('report.supplier');
        }
        if (auth()->user()->can('customer.create')) {
            $types['customer'] = __('report.customer');
        }
        if (auth()->user()->can('supplier.create') && auth()->user()->can('customer.create')) {
            $types['both'] = __('lang_v1.both_supplier_customer');
        }
        $customer_groups = CustomerGroup::forDropdown($business_id);

        //Accounts
        $accounts = [];
        if ($this->moduleUtil->isModuleEnabled('account')) {
            $accounts = Account::forDropdown($business_id, true, false, true);
        }

        $waiters = [];
        if ($this->productUtil->isModuleEnabled('service_staff') && !empty($pos_settings['inline_service_staff'])) {
            $waiters_enabled = true;
            $waiters = $this->productUtil->serviceStaffDropdown($business_id);
        }
        $redeem_details = [];
        if (request()->session()->get('business.enable_rp') == 1) {
            $redeem_details = $this->transactionUtil->getRewardRedeemDetails($business_id, $transaction->contact_id);

            $redeem_details['points'] += $transaction->rp_redeemed;
            $redeem_details['points'] -= $transaction->rp_earned;
        }

        $edit_discount = auth()->user()->can('edit_product_discount_from_pos_screen');
        $edit_price = auth()->user()->can('edit_product_price_from_pos_screen');
        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        $warranties = $this->__getwarranties();
        $sub_type = request()->get('sub_type');

        //pos screen view from module
        $pos_module_data = $this->moduleUtil->getModuleData('get_pos_screen_view', ['sub_type' => $sub_type]);

        $invoice_schemes = [];
        $default_invoice_schemes = null;

        if ($transaction->status == 'draft') {
            $invoice_schemes = InvoiceScheme::forDropdown($business_id);
            $default_invoice_schemes = InvoiceScheme::getDefault($business_id);
        }

        $invoice_layouts = InvoiceLayout::forDropdown($business_id);

        $customer_due = $this->transactionUtil->getContactDue($transaction->contact_id, $transaction->business_id);

        $customer_due = $customer_due != 0 ? $this->transactionUtil->num_f($customer_due, true) : '';

        //Added check because $users is of no use if enable_contact_assign if false
        $users = config('constants.enable_contact_assign') ? User::forDropdown($business_id, false, false, false, true) : [];
        $only_payment = request()->segment(2) == 'payment';
        app(\App\Services\Estoque\PecaReservada::class)->nasLinhas((int) $business_id, (int) $location_id, $sell_details, (int) $transaction->id, (int) ($transaction->getAttribute('repair_job_sheet_id') ?? 0)); // US-SELL-088

        return view('sale_pos.edit')
            ->with(compact('business_details', 'taxes', 'payment_types', 'walk_in_customer',
                'sell_details', 'transaction', 'payment_lines', 'location_printer_type', 'shortcuts',
                'commission_agent', 'categories', 'pos_settings', 'change_return', 'types', 'customer_groups',
                'brands', 'accounts', 'waiters', 'redeem_details', 'edit_price', 'edit_discount',
                'shipping_statuses', 'warranties', 'sub_type', 'pos_module_data', 'invoice_schemes',
                'default_invoice_schemes', 'invoice_layouts', 'featured_products', 'customer_due',
                'users', 'only_payment'));
    }

    /**
     * `final_total` da edição pela tela React (Sells/Edit), calculado POR DIFERENÇA.
     *
     *   resíduo     = total gravado − F(linhas, desconto, imposto e frete GRAVADOS)
     *   total novo  = F(linhas, desconto, imposto e frete ENVIADOS) + resíduo
     *
     * F é o `calculateInvoiceTotal` (o mesmo que o update já usa) + frete. Por que diferença
     * e não recálculo do zero: vendas gravadas pela tela de criação React têm linha com
     * `unit_price_inc_tax` SEM o desconto da linha, enquanto o `final_total` o inclui —
     * recalcular do zero mudaria o valor de uma venda salva sem alteração. O resíduo também
     * carrega o que a tela React não edita (embalagem, despesas, arredondamento, pontos).
     * Salvar sem mudar nada devolve EXATAMENTE o total gravado (UC-SEDIT-09).
     *
     * Adicionais (UC-SEDIT-20): o F soma `modifier_price × modifier_quantity` de cada linha enviada, e a
     * tela React manda os adicionais gravados quando o módulo está ligado. O lado gravado soma os mesmos
     * adicionais, senão o valor deles entra duas vezes (no resíduo e no envio).
     *
     * Devolve texto pt-BR com 4 casas ("204,9961"): o updateSellTransaction passa o valor
     * pelo num_uf, e número com ponto e 3 casas seria lido como milhar (incidente 2026-06-05).
     */
    private function totalDaEdicaoReact(array $input, array $invoiceTotal, Transaction $antes): string
    {
        $adicionais = $this->transactionUtil->isModuleEnabled('modifiers')
            ? $antes->sell_lines()->where('children_type', 'modifier')->get(['parent_sell_line_id', 'unit_price_inc_tax', 'quantity'])
                ->groupBy('parent_sell_line_id')
            : collect();
        $linhasAntes = $antes->sell_lines()
            ->whereNull('parent_sell_line_id')
            ->get(['id', 'unit_price_inc_tax', 'quantity'])
            ->map(fn ($l) => [
                'unit_price_inc_tax' => (float) $l->unit_price_inc_tax,
                'quantity' => (float) $l->quantity,
                'modifier_price' => $adicionais->get($l->id, collect())->map(fn ($m) => (float) $m->unit_price_inc_tax)->all(),
                'modifier_quantity' => $adicionais->get($l->id, collect())->map(fn ($m) => (float) $m->quantity)->all(),
            ])
            ->all();

        $gravado = ['discount_type' => $antes->discount_type ?: 'fixed', 'discount_amount' => (float) $antes->discount_amount];
        $calcAntes = $this->productUtil->calculateInvoiceTotal($linhasAntes, $antes->tax_id, $gravado, false);

        // UC-SEDIT-55: gravada com desconto maior que o valor, a diferença é sobre o desconto que o total gravado conta.
        $contado = \App\Services\Sells\DescontoQueNaoCabia::daVenda($antes);
        $n = fn (mixed $v): float => (float) $this->transactionUtil->num_uf($v ?? 0);
        $menos = fn (float $valor): array => ['unit_price_inc_tax' => -$valor, 'quantity' => 1.0];
        if ($contado === null) {
            // UC-SEDIT-57: o desconto de item que o preço final da linha não traz sai dos dois lados da diferença.
            $leitura = \App\Services\Sells\DescontoDoItemNoTotal::leitura($antes);
            $doItemAntes = array_sum(\App\Services\Sells\DescontoDoItemNoTotal::gravado($antes, $leitura));
            $doItem = \App\Services\Sells\DescontoDoItemNoTotal::enviado($antes, $input['products'], $leitura, $n);
            if ($doItemAntes > 0 || $doItem > 0) {
                $invoiceTotal = $this->productUtil->calculateInvoiceTotal([...$input['products'], $menos($doItem)], $input['tax_rate_id'] ?? null,
                    ['discount_type' => $input['discount_type'] ?? 'fixed', 'discount_amount' => $n($input['discount_amount'] ?? 0)]);
                $calcAntes = $this->productUtil->calculateInvoiceTotal([...$linhasAntes, $menos($doItemAntes)], $antes->tax_id, $gravado, false);
            }
        } else {
            $mesmo = \App\Services\Sells\DescontoQueNaoCabia::igual($antes, $input['discount_type'] ?? null, (float) $this->transactionUtil->num_uf($input['discount_amount'] ?? 0));
            $mesmoFrete = ! isset($input['shipping_charges']) || abs((float) $this->transactionUtil->num_uf($input['shipping_charges']) - (float) $antes->shipping_charges) < 0.00005;
            if ($mesmo && $mesmoFrete && abs((float) $invoiceTotal['final_total'] - (float) ($calcAntes['final_total'] ?? 0)) < 0.005) {
                return number_format((float) $antes->final_total, 4, ',', ''); // nada mudou no valor: fica o gravado (UC-SEDIT-09)
            }
            // O desconto de item que o preço final não traz sai da soma dos dois lados, para o % do total pesar só sobre o que é cobrado.
            $doItem = array_sum(array_map(fn (array $i): float => \App\Services\Sells\DescontoQueNaoCabia::doItem($n($i['quantity'] ?? 0), $n($i['unit_price_inc_tax'] ?? 0),
                $n($i['unit_price'] ?? 0), $i['line_discount_type'] ?? null, $n($i['line_discount_amount'] ?? 0)), $input['products']));
            $invoiceTotal = $this->productUtil->calculateInvoiceTotal([...$input['products'], $menos($doItem)], $input['tax_rate_id'] ?? null, $mesmo && $contado['mil'] ? $contado
                : ['discount_type' => $input['discount_type'] ?? 'fixed', 'discount_amount' => $n($input['discount_amount'] ?? 0)]);
            $calcAntes = $this->productUtil->calculateInvoiceTotal([...$linhasAntes, $menos(array_sum($contado['do_item']))], $antes->tax_id, $contado, false);
        }
        $baseAntes = ($calcAntes ? (float) $calcAntes['final_total'] : 0.0) + (float) $antes->shipping_charges;
        $residuo = (float) $antes->final_total - $baseAntes;

        $freteNovo = isset($input['shipping_charges'])
            ? (float) $this->transactionUtil->num_uf($input['shipping_charges'])
            : (float) $antes->shipping_charges;

        $total = (float) $invoiceTotal['final_total'] + $freteNovo + $residuo;
        $total = $contado === null ? $total : max(0.0, $total);

        return number_format(round($total, 4), 4, ',', '');
    }

    /**
     * UC-JUNICA-36: a venda que a Jana preencheu grava o total que a tela mostrou, e só ele. Se o total do
     * servidor saiu outro (preço, desconto ou linha mudou entre mostrar e salvar), nada é gravado e a pessoa
     * vê o antes e o depois. Sem rascunho ou sem `total_mostrado`, null (o Salvar de sempre).
     *
     * `$finalTotal` é o texto do {@see self::totalDaEdicaoReact}: vírgula decimal e sem milhar.
     *
     * @return array{success: int, msg: string, era: float|null, agora: float}|null
     */
    private function totalDaJanaMudou(Request $request, string $finalTotal): ?array
    {
        if ($request->integer('rascunho') <= 0 || ! $request->filled('total_mostrado')) {
            return null;
        }
        $agora = round((float) str_replace(',', '.', $finalTotal), 2);
        $texto = $request->input('total_mostrado');
        $mostrado = is_numeric($texto) ? round((float) $texto, 2) : null;
        if ($mostrado !== null && abs($agora - $mostrado) < 0.005) {
            return null;
        }
        $reais = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
        $era = $mostrado === null ? 'outro' : $reais($mostrado);

        return [
            'success' => 0,
            'msg' => "O valor mudou desde que a tela mostrou: era {$era} e agora é {$reais($agora)}. "
                .'Nada foi gravado. Confira o novo total e salve de novo.',
            'era' => $mostrado,
            'agora' => $agora,
        ];
    }

    /**
     * US-SELL-072 — aplica a TravaDaVenda ao update. null = seguir o update de sempre.
     *
     * Pedido que muda algo travado é recusado com a mensagem da trava. Com nota e nada travado
     * mudando, grava só os campos de texto livre, sem passar pelo recálculo de linhas, estoque
     * e pagamento. Com pagamento e valores iguais, segue o update de sempre.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse|null
     */
    private function travaDaVenda(Request $request, int $id, array $input)
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $venda = Transaction::where('business_id', $business_id)->find($id);
        if ($venda === null || empty($input['products'])) {
            return null;
        }

        $trava = app(\App\Services\Sells\TravaDaVenda::class);
        // UC-SEDIT-21: venda cancelada não volta a valer pela edição (o estoque dela já voltou).
        if ((string) $venda->getRawOriginal('status') === 'cancelled') {
            $output = ['success' => 0, 'msg' => \App\Services\Sells\TravaDaVenda::MSG_CANCELADA];

            return $venda->is_direct_sale == 1 || $request->header('X-Inertia') ? back()->with('status', $output) : $output;
        }
        $estado = $trava->estado($venda);
        if (! $estado['itens_valores']) {
            return null;
        }

        $is_direct_sale = $venda->is_direct_sale == 1 || (bool) $request->header('X-Inertia'); // a tela React não lê o JSON do PDV
        $motivo = $trava->recusa($venda, $input, $estado);
        if ($motivo !== null) {
            $output = ['success' => 0, 'msg' => $motivo];

            return $is_direct_sale ? back()->with('status', $output) : $output;
        }

        $only_payment = $venda->is_direct_sale != 1 && ! auth()->user()->can('sell.update') && auth()->user()->can('edit_pos_payment');
        if ((! $estado['nota'] && ! $estado['acerto']) || $only_payment) {
            return null;
        }

        // UC-SEDIT-46: daqui para baixo os itens não são gravados. Número mudado é recusado, não ignorado.
        if (app(\App\Services\Suprimentos\SeriesDaVenda::class)->mudaNoPedido($id, (array) $input['products'])) {
            $output = ['success' => 0, 'msg' => 'Nada foi salvo: o número de série e a observação do item não mudam nesta venda. '.$estado['motivo']];

            return $is_direct_sale ? back()->with('status', $output) : $output;
        }

        $livres = array_intersect_key($input, array_flip(\App\Services\Sells\TravaDaVenda::CAMPOS_LIVRES));
        if (array_key_exists('sale_note', $input)) {
            // O form Blade manda a observação como sale_note (a tela Inertia já foi normalizada no update).
            $livres['additional_notes'] = $input['sale_note'] !== '' ? $input['sale_note'] : null;
        }

        $antes = clone $venda;
        DB::transaction(function () use ($venda, $livres, $antes) {
            $venda->forceFill($livres)->save();
            $this->transactionUtil->activityLog($venda, 'edited', $antes);
        });

        $output = ['success' => 1, 'msg' => __('lang_v1.updated_success'), 'receipt' => ''];

        return $is_direct_sale
            ? redirect()->action([\App\Http\Controllers\SellController::class, 'index'])->with('status', $output)
            : $output;
    }

    /**
     * Update the specified resource in storage.
     * TODO: Add edit log.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse|array<string, mixed>
     */
    public function update(Request $request, $id)
    {
        if (!auth()->user()->can('sell.update') && !auth()->user()->can('direct_sell.access') &&
            !auth()->user()->can('so.update') && !auth()->user()->can('edit_pos_payment')) {
            abort(403, 'Unauthorized action.');
        }
        // UC-SEDIT-40: outra pessoa editou esta venda com a tela aberta. Fora do try, para o aviso chegar inteiro.
        \App\Support\MesmaVersao::conferirLancamento($request, (int) $request->session()->get('user.business_id'), (int) $id);

        // UC-VLOJ-602: lidos também no `catch`, então existem antes de tudo o que pode recusar. A tela React (Editar venda e
        // Venda V3) não lê o JSON do PDV: recebe o motivo num redirect.
        $is_direct_sale = false;
        $inertia = (bool) $request->header('X-Inertia');
        // UC-V440: a Venda V3 é Inertia e não lê o JSON do PDV. O rascunho feito no PDV
        // (is_direct_sale = 0) reaberto nela recebe o redirect da venda direta; o resto do
        // caminho do PDV (caixa aberto, updateSellPayments) segue igual.
        $da_tela_v3 = $inertia || $request->input('origem_tela') === \App\Services\Sells\IniciarPipelineVendaV3::ORIGEM;

        try {
            // rascunho e total_mostrado são da Jana (UC-JUNICA-36), lidos do $request; não vão para a venda.
            $input = \App\Services\Sells\AlcadaDaVenda::comPercentualDigitado($request->except('_token', 'rascunho', 'total_mostrado', '_versao', '_por_cima')); // UC-VALC-09

            //status is send as quotation from edit sales screen.
            $input['is_quotation'] = 0;
            if ($input['status'] == 'quotation') {
                $input['status'] = 'draft';
                $input['is_quotation'] = 1;
                $input['sub_status'] = 'quotation';
            } elseif ($input['status'] == 'proforma') {
                $input['status'] = 'draft';
                $input['sub_status'] = 'proforma';
                $input['is_quotation'] = 0;
            } else {
                $input['sub_status'] = null;
                $input['is_quotation'] = 0;
            }

            // A tela Inertia (Sells/Edit) manda a observação como additional_notes; o form Blade
            // manda sale_note, que é o campo que o updateSellTransaction grava. Sem isto a
            // observação da tela Inertia virava null a cada salvamento. Só texto, nenhum valor.
            if (! array_key_exists('sale_note', $input) && array_key_exists('additional_notes', $input)) {
                $input['sale_note'] = $input['additional_notes'];
            }

            // US-SELL-072 — venda com nota ou pagamento trava itens e valores. Só recusa: não
            // calcula nada. Sem nota nem pagamento, segue o caminho de sempre (abaixo).
            // UC-VLOJ-22: a loja da venda e a do pedido (é dela que o estoque sai) têm de ser do usuário.
            $empresaDaVenda = (int) $request->session()->get('user.business_id');
            $daVenda = Transaction::where('business_id', $empresaDaVenda)->find($id, ['id', 'location_id', 'is_direct_sale', 'status', 'sub_status', 'is_quotation']);
            $lojas = app(\App\Services\Loja\LojaDoUsuario::class);
            $lojaAlheia = $daVenda === null ? null : ($lojas->recusa($empresaDaVenda, 'editar venda', $daVenda->location_id)
                ?? ((int) $daVenda->location_id === (int) $request->input('location_id') ? null
                    : $lojas->recusa($empresaDaVenda, 'editar venda', $request->input('location_id'))));
            if ($lojaAlheia !== null) {
                $output = ['success' => 0, 'msg' => $lojaAlheia];

                return $daVenda->is_direct_sale == 1 || $da_tela_v3 ? back()->with('status', $output) : $output;
            }
            $travada = $this->travaDaVenda($request, (int) $id, $input);
            if ($travada !== null) {
                return $travada;
            }

            // UC-SEDIT-24: a tela React e a Venda V3 pedem o total ao servidor; o que elas não mandam fica como está.
            $manterAusentes = $request->boolean('calcular_total_no_servidor');
            // UC-SEDIT-25: a tela aberta antes deste conserto lê o orçamento como `draft` e devolve `draft`, o que o tirava
            // da lista de orçamentos. A tela nova diz o que leu em `status_lido`; aí `draft` é escolha da pessoa.
            if ($manterAusentes && $input['status'] === 'draft' && $input['sub_status'] === null
                && $daVenda?->status === 'draft' && $request->input('status_lido', 'draft') === 'draft') {
                $input['sub_status'] = $daVenda->sub_status;
                $input['is_quotation'] = (int) $daVenda->is_quotation;
            }

            if (!empty($input['products'])) {
                //Get transaction value before updating.
                $transaction_before = Transaction::find($id);
                $status_before = $transaction_before->status;
                $rp_earned_before = $transaction_before->rp_earned;
                $rp_redeemed_before = $transaction_before->rp_redeemed;

                if ($transaction_before->is_direct_sale == 1) {
                    $is_direct_sale = true;
                }

                $sales_order_ids = $transaction_before->sales_order_ids ?? [];

                //Add change return
                $change_return = $this->dummyPaymentLine;
                if (!empty($input['payment']['change_return'])) {
                    $change_return = $input['payment']['change_return'];
                    unset($input['payment']['change_return']);
                }

                // Edição React (Sells/Edit): o total é do SERVIDOR, por diferença — ver
                // totalDaEdicaoReact. Calculado AQUI, antes da checagem de limite de crédito,
                // que lê final_total sem guarda. Só quando a tela pede; o Blade manda o dele.
                // (Já dentro do `if (!empty($input['products']))` acima.)
                if ($request->boolean('calcular_total_no_servidor')) {
                    $input['final_total'] = $this->totalDaEdicaoReact(
                        $input,
                        $this->productUtil->calculateInvoiceTotal($input['products'], $input['tax_rate_id'] ?? null, [
                            'discount_type' => $input['discount_type'] ?? 'fixed',
                            'discount_amount' => $input['discount_amount'] ?? 0,
                        ]),
                        $transaction_before
                    );
                    // UC-JUNICA-36: com rascunho da Jana, grava só o total que a tela mostrou.
                    $mudou = $this->totalDaJanaMudou($request, (string) $input['final_total']);
                    if ($mudou !== null) {
                        return $is_direct_sale ? back()->with('status', $mudou) : $mudou;
                    }
                } elseif (isset($input['final_total'])) {
                    // UC-SEDIT-58: a tela antiga manda o total dela; a linha não mexida vale o que o total gravado conta.
                    $input = \App\Services\Sells\DescontoDoItemNoTotal::naTelaAntiga($transaction_before, $input, fn (mixed $v): float => (float) $this->transactionUtil->num_uf($v ?? 0));
                }

                // UC-V471 — número digitado na V3. UC-VALC-01..04 — mesma conferência da criação.
                $recusa = app(\App\Services\Sells\NumeroDaVendaV3::class)->recusa(auth()->user(), $empresaDaVenda, $input, $transaction_before)
                    ?? app(\App\Services\Sells\AlcadaDaVenda::class)->recusa(
                    auth()->user(), (int) $request->session()->get('user.business_id'),
                    // Total calculado no servidor (acima) não se confere contra a tela.
                    $request->boolean('calcular_total_no_servidor') ? \Illuminate\Support\Arr::except($input, 'final_total') : $input,
                    $transaction_before,
                );
                if ($recusa !== null) {
                    $output = ['success' => 0, 'msg' => $recusa];

                    return $is_direct_sale || $da_tela_v3 ? back()->with('status', $output) : $output;
                }

                // UC-VLOJ-597: venda com carnê não muda de total sem refazer as parcelas.
                $refazer = app(\App\Services\Sells\RefazerParcelasDaVenda::class);
                $plano_antes = $refazer->vigente($transaction_before, $refazer::daV3($input));
                $recusaDoCarne = $refazer->recusa($transaction_before, (float) $this->transactionUtil->num_uf($input['final_total'] ?? $transaction_before->final_total), $input);
                if ($recusaDoCarne !== null) {
                    $output = ['success' => 0, 'msg' => $recusaDoCarne];

                    return $is_direct_sale || $da_tela_v3 ? back()->with('status', $output) : $output;
                }

                // UC-VLOJ-627: receber parcela vencida pela edição da venda pularia a multa e os juros da loja.
                $mandaPagamento = $request->has('payment') || !$request->boolean('calcular_total_no_servidor');
                $recusaDoAtraso = $mandaPagamento && ($input['status'] ?? '') === 'final' && empty($input['is_credit_sale']) && (!$is_direct_sale || auth()->user()->can('sell.payments'))
                    ? app(\App\Services\Loja\CobrancaDoAtraso::class)->recusaNaVenda($transaction_before, (array) ($input['payment'] ?? []), fn ($v) => (float) $this->transactionUtil->num_uf($v)) : null;
                if ($recusaDoAtraso !== null) {
                    $output = ['success' => 0, 'msg' => $recusaDoAtraso];

                    return $is_direct_sale || $da_tela_v3 ? back()->with('status', $output) : $output;
                }

                // UC-VLOJ-08: orçamento que vira venda a prazo passa pela mesma conferência da venda nova.
                $atraso = $transaction_before->type == 'sell' && $transaction_before->status === 'draft'
                    ? app(\App\Services\Loja\BloqueioPorAtraso::class)->recusa((int) $request->session()->get('user.business_id'), $input) : null;
                if ($atraso !== null) {
                    $output = ['success' => 0, 'msg' => $atraso];

                    return $is_direct_sale || $da_tela_v3 ? back()->with('status', $output) : $output;
                }

                //Check Customer credit limit
                $is_credit_limit_exeeded = $transaction_before->type == 'sell' ? $this->transactionUtil->isCustomerCreditLimitExeeded(['sub_type' => $transaction_before->getRawOriginal('sub_type')] + $input, $id) : false;

                if ($is_credit_limit_exeeded !== false) {
                    $credit_limit_amount = app(\App\Services\Acesso\CamposSensiveis::class)->limiteNoAviso($this->transactionUtil->num_f($is_credit_limit_exeeded, true));
                    $output = ['success' => 0,
                        'msg' => __('lang_v1.cutomer_credit_limit_exeeded', ['credit_limit' => $credit_limit_amount]),
                    ];
                    if (!$is_direct_sale && !$da_tela_v3) {
                        return $output;
                    } else {
                        return redirect()
                            ->action([\App\Http\Controllers\SellController::class, 'index'])
                            ->with('status', $output);
                    }
                }

                // UC-VLOJ-539: rascunho que vira venda com Pix passa pela mesma conferência da venda nova.
                $pixNoCaixa = app(\App\Services\Loja\PixNoCaixa::class);
                $viraVenda = $transaction_before->type == 'sell' && $status_before != 'final' && $input['status'] == 'final';
                if ($viraVenda) {
                    $emNumero = fn ($v) => (float) $this->transactionUtil->num_uf($v ?? 0);
                    $recusaDoPix = $pixNoCaixa->recusa(auth()->user(), $empresaDaVenda, $input, $emNumero, (int) $id);
                    if ($recusaDoPix !== null) {
                        $output = ['success' => 0, 'msg' => $recusaDoPix];

                        return $is_direct_sale || $da_tela_v3 ? back()->with('status', $output) : $output;
                    }
                    $avisoDoPix = $pixNoCaixa->aviso(auth()->user(), $empresaDaVenda, $input, $emNumero);
                    if ($avisoDoPix !== null) {
                        $input['staff_note'] = trim(($input['staff_note'] ?? '')."\n".$avisoDoPix);
                    }
                }

                //Check if there is a open register, if no then redirect to Create Register screen.
                if (!$is_direct_sale && $this->cashRegisterUtil->countOpenedRegister() == 0) {
                    return redirect()->action([\App\Http\Controllers\CashRegisterController::class, 'create']);
                }

                $business_id = $request->session()->get('user.business_id');
                $user_id = $request->session()->get('user.id');
                $commsn_agnt_setting = $request->session()->get('business.sales_cmsn_agnt');

                $discount = ['discount_type' => $input['discount_type'],
                    'discount_amount' => $input['discount_amount'],
                ];
                $invoice_total = $this->productUtil->calculateInvoiceTotal($input['products'], $input['tax_rate_id'], $discount);

                if (!empty($request->input('transaction_date'))) {
                    // uf_datetime_input aceita o formato da empresa (o que o Blade manda, via
                    // uf_date) E o ISO cru que a tela React manda — antes o ISO quebrava aqui.
                    $input['transaction_date'] = $this->productUtil->comOsSegundos(
                        $this->productUtil->uf_datetime_input($request->input('transaction_date')), $transaction_before->getRawOriginal('transaction_date'));
                }

                $input['commission_agent'] = !empty($request->input('commission_agent')) ? $request->input('commission_agent') : null;
                if ($commsn_agnt_setting == 'logged_in_user') {
                    $input['commission_agent'] = $user_id;
                }

                if (isset($input['exchange_rate']) && $this->transactionUtil->num_uf($input['exchange_rate']) == 0) {
                    $input['exchange_rate'] = 1;
                }

                //Customer group details
                $contact_id = $request->get('contact_id', null);
                $cg = $this->contactUtil->getCustomerGroup($business_id, $contact_id);
                $input['customer_group_id'] = (empty($cg) || empty($cg->id)) ? null : $cg->id;

                //set selling price group id
                $price_group_id = $request->has('price_group') ? $request->input('price_group') : null;

                $input['is_suspend'] = isset($input['is_suspend']) && 1 == $input['is_suspend'] ? 1 : 0;
                if ($input['is_suspend']) {
                    $input['sale_note'] = !empty($input['additional_notes']) ? $input['additional_notes'] : null;
                }

                if ($status_before == 'draft' && !empty($request->input('invoice_scheme_id'))) {
                    $input['invoice_scheme_id'] = $request->input('invoice_scheme_id');
                }

                //Types of service
                if ($this->moduleUtil->isModuleEnabled('types_of_service')) {
                    $input['types_of_service_id'] = $request->input('types_of_service_id');
                    $price_group_id = !empty($request->input('types_of_service_price_group')) ? $request->input('types_of_service_price_group') : $price_group_id;
                    $input['packing_charge'] = !empty($request->input('packing_charge')) ?
                    $this->transactionUtil->num_uf($request->input('packing_charge')) : 0;
                    $input['packing_charge_type'] = $request->input('packing_charge_type');
                    $input['service_custom_field_1'] = !empty($request->input('service_custom_field_1')) ?
                    $request->input('service_custom_field_1') : null;
                    $input['service_custom_field_2'] = !empty($request->input('service_custom_field_2')) ?
                    $request->input('service_custom_field_2') : null;
                    $input['service_custom_field_3'] = !empty($request->input('service_custom_field_3')) ?
                    $request->input('service_custom_field_3') : null;
                    $input['service_custom_field_4'] = !empty($request->input('service_custom_field_4')) ?
                    $request->input('service_custom_field_4') : null;
                    $input['service_custom_field_5'] = !empty($request->input('service_custom_field_5')) ?
                    $request->input('service_custom_field_5') : null;
                    $input['service_custom_field_6'] = !empty($request->input('service_custom_field_6')) ?
                    $request->input('service_custom_field_6') : null;
                } elseif (isset($input['packing_charge'])) {
                    // UC-V457: com o tipo de serviço desligado na empresa, o valor já gravado volta em pt-BR ("5,0000").
                    $input['packing_charge'] = $this->transactionUtil->num_uf($input['packing_charge']);
                }

                $input['selling_price_group_id'] = $price_group_id;

                if ($this->transactionUtil->isModuleEnabled('tables')) {
                    $input['res_table_id'] = request()->get('res_table_id');
                }
                if ($this->transactionUtil->isModuleEnabled('service_staff')) {
                    $input['res_waiter_id'] = request()->get('res_waiter_id');
                }

                if ($this->transactionUtil->isModuleEnabled('kitchen')) {
                    $input['is_kitchen_order'] = request()->get('is_kitchen_order');
                }

                //upload document
                $document_name = $this->transactionUtil->uploadFile($request, 'sell_document', 'documents');
                if (!empty($document_name)) {
                    $input['document'] = $document_name;
                }

                if ($request->input('additional_expense_value_1') != '') {
                    $input['additional_expense_key_1'] = $request->input('additional_expense_key_1');
                    $input['additional_expense_value_1'] = $request->input('additional_expense_value_1');
                }

                if ($request->input('additional_expense_value_2') != '') {
                    $input['additional_expense_key_2'] = $request->input('additional_expense_key_2');
                    $input['additional_expense_value_2'] = $request->input('additional_expense_value_2');
                }

                if ($request->input('additional_expense_value_3') != '') {
                    $input['additional_expense_key_3'] = $request->input('additional_expense_key_3');
                    $input['additional_expense_value_3'] = $request->input('additional_expense_value_3');
                }

                if ($request->input('additional_expense_value_4') != '') {
                    $input['additional_expense_key_4'] = $request->input('additional_expense_key_4');
                    $input['additional_expense_value_4'] = $request->input('additional_expense_value_4');
                }
                $only_payment = !$is_direct_sale && !auth()->user()->can('sell.update') && auth()->user()->can('edit_pos_payment');

                //if edit pos not allowed and only edit payment allowed
                if ($only_payment) {
                    DB::beginTransaction();
                    $this->onlyUpdatePayment($transaction_before, $input);
                    DB::commit();

                    $can_print_invoice = auth()->user()->can('print_invoice');
                    $invoice_layout_id = $request->input('invoice_layout_id');

                    $receipt = $this->receiptContent($business_id, $input['location_id'], $transaction_before->id, null, false, true, $invoice_layout_id);
                    $msg = trans('purchase.payment_updated_success');

                    $output = ['success' => 1, 'msg' => $msg, 'receipt' => $receipt];

                    return $output;
                }

                $osDaVenda = app(\App\Services\Sells\ReservaDaOsNaVenda::class)->osDaEdicao($transaction_before, $input['repair_job_sheet_id'] ?? null); // UC-JSP-12

                $contadores = $transaction_before->status === $input['status'] ? null
                    : $this->transactionUtil->contadoresDaVenda((int) $business_id, $transaction_before->location_id, $input['status'], $input['invoice_scheme_id'] ?? null); // UC-VNUM-03
                $saldos = $transaction_before->status !== 'final' && $input['status'] !== 'final' ? [] : $this->productUtil->saldosDoPedido(array_merge(
                    $this->productUtil->variacoesDoPedido($input['products']), $this->transactionUtil->insumosDoPedido((int) $business_id, $input['products']),
                    DB::table('transaction_sell_lines')->where('transaction_id', $transaction_before->id)->pluck('variation_id')->all()), [$transaction_before->location_id, $input['location_id'] ?? null]);
                //Begin transaction
                \App\Support\GravacaoSimultanea::abrir(function () use ($business_id, $osDaVenda, $contadores, $transaction_before, $saldos) {
                    app(\App\Services\Sells\ReservaDaOsNaVenda::class)->travar((int) $business_id, ...$osDaVenda); // a OS antes do saldo
                    $contadores === null || $this->transactionUtil->travarContadores($contadores);
                    \App\Support\GravacaoSimultanea::travarLido($transaction_before); // a venda antes do saldo, como na devolução (UC-VNUM-04)
                    $this->productUtil->travarSaldosLidos($saldos);
                });

                $atrasoDaVenda = app(\App\Services\Loja\CobrancaDoAtraso::class); // UC-VLOJ-781
                $prazoAntes = $atrasoDaVenda->antesDaEdicao($transaction_before);
                $transaction = $this->transactionUtil->updateSellTransaction($id, $business_id, $input, $invoice_total, $user_id,
                    recebidas: $manterAusentes ? array_map('strval', array_keys($request->all())) : null);
                $atrasoDaVenda->conferirPrazo($prazoAntes, $transaction, $input);
                if ($viraVenda) {
                    $pixNoCaixa->usar($transaction, $input);
                }

                //update service staff timer
                if (!$is_direct_sale && $transaction->status == 'final') {
                    foreach ($input['products'] as $product_line) {
                        if (!empty($product_line['res_service_staff_id'])) {
                            $product = Product::find($product_line['product_id']);

                            if (!empty($product->preparation_time_in_minutes)) {
                                //if quantity not increase skip line
                                $quantity = $this->transactionUtil->num_uf($product_line['quantity']);
                                if (!empty($product_line['transaction_sell_lines_id'])) {
                                    $sl = TransactionSellLine::find($product_line['transaction_sell_lines_id']);

                                    if ($sl->quantity >= $quantity && $sl->res_service_staff_id == $product_line['res_service_staff_id']) {
                                        continue;
                                    }

                                    //if same service staff assigned quantity is only increased quantity
                                    if ($sl->res_service_staff_id == $product_line['res_service_staff_id']) {
                                        $quantity = $quantity - $sl->quantity;
                                    }
                                }

                                $service_staff = User::find($product_line['res_service_staff_id']);

                                $base_time = \Carbon::parse($transaction->transaction_date);
                                //is transaction date is past take base time as now
                                if ($base_time->lt(\Carbon::now())) {
                                    $base_time = \Carbon::now();
                                }

                                //if already assigned set base time as available_at
                                if (!empty($service_staff->available_at) && \Carbon::parse($service_staff->available_at)->gt(\Carbon::now())) {
                                    $base_time = \Carbon::parse($service_staff->available_at);
                                }

                                $total_minutes = $product->preparation_time_in_minutes * $quantity;

                                $service_staff->available_at = $base_time->addMinutes($total_minutes);
                                $service_staff->save();
                            }
                        }
                    }
                }

                // UC-VLOJ-532: lido antes de as linhas mexerem no saldo.
                $separacao = app(\App\Services\Loja\SeparacaoDaLoja::class);
                $guardadas = $transaction->type == 'sell' && $transaction->status == 'final'
                    ? $separacao->guardadas((int) $business_id, (int) $input['location_id'], array_values(array_unique(array_merge($this->productUtil->variacoesDoPedido($input['products']),
                        $this->transactionUtil->insumosDoPedido((int) $business_id, $input['products'], (int) $transaction->id)))), (int) $transaction->id, (int) ($input['repair_job_sheet_id'] ?? $transaction->getAttribute('repair_job_sheet_id') ?? 0)) : []; // UC-MODIF-16: com o insumo do adicional

                //Update Sell lines
                $itensAntes = app(\App\Services\Suprimentos\SeriesDaVenda::class)->itens((int) $transaction->id);
                $edicaoV3 = $request->input('origem_tela') === \App\Services\Sells\IniciarPipelineVendaV3::ORIGEM;
                $ordensDaVenda = app(\App\Contracts\Producao\OrdensDaVendaEditada::class); // UC-V467
                $osAntes = $edicaoV3 ? $ordensDaVenda->retrato((int) $business_id, (int) $transaction->id) : [];
                $deleted_lines = $this->transactionUtil->createOrUpdateSellLines($transaction, $input['products'], $input['location_id'], true, $status_before, manter_ausentes: $manterAusentes);

                // Venda V3 reaberta (US-SELL-081 · UC-V419/V420): medidas e produção de cada linha, na
                // mesma transação. Sem a marca (Edit, Blade, PDV) nada muda.
                if ($edicaoV3) {
                    app(\App\Services\Sells\MedidasDaLinhaV3::class)->gravar($transaction, $input['products'], $request->input('producao_linhas'));
                    $ordensDaVenda->acompanhar((int) $business_id, (int) $transaction->id, $osAntes, (int) $user_id);
                }

                // US-SELL-078: a edição mantém o ST de antes quando a tela não manda outro; se as
                // linhas mudaram o ST, a gravação é recusada com o valor certo (a edição ainda não
                // mostra o ST).
                app(\App\Services\Sells\IcmsStDaVenda::class)->conferirEGravar($transaction, (string) $request->input('icms_st_valor', (string) ($transaction->getOriginal('icms_st_valor') ?? '0')));

                //Update update lines
                $is_credit_sale = isset($input['is_credit_sale']) && $input['is_credit_sale'] == 1 ? true : false;

                $new_sales_order_ids = $transaction->sales_order_ids ?? [];
                $sales_order_ids = array_unique(array_merge($sales_order_ids, $new_sales_order_ids));

                if (!empty($sales_order_ids)) {
                    $this->transactionUtil->updateSalesOrderStatus($sales_order_ids);
                }

                if (!$transaction->is_suspend && !$is_credit_sale) {
                    //Add change return
                    $change_return['amount'] = $input['change_return'] ?? 0;
                    $change_return['is_return'] = 1;
                    if (!empty($input['change_return_id'])) {
                        $change_return['payment_id'] = $input['change_return_id'];
                    }
                    // UC-SEDIT-22: a tela Editar venda não mostra nem manda pagamento. Sem `payment` no pedido dela, os que
                    // existem ficam: antes, corrigir uma observação apagava o que a venda já tinha recebido.
                    $sem_pagamento_no_pedido = $request->boolean('calcular_total_no_servidor') && !$request->has('payment');
                    $input['payment'][] = $change_return;

                    if (!$is_direct_sale || auth()->user()->can('sell.payments')) {
                        $turno = app(\App\Services\Sells\TurnoDoCaixa::class);
                        $pago_antes = $turno->pagoPorForma($transaction);
                        $pagamentos_antes = $turno->pagamentosDe($transaction);
                        if ($status_before != 'final' && $transaction->status == 'final') {
                            $input['payment'] = \App\Services\Sells\TurnoDoCaixa::semTroco($input['payment'], (float) $transaction->final_total, fn ($v) => $this->transactionUtil->num_uf($v));
                        }
                        if (!$sem_pagamento_no_pedido) {
                            $this->transactionUtil->createOrUpdatePaymentLines($transaction, $input['payment']);
                        }

                        //Update cash register
                        if (!$is_direct_sale) {
                            $this->cashRegisterUtil->updateSellPayments($status_before, $transaction, $input['payment']);
                        } elseif ($status_before == 'final' && $transaction->status == 'draft') {
                            $turno->retirarVenda($transaction, (int) $user_id);
                        } elseif ($status_before != 'final' && $transaction->status == 'final') {
                            $turno->registrarVenda($transaction, (int) $user_id);
                        } elseif ($transaction->status == 'final') {
                            // UC-SCAIXA-20: a venda que está no turno e mudou de pagamento acerta o turno.
                            $turno->acertar($transaction, $pago_antes, (int) $user_id, $pagamentos_antes);
                        }
                    }
                }

                if ($request->session()->get('business.enable_rp') == 1) {
                    $this->transactionUtil->updateCustomerRewardPoints($contact_id, $transaction->rp_earned, $rp_earned_before, $transaction->rp_redeemed, $rp_redeemed_before);
                }

                Media::uploadMedia($business_id, $transaction, $request, 'shipping_documents', false, 'shipping_document');

                if ($transaction->type == 'sell') {

                    //Update payment status
                    // UC-FUNI-30: orçamento e rascunho sem pagamento não têm situação de pagamento, como na criação.
                    // Marcar 'due' aqui criava conta a receber de quem ainda não aprovou.
                    if ($transaction->status === 'draft' && ! $transaction->payment_lines()->exists()) {
                        $transaction->payment_status = null;
                        $transaction->save();
                    } else {
                        $payment_status = $this->transactionUtil->updatePaymentStatus($transaction->id, $transaction->final_total);
                        $transaction->payment_status = $payment_status;
                    }

                    //Update product stock
                    $this->productUtil->travarSaldos($this->productUtil->variacoesDoPedido($input['products']), [$input['location_id']]); // UC-VLOJ-25
                    $this->productUtil->adjustProductStockForInvoice($status_before, $transaction, $input);
                    $separacao->conferirGuardadas($guardadas);

                    //Allocate the quantity from purchase and add mapping of
                    //purchase & sell lines in
                    //transaction_sell_lines_purchase_lines table
                    $business_details = $this->businessUtil->getDetails($business_id);
                    $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

                    $business = ['id' => $business_id,
                        'accounting_method' => $request->session()->get('business.accounting_method'),
                        'location_id' => $input['location_id'],
                        'pos_settings' => $pos_settings,
                    ];
                    $this->transactionUtil->adjustMappingPurchaseSell($status_before, $transaction, $business, $deleted_lines);
                    $refazer->aplicar($transaction, $plano_antes, $input); // UC-VLOJ-598

                    //Auto send notification
                    $whatsapp_link = $this->notificationUtil->autoSendNotification($business_id, 'new_sale', $transaction, $transaction->contact);
                }

                $log_properties = [];
                if (isset($input['repair_completed_on'])) {
                    $completed_on = !empty($input['repair_completed_on']) ? $this->transactionUtil->uf_date($input['repair_completed_on'], true) : null;
                    if ($transaction->repair_completed_on != $completed_on) {
                        $log_properties['completed_on_from'] = $transaction->repair_completed_on;
                        $log_properties['completed_on_to'] = $completed_on;
                    }
                }

                $this->moduleUtil->getModuleData('after_sale_saved', ['transaction' => $transaction, 'input' => $input]);

                Media::uploadMedia($business_id, $transaction, $request, 'documents');

                $this->transactionUtil->activityLog($transaction, 'edited', $transaction_before);

                SellCreatedOrModified::dispatch($transaction);

                // UC-V422: orçamento da V3 que virou venda roda a ação de aprovar do processo do modelo
                // (a mesma do botão, pelo mesmo motor), na mesma transação. Só com a marca da V3; o
                // serviço não muda nada quando a venda não era orçamento ou não está em "orcamento".
                if ($request->input('origem_tela') === \App\Services\Sells\IniciarPipelineVendaV3::ORIGEM) {
                    $aprovar = app(\App\Services\Sells\AprovarOrcamentoConvertidoV3::class);
                    // UC-V481: a cópia nasce fora das etapas (`duplicateSell`) e, sem isto, a venda repetida nunca chegava à produção.
                    // Salva antes como rascunho, ela já está na etapa de orçamento (`iniciar` não repete) e ainda falta aprovar.
                    $copiaEmRascunho = $transaction_before->status === 'draft' && (int) $transaction_before->getRawOriginal('duplicated_from_id') > 0;
                    if ($copiaEmRascunho) {
                        app(\App\Services\Sells\IniciarPipelineVendaV3::class)->iniciar($transaction, (int) $request->session()->get('user.id'));
                        $aprovar->aprovarSeNasceuFechada($transaction, auth()->user());
                    } else {
                        $aprovar->aprovarSeConvertido($transaction_before, $transaction, auth()->user());
                    }
                }

                // UC-JUNICA-36: salvou a venda que a Jana preencheu; fecha só o rascunho desta pessoa, desta venda.
                // Sem volta: depois de salva, a quantidade mexeu em valor e estoque.
                if ($request->integer('rascunho') > 0) {
                    app(\App\Services\Jana\RascunhosAoLado::class)->fechar(
                        (int) $business_id, (int) auth()->id(), $request->integer('rascunho'), 'salvo',
                        \App\Services\Jana\ItemDaVendaAoLado::TIPO, (int) $transaction->id,
                    );
                }

                DB::commit();

                if ($request->input('is_save_and_print') == 1) {
                    $url = $this->transactionUtil->getInvoiceUrl($id, $business_id);

                    return redirect()->to($url . '?print_on_load=true');
                }

                $avisoDaSerie = app(\App\Services\Suprimentos\SeriesDaVenda::class)->aviso((int) $transaction->id, $itensAntes, $status_before === 'final'); // UC-SEDIT-48

                $msg = __('lang_v1.updated_success');
                $receipt = '';
                $can_print_invoice = auth()->user()->can('print_invoice');
                $invoice_layout_id = $request->input('invoice_layout_id');

                if ($input['status'] == 'draft' && $input['is_quotation'] == 0) {
                    $msg = trans('sale.draft_added');
                } elseif ($input['status'] == 'draft' && $input['is_quotation'] == 1) {
                    $msg = trans('lang_v1.quotation_updated');
                    if (!$is_direct_sale && $can_print_invoice) {
                        $receipt = $this->receiptContent($business_id, $input['location_id'], $transaction->id, null, false, true, $invoice_layout_id);
                    } else {
                        $receipt = '';
                    }
                } elseif ($input['status'] == 'final') {
                    $msg = trans('sale.pos_sale_updated');
                    if (!$is_direct_sale && $can_print_invoice) {
                        $receipt = $this->receiptContent($business_id, $input['location_id'], $transaction->id, null, false, true, $invoice_layout_id);
                    } else {
                        $receipt = '';
                    }
                }

                $output = $this->comAvisoDaSerie(['success' => 1, 'msg' => $msg, 'receipt' => $receipt], $avisoDaSerie);

                if (!empty($whatsapp_link)) {
                    $output['whatsapp_link'] = $whatsapp_link;
                }
            } else {
                $output = ['success' => 0,
                    'msg' => trans('messages.something_went_wrong'),
                ];
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());
            $output = ['success' => 0,
                // UC-DRAFT-05: a recusa por margem diz ao vendedor o que fazer.
                'msg' => ($e instanceof \App\Exceptions\AdvanceBalanceNotAvailable || $e instanceof \App\Exceptions\PurchaseSellMismatch || $e instanceof \App\Exceptions\MargemAbaixoDoMinimo || $e instanceof \App\Services\Loja\LojaException || $e instanceof \App\Services\Sells\PlanoDeParcelasInvalido || $e instanceof \App\Services\Sells\IcmsStDivergenteException || $e instanceof \App\Services\Sells\PrecoDaGraficaMudouException || $e instanceof \App\Exceptions\VendaMudou || $e instanceof \App\Exceptions\ProducaoJaComecou)
                    ? $e->getMessage() : (\App\Support\GravacaoSimultanea::mensagemDe($e) ?? __('messages.something_went_wrong')),
            ];
        }

        // Recusada cedo, a edição chega aqui sem ter gravado nada: o destino sai da venda como estava, ou da lista (antes, erro 500).
        $transaction ??= $transaction_before ?? null;

        // Recusa na tela React: volta para a edição com o motivo, e o que a pessoa digitou continua lá.
        if ($inertia && empty($output['success'])) {
            return back()->with('status', $output);
        }

        if (!$is_direct_sale && !$da_tela_v3) {
            return $output;
        } else {
            if (($input['status'] ?? '') == 'draft') {
                if (isset($input['is_quotation']) && $input['is_quotation'] == 1) {
                    return $this->depoisDeGravarOrcamento($request, (int) ($transaction->id ?? 0), $output);
                } else {
                    return redirect()
                        ->action([\App\Http\Controllers\SellController::class, 'getDrafts'])
                        ->with('status', $output);
                }
            } else {
                if (!empty($transaction->sub_type) && $transaction->sub_type == 'repair') {
                    return redirect()
                        ->action([\Modules\Repair\Http\Controllers\RepairController::class, 'index'])
                        ->with('status', $output);
                }

                if ($transaction?->type == 'sales_order') {
                    return redirect()
                        ->action([\App\Http\Controllers\SalesOrderController::class, 'index'])
                        ->with('status', $output);
                }

                return redirect()
                    ->action([\App\Http\Controllers\SellController::class, 'index'])
                    ->with('status', $output);
            }
        }
    }

    /**
     * Function to add/edit payments for a pos sale
     */
    private function onlyUpdatePayment($transaction, $input)
    {
        //Add change return
        $change_return = $this->dummyPaymentLine;
        if (!empty($input['payment']['change_return'])) {
            $change_return = $input['payment']['change_return'];
            unset($input['payment']['change_return']);
        }

        //Add change return
        $change_return['amount'] = $input['change_return'] ?? 0;
        $change_return['is_return'] = 1;
        if (!empty($input['change_return_id'])) {
            $change_return['payment_id'] = $input['change_return_id'];
        }
        $input['payment'][] = $change_return;
        $this->transactionUtil->createOrUpdatePaymentLines($transaction, $input['payment']);
        $this->cashRegisterUtil->updateSellPayments($transaction->status, $transaction, $input['payment']);

        //Update payment status
        $payment_status = $this->transactionUtil->updatePaymentStatus($transaction->id, $transaction->final_total);
        $transaction_before = $transaction;
        $transaction->payment_status = $payment_status;

        if ($payment_status == 'paid') {
            $transaction->is_suspend = 0;
            $transaction->save();
        }

        $this->transactionUtil->activityLog($transaction, 'payment_edited', $transaction_before);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return array<string, mixed>|void
     */
    public function destroy($id)
    {
        if (!auth()->user()->can('sell.delete') && !auth()->user()->can('direct_sell.delete') && !auth()->user()->can('so.delete')
            && !$this->transactionUtil->podeExcluirComoRascunho(auth()->user(), request()->session()->get('user.business_id'), $id)
            && !$this->transactionUtil->podeExcluirComoCotacao(auth()->user(), request()->session()->get('user.business_id'), $id)) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');
                // UC-VLOJ-641: apagar devolve a peça à loja da venda e apaga os pagamentos dela.
                $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) $business_id, 'excluir venda', $id);
                if ($lojaAlheia !== null) {
                    return ['success' => false, 'msg' => $lojaAlheia];
                }
                //Begin transaction
                DB::beginTransaction();

                $output = $this->transactionUtil->deleteSale($business_id, $id);

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

                $output['success'] = false;
                $output['msg'] = trans('messages.something_went_wrong');
            }

            return $output;
        }
    }

    public function getSalesOrderLines()
    {
        $business_id = request()->session()->get('user.business_id');
        $sales_order_id = request()->input('sales_order_id');
        $row_count = request()->get('product_row');
        $row_count = $row_count + 1;

        $sales_order = Transaction::where('business_id', $business_id)
            ->where('type', 'sales_order')
            ->with(['sell_lines'])
            ->find($sales_order_id);

        $html = '<table>';

        if (!empty($sales_order)) {
            foreach ($sales_order->sell_lines as $sell_line) {
                $quantity = $sell_line->quantity - $sell_line->so_quantity_invoiced;
                $sell_line->qty_available = $quantity;
                $sell_line->formatted_qty_available = $this->transactionUtil->num_f($quantity);
                $sell_line_row = $this->getSellLineRow($sell_line->variation_id, $sales_order->location_id, $quantity, $row_count, true, $sell_line);
                $html .= $sell_line_row['html_content'];
                $row_count++;
            }
        }
        $html .= '</table>';

        return [
            'html' => $html,
            'sales_order' => $sales_order,
        ];
    }

    private function getSellLineRow($variation_id, $location_id, $quantity, $row_count, $is_direct_sell, $so_line = null)
    {
        $business_id = request()->session()->get('user.business_id');
        $business_details = $this->businessUtil->getDetails($business_id);
        //Check for weighing scale barcode
        $weighing_barcode = request()->get('weighing_scale_barcode');

        $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

        $check_qty = !empty($pos_settings['allow_overselling']) ? false : true;

        $is_sales_order = request()->has('is_sales_order') && request()->input('is_sales_order') == 'true' ? true : false;
        $is_draft = request()->has('is_draft') && request()->input('is_draft') == 'true' ? true : false;

        if ($is_sales_order || !empty($so_line) || $is_draft) {
            $check_qty = false;
        }

        if (request()->input('disable_qty_alert') === 'true') {
            $pos_settings['allow_overselling'] = true;
        }

        $product = $this->productUtil->getDetailsFromVariation($variation_id, $business_id, $location_id, $check_qty);

        if (!isset($product->quantity_ordered)) {
            $product->quantity_ordered = $quantity;
        }

        // US-SELL-088: peça com reserva de outra venda ou OS leva a conta e o aviso na linha. Pedido de venda não baixa estoque.
        if (!$is_sales_order) {
            app(\App\Services\Estoque\PecaReservada::class)->nasLinhas((int) $business_id, (int) $location_id, [$product], (int) request()->input('venda_id', 0));
        }

        $product->secondary_unit_quantity = !isset($product->secondary_unit_quantity) ? 0 : $product->secondary_unit_quantity;

        $product->formatted_qty_available = $this->productUtil->num_f($product->qty_available, false, null, true);

        $sub_units = $this->productUtil->getSubUnits($business_id, $product->unit_id, false, $product->product_id);

        //Get customer group and change the price accordingly
        $customer_id = request()->get('customer_id', null);
        $cg = $this->contactUtil->getCustomerGroup($business_id, $customer_id);
        $percent = (empty($cg) || empty($cg->amount) || $cg->price_calculation_type != 'percentage') ? 0 : $cg->amount;
        $product->default_sell_price = $product->default_sell_price + ($percent * $product->default_sell_price / 100);
        $product->sell_price_inc_tax = $product->sell_price_inc_tax + ($percent * $product->sell_price_inc_tax / 100);

        $tax_dropdown = TaxRate::forBusinessDropdown($business_id, true, true);

        $enabled_modules = $this->transactionUtil->allModulesEnabled();

        //Get lot number dropdown if enabled
        $lot_numbers = [];
        if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
            $lot_number_obj = $this->transactionUtil->getLotNumbersFromVariation($variation_id, $business_id, $location_id, true);
            foreach ($lot_number_obj as $lot_number) {
                $lot_number->qty_formated = $this->productUtil->num_f($lot_number->qty_available);
                $lot_numbers[] = $lot_number;
            }
        }
        $product->lot_numbers = $lot_numbers;

        $purchase_line_id = request()->get('purchase_line_id');

        $price_group = request()->input('price_group');
        if (!empty($price_group)) {
            $variation_group_prices = $this->productUtil->getVariationGroupPrice($variation_id, $price_group, $product->tax_id);

            if (!empty($variation_group_prices['price_inc_tax'])) {
                $product->sell_price_inc_tax = $variation_group_prices['price_inc_tax'];
                $product->default_sell_price = $variation_group_prices['price_exc_tax'];
            }
        }

        $warranties = $this->__getwarranties();

        $output['success'] = true;
        $output['enable_sr_no'] = $product->enable_sr_no;

        $waiters = [];
        if ($this->productUtil->isModuleEnabled('service_staff') && !empty($pos_settings['inline_service_staff'])) {
            $waiters_enabled = true;
            $waiters = $this->productUtil->serviceStaffDropdown($business_id, $location_id);
        }

        $last_sell_line = null;
        if ($is_direct_sell) {
            $last_sell_line = $this->getLastSellLineForCustomer($variation_id, $customer_id, $location_id);
        }

        if (request()->get('type') == 'sell-return') {
            $output['html_content'] = view('sell_return.partials.product_row')
                ->with(compact('product', 'row_count', 'tax_dropdown', 'enabled_modules', 'sub_units'))
                ->render();
        } else {
            $is_cg = !empty($cg->id) ? true : false;

            $discount = $this->productUtil->getProductDiscount($product, $business_id, $location_id, $is_cg, $price_group, $variation_id);

            if ($is_direct_sell) {
                $edit_discount = auth()->user()->can('edit_product_discount_from_sale_screen');
                $edit_price = auth()->user()->can('edit_product_price_from_sale_screen');
            } else {
                $edit_discount = auth()->user()->can('edit_product_discount_from_pos_screen');
                $edit_price = auth()->user()->can('edit_product_price_from_pos_screen');
            }

            $output['html_content'] = view('sale_pos.product_row')
                ->with(compact('product', 'row_count', 'tax_dropdown', 'enabled_modules', 'pos_settings', 'sub_units', 'discount', 'waiters', 'edit_discount', 'edit_price', 'purchase_line_id', 'warranties', 'quantity', 'is_direct_sell', 'so_line', 'is_sales_order', 'last_sell_line'))
                ->render();
        }

        return $output;
    }

    /**
     * Finds last sell line of a variation for the customer for a location
     */
    private function getLastSellLineForCustomer($variation_id, $customer_id, $location_id)
    {
        $sell_line = TransactionSellLine::join('transactions as t', 't.id', '=', 'transaction_sell_lines.transaction_id')
            ->where('t.location_id', $location_id)
            ->where('t.contact_id', $customer_id)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->where('transaction_sell_lines.variation_id', $variation_id)
            ->orderBy('t.transaction_date', 'desc')
            ->select('transaction_sell_lines.*')
            ->first();

        return $sell_line;
    }

    /**
     * Returns the HTML row for a product in POS
     *
     * @param  int  $variation_id
     * @param  int  $location_id
     * @return \Illuminate\Http\Response
     */
    public function getProductRow($variation_id, $location_id)
    {
        $output = [];

        try {
            $row_count = request()->get('product_row');
            $row_count = $row_count + 1;
            $quantity = request()->get('quantity', 1);
            $weighing_barcode = request()->get('weighing_scale_barcode', null);

            $is_direct_sell = false;
            if (request()->get('is_direct_sell') == 'true') {
                $is_direct_sell = true;
            }

            if ($variation_id == 'null' && !empty($weighing_barcode)) {
                $product_details = $this->__parseWeighingBarcode($weighing_barcode);
                if ($product_details['success']) {
                    $variation_id = $product_details['variation_id'];
                    $quantity = $product_details['qty'];
                } else {
                    $output['success'] = false;
                    $output['msg'] = $product_details['msg'];

                    return $output;
                }
            }

            $output = $this->getSellLineRow($variation_id, $location_id, $quantity, $row_count, $is_direct_sell);

            if ($this->transactionUtil->isModuleEnabled('modifiers') && !$is_direct_sell) {
                $variation = Variation::find($variation_id);
                $business_id = request()->session()->get('user.business_id');
                $this_product = Product::where('business_id', $business_id)
                    ->with(['modifier_sets'])
                    ->find($variation->product_id);
                if (count($this_product->modifier_sets) > 0) {
                    $product_ms = $this_product->modifier_sets;
                    $output['html_modifier'] = view('restaurant.product_modifier_set.modifier_for_product')
                        ->with(compact('product_ms', 'row_count'))->render();
                }
            }
        } catch (\Exception $e) {
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

            $output['success'] = false;
            $output['msg'] = __('lang_v1.item_out_of_stock');
        }

        return $output;
    }

    /**
     * Returns the HTML row for a payment in POS
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getPaymentRow(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');

        $row_index = $request->input('row_index');
        $location_id = $request->input('location_id');
        $removable = true;
        $payment_types = app(\App\Services\Sells\FormaDePagamento::class)
            ->semVagaTresSemNome($this->productUtil->payment_types($location_id, true), (int) $business_id);

        $payment_line = $this->dummyPaymentLine;

        //Accounts
        $accounts = [];
        if ($this->moduleUtil->isModuleEnabled('account')) {
            $accounts = Account::forDropdown($business_id, true, false, true);
        }

        return view('sale_pos.partials.payment_row')
            ->with(compact('payment_types', 'row_index', 'removable', 'payment_line', 'accounts'));
    }

    /**
     * Returns recent transactions
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getRecentTransactions(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $user_id = $request->session()->get('user.id');
        $transaction_status = $request->get('status');

        $register = $this->cashRegisterUtil->getCurrentCashRegister($user_id);

        $query = Transaction::where('business_id', $business_id)
            ->where('transactions.created_by', $user_id)
            ->where('transactions.type', 'sell')
            ->where('is_direct_sale', 0);

        if ($transaction_status == 'final') {
            //Commented as credit sales not showing
            // if (!empty($register->id)) {
            //     $query->leftjoin('cash_register_transactions as crt', 'transactions.id', '=', 'crt.transaction_id')
            //     ->where('crt.cash_register_id', $register->id);
            // }
        }

        if ($transaction_status == 'quotation') {
            $query->where('transactions.status', 'draft')
                ->where('sub_status', 'quotation');
        } elseif ($transaction_status == 'draft') {
            $query->where('transactions.status', 'draft')
                ->whereNull('sub_status');
        } else {
            $query->where('transactions.status', $transaction_status);
        }

        $transaction_sub_type = $request->get('transaction_sub_type');
        if (!empty($transaction_sub_type)) {
            $query->where('transactions.sub_type', $transaction_sub_type);
        } else {
            $query->where('transactions.sub_type', null);
        }

        $transactions = $query->orderBy('transactions.created_at', 'desc')
            ->groupBy('transactions.id')
            ->select('transactions.*')
            ->with(['contact', 'table'])
            ->limit(10)
            ->get();

        return view('sale_pos.partials.recent_transactions')
            ->with(compact('transactions', 'transaction_sub_type'));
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
                    ->queImprimePara(auth()->user()) // UC-SIDX-14
                    ->with(['location'])
                    ->first();

                if (empty($transaction)) {
                    return $output;
                }

                $printer_type = 'browser';
                if (!empty(request()->input('check_location')) && request()->input('check_location') == true) {
                    $printer_type = $transaction->location->receipt_printer_type;
                }

                $is_package_slip = !empty($request->input('package_slip')) ? true : false;
                $is_delivery_note = !empty($request->input('delivery_note')) ? true : false;

                $invoice_layout_id = $transaction->is_direct_sale ? $transaction->location->sale_invoice_layout_id : null;
                $receipt = $this->receiptContent($business_id, $transaction->location_id, $transaction_id, $printer_type, $is_package_slip, false, $invoice_layout_id, $is_delivery_note);

                if (!empty($receipt)) {
                    $output = ['success' => 1, 'receipt' => $receipt];
                }
            } catch (\Exception $e) {
                \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

                $output = ['success' => 0,
                    'msg' => trans('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    /**
     * Gives suggetion for product based on category
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getProductSuggestion(Request $request)
    {
        if ($request->ajax()) {
            $category_id = $request->get('category_id');
            $brand_id = $request->get('brand_id');
            $location_id = $request->get('location_id');
            $term = $request->get('term');

            $check_qty = false;
            $business_id = $request->session()->get('user.business_id');
            $business = $request->session()->get('business');
            $pos_settings = empty($business->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business->pos_settings, true);

            $products = Variation::join('products as p', 'variations.product_id', '=', 'p.id')
                ->join('product_locations as pl', 'pl.product_id', '=', 'p.id')
                ->join('units as u', 'p.unit_id', '=', 'u.id')
                ->leftjoin(
                    'variation_location_details AS VLD',
                    function ($join) use ($location_id) {
                        $join->on('variations.id', '=', 'VLD.variation_id');

                        //Include Location
                        if (!empty($location_id)) {
                            $join->where(function ($query) use ($location_id) {
                                $query->where('VLD.location_id', '=', $location_id);
                                //Check null to show products even if no quantity is available in a location.
                                //TODO: Maybe add a settings to show product not available at a location or not.
                                $query->orWhereNull('VLD.location_id');
                            });
                        }
                    }
                )
                ->where('p.business_id', $business_id)
                ->where('p.type', '!=', 'modifier')
                ->where('p.is_inactive', 0)
                ->where('p.not_for_selling', 0)
            //Hide products not available in the selected location
                ->where(function ($q) use ($location_id) {
                    $q->where('pl.location_id', $location_id);
                });

            //Include search
            if (!empty($term)) {
                $products->where(function ($query) use ($term) {
                    $query->where('p.name', 'like', '%' . $term . '%');
                    $query->orWhere('sku', 'like', '%' . $term . '%');
                    $query->orWhere('sub_sku', 'like', '%' . $term . '%');
                    $query->orWhere('variations.ean', 'like', '%' . $term . '%');
                });
            }

            //Include check for quantity
            if ($check_qty) {
                $products->where('VLD.qty_available', '>', 0);
            }

            if (!empty($category_id) && ($category_id != 'all')) {
                $products->where(function ($query) use ($category_id) {
                    $query->where('p.category_id', $category_id);
                    $query->orWhere('p.sub_category_id', $category_id);
                });
            }
            if (!empty($brand_id) && ($brand_id != 'all')) {
                $products->where('p.brand_id', $brand_id);
            }

            if (!empty($request->get('is_enabled_stock'))) {
                $is_enabled_stock = 0;
                if ($request->get('is_enabled_stock') == 'product') {
                    $is_enabled_stock = 1;
                }

                $products->where('p.enable_stock', $is_enabled_stock);
            }

            if (!empty($request->get('repair_model_id'))) {
                $products->where('p.repair_model_id', $request->get('repair_model_id'));
            }

            $products = $products->select(
                'p.id as product_id',
                'p.name',
                'p.type',
                'p.enable_stock',
                'p.image as product_image',
                'variations.id',
                'variations.name as variation',
                'VLD.qty_available',
                'variations.default_sell_price as selling_price',
                'variations.sub_sku',
                'u.short_name as unit'
            )
                ->with(['media', 'group_prices'])
                ->orderBy('p.name', 'asc')
                ->paginate(50);

            $price_groups = SellingPriceGroup::where('business_id', $business_id)->active()->pluck('name', 'id');

            $allowed_group_prices = [];
            foreach ($price_groups as $key => $value) {
                if (auth()->user()->can('selling_price_group.' . $key)) {
                    $allowed_group_prices[$key] = $value;
                }
            }

            $show_prices = !empty($pos_settings['show_pricing_on_product_sugesstion']);

            return view('sale_pos.partials.product_list')
                ->with(compact('products', 'allowed_group_prices', 'show_prices'));
        }
    }

    /**
     * Shows invoice url.
     *
     * @param  int  $id
     * @return \Illuminate\Contracts\View\View|\Illuminate\Http\JsonResponse|void
     */
    public function showInvoiceUrl($id)
    {
        // if (!auth()->user()->can('sell.update')) {
        //     abort(403, 'Unauthorized action.');
        // }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $transaction = Transaction::where('business_id', $business_id)
                ->queImprimePara(auth()->user()) // UC-SIDX-14: o link público mostra a venda inteira
                ->findorfail($id);
            $url = $this->transactionUtil->getInvoiceUrl($id, $business_id);
            if (request()->wantsJson()) { // Lista do POS em React: copia o link (UC-POS-12)
                return response()->json(['url' => $url]);
            }

            return view('sale_pos.partials.invoice_url_modal')
                ->with(compact('transaction', 'url'));
        }
    }

    /**
     * Shows invoice to guest user.
     *
     * @param  string  $token
     * @return \Illuminate\Http\Response
     */
    public function showInvoice($token)
    {
        $transaction = Transaction::where('invoice_token', $token)->with(['business', 'location'])->first();

        if (!empty($transaction)) {
            // US-SELL-070 · UC-FLX-04 — termômetro de acesso da proposta. Falha ao gravar não
            // pode derrubar a página do cliente (o recorder já engole; o try daqui cobre o container).
            try {
                app(\App\Services\Sells\QuoteAccessRecorder::class)->record($transaction, request());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('quote_access.record_failed', ['transaction_id' => (int) $transaction->id]);
            }

            $invoice_layout_id = $transaction->is_direct_sale ? $transaction->location->sale_invoice_layout_id : null;

            $receipt = $this->receiptContent($transaction->business_id, $transaction->location_id, $transaction->id, 'browser', false, false, $invoice_layout_id);
            $pos_settings = empty($transaction->business->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($transaction->business->pos_settings, true);
            $payment_link = '';
            // UC-VSHOW-49: a bonificação não cobra, então não oferece "Pagar".
            if (!empty($pos_settings['enable_payment_link']) && $transaction->payment_status != 'paid' && ! \App\Services\Sells\CobrancaDaVenda::semCobranca($transaction)) {
                $payment_link = $this->transactionUtil->getInvoicePaymentLink($transaction->id, $transaction->business_id);
            }

            $title = $transaction->business->name . ' | ' . $transaction->invoice_no;

            return view('sale_pos.partials.show_invoice')
                ->with(compact('receipt', 'title', 'payment_link'));
        } else {
            exit(__('messages.something_went_wrong'));
        }
    }

    /**
     * Allows payment for the invoice by guest user.
     *
     * @param  string  $token
     * @return \Illuminate\Http\Response
     */
    public function invoicePayment($token)
    {
        $transaction = Transaction::where('invoice_token', $token)->with(['business', 'contact', 'location'])->firstOrFail();
        $business = $transaction->business;
        $business_details = $this->businessUtil->getDetails($business->id);
        $pos_settings = empty($business->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business->pos_settings, true);

        if ($transaction->status == 'final' && !empty($pos_settings['enable_payment_link']) && ! \App\Services\Sells\CobrancaDaVenda::semCobranca($transaction)) {
            $title = $transaction->business->name . ' | ' . $transaction->invoice_no;
            $financeiro = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
            $paid_amount = $financeiro->pagoNaTela((int) $transaction->business_id, (int) $transaction->id, (float) $this->transactionUtil->getTotalPaid($transaction->id), (float) $transaction->final_total);
            $total_payable = $financeiro->falta((int) $transaction->business_id, (int) $transaction->id, $transaction->final_total) / 100;

            $total_payable_formatted = $this->transactionUtil->num_f($total_payable, true, $business_details);
            $date_formatted = $this->transactionUtil->format_date($transaction->transaction_date, true, $business_details);
            $total_amount = $this->transactionUtil->num_f($transaction->final_total, true, $business_details);
            $total_paid = $this->transactionUtil->num_f($paid_amount, true, $business_details);
            // Nada a pagar por aqui, mas ainda devida: o que falta foi para uma cobrança que junta várias contas.
            $em_outra_cobranca = $total_payable > 0 ? 0 : $financeiro->divida((int) $transaction->business_id, (int) $transaction->id, $transaction->final_total) / 100;
            $em_outra_cobranca = $em_outra_cobranca > 0 ? $this->transactionUtil->num_f($em_outra_cobranca, true, $business_details) : null;

            return view('sale_pos.partials.guest_payment_form')
                ->with(compact('em_outra_cobranca', 'transaction', 'title', 'pos_settings', 'total_payable', 'total_payable_formatted', 'date_formatted', 'total_amount', 'total_paid', 'business_details'));
        } else {
            exit(__('messages.something_went_wrong'));
        }
    }

    public function pay_razorpay($transaction, $total_payable, $request)
    {
        $pos_settings = empty($transaction->business->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($transaction->business->pos_settings, true);

        $razorpay_payment_id = $this->codigoDaPagina($request->input('razorpay_payment_id'));
        \App\Support\Pagamento\RazorpayComPrazo::ligar();
        $razorpay_api = new Api($pos_settings['razor_pay_key_id'], $pos_settings['razor_pay_key_secret']);
        $payment = $razorpay_api->payment->fetch($razorpay_payment_id)->capture(['amount' => (int) round($total_payable * 100)]); // Captures a payment

        if (empty($payment->error_code)) {
            return $payment->id;
        } else {
            $error_description = $payment->error_description;

            \Log::emergency($payment->error_description);
            throw new \Exception($error_description);
        }
    }

    /** O código que a página da operadora devolve: letras, números e sublinhado. */
    private function codigoDaPagina(mixed $codigo): string
    {
        return is_string($codigo) && preg_match('/\A[A-Za-z0-9_]{1,255}\z/', $codigo) === 1 ? $codigo
            : throw new \InvalidArgumentException('Link de pagamento: código da operadora fora do formato.');
    }

    /** Moedas que a Stripe recebe inteiras, sem multiplicar por cem. A página do link usa a mesma lista. */
    public const MOEDAS_SEM_CENTAVOS = ['bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'];

    public function pay_stripe($transaction, $total_payable, $request)
    {
        $pos_settings = empty($transaction->business->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($transaction->business->pos_settings, true);

        $cartao = $this->codigoDaPagina($request->input('stripeToken'));
        Stripe::setApiKey($pos_settings['stripe_secret_key']);
        // A venda fica travada durante a cobrança: a operadora responde logo ou desiste, antes de a fila do banco estourar.
        \Stripe\HttpClient\CurlClient::instance()->setTimeout(20)->setConnectTimeout(10);
        Stripe::setMaxNetworkRetries(1);

        $metadata = ['stripe_email' => $request->stripeEmail];

        $business_details = $this->businessUtil->getDetails($transaction->business->id);

        $moeda = strtolower($business_details->currency_code);

        // A chave de repetição é da venda com aquele cartão: o mesmo envio repetido devolve a mesma cobrança, e outro
        // cartão, depois de uma recusa, cobra de novo.
        $charge = Charge::create([
            'amount' => (int) round($total_payable * (in_array($moeda, self::MOEDAS_SEM_CENTAVOS, true) ? 1 : 100)),
            'currency' => $moeda,
            'source' => $cartao,
            'metadata' => $metadata,
        ], ['idempotency_key' => 'venda-' . $transaction->id . '-' . hash('sha256', $cartao)]);

        return $charge->id;
    }

    /**
     * Recebe o pagamento feito na página `/pay/{token}`. A venda vem do mesmo link da página.
     */
    public function confirmPayment(string $token, Request $request)
    {
        $transaction = Transaction::where('invoice_token', $token)->where('type', 'sell')->where('status', 'final')
            ->with(['business'])->firstOrFail();
        $pos_settings = json_decode((string) \App\Business::whereKey($transaction->business_id)->value('pos_settings'), true);
        abort_if(empty($pos_settings['enable_payment_link']) || ! in_array($request->input('gateway'), ['razorpay', 'stripe'], true), 404);
        $payment_link = route('invoice_payment', ['token' => $token]);

        $financeiro = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
        $financeiro::temTitulos(); // antes da transação: é leitura comum
        $payment_id = null;

        // Um envio por venda de cada vez, até o fim: o segundo (duas abas, dois toques) espera o primeiro, encontra a venda
        // paga e não cobra o cartão de novo, mesmo que a gravação do primeiro precise ser repetida.
        $vez = DB::connection()->getDriverName() === 'mysql' ? 'link-' . sha1(DB::getDatabaseName() . $transaction->id) : null;
        if ($vez !== null && (int) DB::selectOne('SELECT GET_LOCK(?, 45) AS ok', [$vez], false)->ok !== 1) {
            return redirect($payment_link)->with('status', ['success' => 0, 'msg' => 'Outro pagamento desta venda está em andamento. Espere um minuto e abra o link de novo. Nada foi cobrado agora.']);
        }

        $gravar = function (float $valor) use ($financeiro, $transaction, $request, &$payment_id): void {
            $financeiro->travar((int) $transaction->business_id, (int) $transaction->id); // agora os títulos, que o pagamento vai baixar
            if (TransactionPayment::where('transaction_id', $transaction->id)->where('note', $payment_id)->exists()) {
                return; // a primeira tentativa entrou, e só a resposta do banco se perdeu
            }
            $ref_count = $this->transactionUtil->setAndGetReferenceCount('sell_payment', $transaction->business_id);

            TransactionPayment::create([
                'paid_on' => \Carbon::now()->toDateTimeString(),
                'transaction_id' => $transaction->id,
                'amount' => $valor,
                'payment_for' => $transaction->contact_id,
                'method' => 'cash',
                'note' => $payment_id,
                'paid_through_link' => 1,
                'gateway' => $request->gateway,
                'business_id' => $transaction->business_id,
                'payment_ref_no' => $this->transactionUtil->generateReferenceNumber('sell_payment', $ref_count, $transaction->business_id),
            ]);

            $antes = $transaction->replicate();
            $transaction->payment_status = $this->transactionUtil->updatePaymentStatus($transaction->id, $transaction->final_total);
            $this->transactionUtil->activityLog($transaction, 'payment_edited', $antes);
        };

        try {
            // A linha da venda fica travada do "quanto falta" até o pagamento gravado: quem recebe no caixa ou no
            // Financeiro espera. Os títulos não: ver `travarConta()`.
            DB::beginTransaction();
            $financeiro->travarConta((int) $transaction->business_id, (int) $transaction->id);
            $transaction->refresh();

            // O que ainda falta, contando o que o Financeiro já recebeu: a venda recebida lá não é cobrada de novo no cartão.
            $total_payable = $financeiro->falta((int) $transaction->business_id, (int) $transaction->id, $transaction->final_total) / 100;
            if ($transaction->status !== 'final' || $total_payable <= 0) {
                $devida = $financeiro->divida((int) $transaction->business_id, (int) $transaction->id, $transaction->final_total) > 0;
                DB::rollBack();

                return redirect($payment_link)->with('status', ['success' => 0, 'msg' => match (true) {
                    $transaction->status !== 'final' => 'Esta venda mudou e não pode ser paga por aqui. Fale com a loja. Nada foi cobrado.',
                    $devida => 'O que falta desta venda foi juntado a outra cobrança. Fale com a loja para pagar. Nada foi cobrado.',
                    default => 'Esta venda já está paga. Nada foi cobrado.',
                }]);
            }

            $pay_function = 'pay_' . $request->gateway;

            $payment_id = $this->$pay_function($transaction, $total_payable, $request);

            if (!empty($payment_id)) {
                try {
                    $gravar($total_payable);
                    DB::commit();
                } catch (\Throwable $e) {
                    // O cartão já foi cobrado: um impasse ou uma espera no banco não pode deixar o pagamento de fora.
                    DB::rollBack();
                    \Log::warning('Link de pagamento: gravando de novo o que o cartão já pagou', ['transaction_id' => (int) $transaction->id, 'motivo' => $e->getMessage()]);
                    DB::transaction(fn () => $gravar($total_payable), 3);
                }

                $output = [
                    'success' => 1,
                    'msg' => __('purchase.payment_added_success'),
                ];
            } else {
                DB::rollBack();
                $output = [
                    'success' => 0,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());
            $output = [
                'success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
            if (!empty($payment_id)) {
                // O cartão foi cobrado e o pagamento não entrou na venda: quem paga não pode tentar de novo.
                \Log::critical('Link de pagamento: cobrança feita e não lançada na venda', ['business_id' => (int) $transaction->business_id, 'transaction_id' => (int) $transaction->id, 'gateway' => $request->gateway, 'cobranca' => $payment_id]);
                $output['msg'] = 'O cartão foi cobrado, mas o pagamento ainda não entrou na venda. Não pague de novo: fale com a loja e informe o código ' . $payment_id . '.';
            } elseif ($e instanceof \Stripe\Exception\ApiConnectionException || $e instanceof \WpOrg\Requests\Exception) {
                $output['msg'] = 'A operadora do cartão não respondeu. Antes de tentar de novo, veja no aplicativo do cartão se a cobrança apareceu.';
            }
        } finally {
            if ($vez !== null) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS ok', [$vez], false);
            }
        }

        return redirect($payment_link)->with('status', $output);
    }

    /**
     * Display a listing of the recurring invoices.
     *
     * @return \Illuminate\Http\Response
     */
    public function listSubscriptions()
    {
        if (!auth()->user()->can('sell.view') && !auth()->user()->can('direct_sell.access')) {
            abort(403, 'Unauthorized action.');
        }

        // Cutover pelo menu · thread 02 (D1 [W] 2026-10-07): React é o padrão, `?classico=1`
        // mantém o Blade — molde `UnitController@index`. A decisão vem ANTES do ramo `ajax()`:
        // o Inertia manda `X-Requested-With` junto do `X-Inertia`, e com o `ajax()` primeiro a
        // visita Inertia recebia o JSON do DataTable (§5 2026-09-08).
        $telaReact = ! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia'));

        if (! $telaReact && request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $sells = Transaction::leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')
                ->leftJoin('transaction_payments as tp', 'transactions.id', '=', 'tp.transaction_id')
                ->join(
                    'business_locations AS bl',
                    'transactions.location_id',
                    '=',
                    'bl.id'
                )
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', 'sell')
                ->where('transactions.status', 'final')
                ->where('transactions.is_recurring', 1)
                ->select(
                    'transactions.id',
                    'transactions.transaction_date',
                    'transactions.is_direct_sale',
                    'transactions.invoice_no',
                    'contacts.name',
                    'transactions.subscription_no',
                    'bl.name as business_location',
                    'transactions.recur_parent_id',
                    'transactions.recur_stopped_on',
                    'transactions.is_recurring',
                    'transactions.recur_interval',
                    'transactions.recur_interval_type',
                    'transactions.recur_repetitions',
                    'transactions.subscription_repeat_on'
                )->with(['subscription_invoices']);

            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $sells->whereIn('transactions.location_id', $permitted_locations);
            }

            if (!empty(request()->start_date) && !empty(request()->end_date)) {
                $start = request()->start_date;
                $end = request()->end_date;
                $sells->whereDate('transactions.transaction_date', '>=', $start)
                    ->whereDate('transactions.transaction_date', '<=', $end);
            }
            if (!empty(request()->contact_id)) {
                $sells->where('transactions.contact_id', request()->contact_id);
            }
            $datatable = Datatables::of($sells)
                ->addColumn(
                    'action',
                    function ($row) {
                        $html = '';

                        if ($row->is_recurring == 1 && auth()->user()->can('sell.update')) {
                            $link_text = !empty($row->recur_stopped_on) ? __('lang_v1.start_subscription') : __('lang_v1.stop_subscription');
                            $link_class = !empty($row->recur_stopped_on) ? 'btn-success' : 'btn-danger';

                            $html .= '<a href="' . action([\App\Http\Controllers\SellPosController::class, 'toggleRecurringInvoices'], [$row->id]) . '" class="toggle_recurring_invoice btn btn-xs ' . $link_class . '"><i class="fa fa-power-off"></i> ' . $link_text . '</a>';

                            if ($row->is_direct_sale == 0) {
                                $html .= '<a target="_blank" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary" href="' . action([\App\Http\Controllers\SellPosController::class, 'edit'], [$row->id]) . '"><i class="glyphicon glyphicon-edit"></i> ' . __('messages.edit') . '</a>';
                            } else {
                                $html .= '<a target="_blank" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary" href="' . action([\App\Http\Controllers\SellController::class, 'edit'], [$row->id]) . '"><i class="glyphicon glyphicon-edit"></i> ' . __('messages.edit') . '</a>';
                            }

                            if (auth()->user()->can('direct_sell.delete') || auth()->user()->can('sell.delete')) {
                                $html .= '&nbsp;<a href="' . action([\App\Http\Controllers\SellPosController::class, 'destroy'], [$row->id]) . '" class="delete-sale tw-dw-btn tw-dw-btn-outline tw-dw-btn-xs tw-dw-btn-error"><i class="fas fa-trash"></i> ' . __('messages.delete') . '</a>';
                            }
                        }

                        return $html;
                    }
                )
                ->removeColumn('id')
                // A Page React (Sells/Subscriptions) lê o id pelo DT_RowId: o `removeColumn('id')`
                // acima tira o `id` da saída, e sem ele pausar/retomar e o Enter na linha não
                // sabiam qual assinatura era. As duas colunas cruas abaixo também são dela: o
                // `transaction_date` sai no formato do business (d/m/Y), que o `Date` do navegador
                // lê como m/d/Y, e o `recur_interval` sai como texto ("1Mês"), não como número.
                ->setRowId('id')
                ->addColumn('transaction_date_iso', fn ($row) => \Carbon::parse($row->transaction_date)->format('Y-m-d'))
                ->addColumn('recur_interval_num', fn ($row) => (int) $row->recur_interval)
                ->editColumn('transaction_date', '{{@format_date($transaction_date)}}')
                ->editColumn('recur_interval', function ($row) {
                    $type = $row->recur_interval == 1 ? Str::singular(__('lang_v1.' . $row->recur_interval_type)) : __('lang_v1.' . $row->recur_interval_type);
                    $recur_interval = $row->recur_interval . $type;

                    if ($row->recur_interval_type == 'months' && !empty($row->subscription_repeat_on)) {
                        $recur_interval .= '<br><small class="text-muted">' .
                        __('lang_v1.repeat_on') . ': ' . str_ordinal($row->subscription_repeat_on);
                    }

                    return $recur_interval;
                })
                ->editColumn('recur_repetitions', function ($row) {
                    return !empty($row->recur_repetitions) ? $row->recur_repetitions : '-';
                })
                ->addColumn('subscription_invoices', function ($row) {
                    $invoices = [];
                    if (!empty($row->subscription_invoices)) {
                        $invoices = $row->subscription_invoices->pluck('invoice_no')->toArray();
                    }

                    $html = '';
                    $count = 0;
                    if (!empty($invoices)) {
                        $imploded_invoices = '<span class="label bg-info">' . implode('</span>, <span class="label bg-info">', $invoices) . '</span>';
                        $count = count($invoices);
                        $html .= '<small>' . $imploded_invoices . '</small>';
                    }
                    if ($count > 0) {
                        $html .= '<br><small class="text-muted">' .
                        __('sale.total') . ': ' . $count . '</small>';
                    }

                    return $html;
                })
                ->addColumn('last_generated', function ($row) {
                    if (!empty($row->subscription_invoices)) {
                        $last_generated_date = $row->subscription_invoices->max('created_at');
                    }

                    return !empty($last_generated_date) ? $last_generated_date->diffForHumans() : '';
                })
                ->addColumn('upcoming_invoice', function ($row) {
                    if (empty($row->recur_stopped_on)) {
                        $last_generated = !empty(count($row->subscription_invoices))?\Carbon::parse($row->subscription_invoices->max('transaction_date')) : \Carbon::parse($row->transaction_date);
                        $last_generated_string = $last_generated->format('Y-m-d');
                        $last_generated = \Carbon::parse($last_generated_string);

                        if ($row->recur_interval_type == 'days') {
                            $upcoming_invoice = $last_generated->addDays($row->recur_interval);
                        } elseif ($row->recur_interval_type == 'months') {
                            if (!empty($row->subscription_repeat_on)) {
                                $last_generated_string = $last_generated->format('Y-m');
                                $last_generated = \Carbon::parse($last_generated_string . '-' . $row->subscription_repeat_on);
                            }

                            $upcoming_invoice = $last_generated->addMonths($row->recur_interval);
                        } elseif ($row->recur_interval_type == 'years') {
                            $upcoming_invoice = $last_generated->addYears($row->recur_interval);
                        }
                    }

                    return !empty($upcoming_invoice) ? $this->transactionUtil->format_date($upcoming_invoice) : '';
                })
                ->rawColumns(['action', 'subscription_invoices', 'recur_interval'])
                ->make(true);

            return $datatable;
        }

        // Wave 1 W1-A — Page React; com `request()->header('X-Inertia')` ou GET comum (ver acima).
        if ($telaReact) {
            $business_id = request()->session()->get('user.business_id');

            $recurringBase = Transaction::where('business_id', $business_id)
                ->where('type', 'sell')
                ->where('status', 'final')
                ->where('is_recurring', 1);

            $kpis = [
                'total' => (int) (clone $recurringBase)->count(),
                'active' => (int) (clone $recurringBase)->whereNull('recur_stopped_on')->count(),
                'stopped' => (int) (clone $recurringBase)->whereNotNull('recur_stopped_on')->count(),
            ];

            return Inertia::render('Sells/Subscriptions', [
                'kpis' => $kpis,
                'filters' => [
                    'customers' => Inertia::defer(fn () => \App\Contact::customersDropdown($business_id, false)),
                ],
                'permissions' => [
                    'update' => auth()->user()->can('sell.update'),
                    'delete' => auth()->user()->can('direct_sell.delete') || auth()->user()->can('sell.delete'),
                ],
                'urls' => [
                    'datatable' => '/sells/subscriptions?ajax=1',
                    // Rota real: `GET /toggle-subscription/{id}` (routes/web.php). Apontava pra
                    // `/sells/recurring-toggle`, que não existe: o botão parar/retomar dava 404 calado.
                    'toggle' => '/toggle-subscription',
                    'back' => '/sells',
                ],
            ]);
        }

        return view('sale_pos.subscriptions');
    }

    /**
     * Starts or stops a recurring invoice.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function toggleRecurringInvoices($id)
    {
        if (!auth()->user()->can('sell.create')) {
            abort(403, 'Unauthorized action.');
        }

        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) request()->session()->get('user.business_id'), 'parar assinatura', $id); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return ['success' => 0, 'msg' => $lojaAlheia]; // @phpstan-ignore return.type (o mesmo formato das outras respostas desta ação)
        }

        try {
            $business_id = request()->session()->get('user.business_id');
            $transaction = Transaction::where('business_id', $business_id)
                ->where('type', 'sell')
                ->where('is_recurring', 1)
                ->findorfail($id);

            if (empty($transaction->recur_stopped_on)) {
                $transaction->recur_stopped_on = \Carbon::now();
            } else {
                $transaction->recur_stopped_on = null;
            }
            $transaction->save();

            $output = ['success' => 1,
                'msg' => trans('lang_v1.updated_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

            $output = ['success' => 0,
                'msg' => trans('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    public function getRewardDetails(Request $request)
    {
        if ($request->session()->get('business.enable_rp') != 1) {
            return '';
        }

        $business_id = request()->session()->get('user.business_id');

        $customer_id = $request->input('customer_id');

        $redeem_details = $this->transactionUtil->getRewardRedeemDetails($business_id, $customer_id);

        return json_encode($redeem_details);
    }

    public function placeOrdersApi(Request $request)
    {
        try {
            $api_token = $request->header('API-TOKEN');
            $api_settings = $this->moduleUtil->getApiSettings($api_token);

            $business_id = $api_settings->business_id;
            $location_id = $api_settings->location_id;

            $input = $request->only(['products', 'customer_id', 'addresses']);

            //check if all stocks are available
            $variation_ids = [];
            foreach ($input['products'] as $product_data) {
                $variation_ids[] = $product_data['variation_id'];
            }

            $variations_details = $this->getVariationsDetails($business_id, $location_id, $variation_ids);
            $is_valid = true;
            $error_messages = [];
            $sell_lines = [];
            $final_total = 0;
            foreach ($variations_details as $variation_details) {
                if ($variation_details->product->enable_stock == 1) {
                    if (empty($variation_details->variation_location_details[0]) || $variation_details->variation_location_details[0]->qty_available < $input['products'][$variation_details->id]['quantity']) {
                        $is_valid = false;
                        $error_messages[] = 'Only ' . $variation_details->variation_location_details[0]->qty_available . ' ' . $variation_details->product->unit->short_name . ' of ' . $input['products'][$variation_details->id]['product_name'] . ' available';
                    }
                }

                //Create product line array
                $sell_lines[] = [
                    'product_id' => $variation_details->product->id,
                    'unit_price_before_discount' => $variation_details->unit_price_inc_tax,
                    'unit_price' => $variation_details->unit_price_inc_tax,
                    'unit_price_inc_tax' => $variation_details->unit_price_inc_tax,
                    'variation_id' => $variation_details->id,
                    'quantity' => $input['products'][$variation_details->id]['quantity'],
                    'item_tax' => 0,
                    'enable_stock' => $variation_details->product->enable_stock,
                    'tax_id' => null,
                ];

                $final_total += ($input['products'][$variation_details->id]['quantity'] * $variation_details->unit_price_inc_tax);
            }

            if (!$is_valid) {
                return $this->respond([
                    'success' => false,
                    'error_messages' => $error_messages,
                ]);
            }

            $business = Business::find($business_id);
            $user_id = $business->owner_id;

            $business_data = [
                'id' => $business_id,
                'accounting_method' => $business->accounting_method,
                'location_id' => $location_id,
            ];

            $customer = Contact::where('business_id', $business_id)
                ->whereIn('type', ['customer', 'both'])
                ->find($input['customer_id']);

            $order_data = [
                'business_id' => $business_id,
                'location_id' => $location_id,
                'contact_id' => $input['customer_id'],
                'final_total' => $final_total,
                'created_by' => $user_id,
                'status' => 'final',
                'payment_status' => 'due',
                'additional_notes' => '',
                'transaction_date' => \Carbon::now(),
                'customer_group_id' => $customer->customer_group_id,
                'tax_rate_id' => null,
                'sale_note' => null,
                'commission_agent' => null,
                'order_addresses' => json_encode($input['addresses']),
                'products' => $sell_lines,
                'is_created_from_api' => 1,
                'discount_type' => 'fixed',
                'discount_amount' => 0,
            ];

            $invoice_total = [
                'total_before_tax' => $final_total,
                'tax' => 0,
            ];

            $contadores = $this->transactionUtil->contadoresDaVenda((int) $business_id, $order_data['location_id'], $order_data['status']); // UC-VNUM-03
            $saldos = $this->productUtil->saldosDoPedido($this->productUtil->variacoesDoPedido($order_data['products']), [$order_data['location_id']]);
            \App\Support\GravacaoSimultanea::abrir(function () use ($contadores, $saldos) {
                $this->transactionUtil->travarContadores($contadores);
                $this->productUtil->travarSaldosLidos($saldos);
            });

            $transaction = $this->transactionUtil->createSellTransaction($business_id, $order_data, $invoice_total, $user_id, false);

            //Create sell lines
            $this->transactionUtil->createOrUpdateSellLines($transaction, $order_data['products'], $order_data['location_id'], false, null, [], false);

            //update product stock
            foreach ($order_data['products'] as $product) {
                if ($product['enable_stock']) {
                    $this->productUtil->decreaseProductQuantity(
                        $product['product_id'],
                        $product['variation_id'],
                        $order_data['location_id'],
                        $product['quantity']
                    );
                }
            }

            $this->transactionUtil->mapPurchaseSell($business_data, $transaction->sell_lines, 'purchase');
            //Auto send notification
            $this->notificationUtil->autoSendNotification($business_id, 'new_sale', $transaction, $transaction->contact);

            DB::commit();

            $receipt = $this->receiptContent($business_id, $transaction->location_id, $transaction->id);

            $output = [
                'success' => 1,
                'transaction' => $transaction,
                'receipt' => $receipt,
            ];
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());
            $msg = trans('messages.something_went_wrong');

            if (get_class($e) == \App\Exceptions\PurchaseSellMismatch::class) {
                $msg = $e->getMessage();
            }

            if (get_class($e) == \App\Exceptions\AdvanceBalanceNotAvailable::class) {
                $msg = $e->getMessage();
            }

            $output = ['success' => 0,
                'error_messages' => [$msg],
            ];
        }

        return $this->respond($output);
    }

    private function getVariationsDetails($business_id, $location_id, $variation_ids)
    {
        $variation_details = Variation::whereIn('id', $variation_ids)
            ->with([
                'product' => function ($q) use ($business_id) {
                    $q->where('business_id', $business_id);
                },
                'product.unit',
                'variation_location_details' => function ($q) use ($location_id) {
                    $q->where('location_id', $location_id);
                },
            ])->get();

        return $variation_details;
    }

    public function getTypesOfServiceDetails(Request $request)
    {
        $location_id = $request->input('location_id');
        $types_of_service_id = $request->input('types_of_service_id');

        $business_id = $request->session()->get('user.business_id');

        $types_of_service = TypesOfService::where('business_id', $business_id)
            ->where('id', $types_of_service_id)
            ->first();

        $price_group_id = !empty($types_of_service->location_price_group[$location_id])
        ? $types_of_service->location_price_group[$location_id] : '';
        $price_group_name = '';

        if (!empty($price_group_id)) {
            $price_group = SellingPriceGroup::find($price_group_id);
            $price_group_name = $price_group->name;
        }

        $modal_html = view('types_of_service.pos_form_modal')
            ->with(compact('types_of_service'))->render();

        return $this->respond([
            'price_group_id' => $price_group_id,
            'packing_charge' => $types_of_service->packing_charge,
            'packing_charge_type' => $types_of_service->packing_charge_type,
            'modal_html' => $modal_html,
            'price_group_name' => $price_group_name,
        ]);
    }

    private function __getwarranties()
    {
        $business_id = session()->get('user.business_id');
        $common_settings = session()->get('business.common_settings');
        $is_warranty_enabled = !empty($common_settings['enable_product_warranty']) ? true : false;
        $warranties = $is_warranty_enabled ? Warranty::forDropdown($business_id) : [];

        return $warranties;
    }

    /**
     * Parse the weighing barcode.
     *
     * @return array
     */
    private function __parseWeighingBarcode($scale_barcode)
    {
        $business_id = session()->get('user.business_id');

        $scale_setting = session()->get('business.weighing_scale_setting');

        $error_msg = trans('messages.something_went_wrong');

        //Check for prefix.
        if ((strlen($scale_setting['label_prefix']) == 0) || Str::startsWith($scale_barcode, $scale_setting['label_prefix'])) {
            $scale_barcode = substr($scale_barcode, strlen($scale_setting['label_prefix']));

            //Get product sku, trim left side 0
            $sku = ltrim(substr($scale_barcode, 0, $scale_setting['product_sku_length'] + 1), '0');

            //Get quantity integer
            $qty_int = substr($scale_barcode, $scale_setting['product_sku_length'] + 1, $scale_setting['qty_length'] + 1);

            //Get quantity decimal
            $qty_decimal = '0.' . substr($scale_barcode, $scale_setting['product_sku_length'] + $scale_setting['qty_length'] + 2, $scale_setting['qty_length_decimal'] + 1);

            $qty = (float) $qty_int + (float) $qty_decimal;

            //Find the variation id
            $result = $this->productUtil->filterProduct($business_id, $sku, null, false, null, [], ['sub_sku'], false, 'exact')->first();

            if (!empty($result)) {
                return ['variation_id' => $result->variation_id,
                    'qty' => $qty,
                    'success' => true,
                ];
            } else {
                $error_msg = trans('lang_v1.sku_not_match', ['sku' => $sku]);
            }
        } else {
            $error_msg = trans('lang_v1.prefix_did_not_match');
        }

        return [
            'success' => false,
            'msg' => $error_msg,
        ];
    }

    public function getFeaturedProducts($id)
    {
        // Só local da empresa da sessão (Tier 0, ADR 0093).
        $location = BusinessLocation::where('business_id', request()->session()->get('user.business_id'))
            ->findOrFail($id);
        $featured_products = $location->getFeaturedProducts();

        if (!empty($featured_products)) {
            return view('sale_pos.partials.featured_products')->with(compact('featured_products'));
        } else {
            return '';
        }
    }

    /**
     * Converts drafts and quotations to invoice
     */
    public function convertToInvoice($id)
    {
        if (!auth()->user()->can('sell.create') && !auth()->user()->can('direct_sell.access')) {
            abort(403, 'Unauthorized action.');
        }

        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) request()->session()->get('user.business_id'), 'orçamento vira venda', $id); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return redirect()->action([\App\Http\Controllers\SellController::class, 'index'])->with('status', ['success' => 0, 'msg' => $lojaAlheia]);
        }

        // UC-QUO-04 (Q3 venda-menu): a 2ª conversão da mesma cotação responde 409 em vez
        // de 404 — a venda existe no business, só não é mais rascunho. Fica FORA do try
        // de propósito: dentro dele o abort viraria "algo deu errado" quando o catch
        // abaixo voltar a casar. Estoque não baixa de novo (o findOrFail segue exigindo draft).
        $status_atual = Transaction::where('business_id', request()->session()->get('user.business_id'))
            ->whereKey($id)
            ->value('status');
        // De outra empresa ou inexistente: 404 aqui fora, pelo mesmo motivo.
        abort_if($status_atual === null, 404);
        if ($status_atual !== 'draft') {
            abort(409, 'Esta cotação já foi convertida em venda.');
        }

        // US-ESTOQUE-020: antes de abrir a transação, para a pessoa ler o motivo.
        $naoVende = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->recusa((int) request()->session()->get('user.business_id'),
            (int) Transaction::where('business_id', request()->session()->get('user.business_id'))->whereKey($id)->value('location_id'));
        if ($naoVende !== null) {
            return redirect()->action([\App\Http\Controllers\SellController::class, 'index'])->with('status', ['success' => 0, 'msg' => $naoVende]);
        }

        try {
            $business_id = request()->session()->get('user.business_id');

            $transaction = Transaction::with(['sell_lines',
                'sell_lines.product',
                'sell_lines.variations',
                'contact'])
                ->where('business_id', $business_id)
                ->where('status', 'draft')
                ->findOrFail($id);

            $impossivel = \App\Services\Sells\AlcadaDaVenda::recusaAoConverter($transaction); // UC-VALC-06 e 07
            if ($impossivel !== null) {
                return redirect()->back()->with('status', ['success' => 0, 'msg' => $impossivel]);
            }

            $transaction_before = $transaction->replicate();
            $is_direct_sale = $transaction->is_direct_sale;
            //Check Customer credit limit
            $data = [
                'final_total' => $transaction->final_total,
                'contact_id' => $transaction->contact_id,
                'status' => 'final',
                'sub_type' => $transaction->getRawOriginal('sub_type'),
            ];
            $is_credit_limit_exeeded = $this->transactionUtil->isCustomerCreditLimitExeeded($data, $id);

            if ($is_credit_limit_exeeded !== false) {
                $credit_limit_amount = app(\App\Services\Acesso\CamposSensiveis::class)->limiteNoAviso($this->transactionUtil->num_f($is_credit_limit_exeeded, true));
                $output = ['success' => 0,
                    'msg' => __('lang_v1.cutomer_credit_limit_exeeded', ['credit_limit' => $credit_limit_amount]),
                ];

                return redirect()
                    ->back()
                    ->with('status', $output);
            }

            // O orçamento já pago não é venda a prazo: o que entrou está gravado nele.
            $pago = (float) DB::table('transaction_payments')->where('transaction_id', $transaction->id)->selectRaw('SUM(IF(is_return = 1, -amount, amount)) AS v')->value('v');
            $atraso = (float) $transaction->final_total <= $pago + 0.004 ? null
                : app(\App\Services\Loja\BloqueioPorAtraso::class)->recusa((int) $business_id, $data);
            if ($atraso !== null) {
                return redirect()->back()->with('status', ['success' => 0, 'msg' => $atraso]);
            }

            $contadores = $this->transactionUtil->contadoresDaVenda((int) $business_id, $transaction->location_id, 'final'); // UC-VNUM-03
            $saldos = $this->productUtil->saldosDoPedido($this->variacoesDaVenda($transaction), [$transaction->location_id]);
            \App\Support\GravacaoSimultanea::abrir(function () use ($business_id, $transaction, $contadores, $saldos) {
                app(\App\Services\Sells\ReservaDaOsNaVenda::class)->travar((int) $business_id, $transaction->getAttribute('repair_job_sheet_id')); // UC-JSP-12: a OS antes do saldo
                $this->transactionUtil->travarContadores($contadores);
                \App\Support\GravacaoSimultanea::travarLido($transaction); // a venda antes do saldo, e só se ainda é a que foi lida (UC-VNUM-04)
                $this->productUtil->travarSaldosLidos($saldos);
            });
            //Check if there is a open register, if no then redirect to Create Register screen.
            if (!$is_direct_sale && $this->cashRegisterUtil->countOpenedRegister() == 0) {
                return redirect()->action([\App\Http\Controllers\CashRegisterController::class, 'create']);
            }

            $invoice_no = $this->transactionUtil->getInvoiceNumber($business_id, 'final', $transaction->location_id);

            $transaction->invoice_no = $invoice_no;
            $transaction->transaction_date = \Carbon::now();
            $transaction->status = 'final';
            $transaction->sub_status = null;
            $transaction->is_quotation = 0;
            $transaction->save();
            // UC-MODIF-17: salvar pode ter refeito as linhas de insumo; as carregadas lá em cima são as de antes.
            $transaction->load(['sell_lines', 'sell_lines.product', 'sell_lines.variations']);
            try {
                app(\App\Services\Suprimentos\SeriesDaVenda::class)->acertar((int) $transaction->id); // US-ESTOQUE-018
            } catch (\App\Services\Loja\LojaException $e) {
                DB::rollBack();

                return redirect()->back()->with('status', ['success' => 0, 'msg' => $e->getMessage()]);
            }

            app(\App\Services\Suprimentos\CaixaFechada::class)->conferir($transaction); // US-ESTOQUE-093

            // UC-EST-25: o que a produção já baixou pela reserva volta antes da baixa da venda, para sair
            // uma vez só (decisão [W] 2026-11-26).
            app(\App\Services\Sells\ReservaConsumidaDaVenda::class)->devolver((int) $business_id, (int) $transaction->id);
            app(\App\Services\Sells\ReservaDaOsNaVenda::class)->encerrar($transaction); // UC-JSP-12: o mesmo para a OS de assistência

            // US-SELL-088: o orçamento que vira venda obedece à mesma escolha da empresa. Só com ela: as chaves da loja seguem como eram aqui.
            $separacao = app(\App\Services\Loja\SeparacaoDaLoja::class);
            $guardadas = app(\App\Services\Estoque\PecaReservada::class)->bloqueia((int) $business_id)
                ? $separacao->guardadas((int) $business_id, (int) $transaction->location_id, $this->variacoesDaVenda($transaction), (int) $transaction->id, (int) ($transaction->getAttribute('repair_job_sheet_id') ?? 0)) : [];

            //update product stock
            foreach ($transaction->sell_lines as $sell_line) {
                $decrease_qty = $sell_line->quantity;

                if ($sell_line->product->enable_stock == 1) {
                    $this->productUtil->decreaseProductQuantity(
                        $sell_line->product_id,
                        $sell_line->variation_id,
                        $transaction->location_id,
                        $decrease_qty
                    );
                }

                if ($sell_line->product->type == 'combo') {
                    //Decrease quantity of combo as well.
                    $combo_variations = $sell_line->variations->combo_variations;

                    foreach ($combo_variations as $key => $value) {
                        $base_unit_multiplier = 1;

                        if (!empty($value['unit_id'])) {
                            $unit = Unit::find($value['unit_id']);
                            $base_unit_multiplier = !empty($unit->base_unit_multiplier) ? $unit->base_unit_multiplier : $base_unit_multiplier;
                        }

                        $combo_variations[$key]['product_id'] = $sell_line->product_id;
                        $combo_variations[$key]['product_id'] = $sell_line->product_id;
                        $combo_variations[$key]['quantity'] = $value['quantity'] * $decrease_qty * $base_unit_multiplier;
                    }
                    $this->productUtil
                        ->decreaseProductQuantityCombo(
                            $combo_variations,
                            $transaction->location_id
                        );
                }
            }
            try {
                $separacao->conferirGuardadas($guardadas);
            } catch (\App\Services\Loja\LojaException $e) {
                DB::rollBack();

                return redirect()->action([\App\Http\Controllers\SellController::class, 'index'])->with('status', ['success' => 0, 'msg' => $e->getMessage()]);
            }

            //Update payment status
            $this->transactionUtil->updatePaymentStatus($transaction->id, $transaction->final_total);

            $business_details = $this->businessUtil->getDetails($business_id);
            $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

            $business = ['id' => $business_id,
                'accounting_method' => request()->session()->get('business.accounting_method'),
                'location_id' => $transaction->location_id,
                'pos_settings' => $pos_settings,
            ];

            try {
                $this->transactionUtil->mapPurchaseSell($business, $transaction->sell_lines, 'purchase');
            } catch (\Exception $e) {
                \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());
                $msg = trans('messages.something_went_wrong');

                if (get_class($e) == \App\Exceptions\PurchaseSellMismatch::class) {
                    $msg = $e->getMessage();
                }

                if (get_class($e) == \App\Exceptions\AdvanceBalanceNotAvailable::class) {
                    $msg = $e->getMessage();
                }

                $output = ['success' => 0,
                    'msg' => $msg,
                ];

                return redirect()
                    ->action([\App\Http\Controllers\SellController::class, 'index'])
                    ->with('status', $output);
            }

            //Auto send notification
            $this->notificationUtil->autoSendNotification($business_id, 'new_sale', $transaction, $transaction->contact);

            $this->transactionUtil->activityLog($transaction, 'edited', $transaction_before);

            DB::commit();

            $output = $this->comAvisoDaSerie(['success' => 1, 'msg' => __('lang_v1.converted_to_invoice_successfully', ['invoice_no' => $transaction->invoice_no])],
                app(\App\Services\Suprimentos\SeriesDaVenda::class)->aviso((int) $transaction->id));
        } catch (\App\Exceptions\VendaMudou $e) { // duas pessoas converteram juntas: a mesma resposta da 2ª conversão (UC-QUO-04)
            DB::rollBack();
            abort(409, $e->getMessage());
        } catch (\Exception $e) { // a recusa volta com o motivo, em vez de erro 500
            DB::rollBack();
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());
            $msg = trans('messages.something_went_wrong');

            if (get_class($e) == \App\Exceptions\PurchaseSellMismatch::class) {
                $msg = $e->getMessage();
            }

            if (get_class($e) == \App\Exceptions\AdvanceBalanceNotAvailable::class) {
                $msg = $e->getMessage();
            }

            // UC-DRAFT-05: recusa por margem abaixo do mínimo da empresa.
            $msg = \App\Exceptions\MargemAbaixoDoMinimo::mensagemDe($e) ?? \App\Support\GravacaoSimultanea::mensagemDe($e) ?? $msg;

            $output = ['success' => 0,
                'msg' => $msg,
            ];
        }

        return redirect()
            ->action([\App\Http\Controllers\SellController::class, 'index'])
            ->with('status', $output);
    }

    /**
     * As variações que a venda gravada baixa, com as peças dos kits.
     *
     * @return list<int>
     */
    private function variacoesDaVenda(Transaction $venda): array
    {
        $linhas = $venda->getRelationValue('sell_lines');

        return $linhas->pluck('variation_id')
            ->merge($linhas->flatMap(fn ($l) => $l->product->type === 'combo' ? array_column((array) $l->variations->combo_variations, 'variation_id') : []))
            ->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
    }

    /**
     * Converts drafts and quotations to invoice
     */
    public function convertToProforma($id)
    {
        if (!auth()->user()->can('sell.create') && !auth()->user()->can('direct_sell.access')) {
            abort(403, 'Unauthorized action.');
        }

        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) request()->session()->get('user.business_id'), 'orçamento vira proforma', $id); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return ['success' => 0, 'msg' => $lojaAlheia];
        }

        try {
            $business_id = request()->session()->get('user.business_id');

            $transaction = Transaction::where('business_id', $business_id)
                ->where('status', 'draft')
                ->findOrFail($id);

            $transaction_before = $transaction->replicate();

            $transaction->sub_status = 'proforma';
            $transaction->save();

            $this->transactionUtil->activityLog($transaction, 'edited', $transaction_before);

            $output = ['success' => 1, 'msg' => __('lang_v1.converted_to_proforma_successfully')];
        } catch (Exception $e) {
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

            $output = ['success' => 0,
                'msg' => trans('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Copy quotation
     *
     */
    public function copyQuotation($id)
    {
        if (!auth()->user()->can('quotation.update')) {
            abort(403, 'Unauthorized action.');
        }

        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) request()->session()->get('user.business_id'), 'copiar orçamento', $id); // UC-VLOJ-776
        if ($lojaAlheia !== null) {
            return ['success' => 0, 'msg' => $lojaAlheia];
        }

        try {
            $business_id = request()->session()->get('user.business_id');

            $transaction = Transaction::where('business_id', $business_id)
                ->where('sub_status', 'quotation')
                ->findOrFail($id);

            $naoVende = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->recusa((int) $business_id, (int) $transaction->location_id); // US-ESTOQUE-020
            if ($naoVende !== null) {
                return ['success' => 0, 'msg' => $naoVende];
            }

            DB::beginTransaction();
            $quotation = $transaction->replicate();

            $quotation->transaction_date = \Carbon::now()->format('Y-m-d H:i:s');
            $quotation->invoice_no = $this->transactionUtil->getInvoiceNumber($business_id, 'draft',
                $transaction->location_id);
            // P-037 — o mesmo que SellController::duplicateSell faz com a venda (P-031/P-035):
            // a cópia guarda de qual orçamento veio e nasce sem o link público e fora do pipeline
            // FSM da origem. replicate() copiava os três da origem: o link da cópia abria o
            // orçamento original (o token é único por link) e o rascunho ficava na etapa dela.
            $quotation->fill([
                'duplicated_from_id' => $transaction->id,
                'invoice_token' => null,
                'process_id' => null,
                'current_stage_id' => null,
                'sales_order_ids' => null, // US-ESTOQUE-092: a cópia não é parte do pedido da origem
            ]);
            $quotation->save();

            $sell_lines = TransactionSellLine::where('transaction_id', $transaction->id)->get();
            $new_sell_lines = [];
            foreach ($sell_lines as $sell_line) {
                $sl = $sell_line->replicate(['so_line_id', 'so_quantity_invoiced']);
                $sl->transaction_id = $quotation->id;

                $new_sell_lines[] = $sl;
            }

            $quotation->sell_lines()->saveMany($new_sell_lines);
            // Medida e arte de cada item acompanham a cópia (UC-SDUP-13).
            $deParaLinhas = array_combine($sell_lines->pluck('id')->all(), array_map(fn ($l) => (int) $l->id, $new_sell_lines));
            app(\App\Services\Sells\ProducaoNaCopiaDaVenda::class)->copiar($quotation, $deParaLinhas);
            TransactionSellLine::religarFilhasDaCopia((int) $quotation->id, $deParaLinhas); // UC-MODIF-15

            // D-05 — mesma regra da venda duplicada: preço da tabela de hoje do cliente.
            app(\App\Services\Sells\PrecoDaTabelaNaCopia::class)->aplicar($quotation);

            DB::commit();

            $output = ['success' => 1, 'msg' => __('lang_v1.converted_to_proforma_successfully')];

        } catch (Exception $e) {
            DB::rollBack();

            \Log::emergency("File:" . $e->getFile() . "Line:" . $e->getLine() . "Message:" . $e->getMessage());

            $output = ['success' => 0,
                'msg' => trans("messages.something_went_wrong"),
            ];
        }

        return redirect()->action([\App\Http\Controllers\SellController::class, 'getQuotations']);
    }

    /**
     * UC-SIDX-14 — 404 se a venda é de outra empresa ou se a pessoa não a vê. O
     * `getPdfContentsForGivenTransaction` busca só pelo id, sem empresa nem dono: quem confere é aqui.
     */
    private function exigirVendaQueImprime($business_id, $id): void
    {
        Transaction::where('business_id', $business_id)
            ->queImprimePara(auth()->user())
            ->findOrFail($id);
    }

    /**
     * download pdf for given transaction
     */
    public function downloadPdf($id)
    {
        if (!(config('constants.enable_download_pdf') && auth()->user()->can('print_invoice'))) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $this->exigirVendaQueImprime($business_id, $id);
        $receipt_contents = $this->transactionUtil->getPdfContentsForGivenTransaction($business_id, $id);
        $receipt_details = $receipt_contents['receipt_details'];
        $location_details = $receipt_contents['location_details'];
        $is_email_attachment = false;

        $blade_file = 'download_pdf';
        if (!empty($receipt_details->is_export)) {
            $blade_file = 'download_export_pdf';
        }

        //Generate pdf
        $body = view('sale_pos.receipts.' . $blade_file)
            ->with(compact('receipt_details', 'location_details', 'is_email_attachment'))
            ->render();

        $mpdf = new \Mpdf\Mpdf(['tempDir' => public_path('uploads/temp'),
            'mode' => 'utf-8',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'autoVietnamese' => true,
            'autoArabic' => true,
            'margin_top' => 8,
            'margin_bottom' => 8,
            'format' => 'A4',
        ]);

        $mpdf->useSubstitutions = true;
        $mpdf->SetWatermarkText($receipt_details->business_name, 0.1);
        $mpdf->showWatermarkText = true;
        $mpdf->SetTitle('INVOICE-' . $receipt_details->invoice_no . '.pdf');
        $mpdf->WriteHTML($body);
        $mpdf->Output('INVOICE-' . $receipt_details->invoice_no . '.pdf', 'I');
    }

    /**
     * download pdf for given quotation
     */
    public function downloadQuotationPdf($id)
    {
        if (!(config('constants.enable_download_pdf'))) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $sub_status = !empty(request()->input('sub_status')) ? request()->input('sub_status') : '';
        $this->exigirVendaQueImprime($business_id, $id);
        $receipt_contents = $this->transactionUtil->getPdfContentsForGivenTransaction($business_id, $id);
        $receipt_details = $receipt_contents['receipt_details'];
        $location_details = $receipt_contents['location_details'];

        //Generate pdf
        $body = view('sale_pos.receipts.download_quotation_pdf')
            ->with(compact('receipt_details', 'location_details', 'sub_status'))
            ->render();
        $pdf_name = (!empty($sub_status) && $sub_status == 'proforma') ? __('lang_v1.proforma_invoice') : 'QUOTATION';
        $mpdf = new \Mpdf\Mpdf(['tempDir' => public_path('uploads/temp'),
            'mode' => 'utf-8',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'autoVietnamese' => true,
            'autoArabic' => true,
            'margin_top' => 8,
            'margin_bottom' => 8,
            'format' => 'A4',
        ]);

        $mpdf->useSubstitutions = true;
        $mpdf->SetWatermarkText($receipt_details->business_name, 0.1);
        $mpdf->showWatermarkText = true;
        $mpdf->SetTitle($pdf_name . '-' . $receipt_details->invoice_no . '.pdf');
        $mpdf->WriteHTML($body);
        $mpdf->Output($pdf_name . '-' . $receipt_details->invoice_no . '.pdf', 'I');
    }

    /**
     * download pdf for given shipment
     */
    public function downloadPackingListPdf($id)
    {
        if (!(config('constants.enable_download_pdf'))) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $this->exigirVendaQueImprime($business_id, $id);
        $receipt_contents = $this->transactionUtil->getPdfContentsForGivenTransaction($business_id, $id);
        $receipt_details = $receipt_contents['receipt_details'];
        $location_details = $receipt_contents['location_details'];

        //Generate pdf
        $body = view('sale_pos.receipts.download_packing_list_pdf')
            ->with(compact('receipt_details', 'location_details'))
            ->render();

        $mpdf = new \Mpdf\Mpdf(['tempDir' => public_path('uploads/temp'),
            'mode' => 'utf-8',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'autoVietnamese' => true,
            'autoArabic' => true,
            'margin_top' => 8,
            'margin_bottom' => 8,
            'format' => 'A4',
        ]);

        $mpdf->useSubstitutions = true;
        $mpdf->SetWatermarkText($receipt_details->business_name, 0.1);
        $mpdf->showWatermarkText = true;
        $mpdf->SetTitle('PACKINGSLIP-' . $receipt_details->invoice_no . '.pdf');
        $mpdf->WriteHTML($body);
        $mpdf->Output('PACKINGSLIP-' . $receipt_details->invoice_no . '.pdf', 'I');
    }

    public function showServiceStaffAvailibility()
    {
        $location_id = request()->input('location_id');
        $business_id = request()->session()->get('user.business_id');

        $service_staffs = $this->productUtil->getServiceStaff($business_id, $location_id);

        return view('sale_pos.partials.service_staff_availability_modal')
            ->with(compact('service_staffs'));
    }

    public function pauseResumeServiceStaffTimer($user_id)
    {
        $service_staff = User::where('business_id', request()->session()->get('user.business_id'))->findOrFail($user_id);
        if (empty($service_staff->paused_at)) {
            $service_staff->paused_at = \Carbon::now();
        } else {
            //add diff to available_at
            $mins = \Carbon::now()->diffInMinutes(\Carbon::parse($service_staff->paused_at));
            $service_staff->available_at = \Carbon::parse($service_staff->available_at)->addMinutes($mins);
            $service_staff->paused_at = null;
        }

        $service_staff->save();

        return ['paused_at' => $service_staff->paused_at];
    }

    public function markAsAvailable($user_id)
    {
        User::where('business_id', request()->session()->get('user.business_id'))
            ->findOrFail($user_id)
            ->update(['paused_at' => null, 'available_at' => null]);

        return ['success' => true];
    }

    public function validateInvoiceToServiceStaffReplacement($invoice_no)
    {

        $business_id = request()->session()->get('user.business_id');
        $transaction = Transaction::where('business_id', $business_id)
            ->where('invoice_no', $invoice_no);

        $transaction = $transaction->first();

        if (empty($transaction)) {
            return ['success' => 0,
                'msg' => trans('lang_v1.sell_not_found'),
            ];
        }

        $location_id = $transaction->location_id;

        $sell_details = TransactionSellLine::join(
            'products AS p',
            'transaction_sell_lines.product_id',
            '=',
            'p.id'
        )
            ->join(
                'variations AS variations',
                'transaction_sell_lines.variation_id',
                '=',
                'variations.id'
            )
            ->join(
                'product_variations AS pv',
                'variations.product_variation_id',
                '=',
                'pv.id'
            )
            ->leftjoin('variation_location_details AS vld', function ($join) use ($location_id) {
                $join->on('variations.id', '=', 'vld.variation_id')
                    ->where('vld.location_id', '=', $location_id);
            })
            ->leftjoin('units', 'units.id', '=', 'p.unit_id')
            ->leftjoin('units as u', 'p.secondary_unit_id', '=', 'u.id')
            ->where('transaction_sell_lines.transaction_id', $transaction->id)
            ->select(
                DB::raw("IF(pv.is_dummy = 0, CONCAT(p.name, ' (', pv.name, ':',variations.name, ')'), p.name) AS product_name"),
                'variations.sub_sku',
                'transaction_sell_lines.id',
                'transaction_sell_lines.res_service_staff_id',
            )
            ->get();

        $enabled_modules = $this->transactionUtil->allModulesEnabled();

        $business_details = $this->businessUtil->getDetails($business_id);

        $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

        $waiters = [];

        if ($this->productUtil->isModuleEnabled('service_staff') && !empty($pos_settings['inline_service_staff'])) {
            $waiters_enabled = true;
            $waiters = $this->productUtil->serviceStaffDropdown($business_id, $location_id);
        }

        if ($transaction) {
            return ['success' => 1,
                'msg' => view('sale_pos.partials.service_staff_replacement_modal', compact('transaction', 'sell_details', 'waiters', 'enabled_modules', 'pos_settings'))->render(),
            ];
        }

    }

    public function change_service_staff($id, Request $request)
    {
        if (! auth()->user()->canAny(['sell.update', 'direct_sell.update', 'sell.create', 'direct_sell.access'])) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');

                $transaction = Transaction::where('business_id', $business_id)
                    ->where('id', $id)->findOrFail($id);

                DB::beginTransaction();

                $transaction->res_waiter_id = $request->res_waiter_id;

                $transaction->update();

                if ($request->sell_details) {
                    foreach ($request->sell_details as $sell) {

                        // Tier 0: só linha desta venda, que já foi conferida pela empresa.
                        TransactionSellLine::where('id', $sell['id'])->where('transaction_id', $transaction->id)->update([
                            'res_service_staff_id' => $sell['res_service_staff_id'],
                        ]);
                    }
                }

                DB::commit();

                $output = ['success' => 1,
                    'msg' => __('lang_v1.updated_success'),
                ];

            } catch (\Exception $e) {
                DB::rollBack();
                \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());
                $output = ['success' => 0,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;

        }
    }
}
