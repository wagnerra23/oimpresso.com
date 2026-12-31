<?php

namespace App;

use App\Concerns\CongelaComissaoDoCliente;
use App\Domain\Fsm\Concerns\GuardsFsmTransitions;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Transaction extends Model
{
    use CongelaComissaoDoCliente;
    use GuardsFsmTransitions;
    use LogsActivity;

    //Transaction types = ['purchase','sell','expense','stock_adjustment','sell_transfer','purchase_transfer','opening_stock','sell_return','opening_balance','purchase_return', 'payroll', 'expense_refund', 'sales_order', 'purchase_order']

    //Transaction status = ['received','pending','ordered','draft','final', 'in_transit', 'completed']

    /**
     * Activity log config — captura mudancas em campos criticos pra auditoria
     * com diff old/new automatico. Padrao canonico Modules/Financeiro/Models/Titulo.
     *
     * Refs: ADR 0127 (Modules/Auditoria UI + undo) US-AUDIT-001
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'status',
                'total_before_tax',
                'final_total',
                'contact_id',
                'location_id',
                'transaction_date',
                'payment_status',
                // Quem recebe comissao e em que proporcao: trocar sem rastro tira
                // comissao de vendedor sem saber quem mudou (playbook comissoes thread 03).
                'commission_agent',
                'commission_split',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('sales.transaction');
    }

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = ['id'];

    /**
     * A peça já saiu antes desta venda: usada na OS, com o revendedor da consignação, ou vendida sem internet. Não é coluna nem vem do pedido;
     * só o serviço que cria a venda marca, e a regra de caixa fechada não a recusa (US-ESTOQUE-093).
     */
    public bool $saidaJaFeita = false;

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'purchase_order_ids' => 'array',
        'sales_order_ids' => 'array',
        'export_custom_fields_info' => 'array',
        'purchase_requisition_ids' => 'array',
        'commission_split' => 'array', // ADR 0192 · { mecanico_id, mecanico_pct, balcao_id, balcao_pct }
    ];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'transactions';

    public function purchase_lines()
    {
        return $this->hasMany(\App\PurchaseLine::class);
    }

    public function sell_lines()
    {
        // orderBy('id') preserva a ordem de bipagem/inserção (Rota Livre 2026-07-24:
        // recibo/romaneio saía ordenado por código do produto em vez da ordem que a
        // peça foi escaneada). Sem order explícito, o SELECT fica sujeito ao plano
        // de execução do MySQL — id ASC é a única ordem que corresponde à sequência
        // de saveMany() em TransactionUtil::createOrUpdateSellLines().
        return $this->hasMany(\App\TransactionSellLine::class)->orderBy('transaction_sell_lines.id');
    }

    public function contact()
    {
        return $this->belongsTo(\App\Contact::class, 'contact_id');
    }

    public function delivery_person_user()
    {
        return $this->belongsTo(\App\User::class, 'delivery_person');
    }

    public function payment_lines()
    {
        return $this->hasMany(\App\TransactionPayment::class, 'transaction_id');
    }

    public function location()
    {
        return $this->belongsTo(\App\BusinessLocation::class, 'location_id');
    }

    public function business()
    {
        return $this->belongsTo(\App\Business::class, 'business_id');
    }

    public function tax()
    {
        return $this->belongsTo(\App\TaxRate::class, 'tax_id');
    }

    public function stock_adjustment_lines()
    {
        return $this->hasMany(\App\StockAdjustmentLine::class);
    }

    public function sales_person()
    {
        return $this->belongsTo(\App\User::class, 'created_by');
    }

    public function sale_commission_agent()
    {
        return $this->belongsTo(\App\User::class, 'commission_agent');
    }

    public function return_parent()
    {
        return $this->hasOne(\App\Transaction::class, 'return_parent_id');
    }

    public function return_parent_sell()
    {
        return $this->belongsTo(\App\Transaction::class, 'return_parent_id');
    }

    public function table()
    {
        return $this->belongsTo(\App\Restaurant\ResTable::class, 'res_table_id');
    }

    public function service_staff()
    {
        return $this->belongsTo(\App\User::class, 'res_waiter_id');
    }

    public function recurring_invoices()
    {
        return $this->hasMany(\App\Transaction::class, 'recur_parent_id');
    }

    public function recurring_parent()
    {
        return $this->hasOne(\App\Transaction::class, 'id', 'recur_parent_id');
    }

    public function price_group()
    {
        return $this->belongsTo(\App\SellingPriceGroup::class, 'selling_price_group_id');
    }

    public function types_of_service()
    {
        return $this->belongsTo(\App\TypesOfService::class, 'types_of_service_id');
    }

    /**
     * Retrieves documents path if exists
     */
    public function getDocumentPathAttribute()
    {
        $path = ! empty($this->document) ? asset('/uploads/documents/'.$this->document) : null;

        return $path;
    }

    /**
     * Removes timestamp from document name
     */
    public function getDocumentNameAttribute()
    {
        $document_name = ! empty(explode('_', $this->document, 2)[1]) ? explode('_', $this->document, 2)[1] : $this->document;

        return $document_name;
    }

    public function subscription_invoices()
    {
        return $this->hasMany(\App\Transaction::class, 'recur_parent_id');
    }

    /**
     * Shipping address custom method
     */
    public function shipping_address($array = false)
    {
        $addresses = ! empty($this->order_addresses) ? json_decode($this->order_addresses, true) : [];

        $shipping_address = [];

        if (! empty($addresses['shipping_address'])) {
            if (! empty($addresses['shipping_address']['shipping_name'])) {
                $shipping_address['name'] = $addresses['shipping_address']['shipping_name'];
            }
            if (! empty($addresses['shipping_address']['company'])) {
                $shipping_address['company'] = $addresses['shipping_address']['company'];
            }
            if (! empty($addresses['shipping_address']['shipping_address_line_1'])) {
                $shipping_address['address_line_1'] = $addresses['shipping_address']['shipping_address_line_1'];
            }
            if (! empty($addresses['shipping_address']['shipping_address_line_2'])) {
                $shipping_address['address_line_2'] = $addresses['shipping_address']['shipping_address_line_2'];
            }
            if (! empty($addresses['shipping_address']['shipping_city'])) {
                $shipping_address['city'] = $addresses['shipping_address']['shipping_city'];
            }
            if (! empty($addresses['shipping_address']['shipping_state'])) {
                $shipping_address['state'] = $addresses['shipping_address']['shipping_state'];
            }
            if (! empty($addresses['shipping_address']['shipping_country'])) {
                $shipping_address['country'] = $addresses['shipping_address']['shipping_country'];
            }
            if (! empty($addresses['shipping_address']['shipping_zip_code'])) {
                $shipping_address['zipcode'] = $addresses['shipping_address']['shipping_zip_code'];
            }
        }

        if ($array) {
            return $shipping_address;
        } else {
            return implode(', ', $shipping_address);
        }
    }

    /**
     * billing address custom method
     */
    public function billing_address($array = false)
    {
        $addresses = ! empty($this->order_addresses) ? json_decode($this->order_addresses, true) : [];

        $billing_address = [];

        if (! empty($addresses['billing_address'])) {
            if (! empty($addresses['billing_address']['billing_name'])) {
                $billing_address['name'] = $addresses['billing_address']['billing_name'];
            }
            if (! empty($addresses['billing_address']['company'])) {
                $billing_address['company'] = $addresses['billing_address']['company'];
            }
            if (! empty($addresses['billing_address']['billing_address_line_1'])) {
                $billing_address['address_line_1'] = $addresses['billing_address']['billing_address_line_1'];
            }
            if (! empty($addresses['billing_address']['billing_address_line_2'])) {
                $billing_address['address_line_2'] = $addresses['billing_address']['billing_address_line_2'];
            }
            if (! empty($addresses['billing_address']['billing_city'])) {
                $billing_address['city'] = $addresses['billing_address']['billing_city'];
            }
            if (! empty($addresses['billing_address']['billing_state'])) {
                $billing_address['state'] = $addresses['billing_address']['billing_state'];
            }
            if (! empty($addresses['billing_address']['billing_country'])) {
                $billing_address['country'] = $addresses['billing_address']['billing_country'];
            }
            if (! empty($addresses['billing_address']['billing_zip_code'])) {
                $billing_address['zipcode'] = $addresses['billing_address']['billing_zip_code'];
            }
        }

        if ($array) {
            return $billing_address;
        } else {
            return implode(', ', $billing_address);
        }
    }

    public function cash_register_payments()
    {
        return $this->hasMany(\App\CashRegisterTransaction::class);
    }

    public function media()
    {
        return $this->morphMany(\App\Media::class, 'model');
    }

    public function transaction_for()
    {
        return $this->belongsTo(\App\User::class, 'expense_for');
    }

    /**
     * Returns preferred account for payment.
     * Used in download pdfs
     */
    public function preferredAccount()
    {
        return $this->belongsTo(\App\Account::class, 'prefer_payment_account');
    }

    /**
     * Returns the list of discount types.
     */
    public static function discountTypes()
    {
        return [
            'fixed' => __('lang_v1.fixed'),
            'percentage' => __('lang_v1.percentage'),
        ];
    }

    public static function transactionTypes()
    {
        return  [
            'sell' => __('sale.sale'),
            'purchase' => __('lang_v1.purchase'),
            'sell_return' => __('lang_v1.sell_return'),
            'purchase_return' => __('lang_v1.purchase_return'),
            'opening_balance' => __('lang_v1.opening_balance'),
            'payment' => __('lang_v1.payment'),
            'ledger_discount' => __('lang_v1.ledger_discount'),
        ];
    }

    public static function getPaymentStatus($transaction)
    {
        $payment_status = $transaction->payment_status;

        if (in_array($payment_status, ['partial', 'due']) && ! empty($transaction->pay_term_number) && ! empty($transaction->pay_term_type)) {
            $transaction_date = \Carbon::parse($transaction->transaction_date);
            // (int): o prazo chega do formulário como texto ("30") e o Carbon 3 recusa texto (TypeError).
            $prazo = (int) $transaction->pay_term_number;
            $due_date = $transaction->pay_term_type == 'days' ? $transaction_date->addDays($prazo) : $transaction_date->addMonths($prazo);
            // Vence no fim do dia: quem vence hoje ainda está no prazo, como já dizem o filtro (`overDue`) e o Financeiro.
            if ($due_date->lt(\Carbon::today())) {
                $payment_status = $payment_status == 'due' ? 'overdue' : 'partial-overdue';
            }
        }

        return $payment_status;
    }

    /**
     * Due date custom attribute
     */
    public function getDueDateAttribute()
    {
        $transaction_date = \Carbon::parse($this->transaction_date);
        if (! empty($this->pay_term_type) && ! empty($this->pay_term_number)) {
            // (int): o prazo chega do formulário como texto ("30") e o Carbon 3 recusa texto (TypeError).
            $prazo = (int) $this->pay_term_number;
            $due_date = $this->pay_term_type == 'days' ? $transaction_date->addDays($prazo) : $transaction_date->addMonths($prazo);
        } else {
            $due_date = $transaction_date->addDays(0);
        }

        return $due_date;
    }

    public static function getSellStatuses()
    {
        return ['final' => __('sale.final'), 'draft' => __('sale.draft'), 'quotation' => __('lang_v1.quotation'), 'proforma' => __('lang_v1.proforma')];
    }

    /**
     * Attributes to be logged for activity
     */
    public function getLogPropertiesAttribute()
    {
        $properties = [];

        if (in_array($this->type, ['sell_transfer'])) {
            $properties = ['status'];
        } elseif (in_array($this->type, ['sell'])) {
            $properties = ['type', 'status', 'sub_status', 'shipping_status', 'payment_status', 'final_total'];
        } elseif (in_array($this->type, ['purchase'])) {
            $properties = ['type', 'status', 'payment_status', 'final_total'];
        } elseif (in_array($this->type, ['expense'])) {
            $properties = ['payment_status'];
        } elseif (in_array($this->type, ['sell_return'])) {
            $properties = ['type', 'payment_status', 'final_total'];
        } elseif (in_array($this->type, ['purchase_return'])) {
            $properties = ['type', 'payment_status', 'final_total'];
        }

        return $properties;
    }

    /**
     * P-154 — venda marcada como bonificação (`sub_type`). Mercadoria dada ao cliente: sai com
     * NF-e de bonificação e baixa estoque, mas não é receita nem dívida.
     */
    public const SUB_TYPE_BONIFICACAO = 'bonificacao';

    /**
     * Venda comum (`sub_type` nulo) ou bonificação. Reparo e fatura de projeto continuam de
     * fora: o `sub_type` preenchido sempre separou o que não é venda da lista de Vendas.
     * Aceita qualquer builder (Eloquent ou `DB::table`); passe a coluna qualificada quando
     * houver join (`transactions.sub_type`, `t.sub_type`).
     */
    public static function filtrarVendaComumOuBonificacao($query, string $coluna = 'sub_type')
    {
        return $query->where(function ($q) use ($coluna) {
            $q->whereNull($coluna)->orWhere($coluna, self::SUB_TYPE_BONIFICACAO);
        });
    }

    public function scopeVendaComumOuBonificacao($query, string $coluna = 'sub_type')
    {
        return self::filtrarVendaComumOuBonificacao($query, $coluna);
    }

    /** Qualquer uma destas abre a lista de Vendas (`SellController::index`); sem nenhuma, nem a lista nem o relatório de atendentes mostram venda. */
    public const ABRE_A_LISTA = ['sell.view', 'sell.create', 'direct_sell.access', 'direct_sell.view', 'view_own_sell_only', 'view_commission_agent_sell', 'access_shipping', 'access_own_shipping', 'access_commission_agent_shipping', 'so.view_all', 'so.view_own'];

    /** Permissões que limitam a pessoa às vendas dela (criadas por ela / comissão dela). */
    private const VE_AS_QUE_CRIOU = ['view_own_sell_only', 'access_own_shipping'];

    private const VE_AS_DE_COMISSAO = ['view_commission_agent_sell', 'access_commission_agent_shipping'];

    /**
     * A lista de Vendas mostra a esta pessoa só as vendas dela? `direct_sell.view` vê tudo. Quem não
     * tem nenhuma das permissões de "só as próprias" (caixa de POS, por exemplo) não é limitado aqui:
     * quem decide é a permissão de cada rota.
     */
    public static function soVeAsPropriasVendas($user): bool
    {
        return $user !== null
            && ! $user->can('direct_sell.view')
            && $user->hasAnyPermission([...self::VE_AS_QUE_CRIOU, ...self::VE_AS_DE_COMISSAO]);
    }

    /**
     * UC-SIDX-13 — abrir a venda pelo número segue a regra da lista (`SellController::inertiaList`):
     * quem só vê as próprias recebe só as que criou ou em que é o comissionado. Rascunho e orçamento
     * seguem as listas deles (`getDraftDatables`: `draft.view_*`, `quotation.view_*` e locais).
     * NÃO filtra empresa: o `business_id` continua na consulta de quem chama (ADR 0093).
     */
    public function scopeQueAListaMostraPara($query, $user)
    {
        $query->tap(\App\Services\Acesso\LojasPermitidas::limite('transactions.location_id', $user));
        if (! self::soVeAsPropriasVendas($user)) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            if ($user->hasAnyPermission(self::VE_AS_QUE_CRIOU)) {
                $q->orWhereIn('transactions.created_by', \App\Services\Acesso\Alcance::equipe($user->id));
            }
            if ($user->hasAnyPermission(self::VE_AS_DE_COMISSAO)) {
                $q->orWhereIn('transactions.commission_agent', \App\Services\Acesso\Alcance::equipe($user->id));
            }
            foreach (['draft' => null, 'quotation' => 'quotation'] as $lista => $subStatus) {
                $todos = $user->can("{$lista}.view_all");
                if (! $todos && ! $user->can("{$lista}.view_own")) {
                    continue;
                }
                $q->orWhere(function ($r) use ($user, $todos, $subStatus) {
                    $r->where('transactions.status', 'draft');
                    if ($subStatus !== null) {
                        $r->where('transactions.sub_status', $subStatus);
                    }
                    if (! $todos) {
                        $r->where('transactions.created_by', $user->id);
                    }
                    $locais = $user->permitted_locations();
                    if ($locais !== 'all') {
                        $r->whereIn('transactions.location_id', $locais);
                    }
                });
            }
        });
    }

    /**
     * UC-SIDX-14 — imprimir, baixar o PDF e pegar o link público seguem a regra da lista, mais o que
     * as outras telas com botão de imprimir mostram à pessoa: no POS, o que ela mesma lançou
     * (`SellPosController::getRecentTransactions`, inclusive o comissionado que vendeu para outro);
     * no reparo, `repair.view` ou `repair.view_own` (`RepairController::index`).
     * NÃO filtra empresa: o `business_id` continua na consulta de quem chama (ADR 0093).
     */
    public function scopeQueImprimePara($query, $user)
    {
        if (! self::soVeAsPropriasVendas($user)) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where(fn ($lista) => $lista->queAListaMostraPara($user))
                ->orWhere('transactions.created_by', $user->id);

            if ($user->can('repair.view')) {
                $q->orWhere('transactions.sub_type', 'repair');
            } elseif ($user->can('repair.view_own')) {
                $q->orWhere(fn ($r) => $r->where('transactions.sub_type', 'repair')
                    ->where('transactions.res_waiter_id', $user->id));
            }
        });
    }

    /**
     * Tira a bonificação de onde a venda conta como receita ou dívida (faturamento, saldo em
     * aberto do cliente, relatórios de venda e lucro). Reparo e os outros tipos continuam.
     */
    public static function filtrarSemBonificacao($query, string $coluna = 'sub_type')
    {
        return $query->where(function ($q) use ($coluna) {
            $q->whereNull($coluna)->orWhere($coluna, '<>', self::SUB_TYPE_BONIFICACAO);
        });
    }

    /** O mesmo critério para `CASE WHEN` / `IF()` em SQL cru. */
    public static function sqlSemBonificacao(string $coluna = 'sub_type'): string
    {
        return "COALESCE({$coluna}, '') <> '".self::SUB_TYPE_BONIFICACAO."'";
    }

    public function scopeOverDue($query)
    {
        return $query->whereIn('transactions.payment_status', ['due', 'partial'])
                    ->whereNotNull('transactions.pay_term_number')
                    ->whereNotNull('transactions.pay_term_type')
                    ->whereRaw("IF(transactions.pay_term_type='days', DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY) < CURDATE(), DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH) < CURDATE())");
    }

    public static function sell_statuses()
    {
        return [
            'final' => __('sale.final'),
            'draft' => __('sale.draft'),
            'quotation' => __('lang_v1.quotation'),
            'proforma' => __('lang_v1.proforma'),
        ];
    }

    public static function sales_order_statuses($only_key_value = false)
    {
        if ($only_key_value) {
            return [
                'ordered' => __('lang_v1.ordered'),
                'partial' => __('lang_v1.partial'),
                'completed' => __('restaurant.completed'),
            ];
        }

        return [
            'ordered' => [
                'label' => __('lang_v1.ordered'),
                'class' => 'bg-info',
            ],
            'partial' => [
                'label' => __('lang_v1.partial'),
                'class' => 'bg-yellow',
            ],
            'completed' => [
                'label' => __('restaurant.completed'),
                'class' => 'bg-green',
            ],
        ];
    }

    public function salesOrders()
    {
        $sales_orders = null;
        if (! empty($this->sales_order_ids)) {
            $sales_orders = Transaction::where('business_id', $this->business_id)
                                ->where('type', 'sales_order')
                                ->whereIn('id', $this->sales_order_ids)
                                ->get();
        }

        return $sales_orders;
    }

   
}
