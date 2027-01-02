<?php

namespace App\Http\Controllers;

use App\Account;
use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\CustomerGroup;
use App\InvoiceScheme;
use App\Media;
use App\Product;
use App\SellingPriceGroup;
use App\TaxRate;
use App\Transaction;
use App\TransactionSellLine;
use App\TypesOfService;
use App\Variation;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ContactUtil;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Warranty;
use DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\IdempotencyConflictException;
use Modules\PaymentGateway\Exceptions\PaymentGatewayException;
use Modules\PaymentGateway\Models\Cobranca;
use Spatie\Activitylog\Models\Activity;
use Yajra\DataTables\Facades\DataTables;

class SellController extends Controller
{
    use \App\Http\Controllers\Concerns\OpcoesReparo;

    /** O que o detalhe da venda abre. Compra, ajuste e transferência têm a tela deles, com a permissão deles (UC-EST-94). */
    private const ABRE_NA_VENDA = ['sell', 'sales_order', 'sell_return'];

    /**
     * All Utils instance.
     */
    protected $contactUtil;

    protected $businessUtil;

    protected $transactionUtil;

    protected $productUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(ContactUtil $contactUtil, BusinessUtil $businessUtil, TransactionUtil $transactionUtil, ModuleUtil $moduleUtil, ProductUtil $productUtil)
    {
        $this->middleware(\App\Http\Middleware\VendaEmPortugues::class.':create,edit,show');
        $this->contactUtil = $contactUtil;
        $this->businessUtil = $businessUtil;
        $this->transactionUtil = $transactionUtil;
        $this->moduleUtil = $moduleUtil;
        $this->productUtil = $productUtil;

        $this->dummyPaymentLine = ['method' => '', 'amount' => 0, 'note' => '', 'card_transaction_number' => '', 'card_number' => '', 'card_type' => '', 'card_holder_name' => '', 'card_month' => '', 'card_year' => '', 'card_security' => '', 'cheque_number' => '', 'bank_account_number' => '',
            'is_return' => 0, 'transaction_no' => '', ];

        $this->shipping_status_colors = [
            'ordered' => 'bg-yellow',
            'packed' => 'bg-info',
            'shipped' => 'bg-navy',
            'delivered' => 'bg-green',
            'cancelled' => 'bg-red',
        ];
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $is_admin = $this->businessUtil->is_admin(auth()->user());

        if (! $is_admin && ! auth()->user()->hasAnyPermission(Transaction::ABRE_A_LISTA)) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $is_woocommerce = $this->moduleUtil->isModuleInstalled('Woocommerce');
        $is_crm = $this->moduleUtil->isModuleInstalled('Crm');
        $is_tables_enabled = $this->transactionUtil->isModuleEnabled('tables');
        $is_service_staff_enabled = $this->transactionUtil->isModuleEnabled('service_staff');
        $is_types_service_enabled = $this->moduleUtil->isModuleEnabled('types_of_service');

        // Inertia requests também são AJAX, mas precisam do branch Inertia::render
        // (linha 651). Sem o ! header check, Inertia AJAX pegava o DataTables JSON
        // — quebrava POST /pos -> redirect -> /sells follow-up. Bug 3/N descoberto
        // 2026-05-10 em smoke SEFAZ biz=1 (PR #421/#424).
        if (request()->ajax() && ! request()->header('X-Inertia')) {
            $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);
            $with = [];
            $shipping_statuses = $this->transactionUtil->shipping_statuses();

            $sale_type = ! empty(request()->input('sale_type')) ? request()->input('sale_type') : 'sell';

            $sells = $this->transactionUtil->getListSells($business_id, $sale_type);

            // only display sell invoice we add it because project invoive show in sell list
            if($sale_type == 'sell'){
                $sells->whereNull('transactions.sub_type');
            }

            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $sells->whereIn('transactions.location_id', $permitted_locations);
            }

            //Add condition for created_by,used in sales representative sales report
            if (request()->has('created_by')) {
                $created_by = request()->get('created_by');
                if (! empty($created_by)) {
                    $sells->where('transactions.created_by', $created_by);
                }
            }

            $partial_permissions = ['view_own_sell_only', 'view_commission_agent_sell', 'access_own_shipping', 'access_commission_agent_shipping'];
            if (! auth()->user()->can('direct_sell.view')) {
                $sells->where(function ($q) {
                    if (auth()->user()->hasAnyPermission(['view_own_sell_only', 'access_own_shipping'])) {
                        $q->whereIn('transactions.created_by', \App\Services\Acesso\Alcance::equipe(request()->session()->get('user.id')));
                    }

                    //if user is commission agent display only assigned sells
                    if (auth()->user()->hasAnyPermission(['view_commission_agent_sell', 'access_commission_agent_shipping'])) {
                        $q->orWhereIn('transactions.commission_agent', \App\Services\Acesso\Alcance::equipe(request()->session()->get('user.id')));
                    }
                });
            }

            $only_shipments = request()->only_shipments == 'true' ? true : false;
            if ($only_shipments) {
                $sells->whereNotNull('transactions.shipping_status');

                if (auth()->user()->hasAnyPermission(['access_pending_shipments_only'])) {
                    $sells->where('transactions.shipping_status', '!=', 'delivered');
                }
            }

            if (! $is_admin && ! $only_shipments && $sale_type != 'sales_order') {
                $payment_status_arr = [];
                if (auth()->user()->can('view_paid_sells_only')) {
                    $payment_status_arr[] = 'paid';
                }

                if (auth()->user()->can('view_due_sells_only')) {
                    $payment_status_arr[] = 'due';
                }

                if (auth()->user()->can('view_partial_sells_only')) {
                    $payment_status_arr[] = 'partial';
                }

                if (empty($payment_status_arr)) {
                    if (auth()->user()->can('view_overdue_sells_only')) {
                        $sells->OverDue();
                    }
                } else {
                    if (auth()->user()->can('view_overdue_sells_only')) {
                        $sells->where(function ($q) use ($payment_status_arr) {
                            $q->whereIn('transactions.payment_status', $payment_status_arr)
                            ->orWhere(function ($qr) {
                                $qr->OverDue();
                            });
                        });
                    } else {
                        $sells->whereIn('transactions.payment_status', $payment_status_arr);
                    }
                }
            }

            if (! empty(request()->input('payment_status')) && request()->input('payment_status') != 'overdue') {
                $sells->where('transactions.payment_status', request()->input('payment_status'));
            } elseif (request()->input('payment_status') == 'overdue') {
                $sells->whereIn('transactions.payment_status', ['due', 'partial'])
                    ->whereNotNull('transactions.pay_term_number')
                    ->whereNotNull('transactions.pay_term_type')
                    // 'Hoje' da empresa: o CURDATE() do banco (UTC) vira o dia às 21h de Brasília.
                    ->whereRaw("IF(transactions.pay_term_type='days', DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY) < ?, DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH) < ?)", [now()->toDateString(), now()->toDateString()]);
            }

            //Add condition for location,used in sales representative expense report
            if (request()->has('location_id')) {
                $location_id = request()->get('location_id');
                if (! empty($location_id)) {
                    $sells->where('transactions.location_id', $location_id);
                }
            }

            if (! empty(request()->input('rewards_only')) && request()->input('rewards_only') == true) {
                $sells->where(function ($q) {
                    $q->whereNotNull('transactions.rp_earned')
                    ->orWhere('transactions.rp_redeemed', '>', 0);
                });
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

            //Check is_direct sell
            if (request()->has('is_direct_sale')) {
                $is_direct_sale = request()->is_direct_sale;
                if ($is_direct_sale == 0) {
                    $sells->where('transactions.is_direct_sale', 0);
                    $sells->whereNull('transactions.sub_type');
                }
            }

            //Add condition for commission_agent,used in sales representative sales with commission report
            if (request()->has('commission_agent')) {
                $commission_agent = request()->get('commission_agent');
                if (! empty($commission_agent)) {
                    $sells->where('transactions.commission_agent', $commission_agent);
                }
            }

            if (! empty(request()->input('source'))) {
                //only exception for woocommerce
                if (request()->input('source') == 'woocommerce') {
                    $sells->whereNotNull('transactions.woocommerce_order_id');
                } else {
                    $sells->where('transactions.source', request()->input('source'));
                }
            }

            if ($is_crm) {
                $sells->addSelect('transactions.crm_is_order_request');

                if (request()->has('crm_is_order_request')) {
                    $sells->where('transactions.crm_is_order_request', 1);
                }
            }

            if (request()->only_subscriptions) {
                $sells->where(function ($q) {
                    $q->whereNotNull('transactions.recur_parent_id')
                        ->orWhere('transactions.is_recurring', 1);
                });
            }

            if (! empty(request()->list_for) && request()->list_for == 'service_staff_report') {
                $sells->whereNotNull('transactions.res_waiter_id');
            }

            if (! empty(request()->res_waiter_id)) {
                $sells->where('transactions.res_waiter_id', request()->res_waiter_id);
            }

            if (! empty(request()->input('sub_type'))) {
                $sells->where('transactions.sub_type', request()->input('sub_type'));
            }

            if (! empty(request()->input('created_by'))) {
                $sells->where('transactions.created_by', request()->input('created_by'));
            }

            if (! empty(request()->input('status'))) {
                $sells->where('transactions.status', request()->input('status'));
            }

            if (! empty(request()->input('sales_cmsn_agnt'))) {
                $sells->where('transactions.commission_agent', request()->input('sales_cmsn_agnt'));
            }

            if (! empty(request()->input('service_staffs'))) {
                $sells->where('transactions.res_waiter_id', request()->input('service_staffs'));
            }

            $only_pending_shipments = request()->only_pending_shipments == 'true' ? true : false;
            if ($only_pending_shipments) {
                $sells->where('transactions.shipping_status', '!=', 'delivered')
                        ->whereNotNull('transactions.shipping_status');
                $only_shipments = true;
            }

            if (! empty(request()->input('shipping_status'))) {
                $sells->where('transactions.shipping_status', request()->input('shipping_status'));
            }

            if (! empty(request()->input('for_dashboard_sales_order'))) {
                $sells->whereIn('transactions.status', ['partial', 'ordered'])
                    ->orHavingRaw('so_qty_remaining > 0');
            }

            if ($sale_type == 'sales_order') {
                if (! auth()->user()->can('so.view_all') && auth()->user()->can('so.view_own')) {
                    $sells->where('transactions.created_by', request()->session()->get('user.id'));
                }
            }

            if (! empty(request()->input('delivery_person'))) {
                $sells->where('transactions.delivery_person', request()->input('delivery_person'));
            }

            $sells->groupBy('transactions.id');

            if (! empty(request()->suspended)) {
                $transaction_sub_type = request()->get('transaction_sub_type');
                if (! empty($transaction_sub_type)) {
                    $sells->where('transactions.sub_type', $transaction_sub_type);
                } else {
                    $sells->where('transactions.sub_type', null);
                }

                $with = ['sell_lines'];

                if ($is_tables_enabled) {
                    $with[] = 'table';
                }

                if ($is_service_staff_enabled) {
                    $with[] = 'service_staff';
                }

                $sales = $sells->where('transactions.is_suspend', 1)
                            ->with($with)
                            ->addSelect('transactions.is_suspend', 'transactions.res_table_id', 'transactions.res_waiter_id', 'transactions.additional_notes')
                            ->get();

                return view('sale_pos.partials.suspended_sales_modal')->with(compact('sales', 'is_tables_enabled', 'is_service_staff_enabled', 'transaction_sub_type'));
            }

            $with[] = 'payment_lines';
            
            if (!empty($with)) {
                foreach ($with as $relation) {
                    if ($relation == 'payment_lines' && !empty(request()->input('payment_method'))) {
                        $sells->whereHas($relation, function ($query) {
                            $query->where('method', request()->input('payment_method'));
                        });
                    } else {
                        $sells->with($relation);
                    }
                }
            }

            //$business_details = $this->businessUtil->getDetails($business_id);
            if ($this->businessUtil->isModuleEnabled('subscription')) {
                $sells->addSelect('transactions.is_recurring', 'transactions.recur_parent_id');
            }
            $sales_order_statuses = Transaction::sales_order_statuses();
            // O recebido no Financeiro entra no `total_paid` da página inteira de uma vez (UC-SH-21).
            $datatable = Datatables::of(app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->naConsulta((int) $business_id, $sells))
                ->addColumn(
                    'action',
                    function ($row) use ($only_shipments, $is_admin, $sale_type) {
                        $html = '<div class="btn-group">
                                    <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max dropdown-toggle" 
                                        data-toggle="dropdown" aria-expanded="false">'.
                                        __('messages.actions').
                                        '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                                        </span>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-left" role="menu">';

                        if (auth()->user()->can('sell.view') || auth()->user()->can('direct_sell.view') || auth()->user()->can('view_own_sell_only')) {
                            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\SellController::class, 'show'], [$row->id]).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-eye" aria-hidden="true"></i> '.__('messages.view').'</a></li>';
                        }
                        if (! $only_shipments) {
                            if ($row->is_direct_sale == 0) {
                                if (auth()->user()->can('sell.update')) {
                                    $html .= '<li><a target="_blank" href="'.action([\App\Http\Controllers\SellPosController::class, 'edit'], [$row->id]).'"><i class="fas fa-edit"></i> '.__('messages.edit').'</a></li>';
                                }
                            } elseif ($row->type == 'sales_order') {
                                if (auth()->user()->can('so.update')) {
                                    $html .= '<li><a target="_blank" href="'.action([\App\Http\Controllers\SellController::class, 'edit'], [$row->id]).'"><i class="fas fa-edit"></i> '.__('messages.edit').'</a></li>';
                                }
                            } else {
                                if (auth()->user()->can('direct_sell.update')) {
                                    $html .= '<li><a target="_blank" href="'.action([\App\Http\Controllers\SellController::class, 'edit'], [$row->id]).'"><i class="fas fa-edit"></i> '.__('messages.edit').'</a></li>';
                                }
                            }

                            $delete_link = '<li><a href="'.action([\App\Http\Controllers\SellPosController::class, 'destroy'], [$row->id]).'" class="delete-sale"><i class="fas fa-trash"></i> '.__('messages.delete').'</a></li>';
                            if ($row->is_direct_sale == 0) {
                                if (auth()->user()->can('sell.delete')) {
                                    $html .= $delete_link;
                                }
                            } elseif ($row->type == 'sales_order') {
                                if (auth()->user()->can('so.delete')) {
                                    $html .= $delete_link;
                                }
                            } else {
                                if (auth()->user()->can('direct_sell.delete')) {
                                    $html .= $delete_link;
                                }
                            }
                        }

                        if (config('constants.enable_download_pdf') && auth()->user()->can('print_invoice') && $sale_type != 'sales_order') {
                            $html .= '<li><a href="'.route('sell.downloadPdf', [$row->id]).'" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> '.__('lang_v1.download_pdf').'</a></li>';

                            if (! empty($row->shipping_status)) {
                                $html .= '<li><a href="'.route('packing.downloadPdf', [$row->id]).'" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> '.__('lang_v1.download_paking_pdf').'</a></li>';
                            }
                        }

                        if (auth()->user()->can('sell.view') || auth()->user()->can('direct_sell.access')) {
                            if (! empty($row->document)) {
                                $document_name = ! empty(explode('_', $row->document, 2)[1]) ? explode('_', $row->document, 2)[1] : $row->document;
                                $html .= '<li><a href="'.url('uploads/documents/'.$row->document).'" download="'.$document_name.'"><i class="fas fa-download" aria-hidden="true"></i>'.__('purchase.download_document').'</a></li>';
                                if (isFileImage($document_name)) {
                                    $html .= '<li><a href="#" data-href="'.url('uploads/documents/'.$row->document).'" class="view_uploaded_document"><i class="fas fa-image" aria-hidden="true"></i>'.__('lang_v1.view_document').'</a></li>';
                                }
                            }
                        }

                        if ($is_admin || auth()->user()->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
                            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\SellController::class, 'editShipping'], [$row->id]).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-truck" aria-hidden="true"></i>'.__('lang_v1.edit_shipping').'</a></li>';
                        }

                        if ($row->type == 'sell') {
                            if (auth()->user()->can('print_invoice')) {
                                $html .= '<li><a href="#" class="print-invoice" data-href="'.route('sell.printInvoice', [$row->id]).'"><i class="fas fa-print" aria-hidden="true"></i> '.__('lang_v1.print_invoice').'</a></li>
                                    <li><a href="#" class="print-invoice" data-href="'.route('sell.printInvoice', [$row->id]).'?package_slip=true"><i class="fas fa-file-alt" aria-hidden="true"></i> '.__('lang_v1.packing_slip').'</a></li>';

                                $html .= '<li><a href="#" class="print-invoice" data-href="'.route('sell.printInvoice', [$row->id]).'?delivery_note=true"><i class="fas fa-file-alt" aria-hidden="true"></i> '.__('lang_v1.delivery_note').'</a></li>';
                            }
                            $html .= '<li class="divider"></li>';
                            if (! $only_shipments) {
                                if ($row->is_direct_sale == 0 && ! auth()->user()->can('sell.update') &&
                                auth()->user()->can('edit_pos_payment')) {
                                    $html .= '<li><a href="'.route('edit-pos-payment', [$row->id]).'" 
                                    ><i class="fas fa-money-bill-alt"></i> '.__('lang_v1.add_edit_payment').
                                    '</a></li>';
                                }

                                if (auth()->user()->can('sell.payments') ||
                                    auth()->user()->can('edit_sell_payment') ||
                                    auth()->user()->can('delete_sell_payment')) {
                                    if ($row->payment_status != 'paid') {
                                        $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'addPayment'], [$row->id]).'" class="add_payment_modal"><i class="fas fa-money-bill-alt"></i> '.__('purchase.add_payment').'</a></li>';
                                    }

                                    $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'show'], [$row->id]).'" class="view_payment_modal"><i class="fas fa-money-bill-alt"></i> '.__('purchase.view_payments').'</a></li>';
                                }

                                if (auth()->user()->can('sell.create') || auth()->user()->can('direct_sell.access')) {
                                    // $html .= '<li><a href="' . action([\App\Http\Controllers\SellController::class, 'duplicateSell'], [$row->id]) . '"><i class="fas fa-copy"></i> ' . __("lang_v1.duplicate_sell") . '</a></li>';

                                    $html .= '<li><a href="'.action([\App\Http\Controllers\SellReturnController::class, 'add'], [$row->id]).'"><i class="fas fa-undo"></i> '.__('lang_v1.sell_return').'</a></li>

                                    <li><a href="'.action([\App\Http\Controllers\SellPosController::class, 'showInvoiceUrl'], [$row->id]).'" class="view_invoice_url"><i class="fas fa-eye"></i> '.__('lang_v1.view_invoice_url').'</a></li>';
                                }
                            }

                            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $row->id, 'template_for' => 'new_sale']).'" class="btn-modal" data-container=".view_modal"><i class="fa fa-envelope" aria-hidden="true"></i>'.__('lang_v1.new_sale_notification').'</a></li>';
                        } else {
                            $html .= '<li><a href="#" data-href="'.action([\App\Http\Controllers\SellController::class, 'viewMedia'], ['model_id' => $row->id, 'model_type' => \App\Transaction::class, 'model_media_type' => 'shipping_document']).'" class="btn-modal" data-container=".view_modal"><i class="fas fa-paperclip" aria-hidden="true"></i>'.__('lang_v1.shipping_documents').'</a></li>';
                        }

                        $html .= '</ul></div>';

                        return $html;
                    }
                )
                ->removeColumn('id')
                ->editColumn(
                    'final_total',
                    '<span class="final-total" data-orig-value="{{$final_total}}">@format_currency($final_total)</span>'
                )
                ->editColumn(
                    'tax_amount',
                    '<span class="total-tax" data-orig-value="{{$tax_amount}}">@format_currency($tax_amount)</span>'
                )
                ->editColumn(
                    'total_paid',
                    '<span class="total-paid" data-orig-value="{{$total_paid}}">@format_currency($total_paid)</span>'
                )
                ->editColumn(
                    'total_before_tax',
                    '<span class="total_before_tax" data-orig-value="{{$total_before_tax}}">@format_currency($total_before_tax)</span>'
                )
                ->editColumn(
                    'discount_amount',
                    function ($row) {
                        $discount = ! empty($row->discount_amount) ? $row->discount_amount : 0;

                        if (! empty($discount) && $row->discount_type == 'percentage') {
                            $discount = $row->total_before_tax * ($discount / 100);
                        }

                        return '<span class="total-discount" data-orig-value="'.$discount.'">'.$this->transactionUtil->num_f($discount, true).'</span>';
                    }
                )
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->editColumn(
                    'payment_status',
                    function ($row) {
                        $payment_status = Transaction::getPaymentStatus($row);

                        return (string) view('sell.partials.payment_status', ['payment_status' => $payment_status, 'id' => $row->id]);
                    }
                )
                ->editColumn(
                    'types_of_service_name',
                    '<span class="service-type-label" data-orig-value="{{$types_of_service_name}}" data-status-name="{{$types_of_service_name}}">{{$types_of_service_name}}</span>'
                )
                ->addColumn('total_remaining', function ($row) {
                    $total_remaining = $row->final_total - $row->total_paid;
                    $total_remaining_html = '<span class="payment_due" data-orig-value="'.$total_remaining.'">'.$this->transactionUtil->num_f($total_remaining, true).'</span>';

                    return $total_remaining_html;
                })
                ->addColumn('return_due', function ($row) {
                    $return_due_html = '';
                    if (! empty($row->return_exists)) {
                        $return_due = $row->amount_return - $row->return_paid;
                        $return_due_html .= '<a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'show'], [$row->return_transaction_id]).'" class="view_purchase_return_payment_modal"><span class="sell_return_due" data-orig-value="'.$return_due.'">'.$this->transactionUtil->num_f($return_due, true).'</span></a>';
                    }

                    return $return_due_html;
                })
                ->editColumn('invoice_no', function ($row) use ($is_crm) {
                    $invoice_no = $row->invoice_no;
                    if (! empty($row->woocommerce_order_id)) {
                        $invoice_no .= ' <i class="fab fa-wordpress text-primary no-print" title="'.__('lang_v1.synced_from_woocommerce').'"></i>';
                    }
                    if (! empty($row->return_exists)) {
                        $invoice_no .= ' &nbsp;<small class="label bg-red label-round no-print" title="'.__('lang_v1.some_qty_returned_from_sell').'"><i class="fas fa-undo"></i></small>';
                    }
                    if (! empty($row->is_recurring)) {
                        $invoice_no .= ' &nbsp;<small class="label bg-red label-round no-print" title="'.__('lang_v1.subscribed_invoice').'"><i class="fas fa-recycle"></i></small>';
                    }

                    if (! empty($row->recur_parent_id)) {
                        $invoice_no .= ' &nbsp;<small class="label bg-info label-round no-print" title="'.__('lang_v1.subscription_invoice').'"><i class="fas fa-recycle"></i></small>';
                    }

                    if (! empty($row->is_export)) {
                        $invoice_no .= '</br><small class="label label-default no-print" title="'.__('lang_v1.export').'">'.__('lang_v1.export').'</small>';
                    }

                    if ($is_crm && ! empty($row->crm_is_order_request)) {
                        $invoice_no .= ' &nbsp;<small class="label bg-yellow label-round no-print" title="'.__('crm::lang.order_request').'"><i class="fas fa-tasks"></i></small>';
                    }

                    return $invoice_no;
                })
                ->editColumn('shipping_status', function ($row) use ($shipping_statuses) {
                    $status_color = ! empty($this->shipping_status_colors[$row->shipping_status]) ? $this->shipping_status_colors[$row->shipping_status] : 'bg-gray';
                    $status = ! empty($row->shipping_status) ? '<a href="#" class="btn-modal" data-href="'.action([\App\Http\Controllers\SellController::class, 'editShipping'], [$row->id]).'" data-container=".view_modal"><span class="label '.$status_color.'">'.$shipping_statuses[$row->shipping_status].'</span></a>' : '';

                    return $status;
                })
                ->addColumn('conatct_name', '@if(!empty($supplier_business_name)) {{$supplier_business_name}}, <br> @endif {{$name}}')
                ->editColumn('total_items', '{{@format_quantity($total_items)}}')
                ->filterColumn('conatct_name', function ($query, $keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('contacts.name', 'like', "%{$keyword}%")
                        ->orWhere('contacts.supplier_business_name', 'like', "%{$keyword}%");
                    });
                })
                ->addColumn('payment_methods', function ($row) use ($payment_types) {
                    $methods = array_unique($row->payment_lines->pluck('method')->toArray());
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
                ->editColumn('status', function ($row) use ($sales_order_statuses, $is_admin) {
                    $status = '';

                    if ($row->type == 'sales_order') {
                        if ($is_admin && $row->status != 'completed') {
                            $status = '<span class="edit-so-status label '.$sales_order_statuses[$row->status]['class'].'" data-href="'.action([\App\Http\Controllers\SalesOrderController::class, 'getEditSalesOrderStatus'], ['id' => $row->id]).'">'.$sales_order_statuses[$row->status]['label'].'</span>';
                        } else {
                            $status = '<span class="label '.$sales_order_statuses[$row->status]['class'].'" >'.$sales_order_statuses[$row->status]['label'].'</span>';
                        }
                    }

                    return $status;
                })
                ->editColumn('so_qty_remaining', '{{@format_quantity($so_qty_remaining)}}');

            // UC-REM-10: a tela React de Remessas lê o id da linha (o removeColumn acima o tira do JSON) e a hora como
            // está gravada, no fuso da empresa (o @format_datetime da coluna Data soma horas). Colunas a mais; o Blade não as lê.
            if ($only_shipments) {
                $datatable->setRowId(fn ($row) => $row->id)
                    ->addColumn('data_hora', fn ($row) => (string) $row->getRawOriginal('transaction_date'))
                    ->addColumn('documento', fn ($row) => empty($row->document) ? null : asset('uploads/documents/'.rawurlencode($row->document)));
            }

            $datatable->setRowAttr([
                    'data-href' => function ($row) {
                        if (auth()->user()->can('sell.view') || auth()->user()->can('view_own_sell_only')) {
                            return  action([\App\Http\Controllers\SellController::class, 'show'], [$row->id]);
                        } else {
                            return '';
                        }
                    }, ]);

            $rawColumns = ['final_total', 'action', 'total_paid', 'total_remaining', 'payment_status', 'invoice_no', 'discount_amount', 'tax_amount', 'total_before_tax', 'shipping_status', 'types_of_service_name', 'payment_methods', 'return_due', 'conatct_name', 'status'];

            return $datatable->rawColumns($rawColumns)
                      ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown($business_id, false);
        $customers = Contact::customersDropdown($business_id, false);
        $sales_representative = User::forDropdown($business_id, false, false, true);

        //Commission agent filter
        $is_cmsn_agent_enabled = request()->session()->get('business.sales_cmsn_agnt');
        $commission_agents = [];
        if (! empty($is_cmsn_agent_enabled)) {
            $commission_agents = User::forDropdown($business_id, false, true, true);
        }

        //Service staff filter
        $service_staffs = null;
        if ($this->productUtil->isModuleEnabled('service_staff')) {
            $service_staffs = $this->productUtil->serviceStaffDropdown($business_id);
        }

        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        $sources = $this->transactionUtil->getSources($business_id);
        if ($is_woocommerce) {
            $sources['woocommerce'] = 'Woocommerce';
        }

        $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);

        // Inertia render — US-SELL-008 pattern Cockpit canon (PR único).
        // DataTables AJAX legacy continua funcionando via request()->ajax() acima.
        // KPIs counters + coworkAggregates extraídos pra App\Services\Sells\SellsCockpitAggregator
        // (reuso /ia/dashboard, Jana V2). Comportamento idêntico — Pest cobertura paridade.
        $cockpitAggregator = app(\App\Services\Sells\SellsCockpitAggregator::class);
        $sellKpis = $cockpitAggregator->buildSellKpis($business_id);

        // US-SELL-COWORK-COMMISSION — Coluna Comissão na grade só aparece quando
        // setting business_details.sales_cmsn_agnt ≠ 'disable' (gap PR #1043).
        // Valores possíveis em UltimatePOS: 'disable' (oculta), 'user' (todos users),
        // 'cmsn_agnt' (apenas usuários com role commission agent).
        // Multi-tenant Tier 0 (ADR 0093): setting vem do session() já scopado por business_id.
        $cmsnAgntSetting = (string) ($request_session_business_cmsn = request()->session()->get('business.sales_cmsn_agnt'));
        $coworkCommissionEnabled = $cmsnAgntSetting !== '' && $cmsnAgntSetting !== 'disable';

        return \Inertia\Inertia::render('Sells/Index', [
            'sellKpis' => $sellKpis,
            'businessLocations' => $business_locations,
            'paymentTypes' => $payment_types,
            'shippingStatuses' => $shipping_statuses,
            'sources' => $sources,
            'permissions' => [
                'create' => auth()->user()->can('direct_sell.access'),
                'view' => auth()->user()->can('direct_sell.view') ||
                          auth()->user()->can('view_own_sell_only') ||
                          auth()->user()->can('view_commission_agent_sell'),
            ],
            'datatableUrl' => '/sells',
            // US-SELL-COWORK-COMMISSION — flag que liga/desliga coluna Comissão na grade (gap PR #1043).
            'coworkCommissionEnabled' => $coworkCommissionEnabled,
            // UC-VLOJ-592 — a tela de pagamento pergunta ao servidor a multa e os juros da venda vencida.
            ...(app(\App\Services\Loja\CobrancaDoAtraso::class)->ligada((int) $business_id) ? ['cobraAtraso' => true] : []),
            // US-SELL-COWORK-R5-POLISH — agregados Cowork (sparkline 30d + deltas + top vendedor).
            // Inertia::defer pra não bloquear render inicial (pages.md rule canon).
            'coworkAggregates' => \Inertia\Inertia::defer(fn () => $cockpitAggregator->buildCoworkAggregates($business_id)),
        ]);
    }

    /**
     * Onda 6 (ADR 0192 A1 KB-9.75) — Caixa do dia Inertia em rota nova /vendas/caixa.
     *
     * Coexiste com legacy /cash-register/* Blade (decisão Wagner 2026-05-25 ~15h —
     * pattern Cliente Wave A-G drawer 760 · rollback trivial).
     *
     * Retorna props pré-agregadas pelo controller (defesa Tier 0 — sem query no frontend):
     *  - porFormaPagamento: array [{ key, label, icon, clearing, count, total }]
     *  - porOrigem: array [{ source, label, count, total, refs:[{id,invoice_no,os_ref}] }]
     *  - caixaAberto: bool
     *  - cashRegisterId: int|null (pra link "Fechar caixa" navegar legacy)
     *  - totalDia: float
     *  - countDia: int
     *  - dateSelected: 'Y-m-d' (default hoje)
     *
     * Multi-tenant Tier 0 ADR 0093 IRREVOGÁVEL: where('business_id', $business_id)
     * explícito em todo Eloquent (defesa em profundidade além do global scope).
     *
     * Permission gate: direct_sell.view (paridade Sells/Index · Caixa é leitura).
     */
    public function inertiaCaixa(\Illuminate\Http\Request $request)
    {
        // Gate canonical UPOS (paridade Sells/Index — Caixa é leitura).
        if (! auth()->user()->can('direct_sell.view') &&
            ! auth()->user()->can('view_own_sell_only') &&
            ! auth()->user()->can('view_commission_agent_sell')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) $request->session()->get('user.business_id');

        // Date selected — default hoje (timezone biz session já aplicado por middleware).
        $dateInput = (string) $request->input('date', '');
        $date = \Carbon::createFromFormat('Y-m-d', $dateInput ?: now()->format('Y-m-d'));
        $dayStart = (clone $date)->startOfDay();
        $dayEnd = (clone $date)->endOfDay();

        // Forma de pagamento → rótulo (também usado pelo payload do turno).
        $payMethodLabels = [
            'cash' => ['label' => 'Dinheiro', 'icon' => 'cash', 'clearing' => 'imediato'],
            'card' => ['label' => 'Cartão', 'icon' => 'card', 'clearing' => 'D+1'],
            'cheque' => ['label' => 'Cheque', 'icon' => 'cheque', 'clearing' => 'compensação'],
            'bank_transfer' => ['label' => 'Transferência', 'icon' => 'transfer', 'clearing' => 'D+0'],
            'other' => ['label' => 'Outro', 'icon' => 'other', 'clearing' => '—'],
            'advance' => ['label' => 'Adiantamento (vale ou crédito)', 'icon' => 'advance', 'clearing' => '—'],
        ];

        // Agregações do dia: deferidas (RUNBOOK-caixa §3). As 4 props saem do MESMO
        // cálculo, feito uma vez só por request (memo). A troca de data pede as 4 no
        // `only:` e elas são calculadas na hora. REGRA MESTRE valor: nenhuma conta mudou.
        // UC-VLOJ-32: só as lojas do usuário (chave `conferir_loja_ao_gravar`; desligada, o dia inteiro, como sempre),
        // ou uma delas com `?location_id=`.
        // Nulo = todas, sem filtro: a venda sem loja continua na conta de quem tem acesso a tudo.
        $lojas = auth()->user()->permitted_locations($business_id);
        $lojas = $lojas === 'all' ? null : array_map('intval', (array) $lojas);
        $porLoja = $lojas;
        if ($request->filled('location_id')) {
            $escolhida = $request->integer('location_id');
            $daEmpresa = \App\BusinessLocation::where('business_id', $business_id)->whereKey($escolhida)->exists();
            abort_unless($daEmpresa && ($lojas === null || in_array($escolhida, $lojas, true)), 404);
            $lojas = $porLoja = [$escolhida];
        } elseif (! app(\App\Services\Loja\RegrasDaLoja::class)->ligada((int) $business_id, 'conferir_loja_ao_gravar')) {
            $lojas = \App\Services\Acesso\LojasPermitidas::de(); // com `conferir_loja`, as da pessoa; sem ela, o dia inteiro
        }

        $memoDia = null;
        $dia = function () use (&$memoDia, $business_id, $dayStart, $dayEnd, $payMethodLabels, $lojas) {
            return $memoDia ??= $this->buildCaixaDiaPayload($business_id, $dayStart, $dayEnd, $payMethodLabels, $lojas);
        };

        // ── Caixa aberto (UPOS canonical) ──────────────────────────────────────
        // closure D-14: por user/business, não muda com o filtro de data — pula no
        // partial reload do onChangeDate (only: porFormaPagamento/...). Memo `static`
        // garante 1 query só quando caixaAberto + cashRegisterId resolvem no load cheio.
        $openCashRegister = function () use ($business_id) {
            static $reg = false;
            if ($reg === false) {
                $reg = \App\CashRegister::where('business_id', $business_id)
                    ->where('user_id', auth()->user()->id)
                    ->where('status', 'open')
                    ->orderBy('id', 'desc')
                    ->first();
            }

            return $reg;
        };

        return \Inertia\Inertia::render('Sells/Caixa/Index', [
            'porFormaPagamento' => \Inertia\Inertia::defer(fn () => $dia()['porFormaPagamento'], 'dia'),
            'porOrigem' => \Inertia\Inertia::defer(fn () => $dia()['porOrigem'], 'dia'),
            'totalDia' => \Inertia\Inertia::defer(fn () => $dia()['totalDia'], 'dia'),
            'countDia' => \Inertia\Inertia::defer(fn () => $dia()['countDia'], 'dia'),
            // UC-SCAIXA-24: a parte do faturado que ficou a prazo, para as formas de pagamento fecharem com o total.
            'aReceberDia' => \Inertia\Inertia::defer(fn () => $dia()['aReceberDia'], 'dia'),
            // UC-VLOJ-33: fechamento por loja. `optional`: só é calculado quando a tela pede (`only: ['porLoja']`).
            'porLoja' => \Inertia\Inertia::optional(fn () => app(\App\Services\Loja\CaixaPorLoja::class)->doDia($business_id, $dayStart, $dayEnd, $porLoja)),
            'caixaAberto' => fn () => $openCashRegister() !== null,
            'cashRegisterId' => fn () => $openCashRegister()?->id,
            'dateSelected' => $date->format('Y-m-d'),
            // UC-SCAIXA-25: abrir o turno nesta tela. Só as lojas que a pessoa pode usar, começando pela do último turno dela:
            // a venda de outra loja não entra no turno (UC-VLOJ-730), então a escolha errada custa caro.
            'locais' => function () use ($business_id) {
                $ultima = (int) \App\CashRegister::where('business_id', $business_id)->where('user_id', auth()->user()->id)->whereNotNull('location_id')->orderByDesc('id')->value('location_id');

                return collect(\App\BusinessLocation::forDropdown($business_id))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values()
                    ->sortBy(fn (array $l) => $l['id'] === $ultima ? 0 : 1)->values()->all();
            },
            'permissions' => [
                'view' => true, // Já passou o gate acima
                'open' => auth()->user()->can('superadmin') || auth()->user()->can('sell.create'),
                'close' => auth()->user()->can('close_cash_register'),
            ],
            // Thread 07 venda-menu: movimentos do turno aberto. É por turno, não por data
            // (fica fora do `only:` do onChangeDate). Defer: agrega cash_register_transactions.
            'turno' => \Inertia\Inertia::defer(fn () => $this->buildCaixaTurnoPayload($business_id, $openCashRegister(), $payMethodLabels)),
        ]);
    }

    /**
     * UC-VSHOW-53: unitário sem o desconto, desconto da linha inteira em reais e subtotal, numa conta que fecha:
     * quantidade × unitário − desconto = subtotal (mais o imposto da linha, quando há). Só leitura.
     *
     * @param  float|null  $fator  de `PrecoPagoDaLinha::daPropriaLinha`; nulo = o preço gravado já é o que se pagou
     * @return array{unit_price: float, discount: float, subtotal: float}
     */
    private function contaDaLinha(\App\TransactionSellLine $linha, ?float $fator): array
    {
        $quantidade = (float) $linha->quantity;
        $gravado = (float) $linha->unit_price_inc_tax;
        $total = \App\Services\Loja\PrecoPagoDaLinha::total(...);
        $subtotal = $total($quantidade, $gravado, $fator ?? 1.0);
        $cheio = (float) $linha->unit_price_before_discount;
        if ((float) $linha->line_discount_amount <= 0 || $cheio <= 0) {
            return ['unit_price' => (float) $linha->unit_price, 'discount' => 0.0, 'subtotal' => $subtotal];
        }
        $semDesconto = $fator !== null ? $gravado : $cheio;
        $comDesconto = $fator !== null ? $subtotal : $total($quantidade, $gravado - (float) $linha->item_tax);
        $desconto = round($total($quantidade, $semDesconto) - $comDesconto, 2);
        if ($desconto <= 0) {
            // Nenhuma leitura fecha com a venda: o subtotal fica o gravado, como na gaveta, e o desconto anotado não some.
            $anotado = (float) $linha->line_discount_amount;
            $desconto = $linha->line_discount_type === 'percentage' ? round($quantidade * $cheio * $anotado / 100, 2) : $anotado;
        }

        return ['unit_price' => $semDesconto, 'discount' => $desconto, 'subtotal' => $subtotal];
    }

    /** Os dois produtos que só servem para faturar a OS da comunicação visual têm código interno: some da venda. */
    /** O tamanho e a cor da peça vendida ("P/Preto"); nulo no produto sem grade (UC-VLOJ-791). */
    private function variacaoDaLinha(\App\TransactionSellLine $linha): ?string
    {
        $nome = trim((string) $linha->getRelationValue('variations')?->getAttribute('name'));

        return $nome === '' || $nome === 'DUMMY' ? null : $nome;
    }

    /**
     * UC-VLOJ-790 e 797: os recebimentos que a pessoa pode excluir. O do banco, o do extrato, o da folha e o troco ficam de fora. A
     * rota confere de novo.
     *
     * @return list<int>
     */
    private function pagamentosQuePodeExcluir(Transaction $venda): array
    {
        return (string) $venda->getRawOriginal('status') === 'cancelled' || ! auth()->user()?->can('delete_sell_payment') ? []
            : app(\App\Services\Sells\ExclusaoDoRecebimento::class)->liberados((int) $venda->business_id, $venda);
    }

    private function skuParaMostrar(?string $sku): string
    {
        return in_array($sku, array_filter((array) config('comunicacao-visual.faturamento'), 'is_string'), true) ? '' : (string) $sku;
    }

    /**
     * Agregações do dia da Caixa (UC-SCAIXA-01, 05, 06): total, contagem, por forma de
     * pagamento e por origem. Código movido de inertiaCaixa sem mudar nenhuma query.
     * Multi-tenant Tier 0: business_id explícito em toda query.
     *
     * @param  list<int>|null  $lojas  lojas do usuário; nulo = todas (UC-VLOJ-32)
     */
    private function buildCaixaDiaPayload(int $business_id, \Carbon\Carbon $dayStart, \Carbon\Carbon $dayEnd, array $payMethodLabels, ?array $lojas): array
    {
        // Base query Transactions vendas final do dia (Tier 0 multi-tenant).
        $base = \App\Transaction::where('transactions.business_id', $business_id)
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->whereNull('transactions.sub_type')
            ->when($lojas !== null, fn ($q) => $q->whereIn('transactions.location_id', $lojas))
            ->whereBetween('transactions.transaction_date', [$dayStart, $dayEnd]);

        // Total/count dia.
        $totalDia = (float) (clone $base)->sum('transactions.final_total');
        $countDia = (int) (clone $base)->count();
        $aReceberDia = (float) (clone $base)->selectRaw('COALESCE(SUM(GREATEST(transactions.final_total - COALESCE((SELECT SUM(p.amount)'
            . ' FROM transaction_payments p WHERE p.transaction_id = transactions.id AND p.is_return = 0), 0), 0)), 0) as falta')->value('falta');
        // O que já entrou pelo Financeiro deixou de ser a receber (UC-SH-19).
        $peloFinanceiro = $aReceberDia > 0 ? app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebidoEDevolvido($business_id, $base) : null;
        if ($peloFinanceiro !== null) {
            $aReceberDia = max(0.0, round($aReceberDia - $peloFinanceiro['recebido']['valor'] - $peloFinanceiro['devolvido']['valor'], 2));
        }

        // ── Por forma de pagamento ─────────────────────────────────────────────
        // Agrega via transaction_payments (canonical UPOS — pay_method por linha).

        $payRows = \DB::table('transaction_payments as tp')
            ->join('transactions as t', 't.id', '=', 'tp.transaction_id')
            ->where('t.business_id', $business_id)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->whereNull('t.sub_type')
            ->when($lojas !== null, fn ($q) => $q->whereIn('t.location_id', $lojas))
            ->whereBetween('t.transaction_date', [$dayStart, $dayEnd])
            ->where('tp.is_return', 0)
            ->selectRaw('tp.method as method, COUNT(DISTINCT tp.transaction_id) as cnt, SUM(tp.amount) as tot')
            ->groupBy('tp.method')
            ->get();

        // Forma própria da empresa (Pix, crediário…) com o nome que ela deu, e não "Custom pay 1".
        $nomesDaEmpresa = $this->transactionUtil->payment_types(null, true, $business_id);
        $porFormaPagamento = $payRows->map(function ($r) use ($payMethodLabels, $nomesDaEmpresa) {
            $key = (string) $r->method;
            $meta = $payMethodLabels[$key] ?? ['label' => $nomesDaEmpresa[$key] ?? ucfirst(str_replace('_', ' ', $key)), 'icon' => 'other', 'clearing' => '—'];

            return [
                'key' => $key,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'clearing' => $meta['clearing'],
                'count' => (int) $r->cnt,
                'total' => (float) $r->tot,
            ];
        })->values()->all();

        // O que não passou pelo pagamento da venda, para as formas mais o a receber darem o faturado (UC-SCAIXA-24).
        foreach (['recebido' => 'Recebido no Financeiro', 'devolvido' => 'Abatido por devolução'] as $parte => $rotulo) {
            if (($peloFinanceiro[$parte]['valor'] ?? 0) > 0) {
                $porFormaPagamento[] = ['key' => 'financeiro_' . $parte, 'label' => $rotulo, 'icon' => 'other', 'clearing' => '—',
                    'count' => $peloFinanceiro[$parte]['contas'], 'total' => $peloFinanceiro[$parte]['valor']];
            }
        }

        // ── Por origem (A1 KB-9.75 · ADR 0192) ─────────────────────────────────
        // Agrupa por transactions.source (default 'balcao' retroativo · migration default).
        $sourceLabels = [
            'balcao' => 'Balcão',
            'oficina' => 'Oficina',
            'online' => 'Online',
            'comunicacao_visual' => 'Comunicação visual',
        ];

        $sourceRows = (clone $base)
            ->select(
                \DB::raw("COALESCE(transactions.source, 'balcao') as source"),
                \DB::raw('COUNT(*) as cnt'),
                \DB::raw('SUM(transactions.final_total) as tot')
            )
            ->groupBy(\DB::raw("COALESCE(transactions.source, 'balcao')"))
            ->get();

        // Refs por source (id + invoice_no + os_ref) — limit 10 por source pro payload leve.
        $refsBySource = (clone $base)
            ->select(
                'transactions.id',
                'transactions.invoice_no',
                'transactions.os_ref',
                \DB::raw("COALESCE(transactions.source, 'balcao') as source")
            )
            ->whereNotNull('transactions.os_ref')
            ->orderBy('transactions.id', 'desc')
            ->limit(50)
            ->get()
            ->groupBy('source')
            ->map(fn ($g) => $g->take(10)->map(fn ($r) => [
                'id' => (int) $r->id,
                'invoice_no' => (string) $r->invoice_no,
                'os_ref' => (string) $r->os_ref,
            ])->values()->all());

        $porOrigem = $sourceRows->map(function ($r) use ($sourceLabels, $refsBySource) {
            $source = (string) $r->source;

            return [
                'source' => $source,
                'label' => $sourceLabels[$source] ?? ucfirst(str_replace('_', ' ', $source)),
                'count' => (int) $r->cnt,
                'total' => (float) $r->tot,
                'refs' => $refsBySource->get($source, []),
            ];
        })->values()->all();

        return [
            'porFormaPagamento' => $porFormaPagamento,
            'porOrigem' => $porOrigem,
            'totalDia' => $totalDia,
            'countDia' => $countDia,
            'aReceberDia' => round($aReceberDia, 2),
        ];
    }

    /**
     * Movimentos + totais do turno aberto (thread 07 venda-menu · UC-SCAIXA-10..12).
     *
     * REGRA MESTRE valor: NENHUMA conta nova aqui. Os totais vêm de
     * CashRegisterUtil::getRegisterDetails($id) — o MESMO método que alimenta o Blade
     * `cash_register/payment_details` (CashRegisterController@getRegisterDetails/getCloseRegister).
     * A lista é a leitura crua de cash_register_transactions do registro, escopada por business_id.
     */
    private function buildCaixaTurnoPayload(int $business_id, ?\App\CashRegister $reg, array $payMethodLabels): ?array
    {
        if ($reg === null || (int) $reg->business_id !== $business_id) {
            return null;
        }

        $util = app(\App\Utils\CashRegisterUtil::class);
        $d = $util->getRegisterDetails($reg->id);
        $labels = $util->payment_types(null, true, $business_id);
        $m2 = fn ($v) => round((float) $v, 2);
        $rotulo = fn ($m) => $payMethodLabels[$m]['label'] ?? ($labels[$m] ?? (string) $m);

        // UC-VLOJ-800: vale-presente, sinal e crédito têm linha própria. Dentro da forma, a soma das linhas não chegava ao total.
        $semVenda = \DB::table('cash_register_transactions')->where('cash_register_id', $reg->id)->whereNull('transaction_id')
            ->whereIn('transaction_type', ['sell', 'refund'])->groupBy('pay_method', 'transaction_type')
            ->selectRaw("CONCAT(pay_method, '|', transaction_type) as chave, SUM(amount) as valor")->pluck('valor', 'chave');
        $porForma = [];
        foreach (['cash', 'card', 'cheque', 'bank_transfer', 'other', 'advance', 'custom_pay_1', 'custom_pay_2',
            'custom_pay_3', 'custom_pay_4', 'custom_pay_5', 'custom_pay_6', 'custom_pay_7'] as $m) {
            $linha = [
                'key' => $m,
                'label' => $rotulo($m),
                'vendas' => $m2((float) ($d->{"total_{$m}"} ?? 0) - (float) ($semVenda["{$m}|sell"] ?? 0)),
                'despesas' => $m2($d->{"total_{$m}_expense"} ?? 0),
                'devolucoes' => $m2((float) ($d->{"total_{$m}_refund"} ?? 0) - (float) ($semVenda["{$m}|refund"] ?? 0)),
            ];
            // A forma usada só num vale continua na lista (a contagem por forma pede o valor dela); a tabela não a mostra.
            if ($linha['vendas'] != 0 || $linha['despesas'] != 0 || $linha['devolucoes'] != 0 || isset($semVenda["{$m}|sell"]) || isset($semVenda["{$m}|refund"])) {
                $porForma[] = $linha;
            }
        }

        // US-FIN-117: o que veio do Financeiro, com o que foi desfeito de lá, tem linha e nome próprios.
        $recebidoNoFinanceiro = \App\Services\Caixa\FechamentoDoCaixa::recebidoNoFinanceiro((int) $reg->id);
        // [nome, nome quando o valor é negativo]: o pagamento desfeito volta com o sinal trocado.
        $nomeFinanceiro = ['sell' => ['Recebido no Financeiro', 'Recebido no Financeiro'], 'expense' => ['Pago no Financeiro', 'Pagamento desfeito no Financeiro'],
            'refund' => ['Recebimento desfeito no Financeiro', 'Recebimento desfeito no Financeiro']];

        $tipos = ['initial' => 'Abertura', 'sell' => 'Venda', 'expense' => 'Despesa', 'refund' => 'Devolução', 'sangria' => 'Sangria', 'suprimento' => 'Suprimento'];
        $movimentos = \DB::table('cash_register_transactions as crt')
            ->join('cash_registers as cr', 'cr.id', '=', 'crt.cash_register_id')
            ->leftJoin('transactions as t', function ($j) use ($business_id) {
                $j->on('t.id', '=', 'crt.transaction_id')->where('t.business_id', $business_id);
            })
            ->where('cr.business_id', $business_id)
            ->where('cr.id', $reg->id)
            ->orderBy('crt.id', 'desc')
            ->limit(200)
            ->select(['crt.id', 'crt.created_at', 'crt.transaction_type', 'crt.pay_method', 'crt.type', 'crt.amount', 'crt.transaction_id', 't.invoice_no'])
            ->selectRaw('EXISTS(SELECT 1 FROM cash_register_transactions o WHERE o.fin_baixa_id IS NOT NULL AND (o.id = crt.id OR o.id = crt.desfaz_linha_id)) as do_financeiro')
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'hora' => $r->created_at ? \Carbon::parse($r->created_at)->format('H:i') : '',
                'tipo' => (string) $r->transaction_type,
                'tipoLabel' => $r->do_financeiro
                    ? $nomeFinanceiro[$r->transaction_type][$r->amount < 0 ? 1 : 0]
                    : ($r->transaction_id === null && in_array($r->transaction_type, ['sell', 'refund'], true)
                    ? ($r->transaction_type === 'sell' ? 'Vale, sinal ou crédito' : 'Devolução de vale, sinal ou crédito')
                    : ($tipos[$r->transaction_type] ?? (string) $r->transaction_type)),
                'formaLabel' => $rotulo($r->pay_method),
                'sentido' => (string) $r->type, // credit = entra · debit = sai
                'valor' => $m2($r->amount),
                'vendaId' => $r->invoice_no !== null ? (int) $r->transaction_id : null,
                'invoiceNo' => $r->invoice_no,
            ])->values()->all();

        return [
            'id' => (int) $reg->id,
            'abertoEm' => $d->open_time ? \Carbon::parse($d->open_time)->format('d/m H:i') : '',
            'local' => $d->location_name,
            'trocoInicial' => $m2($d->cash_in_hand),
            'totalVendas' => $m2($d->total_sale),
            'semVenda' => $m2((float) $d->total_sem_venda - $recebidoNoFinanceiro),
            'doFinanceiro' => $recebidoNoFinanceiro,
            // UC-VLOJ-800: o pé da tabela é a soma das linhas (totalVendas já vem sem a devolução, e ela saía duas vezes).
            'somaVendas' => $m2(array_sum(array_column($porForma, 'vendas'))),
            'somaDevolucoes' => $m2(array_sum(array_column($porForma, 'devolucoes'))),
            'totalDespesas' => $m2($d->total_expense),
            'totalDevolucoes' => $m2($d->total_refund),
            // Conferência física (thread 07, PR 2). Esperado em dinheiro = a MESMA expressão com
            // que close_register_modal.blade.php preenche "Total em dinheiro" (o campo gravado):
            // cash_in_hand + total_cash − total_cash_refund − total_cash_expense. Nada novo.
            'esperadoDinheiro' => $m2((float) $d->cash_in_hand + (float) $d->total_cash
                - (float) $d->total_cash_refund - (float) $d->total_cash_expense + (float) $d->total_movimento_caixa),
            // US-FIN-099: sangria, suprimento e conferência por forma, só na empresa que ligou.
            'recursos' => array_intersect_key(app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->daEmpresa($business_id),
                ['caixa_movimentos' => 1, 'caixa_conferencia' => 1]),
            'cartoes' => (int) $d->total_card_slips,
            'cheques' => (int) $d->total_cheques,
            'userId' => (int) $reg->user_id,
            'porForma' => $porForma,
            'movimentos' => $movimentos,
            // UC-VLOJ-730: o que a pessoa recebeu em venda de outra loja; está gravado, e não é desta gaveta.
            'foraDoTurno' => array_map(fn (array $f) => ['loja' => $f['loja'], 'forma' => $rotulo($f['forma']), 'valor' => $f['valor']],
                app(\App\Services\Sells\TurnoDoCaixa::class)->foraDoTurno($reg)),
        ];
    }

    // buildCoworkAggregates() extraído para App\Services\Sells\SellsCockpitAggregator
    // (reuso em Modules\Jana\Http\Controllers\IndexController — /ia
    // Jana V2). Lógica preservada verbatim — Pest cobertura paridade.

    /**
     * Show the form for creating a new resource.
     *
     * Tipos reais do retorno: Inertia (V2) · Blade (legado) · redirect (reparo → /pos/create).
     * Antes declarava só Response e os dois primeiros viviam no phpstan-baseline.
     *
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse|\Inertia\Response|\Illuminate\View\View
     */
    public function create()
    {
        // Reparo é um TIPO de venda (UC-S03): quem lê ?sub_type= e entrega o tipo ao
        // Sells/Create é o SellPosController (/pos/create). Esta tela lê ?sale_type= e
        // gravava o reparo como venda comum — medido 2026-10-01 a partir do botão "Nova OS"
        // do Repair/Index. O destino aplica a própria permissão e exige caixa aberto,
        // como os links Blade do Repair sempre exigiram.
        if (request()->get('sub_type') === 'repair') {
            return redirect('/pos/create?sub_type=repair');
        }

        $sale_type = request()->get('sale_type', '');

        if ($sale_type == 'sales_order') {
            if (! auth()->user()->can('so.create')) {
                abort(403, 'Unauthorized action.');
            }
        } else {
            if (! auth()->user()->can('direct_sell.access')) {
                abort(403, 'Unauthorized action.');
            }
        }

        $business_id = request()->session()->get('user.business_id');

        //Check if subscribed or not, then check for users quota
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse();
        } elseif (! $this->moduleUtil->isQuotaAvailable('invoices', $business_id)) {
            return $this->moduleUtil->quotaExpiredResponse('invoices', $business_id, action([\App\Http\Controllers\SellController::class, 'index']));
        }

        $walk_in_customer = $this->contactUtil->getWalkInCustomer($business_id);

        $business_details = $this->businessUtil->getDetails($business_id);
        $taxes = TaxRate::forBusinessDropdown($business_id, true, true);

        $business_locations = BusinessLocation::forDropdown($business_id, false, true);
        $bl_attributes = $business_locations['attributes'];
        $business_locations = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->soOsQueVendem((int) $business_id, $business_locations['locations']); // US-ESTOQUE-020

        $default_location = null;
        foreach ($business_locations as $id => $name) {
            $default_location = BusinessLocation::findOrFail($id);
            break;
        }

        $commsn_agnt_setting = $business_details->sales_cmsn_agnt;
        $commission_agent = [];
        if ($commsn_agnt_setting == 'user') {
            $commission_agent = User::forDropdown($business_id);
        } elseif ($commsn_agnt_setting == 'cmsn_agnt') {
            $commission_agent = User::saleCommissionAgentsDropdown($business_id);
        }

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

        $payment_line = $this->dummyPaymentLine;
        $payment_types = $this->transactionUtil->payment_types(null, true, $business_id);

        //Selling Price Group Dropdown
        $price_groups = SellingPriceGroup::forDropdown($business_id);

        $default_price_group_id = ! empty($default_location->selling_price_group_id) && array_key_exists($default_location->selling_price_group_id, $price_groups) ? $default_location->selling_price_group_id : null;

        // format_now_local pra evitar shift +3h intencional do format_date
        // (ver feedback_carbon_timezone_bug.md). format_date('now') empurra 3h
        // pro futuro porque mantem o shift histórico — pra "agora" e errado.
        $default_datetime = $this->businessUtil->format_now_local(true);

        $invoice_schemes = InvoiceScheme::forDropdown($business_id);
        $default_invoice_schemes = InvoiceScheme::getDefault($business_id);
        if (! empty($default_location) && !empty($default_location->sale_invoice_scheme_id)) {
            $default_invoice_schemes = InvoiceScheme::where('business_id', $business_id)
                                        ->findorfail($default_location->sale_invoice_scheme_id);
        }
        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        //Types of service
        $types_of_service = [];
        if ($this->moduleUtil->isModuleEnabled('types_of_service')) {
            $types_of_service = TypesOfService::forDropdown($business_id);
        }

        // ADR 0251 — Veículo na venda (oficina). Gate per-business CANÔNICO (mesmo de
        // OficinaAuto DataController::modifyAdminMenu): superadmin vê se módulo instalado;
        // demais via hasThePermissionInSubscription('oficina_auto_module'). Vestuário
        // (ROTA LIVRE biz=4) NÃO habilita → seletor de veículo nem aparece (Tier 0 ADR 0093).
        // Instância local de ModuleUtil (mesmo pattern do DataController) — evita
        // somar acessos a $this->moduleUtil baselined no PHPStan ratchet.
        $oficinaModuleUtil = new \App\Utils\ModuleUtil();
        $has_oficina_auto = false;
        if (auth()->user()->can('superadmin')) {
            $has_oficina_auto = $oficinaModuleUtil->isModuleInstalled('OficinaAuto');
        } else {
            $has_oficina_auto = (bool) $oficinaModuleUtil->hasThePermissionInSubscription(
                $business_id,
                'oficina_auto_module',
                'superadmin_package'
            );
        }
        $vehicle_types = ($has_oficina_auto && class_exists(\Modules\OficinaAuto\Http\Controllers\VehicleController::class))
            ? \Modules\OficinaAuto\Http\Controllers\VehicleController::vehicleTypes()
            : [];

        //Accounts
        $accounts = [];
        if ($this->moduleUtil->isModuleEnabled('account')) {
            $accounts = Account::forDropdown($business_id, true, false);
        }

        $status = request()->get('status', '');

        $statuses = Transaction::sell_statuses();

        if ($sale_type == 'sales_order') {
            $status = 'ordered';
        }

        $is_order_request_enabled = false;
        $is_crm = $this->moduleUtil->isModuleInstalled('Crm');
        if ($is_crm) {
            $crm_settings = Business::where('id', auth()->user()->business_id)
                                ->value('crm_settings');
            $crm_settings = ! empty($crm_settings) ? json_decode($crm_settings, true) : [];

            if (! empty($crm_settings['enable_order_request'])) {
                $is_order_request_enabled = true;
            }
        }

        //Added check because $users is of no use if enable_contact_assign if false
        $users = config('constants.enable_contact_assign') ? User::forDropdown($business_id, false, false, false, true) : [];

        $change_return = $this->dummyPaymentLine;

        // Nova venda abre sempre a tela React `Sells/Create` (V2). A Blade de criação foi
        // apagada em 2026-12-17 por decisão [W] ("Apagar agora"): a flag `useV2SellsCreate`
        // valia `true` para todas as empresas desde 2026-05-27 (fallback do FeatureFlagService),
        // então a ramificação Blade não era alcançável. Decisão [W] 2026-12-17: a V2 vira o PDV
        // de balcão; o cadastro e a edição passam para a V3 no cutover (US-SELL-009).
        return \Inertia\Inertia::render('Sells/Create', [
            'businessLocations'    => $business_locations,
            'blAttributes'         => $bl_attributes,
            'defaultLocation'      => $default_location,
            'walkInCustomer'       => \App\Services\Loja\ArquivosDaTela::clienteDaTela($walk_in_customer),
            // US-SELL-079 — resgate de pontos de fidelidade (null = escondido).
            'pontosFidelidade'     => \App\Services\Sells\ResgatePontosFidelidade::propsDaTela((int) $business_id),
            'paymentTypes'         => app(\App\Services\Sells\FormaDePagamento::class)->nomesParaEscolher($payment_types, (int) $business_id),
            'invoiceSchemes'       => $invoice_schemes,
            'defaultInvoiceScheme' => $default_invoice_schemes,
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
            // US-SELL-078: a tela pede o ICMS-ST só quando a empresa pode ter.
            'icmsStNaVenda'        => \App\Services\Sells\IcmsStDaVenda::podeTer((int) $business_id),
            'descontosDaLoja'      => app(\App\Services\Loja\DescontosDaLoja::class)->props((int) $business_id),
            'pedidoPorGrade'       => app(\App\Services\Loja\PedidoPorGrade::class)->props((int) $business_id),
            // UC-FNFE-144: campo "Pedido do cliente", só com a função do Fiscal ligada.
            'pedidoDoCliente'      => \Modules\NfeBrasil\Services\Venda\PedidoDoCliente::campo((int) $business_id) !== null,
            'valePresente'         => app(\App\Services\Loja\ValePresente::class)->ligada((int) $business_id),
            'balcaoDePecas'        => app(\App\Services\Suprimentos\Balcao\TelaDoBalcao::class)->props((int) $business_id),
            'pixNoCaixa'           => app(\App\Services\Loja\PixNoCaixa::class)->ligado((int) $business_id) ? ['podeLiberar' => auth()->user()->can('sell.delete')] : null,
            'vendaSemInternet'     => \App\Services\Sells\VendaOffline::pelaLoja((int) $business_id),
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
            // ADR 0251 — veículo na venda direta de oficina (gated per-business).
            'hasOficinaAuto'       => $has_oficina_auto,
            'vehicleTypes'         => $vehicle_types,
            'users'                => $users,
            'permissions'          => [
                'editDiscount' => true,  // SellController não tem flag separado (pos screen é só SellPosController)
                // UC-VLOJ-637: com o limite da vendedora ligado, só digita preço quem tem a permissão (o servidor também recusa).
                'editPrice'    => app(\App\Services\Sells\AlcadaDaVenda::class)->podeDigitarPreco(auth()->user(), (int) $business_id),
                'maxDiscount'  => auth()->user()->max_sales_discount_percent,
                // Mesma regra de StoreContactRequest::authorize para cliente: sem ela, a busca não oferece "Cadastrar".
                'criarCliente' => auth()->user()->can('customer.create') || auth()->user()->can('customer.view_own'),
            ],
            'subType'              => $sale_type ?: null,
            'statuses'             => $statuses,
            'isOrderRequestEnabled' => $is_order_request_enabled,
            // US-SELL-080 — cliente/produto/origem vindos da query, só do business da sessão.
            // null = sem parâmetros (a tela de sempre). É a porta do "Renovar pacote" do Fisio.
            'prefill'              => app(\App\Services\Sells\VendaPreenchida::class)->paraTela(
                (int) $business_id,
                request()->query(),
                ! empty($default_location->id) ? (int) $default_location->id : null,
                $default_price_group_id !== null ? (int) $default_price_group_id : null,
            ),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * US-SELL-008 — Lista JSON minimalista pra Sells/Index.tsx (Inertia React).
     * Retorna últimas N vendas filtradas por payment_status (pill ativa).
     * Simpler do que getListSells — 8 campos por linha.
     */
    public function inertiaList(Request $request)
    {
        // Thread 01 (Lista de POS · Sells/Pos/Index) — filtro OPCIONAL por tipo de venda.
        // Whitelist 0/1; ausente (ou qualquer outro valor) = comportamento de sempre, todas as
        // vendas finais (o default do Sells/Index não muda). `is_direct_sale=0` é a "Lista de
        // POS": o legado `sale_pos/index` chamava `SellController@index?is_direct_sale=0`.
        $isDirectSaleRaw = (string) $request->input('is_direct_sale', '');
        $isDirectSale = in_array($isDirectSaleRaw, ['0', '1'], true) ? (int) $isDirectSaleRaw : null;
        $listaPos = $isDirectSale === 0;

        // Na Lista de POS vale o gate do legado (`SellPosController@index`: sell.view OU
        // sell.create). Fora dela, o gate de sempre — quem só tem sell.view continua 403 na
        // lista geral.
        $podeListaPos = $listaPos && (auth()->user()->can('sell.view') || auth()->user()->can('sell.create'));

        // Pílula "Rascunhos" da consulta de vendas ([W] 2026-10-19, pedido da ROTA LIVRE): o
        // rascunho é o 1º estágio do pipeline da venda (`quote_draft`, InitialStageResolver), então
        // mora na mesma lista. `status=draft` troca o universo de "venda final" para "rascunho comum"
        // (status draft, sub_status NULL — orçamento e proforma têm tela própria). Ausente ou outro
        // valor = comportamento de sempre. O gate é o do legado `getDrafts` (draft.view_all|own).
        $somenteRascunhos = (string) $request->input('status', '') === 'draft';
        $podeRascunhos = auth()->user()->can('draft.view_all') || auth()->user()->can('draft.view_own');
        if ($somenteRascunhos && ! $podeRascunhos) {
            abort(403);
        }
        if (!auth()->user()->can('direct_sell.view') &&
            !auth()->user()->can('view_own_sell_only') &&
            !auth()->user()->can('view_commission_agent_sell') &&
            !$podeListaPos &&
            !$somenteRascunhos) { // rascunho já passou pelo gate próprio acima
            abort(403);
        }

        $business_id = request()->session()->get('user.business_id');
        $payment_status = $request->input('payment_status'); // '', paid, open (a aba Pendente: tudo o que não está pago), due, partial, overdue
        $search = trim((string) $request->input('q', ''));
        // anti-DoS: hard cap 200 (US-SELL-008 contract).
        $limit = min((int) $request->input('limit', 200), 200);
        $perPage = min(max((int) $request->input('per_page', 25), 5), $limit);
        $page = max((int) $request->input('page', 1), 1);

        // US-SELL-021 — Whitelist de campos de data (header dropdown 7 opções).
        // Alias frontend → expressão SQL. Mapping Delphi → Laravel canônico em
        // memory/research/clientes-legacy-officeimpresso/_MAPPING/TELA-LISTA-VENDAS.md §5.
        $dateFieldMap = [
            'transaction_date' => 'transactions.transaction_date', // DT_EMISSAO (default)
            'updated_at'       => 'transactions.updated_at',       // DT_ALTERACAO
            'nfe_issued_at'    => 'nfe.emitido_em',                // NF_DT_EMISSAO (JOIN nfe_emissoes)
            'invoiced_at'      => 'transactions.invoiced_at',      // DT_FATURAMENTO
            'invoice_sent_at'  => 'transactions.invoice_sent_at',  // FATURAMENTO_DT_ENVIO
            'competence_date'  => 'transactions.competence_date',  // DT_COMPETENCIA
            'due_date'         => 'transactions.due_date',         // PROJETO_DT_FIM (data prometida)
        ];
        $dateField = $request->input('date_field', 'transaction_date');
        if (! array_key_exists($dateField, $dateFieldMap)) {
            $dateField = 'transaction_date';
        }
        $dateFieldSql = $dateFieldMap[$dateField];

        // date_from / date_to aplicam ao date_field escolhido.
        $dateFrom = trim((string) $request->input('date_from', ''));
        $dateTo = trim((string) $request->input('date_to', ''));
        // UC-SIDX-03 — `date_to` só com a data (AAAA-MM-DD, formato dos presets e do
        // <input type="date"> do SellsDateFilter) cobre o DIA INTEIRO. Comparado cru,
        // `<= '2026-10-01'` vira `<= '2026-10-01 00:00:00'` e tirava da lista toda venda
        // do último dia depois da meia-noite — o preset "Dia" mostrava o dia praticamente vazio.
        // `date_to` que já traz hora é respeitado como veio.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1) {
            $dateTo .= ' 23:59:59';
        }

        // Whitelist de colunas ordenáveis — alias frontend → expressão SQL.
        $sortMap = [
            'transaction_date' => 'transactions.transaction_date',
            'invoice_no'       => 'transactions.invoice_no',
            'customer_name'    => 'contacts.name',
            'final_total'      => 'transactions.final_total',
            'payment_status'   => 'transactions.payment_status',
        ];
        $sortKey = $request->input('sort', 'transaction_date');
        if (! array_key_exists($sortKey, $sortMap)) {
            $sortKey = 'transaction_date';
        }
        $sortDir = strtolower($request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $q = \App\Transaction::leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')
            ->leftJoin('business_locations as bl', 'transactions.location_id', '=', 'bl.id')
            // US-SELL-023 — JOIN sale_process_stages pra retornar current_stage_key
            // (badge produção na lista). LEFT JOIN preserva vendas legadas sem FSM
            // (current_stage_id NULL → stage_key NULL → frontend mostra "—" silencioso).
            // sale_process_stages NÃO tem business_id direto — tenancy garantido via
            // SaleProcess (skill multi-tenant-patterns Tier A); FK em current_stage_id
            // só pode apontar pra stage do mesmo business porque foi resolvido pelo
            // ExecuteStageActionService que valida tenancy.
            ->leftJoin('sale_process_stages as sps', 'transactions.current_stage_id', '=', 'sps.id')
            // US-SELL-COWORK — JOIN users pra exibir vendedor "atendido por" (Cowork KB-9.75).
            // LEFT JOIN preserva vendas sem created_by (legacy).
            ->leftJoin('users as seller_u', 'transactions.created_by', '=', 'seller_u.id')
            // US-SELL-COWORK-COMMISSION — JOIN users pra coluna Comissão (gap PR #1043).
            // LEFT JOIN porque commission_agent é nullable (vendas sem comissionado).
            // Multi-tenant Tier 0 (ADR 0093): transactions.business_id continua sendo
            // o filtro principal; a tabela users tem business_id (UltimatePOS pattern)
            // e users.id é FK seguro porque commission_agent foi escolhido entre os
            // usuários do MESMO business (via dropdown). Defesa adicional: o JOIN
            // não vaza dados — apenas exibe nome de usuário já visível no Edit form.
            ->leftJoin('users as cmsn_user', 'transactions.commission_agent', '=', 'cmsn_user.id')
            ->where('transactions.business_id', $business_id)
            ->where('transactions.type', 'sell')
            ->vendaComumOuBonificacao('transactions.sub_type');

        if ($somenteRascunhos) {
            $q->where('transactions.status', 'draft')->whereNull('transactions.sub_status');
        } else {
            $q->where('transactions.status', 'final');
        }

        if ($isDirectSale !== null) {
            $q->where('transactions.is_direct_sale', $isDirectSale);
        }
        // Lista de POS: mesma restrição de local do legado (SellController@index AJAX,
        // `permitted_locations`). Só neste modo — o default do Sells/Index não muda.
        $q->tap(\App\Services\Acesso\LojasPermitidas::limite());
        if ($listaPos) {
            $permittedLocations = auth()->user()->permitted_locations();
            if ($permittedLocations !== 'all') {
                $q->whereIn('transactions.location_id', $permittedLocations);
            }
            app(\App\Services\Sells\ListaDoPos::class)->filtrar($q, $request, auth()->user(), $this->businessUtil->is_admin(auth()->user()));
        }

        // US-SELL-021 — JOIN nfe_emissoes só quando precisamos da NF_DT_EMISSAO.
        // Tabela tem unique (business_id, transaction_id) — não duplica linhas.
        if ($dateField === 'nfe_issued_at') {
            $q->leftJoin('nfe_emissoes as nfe', function ($j) use ($business_id) {
                $j->on('nfe.transaction_id', '=', 'transactions.id')
                    ->where('nfe.business_id', '=', $business_id);
            });
        }

        // US-SELL-021 — filtros date_from/date_to aplicam ao date_field escolhido.
        if ($dateFrom !== '') {
            $q->whereRaw("$dateFieldSql >= ?", [$dateFrom]);
        }
        if ($dateTo !== '') {
            $q->whereRaw("$dateFieldSql <= ?", [$dateTo]);
        }

        // Rascunhos: escopo do legado `getDraftDatables` — quem só tem draft.view_own vê os dele,
        // e a restrição de local vale como lá.
        if ($somenteRascunhos) {
            if (! auth()->user()->can('draft.view_all')) {
                $q->where('transactions.created_by', request()->session()->get('user.id'));
            }
            $permittedLocations = auth()->user()->permitted_locations();
            if ($permittedLocations !== 'all') {
                $q->whereIn('transactions.location_id', $permittedLocations);
            }
        } elseif (!auth()->user()->can('direct_sell.view')) {
            // Permission scope (mesmo padrão do index() AJAX).
            $q->where(function ($qq) {
                if (auth()->user()->hasAnyPermission(['view_own_sell_only', 'access_own_shipping'])) {
                    $qq->whereIn('transactions.created_by', \App\Services\Acesso\Alcance::equipe(request()->session()->get('user.id')));
                }
                if (auth()->user()->hasAnyPermission(['view_commission_agent_sell', 'access_commission_agent_shipping'])) {
                    $qq->orWhereIn('transactions.commission_agent', \App\Services\Acesso\Alcance::equipe(request()->session()->get('user.id')));
                }
            });
        }

        // Busca livre por cliente (name / supplier_business_name) ou número de fatura.
        if ($search !== '') {
            $q->where(function ($qq) use ($search) {
                $like = '%' . $search . '%';
                $qq->where('contacts.name', 'like', $like)
                    ->orWhere('contacts.supplier_business_name', 'like', $like)
                    ->orWhere('transactions.invoice_no', 'like', $like);
            });
        }

        $semAba = clone $q; // UC-SIDX-46: o número de cada aba não depende da aba aberta
        // Pill filter. Bonificação não cobra: não está pendente nem vencida (UC-SIDX-48).
        if (in_array($payment_status, ['open', 'overdue', 'due', 'partial'], true)) {
            \App\Transaction::filtrarSemBonificacao($q, 'transactions.sub_type');
        }
        if ($payment_status === 'overdue') {
            $q->whereIn('transactions.payment_status', ['due', 'partial'])
                ->whereNotNull('transactions.pay_term_number')
                ->whereNotNull('transactions.pay_term_type')
                // 'Hoje' da empresa: o CURDATE() do banco (UTC) vira o dia às 21h de Brasília.
                ->whereRaw("IF(transactions.pay_term_type='days', DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY) < ?, DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH) < ?)", [now()->toDateString(), now()->toDateString()]);
        } elseif ($payment_status === 'open') {
            $q->whereRaw("COALESCE(transactions.payment_status, '') <> 'paid'");
        } elseif (in_array($payment_status, ['paid', 'due', 'partial'], true)) {
            $q->where('transactions.payment_status', $payment_status);
        }

        // UC-SIDX-07 — pílulas Faturada e Cancelada filtram no servidor (antes filtravam só a
        // página carregada no navegador, e total, paginação e rodapé contavam as outras).
        // Mesmo critério do `fiscal_status` da linha (lookup abaixo): a emissão da venda, que
        // é única por (business_id, transaction_id) e exclui a apagada (SoftDeletes do
        // NfeEmissao). Business no subselect: a nota de outra empresa não marca esta venda
        // (Tier 0, ADR 0093). Fica antes do clone dos totais, então o rodapé vale para o filtro.
        $fiscalStatus = (string) $request->input('fiscal_status', '');
        if (in_array($fiscalStatus, ['autorizada', 'cancelada'], true) && \Illuminate\Support\Facades\Schema::hasTable('nfe_emissoes')) {
            $q->whereExists(function ($sub) use ($business_id, $fiscalStatus) {
                $sub->selectRaw('1')
                    ->from('nfe_emissoes as ne_f')
                    ->whereColumn('ne_f.transaction_id', 'transactions.id')
                    ->where('ne_f.business_id', $business_id)
                    ->whereNull('ne_f.deleted_at')
                    ->where('ne_f.status', $fiscalStatus);
            });
        }

        // US-SELL-017 — Totalizador rodapé. Calcula totais SOBRE O FILTRO INTEIRO
        // (não só página corrente). Clone do builder antes do paginate pra preservar
        // joins/wheres mas remover orderBy/limit. Subquery separada pra somar
        // total_paid (mesma lógica do select da grid — coluna não existe direta).
        // P-154 — a bonificação aparece na lista (UC-SBON-02), mas não é receita nem valor a
        // receber: fica fora dos três valores do rodapé; a contagem de linhas segue com ela.
        $semBonif = \App\Transaction::sqlSemBonificacao('transactions.sub_type');
        $totalsQuery = (clone $q);
        $totalsRow = $totalsQuery->selectRaw(
            'COUNT(transactions.id) as count_rows, '.
            "COALESCE(SUM(IF({$semBonif}, transactions.final_total, 0)), 0) as sum_final_total, ".
            "COALESCE(SUM(IF({$semBonif}, (SELECT COALESCE(SUM(IF(tp.is_return = 0, tp.amount, tp.amount * -1)), 0) FROM transaction_payments as tp WHERE tp.transaction_id = transactions.id), 0)), 0) as sum_total_paid"
        )->first();
        $sumFinalTotal = (float) ($totalsRow->sum_final_total ?? 0);
        // O que entrou só pelo Financeiro, venda a venda: o rodapé soma tudo, e o cartão reparte pela faixa de atraso.
        $soNoFinanceiro = $sumFinalTotal > (float) ($totalsRow->sum_total_paid ?? 0)
            ? app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebidoSoNoFinanceiroPorConta((int) $business_id, (clone $q)->whereRaw($semBonif), true) : [];
        $sumTotalPaid = (float) ($totalsRow->sum_total_paid ?? 0) + array_sum($soNoFinanceiro);
        $totals = [
            'count'           => (int) ($totalsRow->count_rows ?? 0),
            'sum_final_total' => $sumFinalTotal,
            'sum_total_paid'  => $sumTotalPaid,
            'sum_due'         => max(0.0, $sumFinalTotal - $sumTotalPaid),
        ];
        if ($listaPos) { // UC-POS-09: contagem por situação, forma e tipo de serviço no rodapé
            $totals += app(\App\Services\Sells\ListaDoPos::class)->resumo($q, (int) $business_id);
        } elseif (! $somenteRascunhos) { // UC-SIDX-45 e 46: os cartões e as abas dizem o filtro inteiro, e não a página
            $totals['cartoes'] = app(\App\Services\Sells\CartoesDoFiltro::class)->ler((int) $business_id, $q, $semAba, $soNoFinanceiro);
        }

        // total_paid via subquery — coluna não existe em transactions (UltimatePOS pattern).
        // Ref: TransactionUtil.php:2400 e :2983.
        $paginator = $q->orderBy($sortMap[$sortKey], $sortDir)
            // Ordem secundária estável pra empate (id desc evita resultados embaralhados).
            ->orderBy('transactions.id', 'desc')
            ->paginate($perPage, [
                'transactions.id',
                'transactions.transaction_date',
                'transactions.invoice_no',
                'transactions.final_total',
                \DB::raw('(SELECT COALESCE(SUM(IF(tp.is_return = 0, tp.amount, tp.amount * -1)), 0) FROM transaction_payments as tp WHERE tp.transaction_id = transactions.id) as total_paid'),
                'transactions.payment_status',
                'transactions.sub_type',
                'transactions.current_stage_id',
                'transactions.status',
                'transactions.shipping_status',
                'transactions.pay_term_number',
                'transactions.pay_term_type',
                'contacts.name as customer_name',
                'contacts.supplier_business_name as customer_business',
                'bl.name as location_name',
                // US-SELL-021 — display_date é o valor do date_field escolhido pra mostrar na coluna Data.
                \DB::raw($dateFieldSql . ' as display_date'),
                // US-SELL-023 — current_stage_key vem do JOIN sale_process_stages (badge produção).
                // NULL pra vendas legadas sem FSM iniciado.
                'sps.key as current_stage_key',
                // US-SELL-024 — flag boolean explícita "venda agrupada" (default false em vendas legadas).
                // Defesa: COALESCE pra schemas SQLite Pest sem a coluna ainda (default 0).
                \DB::raw('COALESCE(transactions.is_grouped_invoice, 0) as is_grouped_invoice'),
                // US-SELL-COWORK — pipeline visual (dot stepper + label) do prototype KB-9.75.
                // pipeline_total via subquery — mesmo process_id da stage atual.
                'sps.sort_order as pipeline_sort_order',
                'sps.name as pipeline_name',
                'sps.color as pipeline_color',
                \DB::raw('(SELECT COUNT(*) FROM sale_process_stages sps_t WHERE sps_t.process_id = sps.process_id) as pipeline_total'),
                // US-SELL-COWORK — vendedor (created_by → users).
                'seller_u.first_name as seller_first_name',
                'seller_u.surname as seller_surname',
                'seller_u.username as seller_username',
                'seller_u.id as seller_id',
                // US-SELL-COWORK-COMMISSION — comissionado (commission_agent → users).
                // NULL pra vendas sem comissionado (gap PR #1043).
                'transactions.commission_agent as commission_agent_id',
                'cmsn_user.first_name as commission_agent_first_name',
                'cmsn_user.last_name as commission_agent_last_name',
                'cmsn_user.username as commission_agent_username',
                // US-SELL-COWORK — items_summary (primeiro produto + qty total) pra exibir sub-linha "cliente / produto".
                \DB::raw('(SELECT p.name FROM transaction_sell_lines tsl_n LEFT JOIN products p ON tsl_n.product_id = p.id WHERE tsl_n.transaction_id = transactions.id ORDER BY tsl_n.id ASC LIMIT 1) as items_first_name'),
                \DB::raw('(SELECT COUNT(*) FROM transaction_sell_lines tsl_c WHERE tsl_c.transaction_id = transactions.id) as items_count'),
                \DB::raw('(SELECT COALESCE(SUM(tsl_q.quantity), 0) FROM transaction_sell_lines tsl_q WHERE tsl_q.transaction_id = transactions.id) as items_total_qty'),
                \DB::raw('(SELECT u.short_name FROM transaction_sell_lines tsl_u JOIN products p_u ON p_u.id = tsl_u.product_id JOIN units u ON u.id = p_u.unit_id WHERE tsl_u.transaction_id = transactions.id ORDER BY tsl_u.id ASC LIMIT 1) as items_unidade'),
                // US-SELL-COWORK — pagamento: método dominante (último registrado) + número de parcelas (count > 0 amount).
                \DB::raw('(SELECT method FROM transaction_payments tp_m WHERE tp_m.transaction_id = transactions.id AND tp_m.is_return = 0 ORDER BY tp_m.id DESC LIMIT 1) as last_payment_method'),
                \DB::raw('(SELECT COUNT(*) FROM transaction_payments tp_i WHERE tp_i.transaction_id = transactions.id AND tp_i.is_return = 0 AND tp_i.amount > 0) as installments_count'),
                \DB::raw('(SELECT COUNT(DISTINCT tp_f.method) FROM transaction_payments tp_f WHERE tp_f.transaction_id = transactions.id AND tp_f.is_return = 0 AND tp_f.amount > 0) as payment_methods_count'),
                // Indicador "venda com devolução" — restaura a setinha de retorno que existia
                // no Blade legado (SellController@index → return_exists, fa-undo) e sumiu no
                // rewrite Cowork #1032 (incidente 2026-07-03, biz=4 ROTA LIVRE). Critério
                // canônico do UltimatePOS: existe uma transação sell_return apontando pra esta
                // venda via return_parent_id (ver TransactionUtil::getSellsCurrentFy join SR).
                // Tier 0 (ADR 0093) — o `sr.business_id` foi ADICIONADO em 2026-07-28: a
                // subquery é CRUA e `App\Transaction` não tem global scope (medido: 0
                // `addGlobalScope`), então nada supria o escopo. Sem o filtro, uma devolução
                // de OUTRO business acendia a setinha de retorno nesta lista. Provado pelo par
                // `UC-SIDX-01` (A controle positivo ✓ / B contrato ⨯) de
                // SellsIndexTenantContratoTest, que ficou ~24h no repo sem lane que o rodasse.
                \DB::raw("(SELECT COUNT(*) FROM transactions sr WHERE sr.return_parent_id = transactions.id AND sr.business_id = transactions.business_id AND sr.type = 'sell_return') as return_exists"),
                // ADR 0192 — Integração Vendas × Oficina (A1 KB-9.75): coluna Origem.
                // COALESCE pra default 'balcao' retroativo (vendas legacy sem source).
                \DB::raw("COALESCE(transactions.source, 'balcao') as source"),
                'transactions.os_ref',
            ], 'page', $page);
        $rows = $paginator->getCollection();
        app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->completarPago((int) $business_id, $rows);

        // US-NFE-MANUAL — lookup fiscal_status pra mostrar badge na lista (1 query extra).
        // Pega emissão mais recente por TX (autorizada > pendente > rejeitada).
        $txIds = $rows->pluck('id')->toArray();
        $fiscalByTx = collect();
        if (!empty($txIds) && class_exists(\Modules\NfeBrasil\Models\NfeEmissao::class)) {
            $fiscalByTx = \Modules\NfeBrasil\Models\NfeEmissao::where('business_id', $business_id)
                ->whereIn('transaction_id', $txIds)
                ->orderByDesc('id')
                ->get(['transaction_id', 'modelo', 'status'])
                ->groupBy('transaction_id')
                ->map(fn($group) => $group->first());
        }

        // ADR 0251 — placa do veículo por venda (consulta). Lookup separado guardado
        // por hasColumn/hasTable (degrada gracioso pré-migration ou OficinaAuto ausente,
        // inclusive no SQLite do Pest). Scoped por business_id (Tier 0 ADR 0093).
        $vehiclePlateByTx = collect();
        if (! empty($txIds)
            && \Illuminate\Support\Facades\Schema::hasColumn('transactions', 'vehicle_id')
            && \Illuminate\Support\Facades\Schema::hasTable('vehicles')) {
            $vehiclePlateByTx = \DB::table('transactions')
                ->join('vehicles', 'vehicles.id', '=', 'transactions.vehicle_id')
                ->whereIn('transactions.id', $txIds)
                ->where('vehicles.business_id', $business_id)
                ->pluck('vehicles.plate', 'transactions.id');
        }

        // P-031 — "Duplicada de V-x" na linha. Lookup separado (como a placa), escopado por
        // business_id nos DOIS lados: a origem só aparece se for da mesma empresa (ADR 0093).
        $duplicadaDeByTx = $this->origensDaDuplicacao($business_id, $txIds);

        // P-032 — "Devolução parcial · 2 de 3" / "Devolvida": quanto já voltou de quanto saiu,
        // só para as vendas com devolução. `quantity_returned` é o acumulado que addSellReturn
        // grava por linha. Leitura, não mexe em valor nem estoque. Escopo por empresa (ADR 0093).
        $comDevolucao = $rows->filter(fn ($r) => (int) ($r->return_exists ?? 0) > 0)->pluck('id')->all();
        $devolucaoByTx = empty($comDevolucao) ? collect() : \DB::table('transaction_sell_lines as l')
            ->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->whereIn('l.transaction_id', $comDevolucao)
            ->where('t.business_id', $business_id)
            ->whereNull('l.parent_sell_line_id')
            ->groupBy('l.transaction_id')
            ->get([\DB::raw('l.transaction_id as tx_id'), \DB::raw('SUM(l.quantity) as vendida'), \DB::raw('SUM(l.quantity_returned) as devolvida')])
            ->mapWithKeys(fn ($d) => [(int) $d->tx_id => [
                'devolvida' => round((float) $d->devolvida, 4),
                'vendida' => round((float) $d->vendida, 4),
                'total' => (float) $d->vendida > 0 && (float) $d->devolvida >= (float) $d->vendida,
            ]]);

        $pessoa = auth()->user();
        $podeEditar = $pessoa->can('direct_sell.update') || $pessoa->can('so.update');
        $podeExcluir = $pessoa->can('sell.delete') || $pessoa->can('direct_sell.delete') || $pessoa->can('so.delete');

        // UC-SH-25: o que entrou só pelo Financeiro também tem forma. Uma leitura para a página inteira.
        $pagasIds = $rows->whereIn('payment_status', ['paid', 'partial'])->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $peloFinanceiro = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebimentosForaDaVenda((int) $business_id, $pagasIds);

        // UC-VLOJ-725: venda paga em mais de uma forma diz todas ("Dinheiro + Vale-presente"), na ordem em que entraram.
        $variasFormas = $rows->filter(fn ($r) => (int) ($r->installments_count ?? 0) > 1 || (int) ($r->installments_count ?? 0) === 1 && isset($peloFinanceiro[(int) $r->id]))->pluck('id')->all();
        $formasByTx = empty($variasFormas) ? collect() : \DB::table('transaction_payments')->whereIn('transaction_id', $variasFormas)
            ->where('business_id', $business_id)->where('is_return', 0)->where('amount', '>', 0)->orderBy('id')->get(['transaction_id', 'method', 'transaction_no'])
            ->groupBy('transaction_id')->map(fn ($g) => $g->map(fn ($p) => \App\Services\Sells\FormaDePagamento::forma((string) $p->method, (string) $p->transaction_no))->filter()->unique()->values());

        $semCancelar = $this->etapasSemCancelamento($rows);
        $podeDevolver = auth()->user()->can('access_sell_return') || auth()->user()->can('access_own_sell_return');
        $detalhesDoPos = $listaPos ? app(\App\Services\Sells\ListaDoPos::class)->detalhes((int) $business_id, array_map('intval', $txIds)) : collect();

        $rows = $rows
            ->map(function ($r) use ($fiscalByTx, $vehiclePlateByTx, $duplicadaDeByTx, $devolucaoByTx, $formasByTx, $peloFinanceiro, $podeDevolver, $semCancelar, $pessoa, $podeEditar, $podeExcluir, $business_id, $detalhesDoPos, $listaPos) {
                // Calcula overdue inline (boolean derivado, evita re-query).
                $overdue = false;
                $daysToDue = null;
                $bonificacao = $r->sub_type === \App\Transaction::SUB_TYPE_BONIFICACAO;
                if (! $bonificacao && in_array($r->payment_status, ['due', 'partial'], true) && $r->pay_term_number && $r->pay_term_type) {
                    $dueDate = $r->pay_term_type === 'days'
                        ? \Carbon\Carbon::parse($r->transaction_date)->addDays((int) $r->pay_term_number)
                        : \Carbon\Carbon::parse($r->transaction_date)->addMonths((int) $r->pay_term_number);
                    // US-SELL-COWORK — days_to_due signed int (negativo = atraso).
                    // diffInDays(false) preserva sinal. now()->startOfDay() pra evitar drift de horas.
                    $daysToDue = (int) round(\Carbon\Carbon::now()->startOfDay()->diffInDays($dueDate->copy()->startOfDay(), false));
                    $overdue = $daysToDue < 0; // quem vence hoje ainda está no prazo, a qualquer hora
                }

                // US-SELL-COWORK — sla_kind (fresh/warning/overdue/paid) — espelha vdSlaInfo() do prototype.
                //   fsm/payment paid → paid (sem SLA)
                //   overdue ou daysToDue < 0 → overdue
                //   daysToDue <= 7 → warning (atrasando)
                //   daysToDue > 7 → fresh (vence em N+d)
                //   sem pay_term → fresh (não está atrasando — sem prazo definido)
                if ($r->payment_status === 'paid') {
                    $slaKind = 'paid';
                } elseif ($daysToDue === null) {
                    $slaKind = 'fresh';
                } elseif ($daysToDue < 0) {
                    $slaKind = 'overdue';
                } elseif ($daysToDue <= 7) {
                    $slaKind = 'warning';
                } else {
                    $slaKind = 'fresh';
                }

                $fiscal = $fiscalByTx->get($r->id);

                // US-SELL-COWORK — seller_name display (preferência first_name; fallback username; fallback null).
                $sellerName = trim(($r->seller_first_name ?? '') . ' ' . ($r->seller_surname ?? '')) ?: ($r->seller_username ?? null);

                // US-SELL-COWORK-COMMISSION — commission_agent_name (mesmo pattern do seller).
                // first_name + last_name; fallback username; fallback null (sem comissionado).
                $commissionAgentName = null;
                if (! empty($r->commission_agent_id)) {
                    $commissionAgentName = trim(($r->commission_agent_first_name ?? '') . ' ' . ($r->commission_agent_last_name ?? ''))
                        ?: ($r->commission_agent_username ?? null);
                }
                $sellerAbbr = null;
                if ($sellerName) {
                    $parts = explode(' ', trim($sellerName));
                    $sellerAbbr = mb_strtoupper(mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : mb_substr($parts[0], 1, 1)));
                }

                // US-SELL-COWORK — payment_method_label PT-BR (UltimatePOS armazena chaves curtas).
                $noFinanceiro = $peloFinanceiro[(int) $r->id] ?? [];
                $formas = $formasByTx->get($r->id, collect())
                    ->concat(array_map(fn (array $b) => \App\Services\Sells\FormaDePagamento::formaDoFinanceiro($b['meio']), $noFinanceiro))->filter()->unique()->values();
                $variasFormasNaVenda = $formas->count() > 1;
                $paymentMethodLabel = $variasFormasNaVenda ? $formas->implode(' + ')
                    : (\App\Services\Sells\FormaDePagamento::forma((string) ($r->last_payment_method ?? '')) ?? $formas->first());

                // US-SELL-COWORK — items_summary "Produto X · 200un" ou "Produto X (+2 itens)".
                $itemsSummary = null;
                if ($r->items_first_name) {
                    $qty = (float) ($r->items_total_qty ?? 0);
                    $cnt = (int) ($r->items_count ?? 0);
                    if ($cnt > 1) {
                        $itemsSummary = $r->items_first_name . ' (+' . ($cnt - 1) . ($cnt === 2 ? ' item)' : ' itens)');
                    } elseif ($qty > 0) {
                        $itemsSummary = $r->items_first_name . ' · ' . \App\Services\Sells\QuantidadeNaLista::texto($qty, $r->getAttribute('items_unidade'));
                    } else {
                        $itemsSummary = $r->items_first_name;
                    }
                }

                return [
                    'id' => $r->id,
                    'transaction_date' => $r->transaction_date,
                    // US-SELL-021 — valor a exibir na coluna Data (depende do date_field escolhido).
                    'display_date' => $r->display_date ?? $r->transaction_date,
                    'invoice_no' => $r->invoice_no,
                    'final_total' => (float) $r->final_total,
                    'total_paid' => (float) $r->total_paid,
                    'payment_status' => $r->payment_status,
                    'bonificacao' => $bonificacao, // UC-SIDX-48: entrega sem cobrança
                    // 'final' | 'draft' — a pílula Rascunhos marca a linha e troca as ações.
                    'status' => $r->status,
                    'shipping_status' => $r->shipping_status,
                    'customer_name' => $r->customer_business ?: \App\Contact::nomeNaTela($r->customer_name),
                    'customer_secondary' => $r->customer_business && $r->customer_name !== $r->customer_business ? $r->customer_name : null,
                    'location_name' => $r->location_name,
                    'is_overdue' => $overdue,
                    // US-NFE-MANUAL — fiscal_status pra badge na lista.
                    'fiscal_status' => $fiscal?->status,
                    'fiscal_modelo' => $fiscal ? (string) $fiscal->modelo : null,
                    // US-SELL-023 — stage_key FSM (NULL = legacy sem FSM iniciado).
                    // Frontend mapeia pra badge ("Em produção", "Faturada", etc) ou "—" silencioso.
                    'current_stage_key' => $r->current_stage_key,
                    // US-SELL-024 — boolean explícito "venda agrupada" (cast pra bool defensivo
                    // — vem como 0/1 do COALESCE quando coluna ausente em SQLite Pest).
                    'is_grouped_invoice' => (bool) $r->is_grouped_invoice,

                    // US-SELL-COWORK — campos novos do prototype KB-9.75 (visual-comparison.md):
                    'sla_kind' => $slaKind,            // fresh | warning | overdue | paid
                    'days_to_due' => $daysToDue,       // signed int, null quando paid/sem pay_term
                    'pay_term_number' => $r->pay_term_number,
                    'pay_term_type' => $r->pay_term_type,

                    'pipeline_step' => $r->pipeline_sort_order !== null ? (int) $r->pipeline_sort_order : null,
                    'pipeline_total' => $r->pipeline_total !== null ? (int) $r->pipeline_total : null,
                    'pipeline_label' => $r->pipeline_name,
                    'pipeline_color' => $r->pipeline_color,

                    'seller_id' => $r->seller_id ?? null,
                    'seller_name' => $sellerName,
                    'seller_abbr' => $sellerAbbr,
                    // origem fixa "balcão" como fallback — UltimatePOS não tem campo dedicado
                    // (refino futuro: source_channel via custom_field_X).
                    'seller_origin' => 'balcão',

                    // US-SELL-COWORK-COMMISSION — coluna Comissão (gap PR #1043).
                    // Frontend só renderiza se coworkCommissionEnabled=true (setting business.sales_cmsn_agnt ≠ 'disable').
                    'commission_agent_id' => $r->commission_agent_id ?? null,
                    'commission_agent_name' => $commissionAgentName,

                    'items_summary' => $itemsSummary,
                    'items_count' => (int) ($r->items_count ?? 0),
                    // UC-SIDX-49: as mesmas permissões que `AcessoEdicaoVenda` e `SellPosController::destroy` conferem.
                    'pode_editar' => $podeEditar,
                    'pode_excluir' => $podeExcluir || ($r->status === 'draft' && ($this->transactionUtil->podeExcluirComoRascunho($pessoa, $business_id, $r->id)
                        || $this->transactionUtil->podeExcluirComoCotacao($pessoa, $business_id, $r->id))),

                    'payment_method_label' => $paymentMethodLabel,
                    'formas_diferentes' => $variasFormasNaVenda,
                    'abatida_por_devolucao' => $paymentMethodLabel === null && (float) $r->getAttribute('total_paid') > 0 && $devolucaoByTx->has($r->id)
                        && app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->porDevolucao((int) $business_id, (int) $r->id) >= (float) $r->getAttribute('total_paid') - 0.005, // UC-SIDX-48
                    'installments' => (int) ($r->installments_count ?? 0) + count($noFinanceiro),
                    // Pago em mais de uma forma: a lista diz isso, em vez de mostrar só a última.
                    'payment_methods_count' => (int) ($r->payment_methods_count ?? 0),

                    // ADR 0192 — Integração Vendas × Oficina (A1 KB-9.75).
                    // Frontend Sells/Index Onda 3 renderiza VdSource pill (Balcão/Oficina/Online)
                    // + link ↗ #OS-NNNN clicável quando source='oficina'.
                    'source' => (string) ($r->source ?? 'balcao'),
                    'source_label' => match ((string) ($r->source ?? 'balcao')) {
                        'oficina' => 'Oficina',
                        'online'  => 'Online',
                        default   => 'Balcão',
                    },
                    'os_ref' => $r->os_ref,
                    // ADR 0251 — placa do veículo (venda direta de oficina). null quando
                    // a venda não tem veículo; frontend renderiza a plaquinha Mercosul.
                    'vehicle_plate' => $vehiclePlateByTx->get($r->id),
                    // Flag read-only "esta venda teve devolução" — frontend renderiza o badge
                    // de retorno ao lado do #invoice. Derivado de return_exists (subquery acima),
                    // NÃO mexe em valor/estoque.
                    'has_return' => (int) ($r->return_exists ?? 0) > 0,
                    // UC-DVREG-28: sem a permissão, o menu da linha não oferece "Devolução" (daria 403).
                    'pode_devolver' => $podeDevolver,
                    'pode_cancelar' => ! in_array((int) $r->current_stage_id, $semCancelar, true), // UC-SIDX-48
                    // P-032 — null sem devolução; {devolvida, vendida, total} com devolução.
                    'devolucao' => $devolucaoByTx->get($r->id),
                    // P-031 — venda de origem quando esta nasceu de "Duplicar". null = não duplicada.
                    'duplicated_from' => $duplicadaDeByTx->get($r->id),
                ] + ($listaPos ? ['pos' => $detalhesDoPos->get($r->id)] : []);
            });

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
                'from'         => $paginator->firstItem(),
                'to'           => $paginator->lastItem(),
                'sort'         => $sortKey,
                'dir'          => $sortDir,
                // US-SELL-021 — echo do campo escolhido (validado via whitelist).
                'date_field'   => $dateField,
            ],
            // US-SELL-017 — totais sobre o filtro inteiro (não só página).
            'totals' => $totals,
            // Contador da pílula "Rascunhos" — null para quem não tem permissão de rascunho
            // (a pílula some). Mesmo escopo da lista de rascunhos, sem os filtros da tela.
            'drafts_count' => $podeRascunhos ? $this->contarRascunhos((int) $business_id) : null,
        ]);
    }

    /**
     * As etapas da página em que existe o cancelamento mas esta pessoa não pode usá-lo: o menu da linha não o oferece. É a mesma
     * regra da gaveta (`StageActionPolicy`), perguntada uma vez por etapa, e não por venda.
     *
     * @return list<int>
     */
    private function etapasSemCancelamento(\Illuminate\Support\Collection $rows): array
    {
        $porEtapa = $rows->filter(fn ($r) => (int) $r->current_stage_id > 0)->unique('current_stage_id')->keyBy(fn ($r) => (int) $r->current_stage_id);
        if ($porEtapa->isEmpty()) {
            return [];
        }
        $acoes = \App\Domain\Fsm\Models\SaleStageAction::query()->whereIn('stage_id', $porEtapa->keys())->where('key', 'like', 'cancelar%')->get(['stage_id', 'key']);
        $regra = app(\App\Domain\Fsm\Policies\StageActionPolicy::class);

        return $acoes->groupBy('stage_id')->filter(function ($daEtapa, $etapa) use ($porEtapa, $regra): bool {
            $venda = Transaction::query()->where('business_id', request()->session()->get('user.business_id'))->find($porEtapa[(int) $etapa]->id);

            return $venda !== null && ! $daEtapa->contains(fn ($a) => $regra->canExecute(auth()->user(), $venda, (string) $a->getAttribute('key')));
        })->keys()->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Rascunhos comuns visíveis ao usuário: business (Tier 0), status draft sem sub_status,
     * só os próprios para quem tem apenas draft.view_own, e locais permitidos.
     */
    private function contarRascunhos(int $business_id): int
    {
        $q = Transaction::where('business_id', $business_id)
            ->where('type', 'sell')
            ->where('status', 'draft')
            ->whereNull('sub_status')
            ->whereNull('sub_type');

        if (! auth()->user()->can('draft.view_all')) {
            $q->where('created_by', request()->session()->get('user.id'));
        }
        $permittedLocations = auth()->user()->permitted_locations();
        if ($permittedLocations !== 'all') {
            $q->whereIn('location_id', $permittedLocations);
        }

        return $q->count();
    }

    /**
     * US-SELL-016 — Bulk Print. Recebe lista de transaction IDs e devolve uma
     * página HTML printable que combina todos os recibos/DANFEs num doc só.
     * Reusa receiptContent() (mesmo helper do printInvoice) por venda + concatena.
     *
     * Multi-tenant Tier 0 (ADR 0093): SEMPRE filtra business_id antes de carregar.
     * IDs cross-tenant são silenciosamente descartados (não vaza existência).
     *
     * Payload: { ids: [int, int, ...] } (max 200 anti-DoS).
     * Retorna: text/html (browser imprime via window.print).
     */
    public function bulkPrint(Request $request)
    {
        if (!auth()->user()->can('direct_sell.view') &&
            !auth()->user()->can('view_own_sell_only') &&
            !auth()->user()->can('view_commission_agent_sell')) {
            abort(403);
        }

        $business_id = $request->session()->get('user.business_id');
        $ids = (array) $request->input('ids', []);
        // Sanitiza: só inteiros positivos, max 200 (anti-DoS, mesma constante da lista).
        $ids = array_values(array_filter(array_map('intval', $ids), fn($i) => $i > 0));
        if (count($ids) > 200) {
            $ids = array_slice($ids, 0, 200);
        }
        if (empty($ids)) {
            return response('Nenhuma venda selecionada.', 400);
        }

        // Multi-tenant: WHERE business_id BEFORE WHERE IN (Tier 0 ADR 0093).
        $query = \App\Transaction::where('business_id', $business_id)
            ->where('type', 'sell')
            ->where('status', 'final')
            ->vendaComumOuBonificacao('sub_type')
            ->tap(\App\Services\Acesso\LojasPermitidas::limite())
            ->whereIn('id', $ids);

        // Permission scope (mesmo padrão do inertiaList — defesa em profundidade).
        if (!auth()->user()->can('direct_sell.view')) {
            $userId = request()->session()->get('user.id');
            $query->where(function ($qq) use ($userId) {
                if (auth()->user()->hasAnyPermission(['view_own_sell_only', 'access_own_shipping'])) {
                    $qq->whereIn('created_by', \App\Services\Acesso\Alcance::equipe($userId));
                }
                if (auth()->user()->hasAnyPermission(['view_commission_agent_sell', 'access_commission_agent_shipping'])) {
                    $qq->orWhereIn('commission_agent', \App\Services\Acesso\Alcance::equipe($userId));
                }
            });
        }

        $transactions = $query->with(['location'])->get();

        if ($transactions->isEmpty()) {
            return response('Nenhuma venda válida no seu tenant.', 404);
        }

        // Reusa receiptContent() de SellPosController via Reflection (private method).
        // Alternativa: refactor pra public/Service — fora do escopo P0 desta US.
        $sellPosController = app(\App\Http\Controllers\SellPosController::class);
        $reflection = new \ReflectionClass($sellPosController);
        $method = $reflection->getMethod('receiptContent');
        $method->setAccessible(true);

        $receipts = [];
        foreach ($transactions as $tx) {
            $invoice_layout_id = $tx->is_direct_sale ? optional($tx->location)->sale_invoice_layout_id : null;
            try {
                $receipt = $method->invoke(
                    $sellPosController,
                    $business_id,
                    $tx->location_id,
                    $tx->id,
                    'browser', // printer_type
                    false,     // is_package_slip
                    false,     // from_pos_screen
                    $invoice_layout_id,
                    false      // is_delivery_note
                );
                if (!empty($receipt) && !empty($receipt['html_content'])) {
                    $receipts[] = $receipt['html_content'];
                }
            } catch (\Throwable $e) {
                \Log::warning('[bulkPrint] Falha receipt tx '.$tx->id.': '.$e->getMessage());
            }
        }

        if (empty($receipts)) {
            return response('Falha ao gerar recibos.', 500);
        }

        // Combina HTML — page-break-after entre recibos pra impressora separar.
        $body = '';
        foreach ($receipts as $idx => $html) {
            $pageBreak = $idx < count($receipts) - 1 ? 'style="page-break-after: always;"' : '';
            $body .= '<div '.$pageBreak.'>'.$html.'</div>';
        }

        $combined = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Vendas selecionadas</title>'.
            '<style>@media print { @page { margin: 1cm; } } body { font-family: sans-serif; }</style>'.
            '</head><body onload="window.print()">'.$body.'</body></html>';

        return response($combined)->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * US-SELL-016 — Bulk Export CSV. Recebe IDs + colunas opcionais e devolve
     * arquivo CSV download. Multi-tenant Tier 0: SEMPRE business_id where antes
     * de WHERE IN. Streaming response pra evitar memória em export grande.
     *
     * Payload: { ids: [int], columns?: [string] }.
     * Retorna: text/csv attachment.
     */
    public function bulkExport(Request $request)
    {
        if (!auth()->user()->can('direct_sell.view') &&
            !auth()->user()->can('view_own_sell_only') &&
            !auth()->user()->can('view_commission_agent_sell')) {
            abort(403);
        }

        $business_id = $request->session()->get('user.business_id');
        $ids = (array) $request->input('ids', []);
        $ids = array_values(array_filter(array_map('intval', $ids), fn($i) => $i > 0));
        if (count($ids) > 200) {
            $ids = array_slice($ids, 0, 200);
        }
        if (empty($ids)) {
            return response('Nenhuma venda selecionada.', 400);
        }

        // Whitelist de colunas (default: tudo que aparece na grid).
        $allColumns = [
            'transaction_date' => 'Data',
            'invoice_no'       => 'Nº fatura',
            'customer_name'    => 'Cliente',
            'final_total'      => 'Total',
            'total_paid'       => 'Pago',
            'due_amount'       => 'A receber',
            'payment_status'   => 'Status pagamento',
            'location_name'    => 'Loja',
        ];
        $requestedCols = (array) $request->input('columns', array_keys($allColumns));
        $columns = array_values(array_intersect($requestedCols, array_keys($allColumns)));
        if (empty($columns)) {
            $columns = array_keys($allColumns);
        }

        $query = \App\Transaction::leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')
            ->leftJoin('business_locations as bl', 'transactions.location_id', '=', 'bl.id')
            ->where('transactions.business_id', $business_id)
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->vendaComumOuBonificacao('transactions.sub_type')
            ->whereIn('transactions.id', $ids);

        // Permission scope (mesmo padrão do inertiaList — defesa em profundidade).
        if (!auth()->user()->can('direct_sell.view')) {
            $userId = request()->session()->get('user.id');
            $query->where(function ($qq) use ($userId) {
                if (auth()->user()->hasAnyPermission(['view_own_sell_only', 'access_own_shipping'])) {
                    $qq->whereIn('transactions.created_by', \App\Services\Acesso\Alcance::equipe($userId));
                }
                if (auth()->user()->hasAnyPermission(['view_commission_agent_sell', 'access_commission_agent_shipping'])) {
                    $qq->orWhereIn('transactions.commission_agent', \App\Services\Acesso\Alcance::equipe($userId));
                }
            });
        }

        $rows = $query->select([
                'transactions.id',
                'transactions.transaction_date',
                'transactions.invoice_no',
                'transactions.final_total',
                \DB::raw('(SELECT COALESCE(SUM(IF(tp.is_return = 0, tp.amount, tp.amount * -1)), 0) FROM transaction_payments as tp WHERE tp.transaction_id = transactions.id) as total_paid'),
                'transactions.payment_status',
                'contacts.name as customer_name',
                'contacts.supplier_business_name as customer_business',
                'bl.name as location_name',
            ])
            ->orderBy('transactions.transaction_date', 'desc')
            ->get();
        app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->completarPago((int) $business_id, $rows);

        $filename = 'vendas-'.date('Y-m-d-His').'.csv';
        $callback = function () use ($rows, $columns, $allColumns) {
            $handle = fopen('php://output', 'w');
            // BOM UTF-8 pra Excel BR abrir com acentuação correta.
            fwrite($handle, "\xEF\xBB\xBF");
            // Cabeçalho PT-BR.
            $headers = array_map(fn($c) => $allColumns[$c], $columns);
            fputcsv($handle, $headers, ';');
            foreach ($rows as $r) {
                $line = [];
                foreach ($columns as $c) {
                    $val = match ($c) {
                        'transaction_date' => $r->transaction_date,
                        'invoice_no'       => (string) $r->invoice_no,
                        'customer_name'    => $r->customer_business ?: $r->customer_name ?: '',
                        'final_total'      => number_format((float) $r->final_total, 2, ',', '.'),
                        'total_paid'       => number_format((float) $r->total_paid, 2, ',', '.'),
                        'due_amount'       => number_format(max(0, (float) $r->final_total - (float) $r->total_paid), 2, ',', '.'),
                        'payment_status'   => $r->payment_status,
                        'location_name'    => $r->location_name ?: '',
                        default            => '',
                    };
                    $line[] = $val;
                }
                fputcsv($handle, $line, ';');
            }
            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv; charset=utf-8',
        ]);
    }

    /**
     * US-SELL-008 — Detalhes JSON pra drawer SaleSheet.tsx (lateral direito).
     * Reusa show() lógica mas serializa minimal pra React renderizar.
     */
    public function sheetData($id)
    {
        if (!auth()->user()->can('direct_sell.view') &&
            !auth()->user()->can('view_own_sell_only') &&
            !auth()->user()->can('view_commission_agent_sell')) {
            abort(403);
        }

        $business_id = request()->session()->get('user.business_id');

        $sale = \App\Transaction::with([
            'contact:id,name,supplier_business_name,mobile,email',
            'sell_lines' => fn ($q) => $q->semInsumoDeAdicional()->select(['id', 'transaction_id', 'product_id', 'variation_id', 'quantity', 'unit_price_inc_tax', 'line_discount_amount']), // UC-MODIF-08
            'sell_lines.product:id,name,sku',
            'sell_lines.variations:id,name,sub_sku',
            'payment_lines:id,transaction_id,amount,method,transaction_no,paid_on,note,is_return',
            'location:id,name',
        ])
            ->where('business_id', $business_id)
            ->where('type', 'sell')
            ->vendaComumOuBonificacao('sub_type')
            ->queAListaMostraPara(auth()->user()) // UC-SIDX-13: mesma regra da lista
            ->find($id);

        if (!$sale) {
            abort(404);
        }

        // total_paid não existe em transactions — soma via payment_lines (já eager loaded).
        $totalPaid = $sale->payment_lines->reduce(function ($carry, $p) {
            return $carry + ((bool) ($p->is_return ?? false) ? -1 : 1) * (float) $p->amount;
        }, 0.0);
        $totalPaid = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->pago((int) $business_id, (int) $sale->id, $totalPaid);
        $pagamento = $this->comoFoiPaga($sale);
        // UC-V462: "3 peças de 2,370 × 0,730 m" na linha vendida por medida; vazio em qualquer outra venda.
        $medidas = \App\Services\Sells\MedidasDaLinhaV3::textosDaVenda((int) $business_id, (int) $sale->id);
        $unidades = $medidas === [] ? [] : DB::table('transaction_sell_lines')->join('products', 'products.id', '=', 'transaction_sell_lines.product_id')
            ->join('units', 'units.id', '=', 'products.unit_id')->where('products.business_id', $business_id)
            ->whereIn('transaction_sell_lines.id', array_keys($medidas))->pluck('units.short_name', 'products.id')->all();
        // UC-SH-34: o desconto da linha é em %, por peça ou da linha inteira, conforme a tela que gravou; vale a leitura que fecha com a venda.
        $pagoDaLinha = app(\App\Services\Loja\PrecoPagoDaLinha::class)->daPropriaLinha($sale);

        return response()->json([
            'id' => $sale->id,
            'invoice_no' => $sale->invoice_no,
            'transaction_date' => $sale->transaction_date,
            'final_total' => (float) $sale->final_total,
            // UC-VLOJ-592 — só com a chave ligada: a gaveta pergunta ao servidor a multa e os juros da venda vencida.
            ...(app(\App\Services\Loja\CobrancaDoAtraso::class)->ligada((int) $business_id) ? ['cobra_atraso' => true] : []),
            'total_paid' => $totalPaid,
            // UC-VSHOW-49: o que ainda se cobra. Bonificação não cobra, e a devolução por acertar vem à parte.
            ...app(\App\Services\Sells\CobrancaDaVenda::class)->de($sale),
            'tax_amount' => (float) $sale->tax_amount,
            'discount_amount' => (float) $sale->discount_amount,
            'discount_type' => $sale->discount_type,
            'shipping_charges' => (float) $sale->shipping_charges,
            'payment_status' => $sale->payment_status,
            'shipping_status' => $sale->shipping_status,
            'status' => $sale->status,
            'additional_notes' => $sale->additional_notes,
            'customer' => $sale->contact ? [
                'id' => $sale->contact->id,
                'name' => $sale->contact->supplier_business_name ?: \App\Contact::nomeNaTela($sale->contact->name),
                'secondary' => $sale->contact->supplier_business_name && $sale->contact->name !== $sale->contact->supplier_business_name
                    ? $sale->contact->name : null,
                'mobile' => $sale->contact->mobile,
                'email' => $sale->contact->email,
            ] : null,
            'location' => $sale->location ? ['id' => $sale->location->id, 'name' => $sale->location->name] : null,
            // UC-VSHOW-43: empresa e vendedor no alto do "Resumo" impresso.
            'empresa_no_papel' => \App\Services\Sells\EmpresaNoPapel::de((int) $business_id, $sale->location_id ? (int) $sale->location_id : null),
            'vendedor' => \App\User::find((int) $sale->getAttribute('created_by'))?->nome_exibicao ?: null,
            'lines' => $sale->sell_lines->map(fn($l) => [
                'id' => $l->id,
                'product_name' => $l->product?->name,
                'variacao' => $this->variacaoDaLinha($l), // UC-VLOJ-791
                'product_sku' => $this->skuParaMostrar($this->variacaoDaLinha($l) === null ? $l->product?->sku : (string) $l->getRelationValue('variations')?->getAttribute('sub_sku')),
                'quantity' => (float) $l->quantity,
                'medida' => $medidas[(int) $l->id] ?? null,
                'unidade' => isset($medidas[(int) $l->id]) ? ($unidades[(int) $l->product_id] ?? null) : null,
                'unit_price' => (float) $l->unit_price_inc_tax,
                'discount' => (float) $l->line_discount_amount,
                'desconto_da_linha' => round(\App\Services\Loja\PrecoPagoDaLinha::total((float) $l->quantity, (float) $l->unit_price_inc_tax)
                    - \App\Services\Loja\PrecoPagoDaLinha::total((float) $l->quantity, (float) $l->unit_price_inc_tax, $pagoDaLinha[(int) $l->id] ?? 1.0), 2),
                'subtotal' => \App\Services\Loja\PrecoPagoDaLinha::total((float) $l->quantity, (float) $l->unit_price_inc_tax, $pagoDaLinha[(int) $l->id] ?? 1.0),
            ])->values(),
            // Lista própria: estas baixas não são pagamento da venda, e somar as duas contaria em dobro.
            'forma_pagamento' => $pagamento['forma_pagamento'],
            'recebimentos_financeiro' => $pagamento['recebimentos_financeiro'],
            // "Criar OS" só para quem trabalha com ordem de serviço.
            'os_liberada' => app(\App\Services\Sells\OrdemDeServicoNaVenda::class)->aparece((int) $business_id),
            'payments' => $sale->payment_lines->map(fn($p) => [
                'id' => $p->id,
                'amount' => (float) $p->amount,
                'method' => $p->method,
                'forma' => \App\Services\Sells\FormaDePagamento::forma((string) $p->method, (string) $p->transaction_no, $pagamento['nomes']),
                'paid_on' => $p->paid_on,
                'note' => $p->note,
                'troco' => (bool) $p->is_return,
            ])->values(),
            'excluir_pagamentos' => $this->pagamentosQuePodeExcluir($sale),
            'urls' => [
                'edit' => '/sells/' . $sale->id . '/edit',
                'print' => '/sells/' . $sale->id . '/print',
                // Devolução (venda retorno → retorno da peça pro estoque). Presente só
                // com permissão real do SellReturnController::add (access_sell_return|
                // access_own_sell_return). O menu de linha legado (SellController@index
                // action column) não foi migrado pro drawer React — restaurado aqui.
                'sell_return_add' => (auth()->user()->can('access_sell_return') || auth()->user()->can('access_own_sell_return'))
                    ? '/sell-return/add/' . $sale->id
                    : null,
                // UC-SH-18: orçamento reabre na Venda V3, com as medidas de cada linha (US-SELL-081).
                // UC-V442: o rascunho também (a condicional da ROTA LIVRE: desconto e pagamento ao
                // virar venda). Só para quem altera venda; o que a V3 ainda não edita, a própria rota
                // manda para o editor atual.
                // A venda fechada por medida não precisa dele: o "Editar" já abre a V3 (UC-V467).
                'editar_v3' => ($sale->status === 'draft'
                    && (auth()->user()->can('direct_sell.update') || auth()->user()->can('so.update')))
                    ? '/sells/' . $sale->id . '/edit-v3'
                    : null,
            ],
            // P-031 — vínculo de duplicação nos dois sentidos, escopado pela empresa.
            'duplicated_from' => $this->origensDaDuplicacao($business_id, [$sale->id])->get($sale->id),
            'duplicated_into' => $this->copiasDaDuplicacao($business_id, $sale->id),
            // Carnê, promissória e quem retirou (null com a chave `crediario` desligada ou sem parcelas).
            'crediario' => app(\App\Services\Loja\Crediario::class)->daVenda((int) $business_id, (int) $sale->id),
            // Endereço do cupom de presente (null com a chave `cupom_de_presente` desligada ou venda não finalizada).
            'cupom_de_presente' => app(\App\Services\Loja\TrocaDePresente::class)->enderecoDoCupom((int) $business_id, (int) $sale->id, (string) $sale->status),
            // Peças, caixa e parcelas num papel só (null com a função `ordem_de_entrega` desligada ou venda não finalizada).
            'ordem_de_entrega' => \App\Services\Sells\OrdemDeEntregaDaVendaEmPdf::endereco((int) $business_id, (int) $sale->id, (string) $sale->status),
            // Mandar a peça para a costureira (null com a chave `ajuste_de_peca` desligada ou venda não finalizada).
            'ajuste_da_peca' => app(\App\Services\Loja\AjustesDaLoja::class)->endereco((int) $business_id, (int) $sale->id, (string) $sale->status),
            // F3 PaymentGateway UI Tela 3 — cobrança vinculada à venda (ADR 0144 + 0170).
            // null = não emitida ainda; UI mostra chip "Emitir cobrança" no footer drawer.
            'cobranca' => $this->buildCobrancaState($sale),
            // Lote 3.3 NfeBrasil — /nfe-brasil/* exige o pacote fiscal_module. Sem ele a seção
            // fiscal do drawer receberia 403 e mostraria o erro em toda venda; o drawer esconde.
            'fiscal_liberado' => $this->fiscalLiberado($business_id),
            // UC-VSHOW-35: venda só de serviço não oferece NF-e nem NFC-e; a nota dela é a NFS-e.
            'so_servico' => app(\App\Services\Sells\ServicoNaVenda::class)->soServico((int) $business_id, (int) $sale->id),
            'nota_emitida' => app(\App\Services\Sells\ServicoNaVenda::class)->temNota((int) $business_id, (int) $sale->id),
        ]);
    }

    /**
     * Como a venda foi paga, para a gaveta e a página da venda: as formas pelo nome e o que entrou pelo Financeiro.
     *
     * @return array{forma_pagamento: ?string, nomes: array<string, string>, recebimentos_financeiro: list<array{id: int, data: string, forma: string, forma_de_pagar: bool, valor: float}>}
     */
    private function comoFoiPaga(Transaction $venda): array
    {
        $empresaId = (int) $venda->business_id;
        $forma = app(\App\Services\Sells\FormaDePagamento::class);
        $nomes = $forma->nomesDaEmpresa($empresaId);
        $recebimentos = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)
            ->recebimentosForaDaVenda($empresaId, [(int) $venda->id])[(int) $venda->id] ?? [];

        return [
            'forma_pagamento' => $forma->formas($venda->getRelationValue('payment_lines') ?? [], $recebimentos, $nomes),
            'nomes' => $nomes,
            'recebimentos_financeiro' => array_map(fn (array $r) => ['id' => $r['id'], 'data' => $r['data'],
                'forma' => $forma::nomeDoMeio($r['meio']), 'forma_de_pagar' => $forma::formaDoFinanceiro($r['meio']) !== null, 'valor' => $r['valor']], $recebimentos),
        ];
    }

    /**
     * A empresa tem o pacote fiscal_module? Mesma regra das rotas (FiscalPacote, dono único).
     * Sem o módulo Fiscal instalado, nenhuma rota /nfe-brasil/* passa — então false.
     */
    private function fiscalLiberado($business_id): bool
    {
        if (! class_exists(\Modules\Fiscal\Services\FiscalPacote::class)) {
            return false;
        }

        return app(\Modules\Fiscal\Services\FiscalPacote::class)->ativo($business_id);
    }

    /**
     * F3 PaymentGateway UI Tela 3 — estado da cobrança vinculada à venda.
     *
     * Busca Cobranca por origem_type=sale + origem_id=$sale->id (HasBusinessScope
     * já filtra business_id automaticamente — Tier 0 ADR 0093).
     *
     * Retorna shape compatível com `CobrancaState` em
     * `resources/js/Pages/Sells/_components/CobrancaChip.tsx`:
     *   - kind: 'paid' | 'pending' | 'overdue' | 'error' | 'none'
     *   - cob: {id, valor, tipo, gateway, vencimento, paga_em, emitida_em, erro_msg}
     */
    private function buildCobrancaState(Transaction $sale): ?array
    {
        $cob = Cobranca::query()
            ->where('origem_type', 'sale')
            ->where('origem_id', $sale->id)
            ->with('credential:id,gateway_key')
            ->orderByDesc('id')
            ->first();

        if (! $cob) {
            return ['kind' => 'none'];
        }

        $hoje = now()->toDateString();
        $isOverdue = $cob->status === 'emitida'
            && $cob->vencimento->toDateString() < $hoje;

        $kind = match (true) {
            $cob->status === 'paga'      => 'paid',
            $cob->status === 'erro'      => 'error',
            $isOverdue                   => 'overdue',
            $cob->status === 'emitida'   => 'pending',
            default                      => 'none',
        };

        // UC-FBT-20: parte já recebida, ou a venda mudou de valor. A cobrança segue aberta, mas o código dela não se copia.
        $falta = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->emAberto((int) $sale->business_id, (int) $sale->id);
        $vale = in_array($kind, ['pending', 'overdue'], true) && ($falta === null || $falta === (int) $cob->valor_centavos);

        return [
            'kind' => $kind,
            'cob' => [
                'id' => $cob->id,
                'valor' => ((int) $cob->valor_centavos) / 100,
                'tipo' => $cob->tipo,
                'gateway' => $cob->credential?->gateway_key,
                'vencimento' => $cob->vencimento?->toDateString(),
                'paga_em' => $cob->paga_em?->toIso8601String(),
                'emitida_em' => $cob->created_at?->toIso8601String(),
                'erro_msg' => null, // payload_gateway pode ter; backlog
                // US-SELL-055 — o código para o cliente pagar só enquanto a cobrança vale.
                'pix_emv' => $vale ? $cob->pix_emv : null,
                'linha_digitavel' => $vale ? $cob->linha_digitavel : null,
            ],
        ];
    }

    // ─── Onda 4d.5 — Wire-up emissão a partir do drawer Sells ────────────────

    /**
     * Emite cobrança vinculada à venda — POST /sells/{id}/emitir-cobranca.
     *
     * F3 PaymentGateway UI Tela 3 wire-up. Disparado pelo botão "Emitir cobrança"
     * do CobrancaDrawer (Sells/_components/CobrancaDrawer.tsx) form mode.
     *
     * Multi-tenant Tier 0 IRREVOGÁVEL — Transaction filtrada por business_id +
     * HasBusinessScope no PaymentGatewayCredential/Cobranca.
     */
    public function emitirCobranca(Request $request, int $id, PaymentGatewayContract $gateway): JsonResponse
    {
        if (! auth()->user()->can('direct_sell.view') &&
            ! auth()->user()->can('view_own_sell_only')) {
            abort(403);
        }

        $businessId = (int) $request->session()->get('user.business_id');

        $sale = \App\Transaction::query()
            ->where('business_id', $businessId)
            ->where('type', 'sell')
            ->whereNull('sub_type')
            ->queAListaMostraPara(auth()->user()) // UC-SIDX-13: mesma regra da lista
            ->find($id);

        if (! $sale) {
            return response()->json(['error' => 'Venda não encontrada'], 404);
        }
        if (\App\Services\Pessoas\LojasDaPessoa::deOutra($sale)) { // US-FIN-102
            return response()->json(['error' => 'Esta conta é de outra loja.'], 403);
        }

        $validated = $request->validate([
            'tipo' => 'required|string|in:boleto,pix_cob,pix_cobv,card',
            'vencimento' => 'required|date|after_or_equal:today',
            'account_id' => 'nullable|integer|exists:fin_contas_bancarias,id',
            'idempotency_key' => 'nullable|string|max:36',
        ]);

        if (! $sale->contact_id) {
            return response()->json(['error' => 'Venda sem cliente vinculado — emita cobrança avulsa.'], 422);
        }

        // US-SELL-055 — a cobrança leva o SALDO EM ABERTO, não o total da venda. Cobrar o total
        // de uma venda já paga em parte fazia o cliente pagar a mais, e o retorno do banco
        // (LancarPagamentoDaCobrancaNaVenda) recusava o valor por não caber no saldo.
        $valorCentavos = $this->saldoEmAbertoCentavos($sale->id, $businessId);
        if ($valorCentavos <= 0) {
            return response()->json(['error' => 'Venda sem saldo em aberto — não há o que cobrar.'], 422);
        }

        $existente = $this->cobrancaQueImpedeOutra($sale->id, $businessId)
            ?? Cobranca::query()->where('business_id', $businessId)
                ->find(app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->cobrancaPeloTitulo($businessId, $sale->id), ['id', 'status']);
        if ($existente !== null) {
            return response()->json([
                'error' => $existente->status === 'paga'
                    ? 'Esta venda já tem cobrança paga que ainda não entrou como pagamento. Registre o pagamento na venda antes de cobrar de novo.'
                    : 'Já existe uma cobrança em aberto para esta venda.',
                'cobranca_id' => $existente->id,
            ], 409);
        }

        $contaBancaria = isset($validated['account_id'])
            ? ContaBancaria::query()->where('business_id', $businessId)->find($validated['account_id'])
            : ContaBancaria::padraoParaCobranca($businessId);

        if (! $contaBancaria) {
            return response()->json([
                'error' => 'Nenhuma conta bancária com gateway ativo. Configure em /settings/payment-gateways.',
            ], 422);
        }

        $coreAccount = \App\Account::query()->find($contaBancaria->account_id);
        if (! $coreAccount) {
            return response()->json(['error' => 'Conta bancária core inválida'], 422);
        }

        $input = new EmitirCobrancaInput(
            businessId: $businessId,
            contactId: (int) $sale->contact_id,
            valorCentavos: $valorCentavos,
            vencimento: new \DateTimeImmutable($validated['vencimento']),
            descricao: "Venda #{$sale->invoice_no}",
            idempotencyKey: $validated['idempotency_key'] ?? (string) Str::uuid(),
            origemType: 'sale',
            origemId: $sale->id,
            meta: [
                'payer_name' => $sale->contact?->supplier_business_name ?: $sale->contact?->name,
                'payer_cpf_cnpj' => $sale->contact?->tax_number ?? null,
                'payer_email' => $sale->contact?->email,
            ],
        );

        try {
            $result = match ($validated['tipo']) {
                'boleto'   => $gateway->for($coreAccount)->emitirBoleto($input),
                'pix_cob'  => $gateway->for($coreAccount)->emitirPix($input, 'cob'),
                'pix_cobv' => $gateway->for($coreAccount)->emitirPix($input, 'cobv'),
                'card'     => null, // exige CardToken — backlog Onda 4d.6
            };

            if ($result === null) {
                return response()->json(['error' => 'Cartão exige token — endpoint dedicado em backlog.'], 422);
            }

            return response()->json([
                'cobranca_id' => $result->cobrancaId,
                'gateway_external_id' => $result->gatewayExternalId,
                'tipo' => $result->tipo,
                'linha_digitavel' => $result->linhaDigitavel,
                'pix_emv' => $result->pixEmv,
            ]);
        } catch (IdempotencyConflictException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        } catch (CredentialMisconfiguredException | DriverNotSupportedException $e) {
            return response()->json(['error' => "Gateway inválido: {$e->getMessage()}"], 422);
        } catch (GatewayUnavailableException $e) {
            return response()->json(['error' => "Gateway indisponível: {$e->getMessage()}"], 503);
        } catch (PaymentGatewayException | \Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao emitir. Detalhe no log.'], 500);
        }
    }

    /**
     * Saldo em aberto da venda em centavos — total menos o que já foi pago (devolução subtrai), ou menos o recebido
     * no Financeiro quando ele é maior (a mesma conta do link do app, `PagamentoDaVendaPeloFinanceiro::saldos`).
     * Conta em DECIMAL no MySQL, como o LancarPagamentoDaCobrancaNaVenda: nenhum float no caminho.
     */
    private function saldoEmAbertoCentavos(int $transactionId, int $businessId): int
    {
        $linha = DB::selectOne(
            'SELECT CAST(ROUND(t.final_total * 100) AS SIGNED) AS total, CAST(ROUND((t.final_total - COALESCE((SELECT SUM(IF(tp.is_return = 0, tp.amount, -tp.amount))
                FROM transaction_payments tp WHERE tp.transaction_id = t.id AND tp.business_id = t.business_id), 0)) * 100) AS SIGNED) AS centavos
             FROM transactions t WHERE t.id = ? AND t.business_id = ?',
            [$transactionId, $businessId],
        );

        if ($linha === null) {
            return 0;
        }

        return app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)
            ->saldos($businessId, [$transactionId => (int) $linha->centavos], [$transactionId => (int) $linha->total])[$transactionId];
    }

    /**
     * Cobrança da venda que impede emitir outra: (a) em aberto e no prazo; (b) paga, mas ainda
     * sem o pagamento lançado na venda (`transaction_no = PG-COB-<id>`). Com o lançamento
     * automático desligado, toda cobrança paga cai em (b) — a segunda seria cobrança em dobro.
     */
    private function cobrancaQueImpedeOutra(int $transactionId, int $businessId): ?Cobranca
    {
        $prefixo = \Modules\PaymentGateway\Listeners\LancarPagamentoDaCobrancaNaVenda::PREFIXO;

        return Cobranca::query()
            ->where('business_id', $businessId)
            ->where('origem_type', 'sale')
            ->where('origem_id', $transactionId)
            ->where(fn ($q) => $q
                ->where(fn ($a) => $a->whereIn('status', ['pending', 'emitida'])
                    ->whereDate('vencimento', '>=', now()->toDateString())
                    // Boleto que ficou sem resposta: quem emite confere no banco antes (nunca em dobro).
                    ->whereNot(fn ($s) => $s->where('tipo', 'boleto')->where('status', 'pending')->whereNull('gateway_external_id')))
                ->orWhere(fn ($p) => $p->where('status', 'paga')
                    ->whereNotExists(fn ($s) => $s->from('transaction_payments')
                        ->where('transaction_payments.business_id', $businessId)
                        ->where('transaction_payments.transaction_id', $transactionId)
                        ->whereRaw('transaction_payments.transaction_no = CONCAT(?, cobrancas.id)', [$prefixo]))))
            ->orderByDesc('id')
            ->first(['id', 'status']);
    }

    /**
     * US-SELL-COWORK-R2-IA — POST JSON pro painel ✦ IA do drawer SaleSheet
     * (Cowork KB-9.75 Onda 2 R2 IA). 3 modos: summary (resumir pedido),
     * history (histórico cliente), suggest (sugerir próxima venda).
     *
     * Onda 2 entregou ENDPOINT + UX com stub determinístico.
     * Onda 2.5 (ESTE PR) integra Modules\Jana\Ai\Agents\SaleInsightAgent real
     * (laravel/ai SDK, gpt-4o-mini, custo ~R$ [redacted Tier 0]/call). Stub permanece
     * como FALLBACK on error/timeout/feature-flag-off (graceful degradation).
     *
     * Flag de ativação: `config('sells.ai.use_jana_real')` (default false
     * em prod até Wagner configurar OPENAI_API_KEY).
     *
     * Payload: { mode: 'summary'|'history'|'suggest' }
     * Retorna: { text, mode, latency_ms, is_stub, source, venda_id, [error_class] }
     *   - is_stub=true: resposta veio do fallback determinístico
     *   - is_stub=false: resposta veio do SaleInsightAgent via laravel/ai
     *   - source: 'jana' | 'stub' (explícito além do is_stub)
     *
     * Multi-tenant Tier 0 (ADR 0093): business_id global scope.
     * Permission gate: direct_sell.view + variants (mesma de sheetData).
     */
    public function aiAsk(\Illuminate\Http\Request $request, $id)
    {
        if (! auth()->user()->can('direct_sell.view') &&
            ! auth()->user()->can('view_own_sell_only') &&
            ! auth()->user()->can('view_commission_agent_sell')) {
            abort(403);
        }

        $start = microtime(true);
        $business_id = $request->session()->get('user.business_id');
        $mode = (string) $request->input('mode', 'summary');
        $allowedModes = ['summary', 'history', 'suggest'];
        if (! in_array($mode, $allowedModes, true)) {
            return response()->json([
                'error' => 'mode inválido — use summary|history|suggest',
                'mode' => $mode,
            ], 422);
        }

        $sale = \App\Transaction::with([
            'contact:id,name,supplier_business_name',
            'sell_lines' => fn ($q) => $q->semInsumoDeAdicional()->select(['id', 'transaction_id', 'product_id', 'quantity', 'unit_price_inc_tax']), // UC-MODIF-08
            'sell_lines.product:id,name',
        ])
            ->where('business_id', $business_id)
            ->where('type', 'sell')
            ->vendaComumOuBonificacao('sub_type')
            ->queAListaMostraPara(auth()->user()) // UC-SIDX-13: mesma regra da lista
            ->find($id);

        if (! $sale) {
            abort(404);
        }

        // Tenta Jana real quando flag ON; fallback stub on error.
        $errorClass = null;
        $useJana = (bool) config('sells.ai.use_jana_real', false)
            && class_exists(\Modules\Jana\Ai\Agents\SaleInsightAgent::class);

        if ($useJana) {
            try {
                $contexto = $this->buildSaleAiContext($sale, $mode, $business_id);
                $agent = new \Modules\Jana\Ai\Agents\SaleInsightAgent(
                    mode: $mode,
                    contextoVenda: $contexto,
                );
                $response = $agent->prompt('Gere a resposta seguindo o formato definido nas instruções.');
                $text = (string) ($response->text ?? '');

                if ($text !== '') {
                    $latency = (int) round((microtime(true) - $start) * 1000);
                    return response()->json([
                        'text' => $text,
                        'mode' => $mode,
                        'latency_ms' => $latency,
                        'is_stub' => false,
                        'source' => 'jana',
                        'venda_id' => $sale->id,
                    ]);
                }
                // Resposta vazia: cai pro fallback abaixo
                $errorClass = 'EmptyResponse';
            } catch (\Throwable $e) {
                // Qualquer falha (rate-limit, network, config) → fallback graceful.
                $errorClass = class_basename($e);
                \Log::warning('SaleInsightAgent failed — fallback to stub', [
                    'business_id' => $business_id,
                    'venda_id' => $sale->id,
                    'mode' => $mode,
                    'error' => $e->getMessage(),
                    'class' => $errorClass,
                ]);
            }
        }

        // Fallback stub determinístico (mantém UX funcional sempre).
        $text = $this->buildSaleAiStub($sale, $mode, $business_id);
        $latency = (int) round((microtime(true) - $start) * 1000);

        $payload = [
            'text' => $text,
            'mode' => $mode,
            'latency_ms' => $latency,
            'is_stub' => true,
            'source' => 'stub',
            'venda_id' => $sale->id,
        ];
        if ($errorClass !== null) {
            $payload['error_class'] = $errorClass;
        }
        return response()->json($payload);
    }

    /**
     * US-SELL-COWORK-R2-IA Onda 2.5 — monta string de contexto pra SaleInsightAgent.
     * Mesmos dados usados pelo stub, formatado pra LLM ler.
     */
    private function buildSaleAiContext(\App\Transaction $sale, string $mode, int $business_id): string
    {
        $clientName = $sale->contact?->supplier_business_name ?: ($sale->contact?->name ?? 'Consumidor Final');
        $totalFmt = 'R$ ' . number_format((float) $sale->final_total, 2, ',', '.');
        $items = $sale->sell_lines->map(function ($line) {
            $qty = (float) $line->quantity;
            $name = $line->product?->name ?? 'Item sem nome';
            $unitPrice = 'R$ ' . number_format((float) $line->unit_price_inc_tax, 2, ',', '.');
            $qtyFmt = $qty == (int) $qty ? (string) (int) $qty : number_format($qty, 2, ',', '.');
            return "- {$qtyFmt}× {$name} (unitário {$unitPrice})";
        })->implode("\n");
        $paymentStatus = match ((string) $sale->payment_status) {
            'paid' => 'paga (recebida integral)',
            'partial' => 'parcialmente paga',
            'due' => 'pendente (a receber)',
            default => (string) $sale->payment_status,
        };

        $base = "Venda #{$sale->invoice_no}\n"
            . "Cliente: {$clientName}\n"
            . "Total: {$totalFmt}\n"
            . "Itens ({$sale->sell_lines->count()}):\n{$items}\n"
            . "Status pagamento: {$paymentStatus}\n"
            . ($sale->additional_notes ? "Notas: " . mb_substr((string) $sale->additional_notes, 0, 200) . "\n" : '');

        // Modo history precisa de histórico do cliente — agrega.
        if ($mode === 'history' && $sale->contact_id) {
            $stats = \DB::table('transactions')
                ->where('business_id', $business_id)
                ->where('type', 'sell')
                ->where('status', 'final')
                ->whereNull('sub_type')
                ->where('contact_id', $sale->contact_id)
                ->where('id', '!=', $sale->id)
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(final_total), 0) as soma, MAX(transaction_date) as ult')
                ->first();
            $cnt = (int) ($stats->cnt ?? 0);
            $soma = 'R$ ' . number_format((float) ($stats->soma ?? 0), 2, ',', '.');
            $ult = $stats->ult
                ? \Carbon\Carbon::parse($stats->ult)->translatedFormat('d \d\e F \d\e Y')
                : 'n/a';
            $base .= "\nHistórico do cliente:\n"
                . "- Vendas anteriores: {$cnt}\n"
                . "- Soma total anterior: {$soma}\n"
                . "- Última venda: {$ult}\n";
        }

        return $base;
    }

    /**
     * US-SELL-COWORK-R2-IA — stub determinístico (fallback).
     * Mesma lógica original da Onda 2; preservada como graceful degradation
     * pra quando feature flag OFF OU agent Jana falhar (rate-limit, network).
     */
    private function buildSaleAiStub(\App\Transaction $sale, string $mode, int $business_id): string
    {
        $clientName = $sale->contact?->supplier_business_name ?: ($sale->contact?->name ?? 'Cliente');
        $totalFmt = 'R$ ' . number_format((float) $sale->final_total, 2, ',', '.');
        $itemsCount = $sale->sell_lines->count();
        $firstItem = $sale->sell_lines->first()?->product?->name ?? 'item';
        $paymentStatus = match ((string) $sale->payment_status) {
            'paid' => 'paga',
            'partial' => 'parcialmente paga',
            'due' => 'pendente',
            default => $sale->payment_status,
        };

        return match ($mode) {
            'summary' => sprintf(
                "Venda #%s pra %s — %s em %d %s. Pagamento %s. %s",
                $sale->invoice_no ?: $sale->id,
                $clientName,
                $totalFmt,
                $itemsCount,
                $itemsCount === 1 ? 'item' : 'itens',
                $paymentStatus,
                $sale->additional_notes
                    ? 'Nota: ' . mb_substr((string) $sale->additional_notes, 0, 120)
                    : 'Sem notas adicionais.'
            ),
            'history' => (function () use ($sale, $business_id) {
                $clientId = $sale->contact_id;
                if (! $clientId) {
                    return 'Consumidor Final (sem cadastro) — sem histórico de relacionamento.';
                }
                $stats = \DB::table('transactions')
                    ->where('business_id', $business_id)
                    ->where('type', 'sell')
                    ->where('status', 'final')
                    ->whereNull('sub_type')
                    ->where('contact_id', $clientId)
                    ->where('id', '!=', $sale->id)
                    ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(final_total), 0) as soma, MAX(transaction_date) as ult')
                    ->first();
                $cnt = (int) ($stats->cnt ?? 0);
                if ($cnt === 0) {
                    return 'Primeira venda deste cliente — boa oportunidade pra atenção extra no atendimento.';
                }
                $soma = 'R$ ' . number_format((float) $stats->soma, 2, ',', '.');
                $ult = $stats->ult ? \Carbon\Carbon::parse($stats->ult)->translatedFormat('d \d\e F') : '—';
                return sprintf(
                    '%d venda%s anterior%s totalizando %s. Última em %s. Cliente %s.',
                    $cnt,
                    $cnt === 1 ? '' : 's',
                    $cnt === 1 ? '' : 'es',
                    $soma,
                    $ult,
                    $cnt >= 5 ? 'recorrente — atenção VIP' : 'em desenvolvimento'
                );
            })(),
            'suggest' => sprintf(
                "PRODUTO: complemento de %s\nPREÇO: faixa similar (~%s)\nPORQUE: cliente já comprou %s — oferta cruzada de produto complementar tem taxa de aceite ~30%% nesses casos.",
                $firstItem,
                $totalFmt,
                $itemsCount === 1 ? "este item" : "{$itemsCount} itens"
            ),
            default => 'Não consegui inferir disso. Abre a venda direto pra ver detalhes.',
        };
    }

    /**
     * GET /sells/{id}/a-receber?em=AAAA-MM-DD — o que a venda deve no dia, com multa e juros, para a tela de pagamento
     * propor o valor (UC-VLOJ-592). 404 com a chave `juros_no_crediario` desligada.
     */
    public function aReceber(\Illuminate\Http\Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $atraso = app(\App\Services\Loja\CobrancaDoAtraso::class);
        abort_unless($atraso->ligada($business_id), 404);
        abort_unless(auth()->user()->can('sell.payments'), 403);
        $em = $request->validate(['em' => ['nullable', 'date_format:Y-m-d']])['em'] ?? now()->toDateString();
        $venda = \App\Transaction::where('business_id', $business_id)->where('type', 'sell')->whereNull('sub_type')
            ->queAListaMostraPara(auth()->user())->findOrFail($id);

        return response()->json(\App\Services\Loja\CobrancaDoAtraso::resumo($atraso->parcelas($business_id, (int) $venda->contact_id, $em, $id))
            + ['pode_dispensar' => auth()->user()->can(\App\Services\Loja\CobrancaDoAtraso::PERMISSAO_DISPENSAR)]);
    }

    /**
     * US-SELL-PAY-DRAWER — POST JSON pra criar TransactionPayment a partir do
     * drawer SaleSheet. Versão enxuta de TransactionPaymentController@store
     * (sem cartão/cheque/denominations) que retorna JSON em vez de redirect.
     *
     * Payload: { amount, method, paid_on?, note?, account_id? }
     * Retorna: { success, msg, payment_status, total_paid }
     */
    public function quickPayment(\Illuminate\Http\Request $request, $id)
    {
        if (! auth()->user()->can('sell.payments')) {
            abort(403);
        }

        $business_id = $request->session()->get('user.business_id');

        $sale = \App\Transaction::where('business_id', $business_id)
            ->where('type', 'sell')
            ->whereNull('sub_type')
            ->queAListaMostraPara(auth()->user()) // UC-SIDX-13: mesma regra da lista
            ->find($id);

        if (! $sale) {
            return response()->json(['success' => false, 'msg' => 'Venda não encontrada.'], 404);
        }
        $lojaAlheia = \App\Services\Pessoas\LojasDaPessoa::deOutra($sale) ? 'Esta conta é de outra loja.' // US-FIN-102, igual a /payments
            : app(\App\Services\Loja\LojaDoUsuario::class)->recusa((int) $business_id, 'receber pagamento', $sale->location_id); // UC-VLOJ-640
        if ($lojaAlheia !== null) {
            return response()->json(['success' => false, 'msg' => $lojaAlheia], 403);
        }

        if ($sale->payment_status === 'paid') {
            return response()->json(['success' => false, 'msg' => 'Venda já está totalmente paga.'], 422);
        }
        if ((string) $sale->getRawOriginal('status') === 'cancelled') { // UC-SEDIT-21
            return response()->json(['success' => false, 'msg' => \App\Services\Sells\TravaDaVenda::MSG_CANCELADA], 422);
        }

        $data = $request->validate([
            'amount'     => ['required', 'numeric', 'min:0.01'],
            'method'     => ['required', 'string', 'max:30'],
            'paid_on'    => ['nullable', 'date'],
            'note'       => ['nullable', 'string', 'max:500'],
            'account_id' => ['nullable', 'integer'],
        ]);

        $dispensar = \App\Services\Loja\CobrancaDoAtraso::dispensa($request, (int) $business_id);
        $comCredito = $data['method'] === 'advance';
        // Lidas antes de abrir a transação: a primeira leitura dentro dela fixa a foto do banco (UC-VLOJ-623).
        \App\Services\Sells\PagamentoDaVendaPeloFinanceiro::temTitulos(); // antes da transação: ver o motivo lá
        $travaCliente = $comCredito || app(\App\Services\Loja\CobrancaDoAtraso::class)->ligada((int) $business_id);
        $limitar = app(\App\Services\Loja\RecebimentoDaDivida::class)->ligada((int) $business_id);
        if ($comCredito) {
            app(\App\Domain\Devolucao\Services\CreditoDoCliente::class)->vencerDoCliente((int) $business_id, (int) $sale->contact_id);
        }

        try {
            \DB::beginTransaction();

            // UC-VLOJ-623 e 624: dois caixas recebendo a mesma venda entram em fila; o segundo relê e vê que já foi paga.
            \App\Services\Loja\CobrancaDoAtraso::entrarNaFila($sale, $travaCliente);
            $sale->refresh();
            $falta = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->falta((int) $business_id, (int) $sale->id, $sale->final_total);
            if ($sale->payment_status === 'paid' || $falta <= 0) {
                throw new \App\Services\Loja\LojaException(app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->ondeReceber((int) $business_id, (int) $sale->id)
                    ?? 'Venda já está totalmente paga.');
            }

            // UC-VLOJ-592: na parcela vencida, o que entrou paga primeiro a multa e os juros da loja.
            $acrescimo = app(\App\Services\Loja\CobrancaDoAtraso::class)->doPagamento($sale, (float) $data['amount'],
                \Carbon\Carbon::parse($data['paid_on'] ?? null)->toDateString(), $dispensar, $data['note'] ?? null);
            $principal = (int) round((float) ($acrescimo['amount'] ?? $data['amount']) * 100);
            if ($limitar && $principal > $falta) { // com o crediário ligado, o que passa não vira dívida negativa: é recusado
                throw new \App\Services\Loja\LojaException('O valor passa do que falta nesta venda: R$ '.number_format($falta / 100, 2, ',', '.').'.');
            }
            if ($comCredito && $principal > (int) round((float) \App\Contact::whereKey($sale->contact_id)->value('balance') * 100)) {
                throw new \App\Services\Loja\LojaException(__('lang_v1.required_advance_balance_not_available')); // UC-VLOJ-621
            }
            $ref_count = $this->transactionUtil->setAndGetReferenceCount('sell_payment');

            $payment = \App\TransactionPayment::create(($acrescimo ?? []) + [
                'business_id'    => $business_id,
                'transaction_id' => $sale->id,
                'amount'         => $data['amount'],
                'method'         => $data['method'],
                'paid_on'        => ! empty($data['paid_on'])
                    ? \Carbon\Carbon::parse($data['paid_on'])->toDateTimeString()
                    : now()->toDateTimeString(),
                'note'           => $data['note'] ?? null,
                'account_id'     => $data['account_id'] ?? null,
                'created_by'     => auth()->user()->id,
                'payment_for'    => $sale->contact_id,
                'payment_ref_no' => $this->transactionUtil->generateReferenceNumber('sell_payment', $ref_count),
            ]);
            if ($acrescimo !== null) {
                \App\Services\Loja\CobrancaDoAtraso::marcar($payment);
            }
            app(\App\Services\Sells\DinheiroNaGaveta::class)->daConta($payment, $sale, (int) auth()->id()); // UC-VLOJ-596 e 761

            event(new \App\Events\TransactionPaymentAdded($payment, [
                'transaction_type' => $sale->type,
                'amount'           => $data['amount'],
                'method'           => $data['method'],
            ]));

            $payment_status = $this->transactionUtil->updatePaymentStatus($sale->id, $sale->final_total);

            \DB::commit();

            // Recalcula total_paid pra retornar atualizado.
            $totalPaid = (float) \DB::table('transaction_payments')
                ->where('transaction_id', $sale->id)
                ->sum(\DB::raw('IF(is_return = 0, amount, amount * -1)'));
            $totalPaid = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->pago((int) $sale->business_id, (int) $sale->id, $totalPaid);

            return response()->json([
                'success'        => true,
                'msg'            => 'Pagamento registrado.',
                'payment_status' => $payment_status,
                'total_paid'     => $totalPaid,
                'payment'        => [
                    'id'      => $payment->id,
                    'amount'  => (float) $payment->amount,
                    'method'  => $payment->method,
                    'paid_on' => $payment->paid_on,
                    'note'    => $payment->note,
                ],
            ]);
        } catch (\App\Services\Loja\LojaException $e) {
            \DB::rollBack();

            return response()->json(['success' => false, 'msg' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \DB::rollBack();
            \Log::error('SellController.quickPayment failed', [
                'sale_id' => $id,
                'error'   => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'msg'     => 'Falha ao registrar pagamento: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * US-OFICINA-OS-LINK — Cria Service Order(s) a partir de uma venda.
     *
     * Suporta os 2 modos canônicos:
     *   - 'single'   — 1 OS pra venda toda (caso Martinho)
     *   - 'per_line' — 1 OS por produto (caso ComunicacaoVisual)
     *   - 'auto'     — lê business.os_default_per_line
     *
     * Multi-tenant Tier 0 (ADR 0093): business_id da transaction (nunca payload).
     * Idempotente (Service deduplica).
     *
     * Payload: { mode: 'auto'|'single'|'per_line' }
     * Retorna: { success, message, mode_resolved, created_count, existing_count, service_orders[] }
     */
    public function createOs(\Illuminate\Http\Request $request, $id, \App\Services\CriarOsPorVendaService $service)
    {
        if (! auth()->user()->can('direct_sell.view')
            && ! auth()->user()->can('direct_sell.access')
            && ! auth()->user()->can('view_own_sell_only')) {
            abort(403);
        }

        $business_id = $request->session()->get('user.business_id');

        $sale = \App\Transaction::with('sell_lines.product:id,name,sku')
            ->where('business_id', $business_id)
            ->where('type', 'sell')
            ->whereNull('sub_type')
            ->queAListaMostraPara(auth()->user()) // UC-SIDX-13: mesma regra da lista
            ->find($id);

        if (! $sale) {
            return response()->json(['success' => false, 'msg' => 'Venda não encontrada.'], 404);
        }

        $data = $request->validate([
            'mode' => ['nullable', 'string', 'in:auto,single,per_line'],
        ]);
        $mode = $data['mode'] ?? \App\Services\CriarOsPorVendaService::MODE_AUTO;

        try {
            $result = $service->criar($sale, $mode);

            return response()->json([
                'success'        => true,
                'message'        => $result['message'],
                'mode_resolved'  => $result['mode_resolved'],
                'created_count'  => $result['created']->count(),
                'existing_count' => $result['existing']->count(),
                'service_orders' => $result['created']->merge($result['existing'])->map(fn ($os) => [
                    'id'                       => $os->id,
                    'transaction_id'           => $os->transaction_id,
                    'transaction_sell_line_id' => $os->transaction_sell_line_id,
                    'status'                   => $os->status,
                    'vehicle_id'               => $os->vehicle_id,
                ])->values(),
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \Log::error('SellController.createOs failed', [
                'sale_id' => $id,
                'mode'    => $mode,
                'error'   => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'msg'     => 'Falha ao criar OS: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        // Wave 1 W1-A — MWART migração. Branch dual Inertia/Blade preserva legacy.
        // Auth gate explícito (legacy tinha comentado; reativado conforme ADR 0093 + RUNBOOK-show §2).
        if (! auth()->user()->can('sell.view') && ! auth()->user()->can('direct_sell.access') && ! auth()->user()->can('view_own_sell_only')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $taxes = TaxRate::where('business_id', $business_id)
                            ->pluck('name', 'id');
        $query = Transaction::where('business_id', $business_id)
                    ->where('id', $id)
                    ->whereIn('type', self::ABRE_NA_VENDA)
                    ->with(['contact', 'delivery_person_user', 'sell_lines' => function ($q) {
                        $q->whereNull('parent_sell_line_id');
                    }, 'sell_lines.product', 'sell_lines.product.unit', 'sell_lines.product.second_unit', 'sell_lines.variations', 'sell_lines.variations.product_variation', 'payment_lines', 'sell_lines.modifiers', 'sell_lines.lot_details', 'tax', 'sell_lines.sub_unit', 'table', 'service_staff', 'sell_lines.service_staff', 'types_of_service', 'sell_lines.warranties', 'media']);

        // UC-SIDX-13: mesma regra da lista. `direct_sell.access` é ADICIONAR venda, não ver a dos outros.
        $query->queAListaMostraPara(auth()->user());

        $sell = $query->firstOrFail();

        $activities = Activity::forSubject($sell)
           ->with(['causer', 'subject'])
           ->latest()
           ->get();

        $line_taxes = [];
        foreach ($sell->sell_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_sell_line = $this->transactionUtil->recalculateSellLineTotals($business_id, $value);
                $sell->sell_lines[$key] = $formated_sell_line;
            }

            if (! empty($taxes[$value->tax_id])) {
                if (isset($line_taxes[$taxes[$value->tax_id]])) {
                    $line_taxes[$taxes[$value->tax_id]] += ($value->item_tax * $value->quantity);
                } else {
                    $line_taxes[$taxes[$value->tax_id]] = ($value->item_tax * $value->quantity);
                }
            }
        }

        $payment_types = $this->transactionUtil->payment_types($sell->location_id, true);
        $order_taxes = [];
        if (! empty($sell->tax)) {
            if ($sell->tax->is_tax_group) {
                $order_taxes = $this->transactionUtil->sumGroupTaxDetails($this->transactionUtil->groupTaxDetails($sell->tax, $sell->tax_amount));
            } else {
                $order_taxes[$sell->tax->name] = $sell->tax_amount;
            }
        }

        $business_details = $this->businessUtil->getDetails($business_id);
        $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);
        $shipping_statuses = $this->transactionUtil->shipping_statuses();
        $shipping_status_colors = $this->shipping_status_colors;
        $common_settings = session()->get('business.common_settings');
        $is_warranty_enabled = ! empty($common_settings['enable_product_warranty']) ? true : false;

        $statuses = Transaction::sell_statuses();

        if ($sell->type == 'sales_order') {
            $sales_order_statuses = Transaction::sales_order_statuses(true);
            $statuses = array_merge($statuses, $sales_order_statuses);
        }
        $status_color_in_activity = Transaction::sales_order_statuses();
        $sales_orders = $sell->salesOrders();

        // Wave 1 W1-A — Page React. Grupo D das telas duplicadas ([W] 2026-12-17): o React é o
        // padrão também no link direto e no F5 — antes só a navegação com `X-Inertia` abria a Page,
        // e a página inteira caía no parcial do modal, sem layout. O modal Blade (`.btn-modal`,
        // pedido AJAX sem `X-Inertia`) continua recebendo `sale_pos.show`; `?classico=1` também.
        // Mesmo predicado do `SellPosController` e das listas (§5 2026-09-08).
        // Detail (8 with()-pesados + activities + line_taxes) vai DEFERRED — RUNBOOK-show §3.1.
        if (! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia'))) {
            // O troco sai da conta, como na gaveta; o que entrou pelo Financeiro também é pago.
            $totalPaid = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->pago((int) $business_id, (int) $sell->id,
                (float) collect($sell->payment_lines ?? [])->sum(fn ($p) => ($p->is_return ? -1 : 1) * (float) $p->amount));

            // US-NFE-MANUAL (espelha index linha 1265): fiscal_status da emissão mais
            // recente desta TX. Usado pelo CTA "Enviar pra faturamento" (VdNextActionPanel)
            // pra esconder o botão quando a venda já tem NF. Null = ainda não faturada.
            $fiscalStatus = null;
            if (class_exists(\Modules\NfeBrasil\Models\NfeEmissao::class)) {
                $fiscalStatus = \Modules\NfeBrasil\Models\NfeEmissao::where('business_id', $business_id)
                    ->where('transaction_id', $sell->id)
                    ->orderByDesc('id')
                    ->value('status');
            }

            $headline = [
                'id' => (int) $sell->id,
                'invoice_no' => (string) $sell->invoice_no,
                'transaction_date' => (string) $sell->transaction_date,
                'final_total' => (float) $sell->final_total,
                'total_paid' => $totalPaid,
                // UC-VSHOW-49: o que ainda se cobra. Bonificação não cobra, e a devolução por acertar vem à parte.
                ...app(\App\Services\Sells\CobrancaDaVenda::class)->de($sell),
                'payment_status' => (string) $sell->payment_status,
                'status' => (string) $sell->status,
                // source-agnostic: balcao (default) | oficina (OS) | online — direciona o CTA de faturamento.
                'source' => (string) ($sell->source ?? 'balcao'),
                'fiscal_status' => $fiscalStatus,
                'current_stage_key' => null,  // FSM ADR 0143 — lazy preencher se relation existir
                'customer' => $sell->contact ? [
                    'id' => (int) $sell->contact->id,
                    'name' => (string) Contact::nomeNaTela($sell->contact->name),
                    'mobile' => $sell->contact->mobile ?: null,
                    'email' => $sell->contact->email ?: null,
                ] : null,
                'location' => $sell->location_id ? [
                    'id' => (int) $sell->location_id,
                    'name' => optional(\App\BusinessLocation::find($sell->location_id))->name,
                ] : null,
                // ADR 0251 — veículo da venda direta de oficina (placa na consulta).
                // Vehicle tem global scope por business_id (Tier 0). Guard hasColumn/
                // hasTable degrada gracioso (pré-migration ou OficinaAuto ausente → null).
                'vehicle' => (\Illuminate\Support\Facades\Schema::hasColumn('transactions', 'vehicle_id')
                    && $sell->vehicle_id
                    && \Illuminate\Support\Facades\Schema::hasTable('vehicles'))
                    ? optional(\Modules\OficinaAuto\Entities\Vehicle::find($sell->vehicle_id), fn ($v) => [
                        'id' => (int) $v->id,
                        'plate' => (string) $v->plate,
                        'secondary_plate' => $v->secondary_plate,
                    ])
                    : null,
                // UC-FLX-06 · US-PCP-028: data prometida ao cliente (PROJETO_DT_FIM). Gravada pelo
                // vendedor ou, na aprovação, pela fila dos postos (`PrometerPrazoDaVenda`).
                // Valor CRU da coluna: `$sell->due_date` passa pelo accessor `Transaction::getDueDateAttribute`,
                // que devolve o vencimento pelo prazo de pagamento (data da venda + pay_term), não esta data.
                'prazo_prometido' => (\Illuminate\Support\Facades\Schema::hasColumn('transactions', 'due_date') && $sell->getRawOriginal('due_date'))
                    ? substr((string) $sell->getRawOriginal('due_date'), 0, 10)
                    : null,
                // UC-VSHOW-35: venda só de serviço não oferece NF-e de mercadoria.
                'so_servico' => app(\App\Services\Sells\ServicoNaVenda::class)->soServico((int) $business_id, (int) $sell->id),
            ];

            // Detail payload já calculado acima — encapsular pra defer.
            $detailPayload = function () use ($sell, $taxes, $payment_types, $order_taxes, $pos_settings, $shipping_statuses, $shipping_status_colors, $is_warranty_enabled, $activities, $statuses, $status_color_in_activity, $sales_orders, $line_taxes) {
                $pagamento = $this->comoFoiPaga($sell);
                $servicos = app(\App\Services\Sells\ServicoNaVenda::class)->produtos((int) $sell->business_id, collect($sell->sell_lines)->pluck('product_id')->all());
                // UC-VSHOW-50: a mesma medida da gaveta; vazio em venda que não é por medida.
                $medidas = \App\Services\Sells\MedidasDaLinhaV3::textosDaVenda((int) $sell->business_id, (int) $sell->id);
                // UC-VSHOW-53: a mesma leitura do desconto que a gaveta usa (UC-SH-34).
                $pagoDaLinha = app(\App\Services\Loja\PrecoPagoDaLinha::class)->daPropriaLinha($sell);

                return [
                    // Lista própria: estas baixas não são pagamento da venda, e somar as duas contaria em dobro.
                    'recebimentos_financeiro' => $pagamento['recebimentos_financeiro'],
                    'lines' => collect($sell->sell_lines)->map(function ($line) use ($servicos, $medidas, $pagoDaLinha) {
                        return [
                            'id' => (int) $line->id,
                            'product_name' => optional($line->product)->name ?? '',
                            'variacao' => $this->variacaoDaLinha($line),
                            'product_sku' => $this->skuParaMostrar(optional($line->variations)->sub_sku),
                            'quantity' => (float) $line->quantity,
                            ...$this->contaDaLinha($line, $pagoDaLinha[(int) $line->id] ?? null),
                            'tax_amount' => (float) ($line->item_tax * $line->quantity),
                            // Serviço não se conta em peças: "1 Pc(s)" de mão de obra não diz nada. Vendido por medida, conta em m².
                            'unit' => isset($servicos[(int) $line->product_id]) && ! isset($medidas[(int) $line->id]) ? '' : (optional(optional($line->product)->unit)->short_name ?? ''),
                            // UC-VSHOW-31: a venda da OS tem um produto só; a nota da linha diz as peças.
                            'note' => trim((string) $line->sell_line_note) ?: null,
                            'medida' => $medidas[(int) $line->id] ?? null,
                        ];
                    })->values()->toArray(),
                    // UC-VSHOW-28: itens de venda importada cujo produto não existe mais, só como texto (decisão [W] 2026-12-15, 2A).
                    'itens_texto' => $this->itensSoTextoDaVenda($sell),
                    // UC-VSHOW-32: mão de obra, serviço de terceiro e outros valores que somam no total sem ser produto.
                    'valores_a_parte' => \App\Services\Sells\ValoresAParteDaVenda::de($sell),
                    // UC-FLX-34: custo guardado × custo de hoje no orçamento aberto (nulo fora dele).
                    'custo' => $this->custoDoOrcamento($sell),
                    // US-PROD-024: margem da venda finalizada pelo custo médio do momento da venda (nulo sem flag ou sem view_purchase_price).
                    'margem' => $this->margemDaVenda($sell),
                    // UC-FLX-23 · US-SELL-073: protocolo de entrega gravado pelo app (nulo sem entrega).
                    'entrega' => $this->entregaDaVenda($sell),
                    // US-SELL-071: nota da pesquisa depois da entrega e o atendimento aberto (nulo sem pesquisa ou sem sell.view).
                    'pesquisa' => $this->pesquisaDaEntrega($sell),
                    // UC-FLX-04: quando o cliente abriu o link público do orçamento (nulo fora de orçamento).
                    'acesso' => $this->acessoDoOrcamento($sell),
                    'payments' => collect($sell->payment_lines ?? [])->map(function ($p) use ($pagamento) {
                        return [
                            'id' => (int) $p->id,
                            'amount' => (float) $p->amount,
                            'method' => (string) $p->method,
                            'forma' => \App\Services\Sells\FormaDePagamento::forma((string) $p->method, (string) $p->transaction_no, $pagamento['nomes']),
                            'paid_on' => $p->paid_on ? (string) $p->paid_on : null,
                            'note' => $p->note ? (string) $p->note : null,
                            'troco' => (bool) $p->is_return,
                        ];
                    })->values()->toArray(),
                    'excluir_pagamentos' => $this->pagamentosQuePodeExcluir($sell),
                    'parcelas_abertas' => app(\App\Services\Sells\OrdemDeEntregaDaVendaEmPdf::class)->parcelasAbertas($sell),
                    'taxes' => [
                        'order_taxes' => $order_taxes,
                        'line_taxes' => $line_taxes,
                    ],
                    'activities' => collect($activities)->map(function ($a) {
                        return [
                            'description' => (string) $a->description,
                            'causer_name' => optional($a->causer)->user_full_name ?? (optional($a->causer)->surname . ' ' . optional($a->causer)->first_name),
                            'created_at' => (string) $a->created_at,
                        ];
                    })->values()->toArray(),
                    'shipping' => [
                        'details' => (string) ($sell->shipping_details ?? ''),
                        'address' => (string) ($sell->shipping_address ?? ''),
                        'cost' => (float) ($sell->shipping_charges ?? 0),
                        'status' => $sell->shipping_status ? (string) $sell->shipping_status : null,
                    ],
                    'notes' => $sell->additional_notes ? (string) $sell->additional_notes : null,
                    // UC-VSHOW-43: quem é a empresa no alto do recibo de 80mm e do orçamento A4.
                    'empresa_no_papel' => \App\Services\Sells\EmpresaNoPapel::de((int) $sell->business_id, $sell->location_id ? (int) $sell->location_id : null),
                    'sub_type' => $sell->sub_type ? (string) $sell->sub_type : null,
                    'sales_orders' => collect($sales_orders ?? [])->map(fn ($so) => (string) ($so->invoice_no ?? ''))->values()->toArray(),
                    'statuses' => $statuses,
                    'shipping_statuses' => $shipping_statuses,
                    'is_warranty_enabled' => (bool) $is_warranty_enabled,
                ];
            };

            // Breadcrumb READ-ONLY "onde a venda está" (Wagner 2026-06-05). Só pra
            // venda de ORIGEM oficina (source='oficina', fluxo real OS→Venda ADR 0192).
            // Gate per-business OficinaAuto (mesmo padrão de create()) — ROTA LIVRE
            // varejo recebe show=false e o Show.tsx não renderiza nada novo. Função
            // pura testada em tests/Unit/Services/SaleJourneyServiceTest (CI).
            $oficinaModuleUtil = new \App\Utils\ModuleUtil();
            $hasOficinaAuto = auth()->user()->can('superadmin')
                ? $oficinaModuleUtil->isModuleInstalled('OficinaAuto')
                : (bool) $oficinaModuleUtil->hasThePermissionInSubscription(
                    $business_id,
                    'oficina_auto_module',
                    'superadmin_package'
                );

            $journey = (new \App\Services\SaleJourneyService())->build([
                'source'           => (string) ($sell->source ?? 'balcao'),
                'has_oficina_auto' => $hasOficinaAuto,
                'os_ref'           => $sell->os_ref ?? null,
                'invoiced'         => in_array(strtolower((string) $fiscalStatus), ['autorizada', 'authorized', 'emitida', 'enviada', 'aprovada'], true),
                'delivered'        => ($sell->shipping_status ?? null) === 'delivered',
            ]);

            return Inertia::render('Sells/Show', [
                'saleId' => (int) $id,
                'headline' => $headline,
                'journey' => $journey,
                'detail' => Inertia::defer($detailPayload),
                'permissions' => [
                    'edit' => auth()->user()->can('direct_sell.update') || auth()->user()->can('so.update'),
                    // Espelha a autorização real do servidor em SellPosController::destroy:1608
                    // (sell.delete || direct_sell.delete || so.delete). Sem o ramo so.delete o
                    // botão sumia pra perfis que só tinham essa permissão (bug "não aparece").
                    'delete' => auth()->user()->can('sell.delete')
                        || auth()->user()->can('direct_sell.delete')
                        || auth()->user()->can('so.delete'),
                    'print' => true,
                ],
                'urls' => [
                    'edit' => action([\App\Http\Controllers\SellController::class, 'edit'], [$id]),
                    'destroy' => action([\App\Http\Controllers\SellPosController::class, 'destroy'], [$id]),
                    'print' => '/sells/' . $id . '/print',
                    'sheet_data' => '/sells/' . $id . '/sheet-data',
                    'back' => '/sells',
                ],
                // Carnê, promissória e quem retirou (null com a chave `crediario` desligada ou sem parcelas).
                'crediario' => app(\App\Services\Loja\Crediario::class)->daVenda((int) $business_id, (int) $id),
                // Endereço do cupom de presente (null com a chave `cupom_de_presente` desligada ou venda não finalizada).
                'cupomDePresente' => app(\App\Services\Loja\TrocaDePresente::class)->enderecoDoCupom((int) $business_id, (int) $id),
                // Mandar a peça para a costureira (null com a chave `ajuste_de_peca` desligada ou venda não finalizada).
                'ajusteDaPeca' => app(\App\Services\Loja\AjustesDaLoja::class)->endereco((int) $business_id, (int) $id, (string) \Illuminate\Support\Facades\DB::table('transactions')->where('business_id', $business_id)->where('id', $id)->value('status')),
            ]);
        }

        return view('sale_pos.show')
            ->with(compact(
                'taxes',
                'sell',
                'payment_types',
                'order_taxes',
                'pos_settings',
                'shipping_statuses',
                'shipping_status_colors',
                'is_warranty_enabled',
                'activities',
                'statuses',
                'status_color_in_activity',
                'sales_orders',
                'line_taxes'
            ));
    }

    /**
     * UC-SEDIT-12 — seção Reparo do Sells/Edit: as opções do PDV de reparo + o que a venda tem
     * gravado, no formato do `ReparoForm` (reparoVenda.ts). Datas vão cruas do banco em
     * "AAAA-MM-DDTHH:mm" (o input datetime-local) e voltam em ISO — sem passar pelo formato
     * da empresa, então a ida e volta não muda a data.
     */
    private function reparoDaEdicao($transaction): ?array
    {
        if ($transaction->sub_type !== 'repair') {
            return null;
        }
        // Pelo container: `$this->moduleUtil` não é propriedade declarada aqui (o baseline do
        // PHPStan conta os acessos que já existem — não somar mais um).
        $modulo = app(\App\Utils\ModuleUtil::class)->getModuleData('get_pos_screen_view', ['sub_type' => 'repair']);
        $d = $modulo['Repair']['view_data'] ?? null;
        if (empty($d)) {
            return null;
        }

        $data = fn ($v) => ! empty($v) ? \Carbon::parse($v)->format('Y-m-d\TH:i') : '';
        $id = fn ($v) => $v !== null && $v !== '' ? (int) $v : null;
        // Defeitos: JSON do Tagify (o que o PDV grava) ou texto solto com vírgulas (legado).
        $brutos = (string) $transaction->repair_defects;
        $tagify = json_decode($brutos, true);
        $defeitos = is_array($tagify)
            ? array_map(fn ($t) => is_array($t) ? (string) ($t['value'] ?? '') : (string) $t, $tagify)
            : explode(',', $brutos);
        $checklist = json_decode((string) $transaction->repair_checklist, true);

        return [
            'opcoes' => $this->opcoesReparo($d) + ['osOrigem' => null],
            'valor' => [
                'repair_status_id' => $id($transaction->repair_status_id),
                'repair_brand_id' => $id($transaction->repair_brand_id),
                'repair_device_id' => $id($transaction->repair_device_id),
                'repair_model_id' => $id($transaction->repair_model_id),
                'repair_warranty_id' => $id($transaction->repair_warranty_id),
                'repair_job_sheet_id' => $id($transaction->repair_job_sheet_id),
                'repair_serial_no' => (string) ($transaction->repair_serial_no ?? ''),
                'repair_due_date' => $data($transaction->repair_due_date),
                'repair_completed_on' => $data($transaction->repair_completed_on),
                'defeitos' => array_values(array_filter(array_map('trim', $defeitos), fn ($v) => $v !== '')),
                'checklist' => is_array($checklist) ? $checklist : (object) [],
                'repair_security_pwd' => (string) ($transaction->repair_security_pwd ?? ''),
                'repair_security_pattern' => (string) ($transaction->repair_security_pattern ?? ''),
            ],
        ];
    }

    /**
     * Show the form for editing the specified resource.
     *
     * Tipos reais do retorno: Blade · Inertia · JSON (422 Inertia) · redirect. Antes declarava
     * só Response e os demais viviam no phpstan-baseline.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response|\Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse|\Illuminate\View\View|\Inertia\Response|\Symfony\Component\HttpFoundation\Response
     */
    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $transaction = app(\App\Services\Sells\AcessoEdicaoVenda::class)->carregar(
            (int) $id,
            (int) $business_id,
            request()->session()->get('business.transaction_edit_days'),
        );
        // UC-V467: a venda por medida se edita na V3, que conhece as medidas. O que ela não abre volta para cá com `editor=atual`.
        if (request()->input('editor') !== 'atual' && ! request()->filled('rascunho') && SellsV3Controller::editaFechada((int) $business_id, $transaction)) {
            return redirect()->action([SellsV3Controller::class, 'editar'], [$transaction->id]);
        }
        $transaction->load(['price_group', 'types_of_service', 'media', 'media.uploaded_by_user']);

        $business_details = $this->businessUtil->getDetails($business_id);
        $taxes = TaxRate::forBusinessDropdown($business_id, true, true);

        $location_id = $transaction->location_id;
        $location_printer_type = BusinessLocation::find($location_id)->receipt_printer_type;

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
                        ->with(['warranties', 'so_line'])
                        ->select(
                            DB::raw("IF(pv.is_dummy = 0, CONCAT(p.name, ' (', pv.name, ':',variations.name, ')'), p.name) AS product_name"),
                            'p.id as product_id',
                            'p.image as product_image',
                            'p.enable_stock',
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
                            'transaction_sell_lines.unit_price_inc_tax as sell_price_inc_tax',
                            'transaction_sell_lines.unit_price_before_discount as unit_price_before_discount',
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
                            'transaction_sell_lines.so_line_id',
                            DB::raw('vld.qty_available + transaction_sell_lines.quantity AS qty_available')
                        )
                        ->get();

        if (! empty($sell_details)) {
            foreach ($sell_details as $key => $value) {

                $variation = Variation::with('media')->findOrFail($value->variation_id);
                $sell_details[$key]->media = $variation->media;

                //If modifier or combo sell line then unset
                if (! empty($sell_details[$key]->parent_sell_line_id)) {
                    unset($sell_details[$key]);
                } else {
                    if ($transaction->status != 'final') {
                        $actual_qty_avlbl = $value->qty_available - $value->quantity_ordered;
                        $sell_details[$key]->qty_available = $actual_qty_avlbl;
                        $value->qty_available = $actual_qty_avlbl;
                    }

                    $sell_details[$key]->formatted_qty_available = $this->productUtil->num_f($value->qty_available, false, null, true);
                    $lot_numbers = [];
                    if (request()->session()->get('business.enable_lot_number') == 1) {
                        $lot_number_obj = $this->transactionUtil->getLotNumbersFromVariation($value->variation_id, $business_id, $location_id);
                        foreach ($lot_number_obj as $lot_number) {
                            //If lot number is selected added ordered quantity to lot quantity available
                            if ($value->lot_no_line_id == $lot_number->purchase_line_id) {
                                $lot_number->qty_available += $value->quantity_ordered;
                            }

                            $lot_number->qty_formated = $this->transactionUtil->num_f($lot_number->qty_available);
                            $lot_numbers[] = $lot_number;
                        }
                    }
                    $sell_details[$key]->lot_numbers = $lot_numbers;

                    if (! empty($value->sub_unit_id)) {
                        $value = $this->productUtil->changeSellLineUnit($business_id, $value);
                        $sell_details[$key] = $value;
                    }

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
                        if (! empty($sell_line_combos)) {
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

        $commsn_agnt_setting = $business_details->sales_cmsn_agnt;
        $commission_agent = [];
        if ($commsn_agnt_setting == 'user') {
            $commission_agent = User::forDropdown($business_id);
        } elseif ($commsn_agnt_setting == 'cmsn_agnt') {
            $commission_agent = User::saleCommissionAgentsDropdown($business_id);
        }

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

        $transaction->transaction_date = $this->transactionUtil->format_date_no_shift($transaction->transaction_date, true);

        $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

        $waiters = [];
        if ($this->productUtil->isModuleEnabled('service_staff') && ! empty($pos_settings['inline_service_staff'])) {
            $waiters = $this->productUtil->serviceStaffDropdown($business_id);
        }

        $invoice_schemes = [];
        $default_invoice_schemes = null;

        if ($transaction->status == 'draft') {
            $invoice_schemes = InvoiceScheme::forDropdown($business_id);
            $default_invoice_schemes = InvoiceScheme::getDefault($business_id);
        }

        $redeem_details = [];
        if (request()->session()->get('business.enable_rp') == 1) {
            $redeem_details = $this->transactionUtil->getRewardRedeemDetails($business_id, $transaction->contact_id);

            $redeem_details['points'] += $transaction->rp_redeemed;
            $redeem_details['points'] -= $transaction->rp_earned;
        }

        $edit_discount = auth()->user()->can('edit_product_discount_from_sale_screen');
        $edit_price = auth()->user()->can('edit_product_price_from_sale_screen');

        //Accounts
        $accounts = [];
        if ($this->moduleUtil->isModuleEnabled('account')) {
            $accounts = Account::forDropdown($business_id, true, false);
        }

        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        $common_settings = session()->get('business.common_settings');
        $is_warranty_enabled = ! empty($common_settings['enable_product_warranty']) ? true : false;
        $warranties = $is_warranty_enabled ? Warranty::forDropdown($business_id) : [];

        $statuses = Transaction::sell_statuses();

        $is_order_request_enabled = false;
        $is_crm = $this->moduleUtil->isModuleInstalled('Crm');
        if ($is_crm) {
            $crm_settings = Business::where('id', auth()->user()->business_id)
                                ->value('crm_settings');
            $crm_settings = ! empty($crm_settings) ? json_decode($crm_settings, true) : [];

            if (! empty($crm_settings['enable_order_request'])) {
                $is_order_request_enabled = true;
            }
        }

        $sales_orders = [];
        if (! empty($pos_settings['enable_sales_order']) || $is_order_request_enabled) {
            $sales_orders = Transaction::where('business_id', $business_id)
                                ->where('type', 'sales_order')
                                ->where('contact_id', $transaction->contact_id)
                                ->where(function ($q) use ($transaction) {
                                    $q->where('status', '!=', 'completed');

                                    if (! empty($transaction->sales_order_ids)) {
                                        $q->orWhereIn('id', $transaction->sales_order_ids);
                                    }
                                })
                                ->pluck('invoice_no', 'id');
        }

        $payment_types = $this->transactionUtil->payment_types($transaction->location_id, false, $business_id);

        $payment_lines = $this->transactionUtil->getPaymentDetails($id);
        $formasEmUso = [...array_column($payment_lines, 'method'), $transaction->getAttribute('prefer_payment_method')];
        $payment_types = app(\App\Services\Sells\FormaDePagamento::class)->semVagaTresSemNome($payment_types, (int) $business_id, $formasEmUso);
        //If no payment lines found then add dummy payment line.
        if (empty($payment_lines)) {
            $payment_lines[] = $this->dummyPaymentLine;
        }

        $change_return = $this->dummyPaymentLine;

        $customer_due = $this->transactionUtil->getContactDue($transaction->contact_id, $transaction->business_id);

        // Número cru da dívida, guardado ANTES da formatação pt-BR: o payload React precisa
        // do float, e re-parsear o texto pt-BR quebrava (o ponto é milhar, a vírgula é decimal).
        $customer_due_raw = round((float) $customer_due, 2);

        $customer_due = $customer_due != 0 ? $this->transactionUtil->num_f($customer_due, true) : '';

        //Added check because $users is of no use if enable_contact_assign if false
        $users = config('constants.enable_contact_assign') ? User::forDropdown($business_id, false, false, false, true) : [];

        // Paliativo de 2026-10-01 (navegação React → Blade) removido em 2026-10-02 por [W]:
        // a tela React salva pelo SellPosController@update e salvar sem mexer não muda o
        // valor (UC-SEDIT-09). Ver UC-SEDIT-08 em Sells/Edit.casos.md.

        // Wave 1 W1-A — Page React. Grupo D das telas duplicadas ([W] 2026-12-17): o React é o
        // padrão também no link direto e no F5 — antes a página inteira caía no Blade `sell.edit`.
        // As duas telas gravam pelo mesmo `SellPosController@update`, e salvar sem mexer não muda
        // valor (UC-SEDIT-09). `?classico=1` mantém o Blade enquanto ele existir.
        // Form payload pesado (sell_details join 6 tables + payment_lines + dropdowns) vai DEFERRED.
        if (! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia'))) {
            $headline = [
                'id' => (int) $transaction->id,
                'invoice_no' => (string) $transaction->invoice_no,
                'type' => (string) $transaction->type,
                'status' => (string) $transaction->status,
                'current_stage_key' => null,  // FSM ADR 0143 (lazy)
                // P-035 — o rascunho duplicado mostra no topo de qual venda veio (mesma empresa).
                'duplicated_from' => $this->origensDaDuplicacao((int) $business_id, [(int) $transaction->id])->get((int) $transaction->id),
                // D-05 — itens que saíram com o preço da tabela de hoje, diferente do da origem.
                'precos_da_tabela' => $this->precosQueMudaramNaCopia((int) $business_id, (int) $transaction->id),
            ];

            $formPayload = function () use ($transaction, $business_details, $taxes, $sell_details, $commission_agent, $types, $customer_groups, $waiters, $invoice_schemes, $default_invoice_schemes, $redeem_details, $edit_discount, $edit_price, $shipping_statuses, $warranties, $statuses, $sales_orders, $payment_types, $formasEmUso, $accounts, $payment_lines, $change_return, $is_order_request_enabled, $customer_due, $customer_due_raw, $users) {
                return [
                    'transaction' => [
                        'id' => (int) $transaction->id,
                        'invoice_no' => (string) $transaction->invoice_no,
                        'transaction_date' => (string) $transaction->transaction_date,
                        // UC-SEDIT-25: orçamento e proforma chegam com o próprio nome, senão salvar os vira rascunho.
                        'status' => (string) app(\App\Services\Sells\BaseEdicaoVendaV3::class)->daVenda($transaction)['status'],
                        'contact_id' => (int) $transaction->contact_id,
                        'location_id' => (int) $transaction->location_id,
                        'final_total' => (float) $transaction->final_total,
                        'discount_type' => (string) ($transaction->discount_type ?? 'percentage'),
                        'discount_amount' => (float) ($transaction->discount_amount ?? 0),
                        'tax_id' => $transaction->tax_id ? (int) $transaction->tax_id : null,
                        'tax_amount' => (float) ($transaction->tax_amount ?? 0),
                        'shipping_details' => (string) ($transaction->shipping_details ?? ''),
                        'shipping_address' => (string) ($transaction->shipping_address ?? ''),
                        'shipping_charges' => (float) ($transaction->shipping_charges ?? 0),
                        'shipping_status' => $transaction->shipping_status ? (string) $transaction->shipping_status : null,
                        'additional_notes' => $transaction->additional_notes ? (string) $transaction->additional_notes : null,
                        'invoice_scheme_id' => $transaction->invoice_scheme_id ? (int) $transaction->invoice_scheme_id : null,
                        'pay_term_number' => $transaction->pay_term_number,
                        'pay_term_type' => $transaction->pay_term_type ? (string) $transaction->pay_term_type : null,
                        // ADR 0192 Onda 2 follow-up — editor UI de comissão mecânico/balcão.
                        'commission_split' => $transaction->commission_split, // array | null (cast em Transaction.php)
                        // PR parking-lot P1 — features só-no-Blade preservadas (pre-fill Edit.tsx).
                        // staff_note (sale.staff_note), commission_agent select responsável,
                        // is_recurring assinatura recorrente, customer_secondary_address (cobrança ≠ entrega).
                        'staff_note' => $transaction->staff_note ? (string) $transaction->staff_note : null,
                        // UC-FNFE-144: null = a empresa não usa, e a tela não mostra o campo.
                        'pedido_do_cliente' => \Modules\NfeBrasil\Services\Venda\PedidoDoCliente::daVenda($transaction),
                        'commission_agent' => $transaction->commission_agent ? (int) $transaction->commission_agent : null,
                        'is_recurring' => (int) ($transaction->is_recurring ?? 0),
                        'customer_secondary_address' => $transaction->customer_secondary_address ?? '',
                        // PR parking-lot P2 — updated_at pra auto-save draft staleness check.
                        // Frontend compara com draft.savedAt — se backend > draft, descarta rascunho stale.
                        'updated_at' => $transaction->updated_at ? (string) $transaction->updated_at : null,
                    ],
                    // values() reindexa: o foreach acima faz unset() de linhas filhas
                    // (combo/modificador) e o gap de keys faria o JSON virar OBJETO
                    // em vez de array — .map() no Edit.tsx quebraria a tela inteira.
                    'sellDetails' => $sell_details->values(),
                    'edicaoV3' => app(\App\Services\Sells\BaseEdicaoVendaV3::class)->daVenda($transaction),
                    'taxes' => $taxes,
                    'commissionAgents' => $commission_agent,
                    'types' => $types,
                    'customerGroups' => $customer_groups,
                    'waiters' => $waiters,
                    'invoiceSchemes' => $invoice_schemes,
                    'defaultInvoiceScheme' => $default_invoice_schemes,
                    'redeemDetails' => $redeem_details,
                    'permissions' => [
                        'editDiscount' => (bool) $edit_discount,
                        'editPrice' => (bool) $edit_price,
                    ],
                    'shippingStatuses' => $shipping_statuses,
                    'warranties' => $warranties,
                    'statuses' => $statuses,
                    'salesOrders' => $sales_orders,
                    'paymentTypes' => app(\App\Services\Sells\FormaDePagamento::class)->nomesParaEscolher($payment_types, (int) $transaction->business_id, $formasEmUso),
                    'accounts' => $accounts,
                    'paymentLines' => $payment_lines,
                    'isOrderRequestEnabled' => (bool) $is_order_request_enabled,
                    'customerDue' => (string) $customer_due,
                    'users' => $users,
                    // PR #1663 — Customer payload pro Edit.tsx (defaultName real + cliente vencido alerta).
                    // sell_lines.contact pode estar eager-loaded via $with linha 329; fallback firstOrFail
                    // anti-Tier 0 protege cross-tenant (transaction.business_id já validado linha 2456).
                    'customer' => $transaction->contact ? [
                        'id' => (int) $transaction->contact->id,
                        'name' => (string) ($transaction->contact->name ?? ''),
                        'mobile' => $transaction->contact->mobile ? (string) $transaction->contact->mobile : null,
                        'email' => $transaction->contact->email ? (string) $transaction->contact->email : null,
                        // dues_total = saldo devedor do contato (Util::getContactDue), em número cru.
                        // Não re-parsear $customer_due: ele já vem formatado em pt-BR e o
                        // preg_replace descartava a vírgula decimal (a dívida aparecia 100× maior).
                        'dues_total' => $customer_due_raw,
                    ] : null,
                    // UC-SEDIT-12 — venda de reparo: opções da seção Reparo (as mesmas do PDV) e os
                    // valores gravados. null = não é venda de reparo, ou o módulo não está na assinatura.
                    'reparo' => $this->reparoDaEdicao($transaction),
                    // UC-VLOJ-598 — venda com carnê: as parcelas, para refazer quando o total mudar. Só vem quando há plano.
                    ...(($carne = app(\App\Services\Sells\RefazerParcelasDaVenda::class)->paraTela($transaction)) !== null ? ['carne' => $carne] : []),
                ];
            };

            $trava = app(\App\Services\Sells\TravaDaVenda::class)->estado($transaction);

            return Inertia::render('Sells/Edit', [
                'saleId' => (int) $id,
                // UC-SEDIT-40: volta ao salvar, para avisar quando outra pessoa mudou a venda no meio.
                'versao' => \App\Support\MesmaVersao::doLancamento((int) $business_id, (int) $id),
                'headline' => $headline,
                // UC-V459: a busca mostra o nome que a empresa deu ao campo personalizado.
                'nomesDosCampos' => \App\Domain\Produto\NomesDosCampos::daBusca(),
                'form' => Inertia::defer($formPayload),
                'permissions' => [
                    'editPrice' => (bool) $edit_price,
                    'editDiscount' => (bool) $edit_discount,
                    'update' => true,
                    'payments' => (bool) auth()->user()->can('sell.payments'),
                ],
                // US-SELL-072 — o que a nota/pagamento travam (o servidor recusa no update; a tela
                // pode desabilitar os campos): nota, pagamento, itens_valores, cliente, motivo.
                'trava' => $trava,
                // UC-SEDIT-46: por que o número de série não muda nesta venda; null = muda.
                'serieTravada' => $trava['nota'] || $trava['acerto'] ? $trava['motivo'] : null,
                // UC-JUNICA-36: a quantidade que a Jana preencheu na conversa, recalculada agora (null sem rascunho).
                'rascunhoJana' => app(\App\Services\Jana\ItemDaVendaAoLado::class)->paraTela(auth()->user(), (int) $business_id, (int) $id),
                'urls' => array_filter([
                    // PUT /pos/{id} = SellPosController@update, o caminho canônico de valor (o
                    // mesmo do form Blade sell.edit). /sells/{id} caía em SellController@update,
                    // que não existe → 500 (4× em prod, biz=4). UC-SEDIT-09.
                    'submit' => '/pos/' . $id,
                    'cancel' => '/sells/' . $id,
                    'back' => '/sells',
                    // ADR 0192 Onda 2 follow-up — endpoint dedicado pra salvar commission_split.
                    // Wagner 2026-05-27: Larissa @ Rota Livre (vestuário, biz=4) reportou ver
                    // "Mecânico" no Edit da venda. Causa: commission_split é feature OficinaAuto
                    // (sub-vertical 4 Martinho mecânica pesada, ADR 0194) com labels hardcoded
                    // "Mecânico"/"Balconista" no CommissionSplitEditor. Filtro canon: só popular
                    // a URL quando OficinaAuto está instalado pro business. Sem OficinaAuto →
                    // Edit.tsx:719 condicional `urls.commission_split` é falsy → editor nem renderiza.
                    'commission_split' => $this->moduleUtil->isModuleInstalled('OficinaAuto')
                        ? '/sells/' . $id . '/commission-split'
                        : null,
                ]),
            ]);
        }

        if ($transaction->type === 'sell') { // US-SELL-088: o pedido de venda usa a mesma tela e não baixa estoque
            app(\App\Services\Estoque\PecaReservada::class)->nasLinhas((int) $business_id, (int) $location_id, $sell_details, (int) $transaction->id, (int) ($transaction->getAttribute('repair_job_sheet_id') ?? 0));
        }

        return view('sell.edit')
            ->with(compact('business_details', 'taxes', 'sell_details', 'transaction', 'commission_agent', 'types', 'customer_groups', 'pos_settings', 'waiters', 'invoice_schemes', 'default_invoice_schemes', 'redeem_details', 'edit_discount', 'edit_price', 'shipping_statuses', 'warranties', 'statuses', 'sales_orders', 'payment_types', 'accounts', 'payment_lines', 'change_return', 'is_order_request_enabled', 'customer_due', 'users'));
    }

    /**
     * Display a listing sell drafts.
     *
     * @return \Illuminate\Http\Response
     */
    public function getDrafts()
    {
        if (! auth()->user()->can('draft.view_all') && ! auth()->user()->can('draft.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $business_locations = BusinessLocation::forDropdown($business_id, false);
        $customers = Contact::customersDropdown($business_id, false);

        $sales_representative = User::forDropdown($business_id, false, false, true);

        // Cutover pelo menu · thread 02 (D1 [W] 2026-10-07): o menu navega com carga cheia, sem
        // `X-Inertia`, então a Page React só abria por fora do menu. Agora ela é o padrão — molde
        // `UnitController@index`. O Inertia manda `X-Requested-With` junto do `X-Inertia`, então
        // `ajax()` sozinho não separa a visita do fetch (§5 2026-09-08). `?classico=1` mantém o Blade.
        if (! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia'))) {
            $draftCount = Transaction::where('business_id', $business_id)
                ->tap(\App\Services\Acesso\LojasPermitidas::limite())
                ->where('type', 'sell')
                ->where('status', 'draft')
                ->whereNull('sub_status')
                ->count();

            return Inertia::render('Sells/Drafts', [
                'kpis' => [
                    'total' => (int) $draftCount,
                ],
                'filters' => [
                    'businessLocations' => $business_locations,
                    // Customers pode ser dropdown grande (ROTA LIVRE tem ~1500 clientes) — deferred.
                    'customers' => Inertia::defer(fn () => Contact::customersDropdown($business_id, false)),
                    'salesRepresentative' => $sales_representative,
                ],
                'permissions' => [
                    'view_all' => auth()->user()->can('draft.view_all'),
                    'view_own' => auth()->user()->can('draft.view_own'),
                    // P-076 — "Excluir rascunho" no menu Ações da linha. Mesma permissão que a lista
                    // Blade usava pra mostrar o Excluir; SellPosController@destroy passou a aceitá-la.
                    'delete' => auth()->user()->can('draft.delete'),
                ],
                'urls' => [
                    // O mesmo endpoint do DataTable do Blade (`sale_pos/draft.blade.php`). Antes apontava
                    // pra `/sells/drafts`, que devolve HTML: a lista React saía sempre vazia.
                    'datatable' => '/sells/draft-dt?is_quotation=0',
                    'back' => '/sells',
                ],
            ]);
        }

        return view('sale_pos.draft')
            ->with(compact('business_locations', 'customers', 'sales_representative'));
    }

    /**
     * UC-FLX-06 · US-PCP-028 — URL do prazo pela fila (`producao.vendas.prazo`, com `{id}`), ou
     * null quando a empresa não tem o Produção no pacote: aí a rota responde 403 e a tela nem
     * pergunta. Mesma condição do `PrazoDaVendaController`.
     */
    private function urlDoPrazoPelaFila(int $businessId): ?string
    {
        if (! \Illuminate\Support\Facades\Route::has('producao.vendas.prazo')) {
            return null;
        }
        $pode = auth()->user()->can('superadmin')
            || (new \App\Utils\ModuleUtil())->hasThePermissionInSubscription($businessId, 'producao_module');

        return $pode ? '/producao/vendas/{id}/prazo' : null;
    }

    /**
     * Display a listing sell quotations.
     *
     * @return \Illuminate\Http\Response
     */
    public function getQuotations()
    {
        if (! auth()->user()->can('quotation.view_all') && ! auth()->user()->can('quotation.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $business_locations = BusinessLocation::forDropdown($business_id, false);
        $customers = Contact::customersDropdown($business_id, false);

        $sales_representative = User::forDropdown($business_id, false, false, true);

        // Cutover pelo menu · thread 02 (D1 [W] 2026-10-07): o menu navega com carga cheia, sem
        // `X-Inertia`, então a Page React só abria por fora do menu. Agora ela é o padrão — molde
        // `UnitController@index`. O Inertia manda `X-Requested-With` junto do `X-Inertia`, então
        // `ajax()` sozinho não separa a visita do fetch (§5 2026-09-08). `?classico=1` mantém o Blade.
        // Q2 venda-menu: a regra mora em App\Support\Mwart (chave `vendas_cotacoes`, default ligada
        // para todas) — o `.env` pode desligar por empresa sem deploy.
        if (! request()->boolean('classico') && \App\Support\Mwart::telaReact('vendas_cotacoes', (int) $business_id)) {
            $quoteBase = Transaction::where('business_id', $business_id)
                ->tap(\App\Services\Acesso\LojasPermitidas::limite())
                ->where('type', 'sell')
                ->where('status', 'draft')
                ->where('sub_status', 'quotation');

            $kpis = [
                'total' => (int) (clone $quoteBase)->count(),
            ];

            return Inertia::render('Sells/Quotations', [
                'kpis' => $kpis,
                'filters' => [
                    'businessLocations' => $business_locations,
                    'customers' => Inertia::defer(fn () => Contact::customersDropdown($business_id, false)),
                    'salesRepresentative' => $sales_representative,
                ],
                'permissions' => [
                    'view_all' => auth()->user()->can('quotation.view_all'),
                    'view_own' => auth()->user()->can('quotation.view_own'),
                    // Q3 venda-menu: mesma condição do item "Converter em fatura" do Blade
                    // (getDraftDatables) — permissão E a flag `enable_convert_draft_to_invoice`,
                    // que nasce false em config/constants.php. React não faz mais que o Blade.
                    'convert' => (auth()->user()->can('sell.create') || auth()->user()->can('direct_sell.access'))
                        && (bool) config('constants.enable_convert_draft_to_invoice'),
                ],
                'urls' => [
                    // Era '/sells/quotations?is_quotation=1' — cai neste mesmo método, sem ramo
                    // AJAX, e devolvia o HTML do Blade: a lista React saía sempre vazia.
                    // O Blade lista por /sells/draft-dt (quotations.blade.php).
                    'datatable' => '/sells/draft-dt?is_quotation=1',
                    'back' => '/sells',
                    'convert' => '/sells/convert-to-draft/{id}',
                    // UC-FLX-06 · US-PCP-028: entrega prevista pela fila dos postos, lida pelo
                    // diálogo de converter. Nulo sem o Produção no pacote (a rota responderia 403).
                    'prazo' => $this->urlDoPrazoPelaFila((int) $business_id),
                ],
            ]);
        }

        return view('sale_pos.quotations')
                ->with(compact('business_locations', 'customers', 'sales_representative'));
    }

    /**
     * Send the datatable response for draft or quotations.
     *
     * @return \Illuminate\Http\Response
     */
    public function getDraftDatables()
    {
        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $is_quotation = request()->input('is_quotation', 0);
            \App\Http\Middleware\ConfereLeitura::exigir(auth()->user(), $is_quotation == 1 ? 'orcamentos' : 'rascunhos'); // UC-SEGU-41

            $is_woocommerce = $this->moduleUtil->isModuleInstalled('Woocommerce');

            $sells = Transaction::leftJoin('contacts', 'transactions.contact_id', '=', 'contacts.id')
                ->leftJoin('users as u', 'transactions.created_by', '=', 'u.id')
                ->join(
                    'business_locations AS bl',
                    'transactions.location_id',
                    '=',
                    'bl.id'
                )
                ->leftJoin('transaction_sell_lines as tsl', function ($join) {
                    $join->on('transactions.id', '=', 'tsl.transaction_id')
                        ->whereNull('tsl.parent_sell_line_id');
                })
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', 'sell')
                ->where('transactions.status', 'draft')
                ->select(
                    'transactions.id',
                    'transaction_date',
                    'invoice_no',
                    'contacts.name',
                    'contacts.mobile',
                    'contacts.supplier_business_name',
                    'bl.name as business_location',
                    'is_direct_sale',
                    'sub_status',
                    DB::raw('COUNT( DISTINCT tsl.id) as total_items'),
                    DB::raw('SUM(tsl.quantity) as total_quantity'),
                    DB::raw("CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) as added_by"),
                    'transactions.is_export',
                    // P-076 — coluna Valor da lista React de rascunhos e a confirmação de exclusão.
                    // Só leitura do total gravado; o agrupamento por transactions.id mantém 1 valor por linha.
                    'transactions.final_total'
                );

            if ($is_quotation == 1) {
                $sells->where('transactions.sub_status', 'quotation');

                // UC-FLX-04: abertura do link público pelo cliente (uma linha por orçamento).
                $sells->leftJoin('transaction_quote_accesses as tqa', function ($join) {
                    $join->on('tqa.transaction_id', '=', 'transactions.id')
                        ->on('tqa.business_id', '=', 'transactions.business_id');
                })->addSelect(
                    DB::raw('MAX(tqa.first_opened_at) as quote_first_opened_at'),
                    DB::raw('MAX(tqa.last_opened_at) as quote_last_opened_at'),
                    DB::raw('COALESCE(MAX(tqa.open_count), 0) as quote_open_count')
                );

                // P-037: de qual orçamento esta cópia veio ("Copiar orçamento" grava a origem).
                // Tier 0 (ADR 0093): a origem também tem de ser da empresa da sessão. Subconsulta
                // e não join: o select acima tem colunas sem tabela (invoice_no, transaction_date)
                // que um 2º `transactions` no FROM tornaria ambíguas.
                if (\Illuminate\Support\Facades\Schema::hasColumn('transactions', 'duplicated_from_id')) {
                    $daOrigem = fn (string $coluna, string $alias) => DB::raw("(SELECT origem.{$coluna} FROM transactions AS origem"
                        .' WHERE origem.id = transactions.duplicated_from_id'
                        ." AND origem.business_id = transactions.business_id) AS {$alias}");
                    $sells->addSelect($daOrigem('id', 'duplicated_from_tx_id'), $daOrigem('invoice_no', 'duplicated_from_invoice_no'));
                }

                if (! auth()->user()->can('quotation.view_all') && auth()->user()->can('quotation.view_own')) {
                    $sells->where('transactions.created_by', request()->session()->get('user.id'));
                }
            } else {
                if (! auth()->user()->can('draft.view_all') && auth()->user()->can('draft.view_own')) {
                    $sells->where('transactions.created_by', request()->session()->get('user.id'));
                }
            }

            $permitted_locations = auth()->user()->permitted_locations();
            if ($permitted_locations != 'all') {
                $sells->whereIn('transactions.location_id', $permitted_locations);
            }

            if (! empty(request()->start_date) && ! empty(request()->end_date)) {
                $start = request()->start_date;
                $end = request()->end_date;
                $sells->whereDate('transaction_date', '>=', $start)
                            ->whereDate('transaction_date', '<=', $end);
            }

            if (request()->has('location_id')) {
                $location_id = request()->get('location_id');
                if (! empty($location_id)) {
                    $sells->where('transactions.location_id', $location_id);
                }
            }

            if (request()->has('created_by')) {
                $created_by = request()->get('created_by');
                if (! empty($created_by)) {
                    $sells->where('transactions.created_by', $created_by);
                }
            }

            if (! empty(request()->customer_id)) {
                $customer_id = request()->customer_id;
                $sells->where('contacts.id', $customer_id);
            }

            if ($is_woocommerce) {
                $sells->addSelect('transactions.woocommerce_order_id');
            }

            $sells->groupBy('transactions.id');

            return Datatables::of($sells)
                 ->addColumn(
                    'action', function ($row) {
                        $html = '<div class="btn-group">
                                <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max dropdown-toggle" 
                                    data-toggle="dropdown" aria-expanded="false">'.
                                    __('messages.actions').
                                    '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                                    </span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-right" role="menu">
                                    <li>
                                    <a href="#" data-href="'.action([\App\Http\Controllers\SellController::class, 'show'], [$row->id]).'" class="btn-modal" data-container=".view_modal">
                                        <i class="fas fa-eye" aria-hidden="true"></i>'.__('messages.view').'
                                    </a>
                                    </li>';

                        if (auth()->user()->can('draft.update') || auth()->user()->can('quotation.update')) {
                            if ($row->is_direct_sale == 1) {
                                $html .= '<li>
                                            <a target="_blank" href="'.action([\App\Http\Controllers\SellController::class, 'edit'], [$row->id]).'">
                                                <i class="fas fa-edit"></i>'.__('messages.edit').'
                                            </a>
                                        </li>';
                            } else {
                                $html .= '<li>
                                            <a target="_blank" href="'.action([\App\Http\Controllers\SellPosController::class, 'edit'], [$row->id]).'">
                                                <i class="fas fa-edit"></i>'.__('messages.edit').'
                                            </a>
                                        </li>';
                            }
                        }

                        $html .= '<li>
                                    <a href="#" class="print-invoice" data-href="'.route('sell.printInvoice', [$row->id]).'"><i class="fas fa-print" aria-hidden="true"></i>'.__('messages.print').'</a>
                                </li>';

                        if (config('constants.enable_download_pdf')) {
                            $sub_status = $row->sub_status == 'proforma' ? 'proforma' : '';
                            $html .= '<li>
                                        <a href="'.route('quotation.downloadPdf', ['id' => $row->id, 'sub_status' => $sub_status]).'" target="_blank">
                                            <i class="fas fa-print" aria-hidden="true"></i>'.__('lang_v1.download_pdf').'
                                        </a>
                                    </li>';
                        }

                        if ((auth()->user()->can('sell.create') || auth()->user()->can('direct_sell.access')) && config('constants.enable_convert_draft_to_invoice')) {
                            $html .= '<li>
                                        <a href="'.action([\App\Http\Controllers\SellPosController::class, 'convertToInvoice'], [$row->id]).'" class="convert-draft"><i class="fas fa-sync-alt"></i>'.__('lang_v1.convert_to_invoice').'</a>
                                    </li>';
                        }

                        if ($row->sub_status != 'proforma') {
                            $html .= '<li>
                                        <a href="'.action([\App\Http\Controllers\SellPosController::class, 'convertToProforma'], [$row->id]).'" class="convert-to-proforma"><i class="fas fa-sync-alt"></i>'.__('lang_v1.convert_to_proforma').'</a>
                                    </li>';
                        }

                        // Excluir só com a permissão que o destroy aceita para ESTA linha: cotação pede
                        // `quotation.delete`, rascunho pede `draft.delete` (TransactionUtil::podeExcluirComo*).
                        if (auth()->user()->can($row->sub_status == 'quotation' ? 'quotation.delete' : 'draft.delete')) {
                            $html .= '<li>
                                <a href="'.action([\App\Http\Controllers\SellPosController::class, 'destroy'], [$row->id]).'" class="delete-sale"><i class="fas fa-trash"></i>'.__('messages.delete').'</a>
                                </li>';
                        }

                        if ($row->sub_status == 'quotation') {
                            $html .= '<li>
                                        <a href="'.action([\App\Http\Controllers\SellPosController::class, 'copyQuotation'],[$row->id]).'" 
                                        class="copy_quotation"><i class="fas fa-copy"></i>'.
                                        __("lang_v1.copy_quotation").'</a>
                                    </li>
                                    <li>
                                        <a href="#" data-href="'.action("\App\Http\Controllers\NotificationController@getTemplate", ["transaction_id" => $row->id,"template_for" => "new_quotation"]).'" class="btn-modal" data-container=".view_modal"><i class="fa fa-envelope" aria-hidden="true"></i>' . __("lang_v1.new_quotation_notification") . '
                                        </a>
                                    </li>';

                            $html .= '<li>
                                        <a href="'.action("\App\Http\Controllers\SellPosController@showInvoiceUrl", [$row->id]).'" class="view_invoice_url"><i class="fas fa-eye"></i>'.__("lang_v1.view_quote_url").'</a>
                                    </li>';
                        }

                        $html .= '</ul></div>';

                        return $html;
                    })
                ->removeColumn('id')
                ->editColumn('invoice_no', function ($row) {
                    $invoice_no = $row->invoice_no;
                    if (! empty($row->woocommerce_order_id)) {
                        $invoice_no .= ' <i class="fab fa-wordpress text-primary no-print" title="'.__('lang_v1.synced_from_woocommerce').'"></i>';
                    }

                    if ($row->sub_status == 'proforma') {
                        $invoice_no .= '<br><span class="label bg-gray">'.__('lang_v1.proforma_invoice').'</span>';
                    }

                    if (! empty($row->is_export)) {
                        $invoice_no .= '</br><small class="label label-default no-print" title="'.__('lang_v1.export').'">'.__('lang_v1.export').'</small>';
                    }

                    return $invoice_no;
                })
                ->editColumn('transaction_date', '{{@format_date($transaction_date)}}')
                ->editColumn('total_items', '{{@format_quantity($total_items)}}')
                ->editColumn('total_quantity', '{{@format_quantity($total_quantity)}}')
                ->addColumn('conatct_name', '@if(!empty($supplier_business_name)) {{$supplier_business_name}}, <br>@endif {{$name}}')
                ->filterColumn('conatct_name', function ($query, $keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('contacts.name', 'like', "%{$keyword}%")
                        ->orWhere('contacts.supplier_business_name', 'like', "%{$keyword}%");
                    });
                })
                ->filterColumn('added_by', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) like ?", ["%{$keyword}%"]);
                })
                ->setRowAttr([
                    'data-href' => function ($row) {
                        if (auth()->user()->can('sell.view')) {
                            return  action([\App\Http\Controllers\SellController::class, 'show'], [$row->id]);
                        } else {
                            return '';
                        }
                    }, ])
                // Q3 venda-menu: a Page Sells/Quotations lê o id da linha (removeColumn('id')
                // acima o tira do JSON). DT_RowId devolve o id sem mudar as colunas do Blade.
                ->setRowId('id')
                ->rawColumns(['action', 'invoice_no', 'transaction_date', 'conatct_name'])
                ->make(true);
        }
    }

    /**
     * P-031 — venda de origem de cada venda duplicada: [id_da_copia => ['id', 'invoice_no']].
     *
     * Tier 0 (ADR 0093): `App\Transaction` não tem global scope, então o escopo é explícito
     * nos dois lados — a cópia E a origem têm de ser da empresa da sessão.
     */
    private function origensDaDuplicacao(int $business_id, array $ids): \Illuminate\Support\Collection
    {
        if (empty($ids) || ! \Illuminate\Support\Facades\Schema::hasColumn('transactions', 'duplicated_from_id')) {
            return collect();
        }

        return \DB::table('transactions as copia')
            ->join('transactions as origem', 'origem.id', '=', 'copia.duplicated_from_id')
            ->whereIn('copia.id', $ids)
            ->where('copia.business_id', $business_id)
            ->where('origem.business_id', $business_id)
            ->get(['copia.id as copia_id', 'origem.id', 'origem.invoice_no'])
            ->mapWithKeys(fn ($r) => [(int) $r->copia_id => ['id' => (int) $r->id, 'invoice_no' => (string) $r->invoice_no]]);
    }

    /**
     * D-05 — itens da cópia cujo preço difere do da venda de origem (a cópia sai com o preço da
     * tabela de hoje do cliente). Pareia por variação, na ordem das linhas. Mesma empresa nos
     * dois lados (Tier 0). Lista vazia quando não é cópia ou nada mudou.
     *
     * @return list<array{produto:string, de:float, para:float}>
     */
    private function precosQueMudaramNaCopia(int $business_id, int $id): array
    {
        $origem = $this->origensDaDuplicacao($business_id, [$id])->get($id);
        if (! $origem) {
            return [];
        }
        $linhas = fn (int $tx) => \DB::table('transaction_sell_lines as l')
            ->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->leftJoin('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
            ->where('t.business_id', $business_id)->where('l.transaction_id', $tx)
            ->whereNull('l.parent_sell_line_id')
            ->orderBy('l.id')
            ->get(['l.variation_id', 'l.unit_price_inc_tax', 'p.name as produto', 'v.name as variacao']);

        $daOrigem = $linhas((int) $origem['id'])->groupBy('variation_id')->map->values();
        $usadas = [];
        $mudou = [];
        foreach ($linhas($id) as $l) {
            $k = (int) $l->variation_id;
            $i = $usadas[$k] ?? 0;
            $o = $daOrigem->get($k)?->get($i);
            $usadas[$k] = $i + 1;
            if (! $o) {
                continue;
            }
            $de = round((float) $o->unit_price_inc_tax, 2);
            $para = round((float) $l->unit_price_inc_tax, 2);
            if ($de !== $para) {
                $nome = (string) $l->produto;
                if (! empty($l->variacao) && $l->variacao !== 'DUMMY') {
                    $nome .= ' - '.$l->variacao;
                }
                $mudou[] = ['produto' => $nome, 'de' => $de, 'para' => $para];
            }
        }

        return $mudou;
    }

    /** P-031 — vendas duplicadas a partir desta, da mesma empresa: [['id', 'invoice_no'], ...]. */
    private function copiasDaDuplicacao(int $business_id, int $id): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('transactions', 'duplicated_from_id')) {
            return [];
        }

        return \DB::table('transactions')
            ->where('business_id', $business_id)
            ->where('duplicated_from_id', $id)
            ->orderBy('id')
            ->get(['id', 'invoice_no'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'invoice_no' => (string) $r->invoice_no])
            ->all();
    }

    /**
     * Creates copy of the requested sale.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function duplicateSell($id)
    {
        if (! auth()->user()->can('sell.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $user_id = request()->session()->get('user.id');

        // Fora do try: recusar a venda não pode chamar rollBack de uma transação que não abriu.
        $transaction = Transaction::where('business_id', $business_id)
                        ->where('type', 'sell')
                        ->queAListaMostraPara(auth()->user()) // UC-SIDX-14: só copia o que a lista mostra
                        ->findorfail($id);
        $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusa((int) $business_id, 'copiar venda', $transaction->location_id) // UC-VLOJ-776
            ?? app(\App\Services\Suprimentos\LocalForaDaVenda::class)->recusa((int) $business_id, (int) $transaction->location_id); // US-ESTOQUE-020
        if ($lojaAlheia !== null) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => $lojaAlheia]); // @phpstan-ignore return.type (o mesmo formato das outras respostas desta ação)
        }

        try {
            $duplicate_transaction_data = [];
            foreach ($transaction->toArray() as $key => $value) {
                if (! in_array($key, ['id', 'created_at', 'updated_at'])) {
                    $duplicate_transaction_data[$key] = $value;
                }
            }
            $duplicate_transaction_data['status'] = 'draft';
            $duplicate_transaction_data['payment_status'] = null;
            $duplicate_transaction_data['transaction_date'] = \Carbon::now();
            $duplicate_transaction_data['created_by'] = $user_id;
            $duplicate_transaction_data['invoice_token'] = null;
            // P-031 / P-035 — a cópia guarda a venda de origem (mostrada nos dois sentidos).
            $duplicate_transaction_data['duplicated_from_id'] = $transaction->id;
            // A cópia nasce fora do pipeline FSM, como toda venda nova: copiar o estágio da
            // origem punha um rascunho em "concluída" sem histórico (ADR 0143). Não é transição
            // de estágio — é registro novo, criado com as colunas nulas.
            $duplicate_transaction_data['sales_order_ids'] = null; // US-ESTOQUE-092
            $duplicate_transaction_data['process_id'] = null;
            $duplicate_transaction_data['current_stage_id'] = null;

            DB::beginTransaction();
            $duplicate_transaction_data['invoice_no'] = $this->transactionUtil->getInvoiceNumber($business_id, 'draft', $duplicate_transaction_data['location_id']);

            //Create duplicate transaction
            $duplicate_transaction = Transaction::create($duplicate_transaction_data);

            //Create duplicate transaction sell lines
            $duplicate_sell_lines_data = [];

            foreach ($transaction->sell_lines as $sell_line) {
                $new_sell_line = [];
                foreach ($sell_line->toArray() as $key => $value) {
                    // US-ESTOQUE-092: a cópia não é parte do pedido da origem; excluí-la devolvia ao pedido o que ela não faturou.
                    if (! in_array($key, ['id', 'transaction_id', 'created_at', 'updated_at', 'lot_no_line_id', 'so_line_id', 'so_quantity_invoiced'])) {
                        $new_sell_line[$key] = $value;
                    }
                }
                // UC-SEDIT-47: a peça é da venda de origem; a cópia nasce sem o número dela.
                $new_sell_line['sell_line_note'] = app(\App\Services\Suprimentos\SeriesDaVenda::class)->notaDaCopia((int) $business_id, (int) $sell_line->variation_id, $sell_line->sell_line_note);

                $duplicate_sell_lines_data[] = $new_sell_line;
            }

            $linhasNovas = $duplicate_transaction->sell_lines()->createMany($duplicate_sell_lines_data);

            // Medidas, acabamento e arte de cada item moram em `sell_line_producao`: sem copiar, o pedido
            // repetido chegava à produção sem altura, largura nem arquivo (UC-SDUP-13).
            $deParaLinhas = array_combine($transaction->sell_lines->pluck('id')->all(), $linhasNovas->pluck('id')->all());
            app(\App\Services\Sells\ProducaoNaCopiaDaVenda::class)->copiar($duplicate_transaction, $deParaLinhas);
            TransactionSellLine::religarFilhasDaCopia((int) $duplicate_transaction->id, $deParaLinhas); // UC-MODIF-15

            // D-05 — a cópia sai com o preço da tabela de hoje do cliente (item sem preço na
            // tabela, ou cliente sem tabela, fica com o preço da origem).
            app(\App\Services\Sells\PrecoDaTabelaNaCopia::class)->aplicar($duplicate_transaction);

            DB::commit();

            $output = ['success' => 0,
                'msg' => trans('lang_v1.duplicate_sell_created_successfully'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => trans('messages.something_went_wrong'),
            ];
        }

        if (! empty($duplicate_transaction)) {
            if ($duplicate_transaction->is_direct_sale == 1) {
                $editor = SellsV3Controller::abreACopia((int) $business_id, $duplicate_transaction) ? [SellsV3Controller::class, 'editar'] : [\App\Http\Controllers\SellController::class, 'edit']; // UC-V473

                return redirect()->action($editor, [$duplicate_transaction->id])->with(['status', $output]);
            } else {
                return redirect()->action([\App\Http\Controllers\SellPosController::class, 'edit'], [$duplicate_transaction->id])->with(['status', $output]);
            }
        } else {
            abort(404, 'Not Found.');
        }
    }

    /**
     * Shows modal to edit shipping details (ou JSON pro drawer de Sells/Shipments/Index).
     *
     * @param  int  $id
     * @return \Illuminate\View\View|\Illuminate\Http\JsonResponse
     */
    public function editShipping($id)
    {
        $is_admin = $this->businessUtil->is_admin(auth()->user());

        if (! $is_admin && ! auth()->user()->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $transaction = Transaction::where('business_id', $business_id)
                                ->with(['media', 'media.uploaded_by_user'])
                                ->findorfail($id);

        $users = User::forDropdown($business_id, false, false, false);

        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        $activities = Activity::forSubject($transaction)
           ->with(['causer', 'subject'])
           ->where('activity_log.description', 'shipping_edited')
           ->latest()
           ->get();

        // Thread 02 (venda-menu) — o drawer de Sells/Shipments/Index pede JSON pelo MESMO endpoint.
        // O modal Blade segue recebendo HTML: o jQuery dele manda Accept text/html (wantsJson=false).
        if (request()->wantsJson() && ! request()->header('X-Inertia')) {
            return response()->json([
                'id' => $transaction->id,
                'invoice_no' => $transaction->invoice_no,
                'shipping_status' => $transaction->shipping_status,
                'delivery_person' => $transaction->delivery_person,
                'delivered_to' => $transaction->delivered_to,
                'shipping_details' => $transaction->shipping_details,
                'shipping_address' => $transaction->shipping_address,
                'shipping_custom_field_1' => $transaction->shipping_custom_field_1,
                'shipping_custom_field_2' => $transaction->shipping_custom_field_2,
                'shipping_custom_field_3' => $transaction->shipping_custom_field_3,
                'shipping_custom_field_4' => $transaction->shipping_custom_field_4,
                'shipping_custom_field_5' => $transaction->shipping_custom_field_5,
                'shipping_statuses' => $shipping_statuses,
                'users' => $users,
                'documentos' => $transaction->media()->with('uploaded_by_user')->where('model_media_type', 'shipping_document')->get()->map(fn ($m) => [
                    'id' => (int) $m->id,
                    'nome' => (string) $m->display_name,
                    'url' => (string) $m->display_url,
                    'imagem' => (bool) isFileImage($m->display_url),
                    'por' => trim((string) optional($m->uploaded_by_user)->user_full_name),
                ])->values(),
                'pode_excluir_documento' => auth()->user()->can('product.update'), // a permissão do deleteMedia
                'historico' => $activities->map(fn ($a) => [
                    'id' => (int) $a->id,
                    'quando' => $a->created_at->format('Y-m-d H:i'),
                    'quem' => trim((string) optional($a->causer)->user_full_name),
                    'de' => ($de = $a->changes['old']['shipping_status'] ?? '') !== '' ? ($shipping_statuses[$de] ?? $de) : null,
                    'para' => ($para = $a->changes['attributes']['shipping_status'] ?? '') !== '' && $para !== $de ? ($shipping_statuses[$para] ?? $para) : null,
                    'nota' => is_string($nota = $a->getExtraProperty('update_note')) && $nota !== '' ? $nota : null,
                ])->values(),
            ]);
        }

        return view('sell.partials.edit_shipping')
               ->with(compact('transaction', 'shipping_statuses', 'activities', 'users'));
    }

    /**
     * Update shipping.
     *
     * @param  Request  $request, int  $id
     * @return \Illuminate\Http\Response|array<string, mixed>
     */
    public function updateShipping(Request $request, $id)
    {
        $is_admin = $this->businessUtil->is_admin(auth()->user());

        if (! $is_admin && ! auth()->user()->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $input = $request->only([
                'shipping_details', 'shipping_address', 'shipping_address_id',
                'shipping_status', 'delivered_to', 'delivery_person', 'shipping_custom_field_1', 'shipping_custom_field_2', 'shipping_custom_field_3', 'shipping_custom_field_4', 'shipping_custom_field_5',
            ]);


            $business_id = $request->session()->get('user.business_id');

            $transaction = Transaction::where('business_id', $business_id)
                                ->findOrFail($id);
            $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) $business_id, 'entrega da venda', $id); // UC-VLOJ-641
            if ($lojaAlheia !== null) {
                return ['success' => 0, 'msg' => $lojaAlheia];
            }

            $transaction_before = $transaction->replicate();

            $transaction->update($input);

            $activity_property = ['update_note' => $request->input('shipping_note', '')];
            $this->transactionUtil->activityLog($transaction, 'shipping_edited', $transaction_before, $activity_property);

            $output = ['success' => 1,
                'msg' => trans('lang_v1.updated_success'),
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
     * Display list of shipments (Blade, ou Sells/Shipments/Index quando a requisição é Inertia).
     *
     * @return \Illuminate\View\View|\Inertia\Response
     */
    public function shipments()
    {
        $is_admin = $this->businessUtil->is_admin(auth()->user());

        if (! $is_admin && ! auth()->user()->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
            abort(403, 'Unauthorized action.');
        }

        $shipping_statuses = $this->transactionUtil->shipping_statuses();

        $business_id = request()->session()->get('user.business_id');

        $business_locations = BusinessLocation::forDropdown($business_id, false);

        $sales_representative = User::forDropdown($business_id, false, false, true);

        $is_service_staff_enabled = $this->transactionUtil->isModuleEnabled('service_staff');

        //Service staff filter
        $service_staffs = null;
        if ($this->productUtil->isModuleEnabled('service_staff')) {
            $service_staffs = $this->productUtil->serviceStaffDropdown($business_id);
        }

        $delevery_person = User::forDropdown($business_id, false, false, true);

        // Thread 02 (venda-menu) — branch dual MWART (golden: getDrafts). A lista segue vindo do
        // DataTables de index() (only_shipments=true) e a escrita do updateShipping existente.
        // Cutover por empresa no GET comum: flag `mwart.vendas_shipments_index` (nasce desligada).
        if (\App\Support\Mwart::telaReact('vendas_shipments_index', (int) $business_id)) {
            return Inertia::render('Sells/Shipments/Index', \App\Services\Sells\ListaDoPos::camposDaRemessa() + [
                'shippingStatuses' => $shipping_statuses,
                'colunaGarcom' => $is_service_staff_enabled,
                'hoje' => now()->format('Y-m-d'), // no fuso da empresa (middleware Timezone)
                // Sem a lista de clientes: o filtro "Cliente" busca em `shipmentsClientes()` conforme a
                // pessoa digita. A lista inteira travava o navegador (2026-12-18: 12.880 opções no
                // Select, 19,7 s de thread presa) e o customersDropdown rodava duas vezes por visita.
                'filters' => [
                    'businessLocations' => $business_locations,
                    'salesRepresentative' => $sales_representative,
                    'deliveryPersons' => $delevery_person,
                    'serviceStaffs' => $service_staffs ?? [], // só com o módulo de garçons ligado
                ],
                'permissions' => [
                    'print' => $is_admin || auth()->user()->can('print_invoice'),
                    'view_sell' => $is_admin || auth()->user()->hasAnyPermission(['sell.view', 'direct_sell.view', 'view_own_sell_only']),
                ],
                'urls' => [
                    'datatable' => '/sells',
                    'edit' => '/sells/edit-shipping/',
                    'update' => '/sells/update-shipping/',
                    'clientes' => '/shipments/clientes',
                    'anexar' => '/attach-medias-to-model',
                    'excluirAnexo' => '/delete-media/',
                ],
            ]);
        }

        $customers = Contact::customersDropdown($business_id, false);

        return view('sell.shipments')->with(compact('shipping_statuses'))
                ->with(compact('business_locations', 'customers', 'sales_representative', 'is_service_staff_enabled', 'service_staffs', 'delevery_person'));
    }

    /**
     * Busca do filtro "Cliente" da tela Remessas (Sells/Shipments/Index): `GET /shipments/clientes?q=`.
     *
     * Mesma permissão de `shipments()` e o mesmo recorte do `Contact::customersDropdown` que o filtro
     * usava (empresa da sessão, cliente ativo, "ver os próprios" para quem só tem customer.view_own).
     * Devolve só id e nome, no máximo 20, ordenados por nome. Cada palavra digitada casa em separado
     * no nome, no nome da empresa ou no código do cliente, como na busca de cliente da venda.
     */
    public function shipmentsClientes()
    {
        $is_admin = $this->businessUtil->is_admin(auth()->user());

        if (! $is_admin && ! auth()->user()->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
            abort(403, 'Unauthorized action.');
        }

        return $this->clientesDoFiltro();
    }

    /** O mesmo filtro "Cliente" na Lista do POS: `GET /sells/pos-clientes?q=`, com a permissão da tela (`SellPosController@index`). */
    public function posClientes()
    {
        abort_unless(auth()->user()->can('sell.view') || auth()->user()->can('sell.create'), 403, 'Unauthorized action.');

        return $this->clientesDoFiltro();
    }

    private function clientesDoFiltro(): JsonResponse
    {
        $business_id = (int) request()->session()->get('user.business_id');
        $palavras = preg_split('/[\s\p{Z}]+/u', trim((string) request()->input('q', '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (mb_strlen(implode('', $palavras)) < 2) {
            return response()->json(['clientes' => []]);
        }

        $query = Contact::where('contacts.business_id', $business_id)
            ->whereIn('contacts.type', ['customer', 'both'])
            ->active();

        if (! auth()->user()->can('customer.view') && auth()->user()->can('customer.view_own')) {
            $query->onlyOwnContact();
        }

        foreach ($palavras as $palavra) {
            $query->where(function ($w) use ($palavra) {
                $w->where('contacts.name', 'like', '%'.$palavra.'%')
                    ->orWhere('contacts.supplier_business_name', 'like', '%'.$palavra.'%')
                    ->orWhere('contacts.contact_id', 'like', '%'.$palavra.'%');
            });
        }

        // `distinct`: o onlyOwnContact faz leftjoin em user_contact_access e repetiria o cliente.
        $clientes = $query->distinct()
            ->orderBy('contacts.name')
            ->limit(20)
            ->get(['contacts.id', 'contacts.name'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])
            ->values();

        return response()->json(['clientes' => $clientes]);
    }

    public function viewMedia($model_id)
    {
        if (request()->ajax()) {
            $model_type = request()->input('model_type');
            $business_id = request()->session()->get('user.business_id');

            $query = Media::where('business_id', $business_id)
                        ->where('model_id', $model_id)
                        ->where('model_type', $model_type);

            $title = __('lang_v1.attachments');
            if (! empty(request()->input('model_media_type'))) {
                $query->where('model_media_type', request()->input('model_media_type'));
                $title = __('lang_v1.shipping_documents');
            }

            $medias = $query->get();

            return view('sell.view_media')->with(compact('medias', 'title'));
        }
    }

    public function resetMapping()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        Artisan::call('pos:mapPurchaseSell');

        echo 'Mapping reset success';
        exit;
    }

    public function destroy($id)
    {
        // P-076 — `draft.delete` também exclui rascunho comum (regra em TransactionUtil::podeExcluirComoRascunho).
        // E `quotation.delete` exclui cotação (TransactionUtil::podeExcluirComoCotacao).
        if (! auth()->user()->can('sell.delete') && ! auth()->user()->can('direct_sell.delete') && ! auth()->user()->can('so.delete')
            && ! $this->transactionUtil->podeExcluirComoRascunho(auth()->user(), request()->session()->get('user.business_id'), $id)
            && ! $this->transactionUtil->podeExcluirComoCotacao(auth()->user(), request()->session()->get('user.business_id'), $id)) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');
                $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusaDaConta((int) $business_id, 'excluir venda', $id); // UC-VLOJ-641
                if ($lojaAlheia !== null) {
                    return ['success' => false, 'msg' => $lojaAlheia];
                }

                DB::beginTransaction();

                $output = $this->transactionUtil->deleteSale($business_id, $id);

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output['success'] = false;
                $output['msg'] = trans('messages.something_went_wrong');
            }

            return $output;
        }
    }

    /**
     * US-PROD-024 — margem da venda finalizada pelo custo médio móvel vigente na data da venda.
     *
     * Por linha: receita = `unit_price_inc_tax` × (quantidade − devolvida); custo = custo médio
     * (`App\Contracts\Compras\CustoMedio::noMomento`) × a mesma quantidade. Linha sem custo médio
     * naquele momento fica fora da receita e do custo e conta em `itens_sem_custo`.
     * Margem % = (receita − custo) / receita.
     *
     * Nulo quando: a venda não está finalizada, o usuário não tem `view_purchase_price`, o módulo
     * Compras não está ligado ou a flag `compras.custo_medio_movel` está desligada. Só lê.
     *
     * Tier 0 (ADR 0093): o custo médio é lido no business da venda, que o show() resolveu pela sessão.
     */
    private function margemDaVenda(Transaction $sell): ?array
    {
        if ($sell->status !== 'final' || ! auth()->user()?->can('view_purchase_price')
            || ! app()->bound(\App\Contracts\Compras\CustoMedio::class)) {
            return null;
        }
        $custoMedio = app(\App\Contracts\Compras\CustoMedio::class);
        if (! $custoMedio->ligado((int) $sell->business_id)) {
            return null;
        }

        // Valor gravado, sem acessor: o detalhe pode formatar a data para exibição.
        $momento = (string) $sell->getRawOriginal('transaction_date');
        $linhas = [];
        $receita = $custo = 0.0;
        $semCusto = 0;
        foreach ($sell->getRelationValue('sell_lines') ?? [] as $line) {
            $qtd = (float) $line->quantity - (float) ($line->quantity_returned ?? 0);
            $cm = $line->variation_id ? $custoMedio->noMomento((int) $sell->business_id, (int) $line->variation_id, $momento) : null;
            $preco = (float) $line->unit_price_inc_tax;
            if ($cm === null) {
                $semCusto++;
                $linhas[] = ['id' => (int) $line->id, 'custo_medio' => null, 'margem_pct' => null];

                continue;
            }
            $receita += $preco * $qtd;
            $custo += $cm * $qtd;
            $linhas[] = [
                'id' => (int) $line->id, 'custo_medio' => round($cm, 4),
                'margem_pct' => $preco > 0 ? round(($preco - $cm) / $preco * 100, 1) : null,
            ];
        }

        return [
            'linhas' => $linhas,
            'receita' => round($receita, 2),
            'custo' => round($custo, 2),
            'margem' => round($receita - $custo, 2),
            'margem_pct' => $receita > 0 ? round(($receita - $custo) / $receita * 100, 1) : null,
            'itens_sem_custo' => $semCusto,
        ];
    }

    /** Diferença entre o custo de hoje e o guardado a partir da qual a linha avisa (5%). */
    private const LIMITE_AVISO_CUSTO = 0.05;

    /**
     * Termômetro de acesso do orçamento (US-SELL-070 · UC-FLX-04): primeira e última abertura do
     * link público e quantas vezes abriu. Nulo quando a venda não é orçamento (rascunho de
     * cotação), que é o mesmo recorte que o QuoteAccessRecorder grava. A linha é lida pelo
     * business da venda, que o show() já restringiu ao business do usuário.
     */
    /**
     * Itens da venda cujo produto não existe mais, guardados só como texto pelo importador do Delphi
     * em `itens_historico_texto` (decisão [W] 2026-12-15, 2A · UC-VSHOW-28). Lista vazia quando não há.
     * Tier 0 (ADR 0093): filtrado pelo business_id da venda.
     *
     * @return list<array{id:int, codigo:?string, descricao:string, quantidade:float, unidade:?string, valor_unitario:?float}>
     */
    private function itensSoTextoDaVenda(Transaction $sell): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('itens_historico_texto')) {
            return [];
        }

        return DB::table('itens_historico_texto')
            ->where('business_id', (int) $sell->business_id)
            ->where('transaction_id', (int) $sell->id)
            ->orderBy('id')
            ->get(['id', 'codigo_produto', 'descricao', 'quantidade', 'unidade', 'valor_unitario'])
            ->map(fn ($i) => [
                'id' => (int) $i->id,
                'codigo' => $i->codigo_produto !== null ? (string) $i->codigo_produto : null,
                'descricao' => (string) $i->descricao,
                'quantidade' => (float) $i->quantidade,
                'unidade' => $i->unidade !== null ? (string) $i->unidade : null,
                'valor_unitario' => $i->valor_unitario !== null ? (float) $i->valor_unitario : null,
            ])
            ->values()
            ->all();
    }

    private function acessoDoOrcamento(Transaction $sell): ?array
    {
        if ($sell->status !== 'draft' || $sell->sub_status !== 'quotation') {
            return null;
        }

        $linha = DB::table('transaction_quote_accesses')
            ->where('business_id', (int) $sell->business_id)
            ->where('transaction_id', (int) $sell->id)
            ->first(['first_opened_at', 'last_opened_at', 'open_count']);

        $vezes = $linha ? (int) $linha->open_count : 0;

        return [
            'aberto' => $vezes > 0 && $linha->first_opened_at !== null,
            'primeira' => $vezes > 0 ? $linha->first_opened_at : null,
            'ultima' => $vezes > 0 ? $linha->last_opened_at : null,
            'vezes' => $vezes,
        ];
    }

    /**
     * Custo do orçamento aberto: o guardado no dia (US-SELL-067) ao lado do custo de hoje
     * (UC-FLX-34 · US-SELL-068). Nulo quando a venda não é rascunho, quando o usuário não tem
     * `view_purchase_price` (o custo nem chega ao navegador) ou sem o módulo Compras.
     *
     * Margem = (receita sem imposto − custo) / receita, só sobre as linhas que têm os dois custos.
     * Uma linha "mudou" quando o custo de hoje se afasta do guardado mais que LIMITE_AVISO_CUSTO.
     */
    /**
     * Pesquisa de satisfação depois da entrega desta venda (US-SELL-071 · aceite 5). Nulo quando não
     * houve pesquisa, quando o usuário não tem `sell.view` (quem só vê as próprias vendas não lê a nota)
     * ou sem a tabela. Tier 0 (ADR 0093): pesquisa e tarefa filtradas pelo business_id da venda.
     */
    private function pesquisaDaEntrega(Transaction $sell): ?array
    {
        if (! auth()->user()?->can('sell.view') || ! \Illuminate\Support\Facades\Schema::hasTable('transaction_satisfaction_surveys')) {
            return null;
        }
        $p = DB::table('transaction_satisfaction_surveys')->where('business_id', $sell->business_id)
            ->where('transaction_id', $sell->id)->first(['canal', 'status', 'motivo', 'nota', 'respondido_em', 'atendimento_schedule_id']);
        if (! $p) {
            return null;
        }
        $atendimento = null;
        if ($p->atendimento_schedule_id && \Illuminate\Support\Facades\Schema::hasTable('crm_schedules')) {
            $t = DB::table('crm_schedules')->where('business_id', $sell->business_id)->where('id', $p->atendimento_schedule_id)
                ->first(['id', 'title', 'status']);
            $atendimento = $t ? [
                'id' => (int) $t->id, 'titulo' => (string) $t->title, 'status' => (string) $t->status,
                'url' => \Illuminate\Support\Facades\Route::has('follow-ups.index') ? route('follow-ups.index') : null,
            ] : null;
        }

        return [
            'canal' => (string) $p->canal, 'status' => (string) $p->status, 'motivo' => $p->motivo ? (string) $p->motivo : null,
            'nota' => $p->nota === null ? null : (int) $p->nota,
            'respondido_em' => $p->respondido_em ? (string) $p->respondido_em : null,
            'atendimento' => $atendimento,
        ];
    }

    private function custoDoOrcamento(Transaction $sell): ?array
    {
        if ($sell->status !== 'draft' || ! auth()->user()?->can('view_purchase_price')
            || ! app()->bound(\App\Contracts\Compras\CustoDoInsumo::class)) {
            return null;
        }

        $custo = app(\App\Contracts\Compras\CustoDoInsumo::class);
        $hoje = now()->toDateString();
        $linhas = [];
        $receita = $previsto = $atual = 0.0;
        $mudaram = 0;
        $data = null;

        // getRelationValue: as linhas já vieram carregadas no show(); a forma de propriedade
        // somaria uma ocorrência à exceção de `$sell_lines` da baseline do PHPStan.
        foreach ($sell->getRelationValue('sell_lines') ?? [] as $line) {
            $prev = $line->custo_previsto !== null ? (float) $line->custo_previsto : null;
            $agora = $line->variation_id ? $custo->naData((int) $sell->business_id, (int) $line->variation_id, $hoje)['custo'] : null;
            $agora = $agora !== null ? (float) $agora : null;
            $mudou = $prev !== null && $agora !== null && $prev > 0 && abs($agora - $prev) / $prev > self::LIMITE_AVISO_CUSTO;
            $mudaram += $mudou ? 1 : 0;
            $data ??= $line->custo_previsto_em ? \Carbon\Carbon::parse($line->custo_previsto_em)->toDateString() : null;

            if ($prev !== null && $agora !== null) {
                $qtd = (float) $line->quantity;
                $receita += (float) $line->unit_price * $qtd;
                $previsto += $prev * $qtd;
                $atual += $agora * $qtd;
            }
            $linhas[] = ['id' => (int) $line->id, 'previsto' => $prev, 'hoje' => $agora, 'mudou' => $mudou];
        }

        $margem = fn (float $c) => $receita > 0 ? round(($receita - $c) / $receita * 100, 1) : null;

        return [
            'data' => $data,
            'linhas' => $linhas,
            'total_previsto' => round($previsto, 2),
            'total_hoje' => round($atual, 2),
            'margem_prevista_pct' => $margem($previsto),
            'margem_hoje_pct' => $margem($atual),
            'itens_mudaram' => $mudaram,
        ];
    }

    /**
     * UC-FLX-23 · US-SELL-073 — último protocolo de entrega da venda, gravado pelo app das lojas em
     * `app_entregas` (PedidoEntregaController). Nulo quando a venda não tem entrega.
     *
     * Tier 0 (ADR 0093): filtra pelo business da venda, que o show() já resolveu pela sessão; uma
     * linha de outra empresa apontando para o mesmo transaction_id não aparece.
     *
     * A assinatura sai pela URL assinada de 10 min `app.arquivos.conteudo`, a mesma do app: o
     * business vai dentro da assinatura, então trocar o parâmetro dá 403.
     */
    private function entregaDaVenda(Transaction $sell): ?array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('app_entregas')) {
            return null;
        }

        $bizId = (int) $sell->business_id;
        $e = DB::table('app_entregas')
            ->where('business_id', $bizId)
            ->where('transaction_id', (int) $sell->id)
            ->orderByDesc('id')
            ->first();
        if ($e === null) {
            return null;
        }

        $linhas = collect($sell->getRelationValue('sell_lines') ?? [])->keyBy('id');
        $itens = collect(json_decode((string) $e->itens, true) ?: [])->map(function ($i) use ($linhas) {
            $linha = $linhas->get((int) ($i['linha_id'] ?? 0));

            return [
                'linha_id' => (int) ($i['linha_id'] ?? 0),
                'produto' => $linha ? (string) (optional($linha->product)->name ?? '') : null,
                'quantidade' => $linha ? (float) $linha->quantity : null,
                'conferido' => (bool) ($i['conferido'] ?? false),
            ];
        })->values()->all();

        $assinaturaUrl = null;
        if ($e->com_assinatura && $e->assinatura_arquivo_id
            && \Illuminate\Support\Facades\Route::has('app.arquivos.conteudo')) {
            $assinaturaUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
                'app.arquivos.conteudo',
                now()->addMinutes(10),
                ['arquivo' => (int) $e->assinatura_arquivo_id, 'biz' => $bizId],
            );
        }

        return [
            'protocolo' => (string) $e->protocolo,
            'registrado_em' => (string) $e->registrado_em,
            'recebido_por' => (string) $e->recebido_por,
            'documento' => $e->documento !== null ? (string) $e->documento : null,
            'volumes' => isset($e->volumes) ? (int) $e->volumes : null,
            'itens' => $itens,
            'com_assinatura' => (bool) $e->com_assinatura,
            'assinatura_url' => $assinaturaUrl,
            'sem_assinatura_motivo' => $e->sem_assinatura_motivo !== null ? (string) $e->sem_assinatura_motivo : null,
        ];
    }
}
