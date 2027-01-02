<?php

namespace App\Utils;

use App\AccountTransaction;
use App\Business;
use App\BusinessLocation;
use App\CashDenomination;
use App\Contact;
use App\Currency;
use App\Events\TransactionPaymentAdded;
use App\Events\TransactionPaymentDeleted;
use App\Events\TransactionPaymentUpdated;
use App\Exceptions\AdvanceBalanceNotAvailable;
use App\Exceptions\PurchaseSellMismatch;
use App\InvoiceScheme;
use App\Product;
use App\PurchaseLine;
use App\Restaurant\ResTable;
use App\TaxRate;
use App\Transaction;
use App\TransactionPayment;
use App\TransactionSellLine;
use App\TransactionSellLinesPurchaseLines;
use App\Transportadora;
use App\Unit;
use App\User;
use App\Variation;
use App\VariationLocationDetails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\CashRegister;


class TransactionUtil extends Util
{
    /**
     * Transporte gravado na venda (colunas da NF-e em `transactions`). Devolve só as chaves que
     * vierem no input. A transportadora só entra se for desta empresa (ADR 0093); de outra, ou
     * inexistente, vira null. Nada aqui é valor nem estoque: o frete segue em `shipping_charges`.
     *
     * @return array<string, mixed>
     */
    protected function transporteDaVenda(int $business_id, array $input): array
    {
        $out = [];
        if (array_key_exists('transportadora_id', $input)) {
            $id = (int) $input['transportadora_id'];
            $out['transportadora_id'] = $id > 0
                && Transportadora::where('business_id', $business_id)->whereKey($id)->exists() ? $id : null;
        }
        if (isset($input['mod_frete']) && in_array((int) $input['mod_frete'], [0, 1, 2, 3, 4, 9], true)) {
            $out['mod_frete'] = (int) $input['mod_frete'];
        }
        if (isset($input['placa'])) {
            $out['placa'] = mb_substr(strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $input['placa'])), 0, 9);
        }
        if (isset($input['uf'])) {
            $out['uf'] = mb_substr(strtoupper(trim((string) $input['uf'])), 0, 2);
        }
        if (isset($input['qtd_volumes'])) {
            $out['qtd_volumes'] = max(0, (int) $input['qtd_volumes']);
        }
        foreach (['numeracao_volumes', 'especie'] as $campo) {
            if (isset($input[$campo])) {
                $out[$campo] = mb_substr(trim((string) $input[$campo]), 0, 20);
            }
        }
        foreach (['peso_bruto', 'peso_liquido'] as $campo) {
            if (isset($input[$campo]) && is_numeric($input[$campo])) {
                $out[$campo] = round(min(max((float) $input[$campo], 0), 99999.999), 3);
            }
        }
        // Previsão de entrega (UC-V434): a coluna padrão `delivery_date`, a mesma que o app de
        // pedidos lê como prazo. Data inválida ou vazia grava null.
        if (array_key_exists('previsao_entrega', $input)) {
            $out['delivery_date'] = self::dataDaColeta((string) $input['previsao_entrega']);
        }
        // Entregador (UC-V435): a coluna padrão `delivery_person`, a mesma da tela de Remessas. Só
        // entra usuário desta empresa (ADR 0093); de outra, inexistente ou vazio, vira null. O
        // excluído conta: salvar um orçamento antigo não pode apagar quem fez a entrega.
        if (array_key_exists('entregador_id', $input)) {
            $id = (int) $input['entregador_id'];
            $out['delivery_person'] = $id > 0
                && User::withTrashed()->where('business_id', $business_id)->whereKey($id)->exists() ? $id : null;
        }
        // ANTT/RNTRC e marca dos volumes (UC-V434): são da NF-e; vazio grava null. Antes da
        // migration rodar, as chaves são ignoradas, como no complementar logo abaixo.
        static $temRntc = null;
        $temRntc ??= \Illuminate\Support\Facades\Schema::hasColumn('transactions', 'marca_volumes');
        if ($temRntc) {
            if (array_key_exists('rntc', $input)) {
                $out['rntc'] = mb_substr(trim((string) $input['rntc']), 0, 20) ?: null;
            }
            if (array_key_exists('marca_volumes', $input)) {
                $out['marca_volumes'] = mb_substr(trim((string) $input['marca_volumes']), 0, 60) ?: null;
            }
        }
        // Transporte complementar (UC-V430): não é da NF-e; vazio grava null. Antes da migration
        // rodar, as chaves são ignoradas em vez de derrubar a gravação da venda.
        static $temComplementar = null;
        $temComplementar ??= \Illuminate\Support\Facades\Schema::hasColumn('transactions', 'data_coleta');
        if (! $temComplementar) {
            return $out;
        }
        if (array_key_exists('renavam', $input)) {
            $out['renavam'] = substr((string) preg_replace('/\D/', '', (string) $input['renavam']), 0, 11) ?: null;
        }
        foreach (['modalidade_transporte', 'codigo_coleta'] as $campo) {
            if (array_key_exists($campo, $input)) {
                $out[$campo] = mb_substr(trim((string) $input[$campo]), 0, 30) ?: null;
            }
        }
        if (array_key_exists('uf_destino_transporte', $input)) {
            $uf = strtoupper(trim((string) $input['uf_destino_transporte']));
            $out['uf_destino_transporte'] = preg_match('/^[A-Z]{2}$/', $uf) ? $uf : null;
        }
        if (array_key_exists('data_coleta', $input)) {
            $out['data_coleta'] = self::dataDaColeta((string) $input['data_coleta']);
        }

        return $out;
    }

    /** `aaaa-mm-dd` ou `dd/mm/aaaa` válidos viram `aaaa-mm-dd`; o resto, null (UC-V430). */
    public static function dataDaColeta(string $texto): ?string
    {
        $texto = trim($texto);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m)) {
            [$a, $mes, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $texto, $m)) {
            [$d, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mes, $d, $a) ? sprintf('%04d-%02d-%02d', $a, $mes, $d) : null;
    }

    /**
     * Add Sell transaction
     *
     * @param  int  $business_id
     * @param  array  $input
     * @param  array<string, mixed>  $invoice_total  chaves `total_before_tax` e `tax` (o corpo lê as duas)
     * @param  int  $user_id
     * @return object
     */
    public function createSellTransaction($business_id, $input, $invoice_total, $user_id, $uf_data = true)
    {
        $sale_type = ! empty($input['type']) ? $input['type'] : 'sell';
        $invoice_scheme_id = ! empty($input['invoice_scheme_id']) ? $input['invoice_scheme_id'] : null;
        $invoice_no = ! empty($input['invoice_no']) ? $input['invoice_no'] : $this->getInvoiceNumber($business_id, $input['status'], $input['location_id'], $invoice_scheme_id, $sale_type);

        $final_total = $uf_data ? $this->num_uf($input['final_total']) : $input['final_total'];

        $pay_term_number = isset($input['pay_term_number']) ? $input['pay_term_number'] : null;
        $pay_term_type = isset($input['pay_term_type']) ? $input['pay_term_type'] : null;

        //if pay term empty set contact pay term
        if (empty($pay_term_number) || empty($pay_term_type)) {
            $contact = Contact::find($input['contact_id']);
            $pay_term_number = $contact->pay_term_number;
            $pay_term_type = $contact->pay_term_type;
        }
        $transaction = Transaction::create([
            'business_id' => $business_id,
            'location_id' => $input['location_id'],
            'type' => $sale_type,
            'status' => $input['status'],
            'sub_status' => ! empty($input['sub_status']) ? $input['sub_status'] : null,
            'contact_id' => $input['contact_id'],
            'customer_group_id' => ! empty($input['customer_group_id']) ? $input['customer_group_id'] : null,
            'invoice_no' => $invoice_no,
            'ref_no' => '',
            'source' => ! empty($input['source']) ? $input['source'] : null,
            'total_before_tax' => $invoice_total['total_before_tax'],
            'transaction_date' => $input['transaction_date'],
            'tax_id' => ! empty($input['tax_rate_id']) ? $input['tax_rate_id'] : null,
            'discount_type' => ! empty($input['discount_type']) ? $input['discount_type'] : null,
            'discount_amount' => $uf_data ? $this->num_uf($input['discount_amount']) : $input['discount_amount'],
            'tax_amount' => $invoice_total['tax'],
            'final_total' => $final_total,
            'additional_notes' => ! empty($input['sale_note']) ? $input['sale_note'] : null,
            'staff_note' => ! empty($input['staff_note']) ? $input['staff_note'] : null,
            'created_by' => $user_id,
            'document' => ! empty($input['document']) ? $input['document'] : null,
            'custom_field_1' => ! empty($input['custom_field_1']) ? $input['custom_field_1'] : null,
            'custom_field_2' => ! empty($input['custom_field_2']) ? $input['custom_field_2'] : null,
            'custom_field_3' => ! empty($input['custom_field_3']) ? $input['custom_field_3'] : null,
            'custom_field_4' => ! empty($input['custom_field_4']) ? $input['custom_field_4'] : null,
            'is_direct_sale' => ! empty($input['is_direct_sale']) ? $input['is_direct_sale'] : 0,
            'commission_agent' => $input['commission_agent'] ?? null,
            'is_quotation' => isset($input['is_quotation']) ? $input['is_quotation'] : 0,
            'shipping_details' => isset($input['shipping_details']) ? $input['shipping_details'] : null,
            'customer_secondary_address' => ! empty($input['customer_secondary_address']) ? $input['customer_secondary_address'] : null,
            'shipping_address' => isset($input['shipping_address']) ? $input['shipping_address'] : null,
            'shipping_status' => isset($input['shipping_status']) ? $input['shipping_status'] : null,
            'delivered_to' => isset($input['delivered_to']) ? $input['delivered_to'] : null,
            'delivery_person' => isset($input['delivery_person']) ? $input['delivery_person'] : null,
            'shipping_charges' => isset($input['shipping_charges']) ? $uf_data ? $this->num_uf($input['shipping_charges']) : $input['shipping_charges'] : 0,
            'shipping_custom_field_1' => ! empty($input['shipping_custom_field_1']) ? $input['shipping_custom_field_1'] : null,
            'shipping_custom_field_2' => ! empty($input['shipping_custom_field_2']) ? $input['shipping_custom_field_2'] : null,
            'shipping_custom_field_3' => ! empty($input['shipping_custom_field_3']) ? $input['shipping_custom_field_3'] : null,
            'shipping_custom_field_4' => ! empty($input['shipping_custom_field_4']) ? $input['shipping_custom_field_4'] : null,
            'shipping_custom_field_5' => ! empty($input['shipping_custom_field_5']) ? $input['shipping_custom_field_5'] : null,
            'exchange_rate' => ! empty($input['exchange_rate']) ?
                                $uf_data ? $this->num_uf($input['exchange_rate']) : $input['exchange_rate'] : 1,
            'selling_price_group_id' => isset($input['selling_price_group_id']) ? $input['selling_price_group_id'] : null,
            'pay_term_number' => $pay_term_number,
            'pay_term_type' => $pay_term_type,
            'is_suspend' => ! empty($input['is_suspend']) ? 1 : 0,
            'is_recurring' => ! empty($input['is_recurring']) ? $input['is_recurring'] : 0,
            'recur_interval' => ! empty($input['recur_interval']) ? $input['recur_interval'] : 1,
            'recur_interval_type' => ! empty($input['recur_interval_type']) ? $input['recur_interval_type'] : null,
            'subscription_repeat_on' => ! empty($input['subscription_repeat_on']) ? $input['subscription_repeat_on'] : null,
            'subscription_no' => ! empty($input['subscription_no']) ? $input['subscription_no'] : null,
            'recur_repetitions' => ! empty($input['recur_repetitions']) ? $input['recur_repetitions'] : 0,
            'order_addresses' => ! empty($input['order_addresses']) ? $input['order_addresses'] : null,
            'sub_type' => ! empty($input['sub_type']) ? $input['sub_type'] : null,
            'rp_earned' => $input['status'] == 'final' ? $this->calculateRewardPoints($business_id, $final_total, (int) ($input['contact_id'] ?? 0)) : 0,
            'rp_redeemed' => ! empty($input['rp_redeemed']) ? $input['rp_redeemed'] : 0,
            'rp_redeemed_amount' => ! empty($input['rp_redeemed_amount']) ? $input['rp_redeemed_amount'] : 0,
            'is_created_from_api' => ! empty($input['is_created_from_api']) ? 1 : 0,
            'types_of_service_id' => ! empty($input['types_of_service_id']) ? $input['types_of_service_id'] : null,
            // ADR 0251 — veículo na venda direta de oficina (nullable; só vem quando
            // OficinaAuto habilitado + vendedor selecionou/cadastrou veículo).
            'vehicle_id' => ! empty($input['vehicle_id']) ? $input['vehicle_id'] : null,
            // Transporte da NF-e (UC-V409): só as chaves que vierem. A Nova venda V3 manda; o Blade
            // e o Sells/Create não mandam, e as colunas ficam no default do banco.
            ...$this->transporteDaVenda((int) $business_id, $input),
            // Pedido de compra do cliente (UC-FNFE-144): só com a função do Fiscal ligada.
            ...\Modules\NfeBrasil\Services\Venda\PedidoDoCliente::paraGravar((int) $business_id, $input),
            'packing_charge' => ! empty($input['packing_charge']) ? $input['packing_charge'] : 0,
            'packing_charge_type' => ! empty($input['packing_charge_type']) ? $input['packing_charge_type'] : null,
            'service_custom_field_1' => ! empty($input['service_custom_field_1']) ? $input['service_custom_field_1'] : null,
            'service_custom_field_2' => ! empty($input['service_custom_field_2']) ? $input['service_custom_field_2'] : null,
            'service_custom_field_3' => ! empty($input['service_custom_field_3']) ? $input['service_custom_field_3'] : null,
            'service_custom_field_4' => ! empty($input['service_custom_field_4']) ? $input['service_custom_field_4'] : null,
            'service_custom_field_5' => ! empty($input['service_custom_field_5']) ? $input['service_custom_field_5'] : null,
            'service_custom_field_6' => ! empty($input['service_custom_field_6']) ? $input['service_custom_field_6'] : null,
            'round_off_amount' => ! empty($input['round_off_amount']) ? $input['round_off_amount'] : 0,
            'import_batch' => ! empty($input['import_batch']) ? $input['import_batch'] : null,
            'import_time' => ! empty($input['import_time']) ? $input['import_time'] : null,
            'res_table_id' => ! empty($input['res_table_id']) ? $input['res_table_id'] : null,
            'res_waiter_id' => ! empty($input['res_waiter_id']) ? $input['res_waiter_id'] : null,
            'sales_order_ids' => ! empty($input['sales_order_ids']) ? $input['sales_order_ids'] : null,
            'prefer_payment_method' => ! empty($input['prefer_payment_method']) ? $input['prefer_payment_method'] : null,
            'prefer_payment_account' => ! empty($input['prefer_payment_account']) ? $input['prefer_payment_account'] : null,
            'is_export' => ! empty($input['is_export']) ? 1 : 0,
            'export_custom_fields_info' => (! empty($input['is_export']) && ! empty($input['export_custom_fields_info'])) ? $input['export_custom_fields_info'] : null,
            'additional_expense_value_1' => isset($input['additional_expense_value_1']) ? $uf_data ? $this->num_uf($input['additional_expense_value_1']) : $input['additional_expense_value_1'] : 0,
            'additional_expense_value_2' => isset($input['additional_expense_value_2']) ? $uf_data ? $this->num_uf($input['additional_expense_value_2']) : $input['additional_expense_value_2'] : 0,
            'additional_expense_value_3' => isset($input['additional_expense_value_3']) ? $uf_data ? $this->num_uf($input['additional_expense_value_3']) : $input['additional_expense_value_3'] : 0,
            'additional_expense_value_4' => isset($input['additional_expense_value_4']) ? $uf_data ? $this->num_uf($input['additional_expense_value_4']) : $input['additional_expense_value_4'] : 0,
            'additional_expense_key_1' => ! empty($input['additional_expense_key_1']) ? $input['additional_expense_key_1'] : null,
            'additional_expense_key_2' => ! empty($input['additional_expense_key_2']) ? $input['additional_expense_key_2'] : null,
            'additional_expense_key_3' => ! empty($input['additional_expense_key_3']) ? $input['additional_expense_key_3'] : null,
            'additional_expense_key_4' => ! empty($input['additional_expense_key_4']) ? $input['additional_expense_key_4'] : null,
            'is_kitchen_order' => ! empty($input['is_kitchen_order']) ? 1 : 0,

        ]);
        app(\App\Services\Loja\FidelidadePorNivel::class)->guardar($transaction);

        return $transaction;
    }

    /**
     * Add Sell transaction
     *
     * @param  mixed  $transaction_id
     * @param  int  $business_id
     * @param  array  $input
     * @param  float  $invoice_total
     * @param  int  $user_id
     * @param  list<string>|null  $recebidas  chaves que o pedido trouxe: a coluna sem chave fica como está (UC-SEDIT-24).
     *                                        null = form Blade, em que ausente quer dizer desmarcado.
     * @return object
     */
    public function updateSellTransaction($transaction_id, $business_id, $input, $invoice_total, $user_id, $uf_data = true, $change_invoice_number = true, ?array $recebidas = null)
    {
        $transaction = $transaction_id;

        if (! is_object($transaction)) {
            $transaction = Transaction::where('id', $transaction_id)
                        ->where('business_id', $business_id)
                        ->firstOrFail();
        }

        //Update invoice number if changed from draft to finalize or vice-versa
        $invoice_no = $transaction->invoice_no;
        if ($transaction->status != $input['status'] && $change_invoice_number) {
            $invoice_scheme_id = ! empty($input['invoice_scheme_id']) ? $input['invoice_scheme_id'] : null;
            $invoice_no = $this->getInvoiceNumber($business_id, $input['status'], $transaction->location_id, $invoice_scheme_id);
        }
        $final_total = $uf_data ? $this->num_uf($input['final_total']) : $input['final_total'];

        $pay_term_number = isset($input['pay_term_number']) ? $input['pay_term_number'] : null;
        $pay_term_type = isset($input['pay_term_type']) ? $input['pay_term_type'] : null;
        // UC-SEDIT-52: o prazo é um par. Se a tela mandou só um dos dois, o outro é o já gravado, não o do cadastro do cliente.
        if ($recebidas !== null) {
            $pay_term_number = in_array('pay_term_number', $recebidas, true) ? $pay_term_number : $transaction->pay_term_number;
            $pay_term_type = in_array('pay_term_type', $recebidas, true) ? $pay_term_type : $transaction->pay_term_type;
        }

        //if pay term empty set contact pay term
        if (empty($pay_term_number) || empty($pay_term_type)) {
            $contact = Contact::find($input['contact_id']);
            $pay_term_number = $contact->pay_term_number;
            $pay_term_type = $contact->pay_term_type;
        }

        $update_date = [
            'status' => $input['status'],
            'invoice_no' => ! empty($input['invoice_no']) ? $input['invoice_no'] : $invoice_no,
            'contact_id' => $input['contact_id'],
            'customer_group_id' => $input['customer_group_id'],
            'total_before_tax' => $invoice_total['total_before_tax'],
            'tax_id' => $input['tax_rate_id'],
            'discount_type' => $input['discount_type'],
            'discount_amount' => $uf_data ? $this->num_uf($input['discount_amount']) : $input['discount_amount'],
            'tax_amount' => $invoice_total['tax'],
            'final_total' => $final_total,
            'document' => isset($input['document']) ? $input['document'] : $transaction->document,
            'source' => isset($input['source']) ? $input['source'] : $transaction->source,
            'additional_notes' => ! empty($input['sale_note']) ? $input['sale_note'] : null,
            'staff_note' => ! empty($input['staff_note']) ? $input['staff_note'] : null,
            'custom_field_1' => ! empty($input['custom_field_1']) ? $input['custom_field_1'] : null,
            'custom_field_2' => ! empty($input['custom_field_2']) ? $input['custom_field_2'] : null,
            'custom_field_3' => ! empty($input['custom_field_3']) ? $input['custom_field_3'] : null,
            'custom_field_4' => ! empty($input['custom_field_4']) ? $input['custom_field_4'] : null,
            'commission_agent' => $input['commission_agent'],
            'is_quotation' => isset($input['is_quotation']) ? $input['is_quotation'] : 0,
            'sub_status' => ! empty($input['sub_status']) ? $input['sub_status'] : null,
            'shipping_details' => isset($input['shipping_details']) ? $input['shipping_details'] : null,
            'shipping_charges' => isset($input['shipping_charges']) ? $uf_data ? $this->num_uf($input['shipping_charges']) : $input['shipping_charges'] : 0,
            'customer_secondary_address' => ! empty($input['customer_secondary_address']) ? $input['customer_secondary_address'] : null,
            'shipping_address' => isset($input['shipping_address']) ? $input['shipping_address'] : null,
            'shipping_status' => isset($input['shipping_status']) ? $input['shipping_status'] : null,
            'delivered_to' => isset($input['delivered_to']) ? $input['delivered_to'] : null,
            'delivery_person' => isset($input['delivery_person']) ? $input['delivery_person'] : null,
            'shipping_custom_field_1' => ! empty($input['shipping_custom_field_1']) ? $input['shipping_custom_field_1'] : null,
            'shipping_custom_field_2' => ! empty($input['shipping_custom_field_2']) ? $input['shipping_custom_field_2'] : null,
            'shipping_custom_field_3' => ! empty($input['shipping_custom_field_3']) ? $input['shipping_custom_field_3'] : null,
            'shipping_custom_field_4' => ! empty($input['shipping_custom_field_4']) ? $input['shipping_custom_field_4'] : null,
            'shipping_custom_field_5' => ! empty($input['shipping_custom_field_5']) ? $input['shipping_custom_field_5'] : null,
            'exchange_rate' => ! empty($input['exchange_rate']) ?
                                $uf_data ? $this->num_uf($input['exchange_rate']) : $input['exchange_rate'] : 1,
            'selling_price_group_id' => isset($input['selling_price_group_id']) ? $input['selling_price_group_id'] : null,
            'pay_term_number' => $pay_term_number,
            'pay_term_type' => $pay_term_type,
            'is_suspend' => ! empty($input['is_suspend']) ? 1 : 0,
            'is_recurring' => ! empty($input['is_recurring']) ? $input['is_recurring'] : 0,
            'recur_interval' => ! empty($input['recur_interval']) ? $input['recur_interval'] : 1,
            'recur_interval_type' => ! empty($input['recur_interval_type']) ? $input['recur_interval_type'] : null,
            'subscription_repeat_on' => ! empty($input['subscription_repeat_on']) ? $input['subscription_repeat_on'] : null,
            'recur_repetitions' => ! empty($input['recur_repetitions']) ? $input['recur_repetitions'] : 0,
            'order_addresses' => ! empty($input['order_addresses']) ? $input['order_addresses'] : null,
            'rp_earned' => $input['status'] == 'final' ? $this->calculateRewardPoints($business_id, $final_total, (int) ($input['contact_id'] ?? 0), $transaction) : 0,
            'rp_redeemed' => ! empty($input['rp_redeemed']) ? $input['rp_redeemed'] : 0,
            'rp_redeemed_amount' => ! empty($input['rp_redeemed_amount']) ? $input['rp_redeemed_amount'] : 0,
            'types_of_service_id' => ! empty($input['types_of_service_id']) ? $input['types_of_service_id'] : null,
            // ADR 0251 — veículo na venda direta de oficina (nullable; só vem quando
            // OficinaAuto habilitado + vendedor selecionou/cadastrou veículo).
            'vehicle_id' => ! empty($input['vehicle_id']) ? $input['vehicle_id'] : null,
            // Transporte da NF-e na edição (UC-V429): as mesmas chaves da criação, só as que vierem.
            // A Nova venda V3 manda ao salvar o orçamento reaberto; o Blade, o Sells/Edit, a API e o
            // WooCommerce não mandam, e a venda deles fica com o transporte que já tinha.
            ...$this->transporteDaVenda((int) $business_id, $input),
            // Pedido de compra do cliente (UC-FNFE-144): só com a função do Fiscal ligada.
            ...\Modules\NfeBrasil\Services\Venda\PedidoDoCliente::paraGravar((int) $business_id, $input),
            'packing_charge' => ! empty($input['packing_charge']) ? $input['packing_charge'] : 0,
            'packing_charge_type' => ! empty($input['packing_charge_type']) ? $input['packing_charge_type'] : null,
            'service_custom_field_1' => ! empty($input['service_custom_field_1']) ? $input['service_custom_field_1'] : null,
            'service_custom_field_2' => ! empty($input['service_custom_field_2']) ? $input['service_custom_field_2'] : null,
            'service_custom_field_3' => ! empty($input['service_custom_field_3']) ? $input['service_custom_field_3'] : null,
            'service_custom_field_4' => ! empty($input['service_custom_field_4']) ? $input['service_custom_field_4'] : null,
            'service_custom_field_5' => ! empty($input['service_custom_field_5']) ? $input['service_custom_field_5'] : null,
            'service_custom_field_6' => ! empty($input['service_custom_field_6']) ? $input['service_custom_field_6'] : null,
            'round_off_amount' => ! empty($input['round_off_amount']) ? $input['round_off_amount'] : 0,
            'res_table_id' => ! empty($input['res_table_id']) ? $input['res_table_id'] : null,
            'res_waiter_id' => ! empty($input['res_waiter_id']) ? $input['res_waiter_id'] : null,
            'sales_order_ids' => ! empty($input['sales_order_ids']) ? $input['sales_order_ids'] : null,
            'prefer_payment_method' => ! empty($input['prefer_payment_method']) ? $input['prefer_payment_method'] : null,
            'prefer_payment_account' => ! empty($input['prefer_payment_account']) ? $input['prefer_payment_account'] : null,
            'is_export' => ! empty($input['is_export']) ? 1 : 0,
            'export_custom_fields_info' => (! empty($input['is_export']) && ! empty($input['export_custom_fields_info'])) ? $input['export_custom_fields_info'] : null,
            'additional_expense_value_1' => isset($input['additional_expense_value_1']) ? $uf_data ? $this->num_uf($input['additional_expense_value_1']) : $input['additional_expense_value_1'] : 0,
            'additional_expense_value_2' => isset($input['additional_expense_value_2']) ? $uf_data ? $this->num_uf($input['additional_expense_value_2']) : $input['additional_expense_value_2'] : 0,
            'additional_expense_value_3' => isset($input['additional_expense_value_3']) ? $uf_data ? $this->num_uf($input['additional_expense_value_3']) : $input['additional_expense_value_3'] : 0,
            'additional_expense_value_4' => isset($input['additional_expense_value_4']) ? $uf_data ? $this->num_uf($input['additional_expense_value_4']) : $input['additional_expense_value_4'] : 0,
            'additional_expense_key_1' => ! empty($input['additional_expense_key_1']) ? $input['additional_expense_key_1'] : null,
            'additional_expense_key_2' => ! empty($input['additional_expense_key_2']) ? $input['additional_expense_key_2'] : null,
            'additional_expense_key_3' => ! empty($input['additional_expense_key_3']) ? $input['additional_expense_key_3'] : null,
            'additional_expense_key_4' => ! empty($input['additional_expense_key_4']) ? $input['additional_expense_key_4'] : null,
            'is_kitchen_order' => ! empty($input['is_kitchen_order']) ? 1 : 0,
        ];

        if (! empty($input['transaction_date'])) {
            $update_date['transaction_date'] = $input['transaction_date'];
        }
        if ($recebidas !== null) {
            $update_date = \App\Services\Sells\CamposNaoEnviados::daVenda($update_date, $recebidas);
        }

        $transaction->fill($update_date);
        $transaction->update();
        app(\App\Services\Loja\FidelidadePorNivel::class)->guardar($transaction);

        return $transaction;
    }

    /**
     * Add/Edit transaction sell lines
     *
     * @param object/int $transaction
     * @param  array  $products
     * @param  int    $location_id
     * @param  bool  $return_deleted = false
     * @param  array  $extra_line_parameters = []
     *   Example: ['database_trasnaction_linekey' => 'products_line_key'];
     * @return boolean/object
     *
     * @param  bool  $manter_ausentes  UC-SEDIT-24: no item que já existe, o que o pedido não traz fica como está
     */
    public function createOrUpdateSellLines($transaction, $products, $location_id, $return_deleted = false, $status_before = null, $extra_line_parameters = [], $uf_data = true, bool $manter_ausentes = false)
    {
        $lines_formatted = [];
        $modifiers_array = [];
        $edit_ids = [0];
        $modifiers_formatted = [];
        $combo_lines = [];
        $products_modified_combo = [];
        $adicionais_antes = []; // id da linha do adicional => quantidade antes desta edição
        //Tier 0 (ADR 0093): linha de pedido e linha editada só valem se forem desta empresa
        $business_id = is_object($transaction) ? $transaction->business_id : Transaction::where('id', $transaction)->value('business_id');
        // US-ESTOQUE-018: os itens como estavam, para ligar e soltar só o número de série que mudou.
        $series = app(\App\Services\Suprimentos\SeriesDaVenda::class);
        $itens_antes = $series->itens((int) (is_object($transaction) ? $transaction->id : $transaction));
        // US-ESTOQUE-020: do local que não vende, a venda antiga pode diminuir, não levar mais.
        $fora_da_venda = app(\App\Services\Suprimentos\LocalForaDaVenda::class);
        $quantidades_antes = $fora_da_venda->itensAntes((int) $business_id, (int) (is_object($transaction) ? $transaction->id : $transaction), (int) $location_id);
        // US-ESTOQUE-093: quanto já havia de cada produto, para a venda antiga abrir e salvar como estava.
        $caixa_fechada = app(\App\Services\Suprimentos\CaixaFechada::class);
        $caixas_antes = $caixa_fechada->quantidades((int) $business_id, (int) (is_object($transaction) ? $transaction->id : $transaction));
        foreach ($products as $product) {
            $multiplier = 1;
            if (isset($product['sub_unit_id']) && $product['sub_unit_id'] == $product['product_unit_id']) {
                unset($product['sub_unit_id']);
            }

            if (! empty($product['sub_unit_id']) && ! empty($product['base_unit_multiplier'])) {
                $multiplier = $product['base_unit_multiplier'];
            }

            //Check if transaction_sell_lines_id is set, used when editing.
            if (! empty($product['transaction_sell_lines_id'])) {
                $edit_id_temp = $this->editSellLine($product, $location_id, $status_before, $multiplier, $uf_data, $business_id, $manter_ausentes);
                $edit_ids = array_merge($edit_ids, $edit_id_temp);

                //update or create modifiers for existing sell lines
                if ($this->isModuleEnabled('modifiers')) {
                    if (! empty($product['modifier'])) {
                        foreach ($product['modifier'] as $key => $value) {
                            if (! empty($product['modifier_sell_line_id'][$key])) {
                                $edit_modifier = $this->sellLineDoNegocio($product['modifier_sell_line_id'][$key], $business_id);
                                // UC-MODIF-10: o insumo do adicional que fica também fica; a diferença sai em baixarInsumosDosAdicionais.
                                $adicionais_antes[$edit_modifier->id] ??= (float) $edit_modifier->quantity;
                                $edit_ids = array_merge($edit_ids, $this->insumosDoAdicional($edit_modifier)->pluck('id')->all());
                                $edit_modifier->quantity = isset($product['modifier_quantity'][$key]) ? $product['modifier_quantity'][$key] : 1;
                                $modifiers_formatted[] = $edit_modifier;
                                //Dont delete modifier sell line if exists
                                $edit_ids[] = $product['modifier_sell_line_id'][$key];
                            } else {
                                if (! empty($product['modifier_price'][$key])) {
                                    $this_price = $uf_data ? $this->num_uf($product['modifier_price'][$key]) : $product['modifier_price'][$key];
                                    $modifier_quantity = isset($product['modifier_quantity'][$key]) ? $product['modifier_quantity'][$key] : 1;
                                    $modifiers_formatted[] = new TransactionSellLine([
                                        'product_id' => $product['modifier_set_id'][$key],
                                        'variation_id' => $value,
                                        'quantity' => $modifier_quantity,
                                        'unit_price_before_discount' => $this_price,
                                        'unit_price' => $this_price,
                                        'unit_price_inc_tax' => $this_price,
                                        'parent_sell_line_id' => $product['transaction_sell_lines_id'],
                                        'children_type' => 'modifier',
                                    ]);
                                }
                            }
                        }
                    }
                }
            } else {
                $product = \App\Services\Suprimentos\SeriesDaVenda::textoDoItem($product);
                $products_modified_combo[] = $product;

                //calculate unit price and unit price before discount
                $uf_unit_price = $uf_data ? $this->num_uf($product['unit_price']) : $product['unit_price'];
                $unit_price_before_discount = $uf_unit_price / $multiplier;
                $unit_price = $unit_price_before_discount;
                if (! empty($product['line_discount_type']) && $product['line_discount_amount']) {
                    $discount_amount = $uf_data ? $this->num_uf($product['line_discount_amount']) : $product['line_discount_amount'];
                    if ($product['line_discount_type'] == 'fixed') {

                        //Note: Consider multiplier for fixed discount amount
                        $unit_price = $unit_price_before_discount - ($discount_amount / $multiplier);
                    } elseif ($product['line_discount_type'] == 'percentage') {
                        $unit_price = ((100 - $discount_amount) * $unit_price_before_discount) / 100;
                    }
                }
                $uf_quantity = $uf_data ? $this->num_uf($product['quantity']) : $product['quantity'];
                $uf_item_tax = $uf_data ? $this->num_uf($product['item_tax']) : $product['item_tax'];
                $uf_unit_price_inc_tax = $uf_data ? $this->num_uf($product['unit_price_inc_tax']) : $product['unit_price_inc_tax'];

                $line_discount_amount = 0;
                if (! empty($product['line_discount_amount'])) {
                    $line_discount_amount = $uf_data ? $this->num_uf($product['line_discount_amount']) : $product['line_discount_amount'];

                    if ($product['line_discount_type'] == 'fixed') {
                        $line_discount_amount = $line_discount_amount / $multiplier;
                    }
                }

                $line = [
                    'product_id' => $product['product_id'],
                    'variation_id' => $product['variation_id'],
                    'quantity' => $uf_quantity * $multiplier,
                    'unit_price_before_discount' => $unit_price_before_discount,
                    'unit_price' => $unit_price,
                    'line_discount_type' => ! empty($product['line_discount_type']) ? $product['line_discount_type'] : null,
                    'line_discount_amount' => $line_discount_amount,
                    'item_tax' => $uf_item_tax / $multiplier,
                    'tax_id' => $product['tax_id'],
                    'unit_price_inc_tax' => $uf_unit_price_inc_tax / $multiplier,
                    'sell_line_note' => ! empty($product['sell_line_note']) ? $product['sell_line_note'] : '',
                    'sub_unit_id' => ! empty($product['sub_unit_id']) ? $product['sub_unit_id'] : null,
                    'discount_id' => ! empty($product['discount_id']) ? $product['discount_id'] : null,
                    'res_service_staff_id' => ! empty($product['res_service_staff_id']) ? $product['res_service_staff_id'] : null,
                    'res_line_order_status' => ! empty($product['res_service_staff_id']) ? 'received' : null,
                    'so_line_id' => ! empty($product['so_line_id']) ? $this->salesOrderLineIdDoNegocio($product['so_line_id'], $business_id) : null,
                    'secondary_unit_quantity' => ! empty($product['secondary_unit_quantity']) ? $this->num_uf($product['secondary_unit_quantity']) : 0,
                ];

                foreach ($extra_line_parameters as $key => $value) {
                    $line[$key] = isset($product[$value]) ? $product[$value] : '';
                }

                if (! empty($product['lot_no_line_id'])) {
                    $line['lot_no_line_id'] = $product['lot_no_line_id'];
                }

                //Check if restaurant module is enabled then add more data related to that.
                if ($this->isModuleEnabled('modifiers')) {
                    $sell_line_modifiers = [];

                    if (! empty($product['modifier'])) {
                        foreach ($product['modifier'] as $key => $value) {
                            if (! empty($product['modifier_price'][$key])) {
                                $this_price = $uf_data ? $this->num_uf($product['modifier_price'][$key]) : $product['modifier_price'][$key];
                                $modifier_quantity = isset($product['modifier_quantity'][$key]) ? $product['modifier_quantity'][$key] : 1;
                                $sell_line_modifiers[] = [
                                    'product_id' => $product['modifier_set_id'][$key],
                                    'variation_id' => $value,
                                    'quantity' => $modifier_quantity,
                                    'unit_price_before_discount' => $this_price,
                                    'unit_price' => $this_price,
                                    'unit_price_inc_tax' => $this_price,
                                    'children_type' => 'modifier',
                                ];
                            }
                        }
                    }
                    $modifiers_array[] = $sell_line_modifiers;
                }

                $lines_formatted[] = new TransactionSellLine($line);

                $sell_line_warranties[] = ! empty($product['warranty_id']) ? $product['warranty_id'] : 0;

                //Update purchase order line quantity received
                $this->updateSalesOrderLine($line['so_line_id'], $line['quantity'], 0);
            }
        }

        if (! is_object($transaction)) {
            $transaction = Transaction::findOrFail($transaction);
        }

        //Delete the products removed and increment product stock.
        $deleted_lines = [];
        if (! empty($edit_ids)) {
            $deleted_lines = TransactionSellLine::where('transaction_id', $transaction->id)
                    ->whereNotIn('id', $edit_ids)
                    ->select('id')->get()->toArray();
            $combo_delete_lines = TransactionSellLine::whereIn('parent_sell_line_id', $deleted_lines)->where('children_type', 'combo')->select('id')->get()->toArray();
            $deleted_lines = array_merge($deleted_lines, $combo_delete_lines);

            // UC-VEXC-05: só venda que já tinha baixado estoque devolve; pedido de venda nunca baixou.
            $adjust_qty = $status_before == 'draft' || $transaction->getRawOriginal('type') === 'sales_order' ? false : true;

            $this->deleteSellLines($deleted_lines, $location_id, $adjust_qty);
        }

        $combo_lines = [];

        if (! empty($lines_formatted)) {
            $transaction->sell_lines()->saveMany($lines_formatted);

            //Add corresponding modifier sell lines if exists
            if ($this->isModuleEnabled('modifiers')) {
                foreach ($lines_formatted as $key => $value) {
                    if (! empty($modifiers_array[$key])) {
                        foreach ($modifiers_array[$key] as $modifier) {
                            $modifier['parent_sell_line_id'] = $value->id;
                            $modifiers_formatted[] = new TransactionSellLine($modifier);
                        }
                    }
                }
            }

            //Combo product lines.
            //$products_value = array_values($products);
            foreach ($lines_formatted as $key => $value) {
                if (! empty($products_modified_combo[$key]['product_type']) && $products_modified_combo[$key]['product_type'] == 'combo') {
                    $combo_lines = array_merge($combo_lines, $this->__makeLinesForComboProduct($products_modified_combo[$key]['combo'], $value));
                }

                //Save sell line warranty if set
                if (! empty($sell_line_warranties[$key])) {
                    $value->warranties()->sync([$sell_line_warranties[$key]]);
                }
            }
        }

        if (! empty($combo_lines)) {
            $transaction->sell_lines()->saveMany($combo_lines);
        }

        if (! empty($modifiers_formatted)) {
            $transaction->sell_lines()->saveMany($modifiers_formatted);
            $this->baixarInsumosDosAdicionais($transaction, $modifiers_formatted, $adicionais_antes, $products, $location_id, $status_before);
        }

        $fora_da_venda->naoAumentou((int) $transaction->id, $quantidades_antes);
        $caixa_fechada->conferir($transaction, $transaction->status === 'final' && $status_before !== 'final' ? [] : $caixas_antes);
        $series->acertar((int) $transaction->id, $itens_antes, $status_before === 'final');

        if ($return_deleted) {
            return $deleted_lines;
        }

        return true;
    }

    /**
     * Linhas de insumo já gravadas para um adicional. O filtro pela venda importa: a cópia feita antes do
     * UC-MODIF-15 guarda o `parent_sell_line_id` da venda original.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, TransactionSellLine>
     */
    private function insumosDoAdicional(TransactionSellLine $adicional)
    {
        return TransactionSellLine::where('transaction_id', $adicional->transaction_id)
            ->where('parent_sell_line_id', $adicional->id)
            ->where('children_type', 'combo')
            ->get();
    }

    /**
     * UC-MODIF-08 a UC-MODIF-12: baixa o insumo ligado a cada adicional da venda (`variations.combo_variations` da
     * opção, o mesmo formato do kit). O insumo vira linha filha do adicional, com `children_type = combo` e preço
     * zero: lote, cancelamento, exclusão e devolução tratam essa linha como a peça de um kit, e o total não muda.
     *
     * A quantidade é a do adicional × a do insumo por adicional, a mesma quantidade que o total cobra
     * (ProductUtil::calculateInvoiceTotal). Sem insumo ligado, não grava nem baixa nada.
     *
     * Na edição o saldo recebe só a diferença, pela proporção com que a venda foi feita: mudar o cadastro depois não
     * mexe na venda antiga. O adicional tirado da venda já foi apagado com o insumo e devolvido em deleteSellLines.
     *
     * @param  Transaction  $transaction
     * @param  array<int, TransactionSellLine>  $adicionais  linhas de adicional já salvas
     * @param  array<int, float>  $antes  quantidade anterior dos adicionais que já existiam
     * @param  array<int, mixed>  $products  itens do pedido, para travar o saldo na mesma ordem da venda
     * @param  int  $location_id
     * @param  string|null  $status_before
     */
    private function baixarInsumosDosAdicionais($transaction, array $adicionais, array $antes, $products, $location_id, $status_before): void
    {
        if ($transaction->getRawOriginal('type') !== 'sell') {
            return;
        }

        $adicionais = collect($adicionais)->keyBy('id');
        $das_opcoes = $this->insumosDasOpcoes((int) $transaction->business_id, $adicionais->pluck('variation_id')->all());

        $baixou_antes = $status_before !== null && $status_before !== 'draft';
        $movimentos = [];
        foreach ($adicionais as $adicional) {
            $existia = array_key_exists($adicional->id, $antes);
            $por_adicional = $das_opcoes[(int) $adicional->variation_id] ?? [];

            $linhas = $existia ? $this->insumosDoAdicional($adicional) : collect();
            foreach ($linhas as $linha) {
                $qtd_antes = (float) $linha->quantity;
                $do_cadastro = $por_adicional[$linha->variation_id]['quantidade'] ?? null;
                // O cadastro só vale se for o da venda; senão, a proporção gravada nela.
                $mesmo_cadastro = $do_cadastro !== null && round($do_cadastro * $antes[$adicional->id], 4) === round($qtd_antes, 4);
                $por_unidade = $mesmo_cadastro ? $do_cadastro : ($antes[$adicional->id] > 0 ? $qtd_antes / $antes[$adicional->id] : 0);
                $linha->quantity = round($por_unidade * $adicional->quantity, 4);
                $linha->save();
                $movimentos[] = [$linha, $qtd_antes];
            }

            // Venda que já tinha saído sem o insumo (ligado depois) continua sem ele.
            if ($linhas->isNotEmpty() || ($existia && $baixou_antes)) {
                continue;
            }
            foreach ($por_adicional as $variation_id => $insumo) {
                $linha = $this->novaLinhaDeInsumo($adicional, $variation_id, $insumo);
                $transaction->sell_lines()->save($linha);
                $movimentos[] = [$linha, 0.0];
            }
        }

        $baixa_agora = $transaction->status === 'final';
        if ($movimentos === [] || (! $baixa_agora && ! $baixou_antes)) {
            return;
        }

        $productUtil = new ProductUtil();
        // Trava tudo de uma vez, com os produtos da venda, na mesma ordem que a venda trava depois (UC-VLOJ-25).
        $productUtil->travarSaldos(array_merge($productUtil->variacoesDoPedido($products), array_map(fn ($m) => (int) $m[0]->variation_id, $movimentos)), [$location_id]);
        foreach ($movimentos as [$linha, $qtd_antes]) {
            $sai = $baixa_agora ? (float) $linha->quantity : 0.0;
            $ja_saiu = $baixou_antes ? $qtd_antes : 0.0;
            if ($sai !== $ja_saiu) {
                $productUtil->decreaseProductQuantity($linha->product_id, $linha->variation_id, $location_id, $sai, $ja_saiu);
            }
        }
    }

    /**
     * Quanto cada opção de adicional baixa de cada insumo, na unidade do estoque, pelo cadastro de agora. `quantidade`
     * é nula quando a unidade do cadastro não existe mais, ou deixou de converter para a do produto: sem o fator, 30 g
     * sairiam como 30 kg.
     *
     * @param  array<int, mixed>  $opcoes  ids das variações dos adicionais
     * @return array<int, array<int, array{product_id: int, nome: string, quantidade: float|null}>> opção => insumo
     */
    private function insumosDasOpcoes(int $business_id, array $opcoes): array
    {
        $ligados = Variation::whereIn('id', $opcoes)->get()
            ->mapWithKeys(fn (Variation $v) => [$v->id => is_array($v->combo_variations) ? $v->combo_variations : []]);
        // Tier 0 (ADR 0093): só insumo desta empresa.
        $insumos = Variation::whereIn('id', $ligados->flatten(1)->pluck('variation_id')->filter()->unique()->all())
            ->whereHas('product', fn ($q) => $q->where('business_id', $business_id))
            ->with('product')->get()->keyBy('id');

        $saida = [];
        foreach ($ligados as $opcao => $itens) {
            foreach ($itens as $item) {
                $insumo = $insumos->get($item['variation_id'] ?? 0);
                if ($insumo === null) {
                    continue;
                }
                $produto = $insumo->product;
                $fator = $this->fatorDoInsumo($business_id, $produto->unit_id, $item['unit_id'] ?? null);
                $saida[(int) $opcao][(int) $insumo->id] = ['product_id' => (int) $insumo->product_id, 'nome' => (string) $produto->name,
                    'quantidade' => $fator === null ? null : (float) $item['quantity'] * $fator];
            }
        }

        return $saida;
    }

    /** Quantas unidades do produto cabem em uma unidade do insumo; nulo se ela não existe ou não converte. */
    private function fatorDoInsumo(int $business_id, mixed $unidade_do_produto, mixed $unidade): ?float
    {
        if (empty($unidade) || empty($unidade_do_produto) || (int) $unidade === (int) $unidade_do_produto) {
            return 1.0;
        }
        $fator = Unit::where('business_id', $business_id)->where('id', $unidade)->where('base_unit_id', $unidade_do_produto)->value('base_unit_multiplier');

        return $fator === null ? null : (float) $fator;
    }

    /**
     * Linha do insumo, filha do adicional e com preço zero. Recusa quando não dá para saber quanto baixar.
     *
     * @param  array{product_id: int, nome: string, quantidade: float|null}  $insumo
     */
    private function novaLinhaDeInsumo(TransactionSellLine $adicional, int $variation_id, array $insumo): TransactionSellLine
    {
        return new TransactionSellLine([
            'product_id' => $insumo['product_id'],
            'variation_id' => $variation_id,
            'quantity' => $this->quantidadeDoInsumo($adicional, $insumo),
            'unit_price_before_discount' => 0,
            'unit_price' => 0,
            'line_discount_amount' => 0,
            'item_tax' => 0,
            'unit_price_inc_tax' => 0,
            'parent_sell_line_id' => $adicional->id,
            'children_type' => 'combo',
        ]);
    }

    /** @param  array{product_id: int, nome: string, quantidade: float|null}  $insumo */
    private function quantidadeDoInsumo(TransactionSellLine $adicional, array $insumo): float
    {
        if ($insumo['quantidade'] === null) {
            throw new PurchaseSellMismatch("A unidade do insumo {$insumo['nome']}, usado em um adicional desta venda, não existe mais ou não converte para a unidade do produto. Escolha a unidade de novo em Modificadores.");
        }

        return round($insumo['quantidade'] * (float) $adicional->quantity, 4);
    }

    /**
     * UC-MODIF-17: refaz as linhas de insumo do rascunho pelo cadastro de agora. Só para venda que ainda não baixou
     * estoque: aqui o saldo não muda, quem baixa é a conversão, logo depois. Ver InsumoDoRascunhoObserver.
     */
    public function insumosPeloCadastroAtual(Transaction $rascunho): void
    {
        $adicionais = TransactionSellLine::where('transaction_id', $rascunho->id)->where('children_type', 'modifier')->get();
        $das_opcoes = $this->insumosDasOpcoes((int) $rascunho->business_id, $adicionais->pluck('variation_id')->all());
        foreach ($adicionais as $adicional) {
            $agora = $das_opcoes[(int) $adicional->variation_id] ?? [];
            foreach ($this->insumosDoAdicional($adicional) as $linha) {
                $insumo = $agora[(int) $linha->variation_id] ?? null;
                if ($insumo === null) {
                    $linha->delete();

                    continue;
                }
                $linha->quantity = $this->quantidadeDoInsumo($adicional, $insumo);
                $linha->save();
                unset($agora[(int) $linha->variation_id]);
            }
            foreach ($agora as $variation_id => $insumo) {
                $rascunho->sell_lines()->save($this->novaLinhaDeInsumo($adicional, $variation_id, $insumo));
            }
        }
    }

    /**
     * Variações dos insumos que os adicionais de um pedido podem baixar: os do cadastro e, na edição, os já gravados
     * na venda. Para conferir a peça guardada para cliente (UC-MODIF-16).
     *
     * @param  mixed  $products  linhas do pedido
     * @return list<int>
     */
    public function insumosDoPedido(int $business_id, mixed $products, ?int $venda = null): array
    {
        $opcoes = [];
        foreach (is_array($products) ? $products : [] as $product) {
            if (is_array($product) && is_array($product['modifier'] ?? null)) {
                $opcoes = array_merge($opcoes, array_values(array_filter($product['modifier'])));
            }
        }
        $ids = [];
        foreach ($opcoes === [] ? [] : $this->insumosDasOpcoes($business_id, $opcoes) as $insumos) {
            $ids = array_merge($ids, array_keys($insumos));
        }
        if ($venda !== null) {
            $gravados = DB::table('transaction_sell_lines as insumo')
                ->join('transaction_sell_lines as adicional', 'adicional.id', '=', 'insumo.parent_sell_line_id')
                ->join('transactions as t', 't.id', '=', 'insumo.transaction_id')
                ->where('t.business_id', $business_id)->where('insumo.transaction_id', $venda)
                ->where('insumo.children_type', 'combo')->where('adicional.children_type', 'modifier')
                ->pluck('insumo.variation_id')->all();
            $ids = array_merge($ids, $gravados);
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Linha de venda pelo id, só se a venda dela for da empresa informada.
     * O id vem do formulário; sem esta conferência, um id de outra empresa editava a linha dela.
     */
    private function sellLineDoNegocio($sell_line_id, $business_id)
    {
        return TransactionSellLine::where('id', $sell_line_id)
            ->whereIn('transaction_id', DB::table('transactions')->select('id')->where('business_id', $business_id))
            ->firstOrFail();
    }

    /**
     * Id da linha de pedido de venda, só se o pedido for da empresa informada; senão null.
     * Sem esta conferência, faturar com o id de outra empresa mudava a quantidade faturada do pedido dela.
     */
    private function salesOrderLineIdDoNegocio($so_line_id, $business_id)
    {
        return TransactionSellLine::where('id', $so_line_id)
            ->whereIn('transaction_id', DB::table('transactions')->select('id')->where('business_id', $business_id)->where('type', 'sales_order'))
            ->value('id');
    }

    private function updateSalesOrderLine($so_line_id, $new_qty, $old_qty = 0)
    {
        $diff = $new_qty - $old_qty;
        if (! empty($so_line_id) && ! empty($diff)) {
            if ($diff > 0) {
                $this->exigirQueFalteNoPedido((int) $so_line_id, (float) $diff, (float) $old_qty);
            }
            // US-ESTOQUE-092: soma no banco. Ler e gravar perdia a parte de duas notas feitas ao mesmo tempo.
            TransactionSellLine::whereKey($so_line_id)->increment('so_quantity_invoiced', $diff);
        }
    }

    /**
     * US-ESTOQUE-092: com a regra `pedido_a_entregar` ligada na empresa, a venda não leva mais do que falta no pedido (sem ela,
     * como sempre: há quem entregue um pouco a mais, por peso). A linha do pedido fica travada até a venda gravar, então a
     * segunda nota lê o que a primeira deixou.
     */
    private function exigirQueFalteNoPedido(int $so_line_id, float $a_mais, float $ja_nesta_venda): void
    {
        $item = TransactionSellLine::whereKey($so_line_id)->lockForUpdate()->first(['id', 'transaction_id', 'product_id', 'variation_id', 'quantity', 'so_quantity_invoiced']);
        $empresa = $item === null ? 0 : (int) DB::table('transactions')->where('id', $item->transaction_id)->value('business_id');
        if ($item === null || ! app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada($empresa, \App\Services\Suprimentos\PedidoAEntregar::REGRA)) {
            return;
        }
        $falta = max(0.0, round((float) $item->quantity - (float) $item->so_quantity_invoiced, 4));
        if ($a_mais <= $falta + 0.00005) {
            return;
        }
        $br = fn (float $n) => \App\Services\Suprimentos\Painel\Listas::br($n);
        $cabe = $falta + $ja_nesta_venda;
        $pedido = (string) DB::table('transactions')->where('id', $item->transaction_id)->value('invoice_no');
        throw new PurchaseSellMismatch(DB::table('products')->where('id', $item->product_id)->value('name').": no pedido {$pedido} "
            .($falta > 0 ? 'só falta entregar '.$br($falta) : 'não falta entregar mais nada').", e esta venda leva {$br($ja_nesta_venda + $a_mais)}. "
            .($cabe > 0 ? "Use até {$br($cabe)}." : 'Tire o item desta venda.'), (int) $item->variation_id, 'Passa do que falta entregar no pedido.');
    }

    /**
     * US-ESTOQUE-092: a venda cancelada devolve ao pedido o que tinha faturado dele. A ligação fica, como histórico.
     * Quem chama garante que é uma vez só (a venda ainda não estava cancelada, com a linha travada).
     */
    public function devolverAoPedido(Transaction $venda): void
    {
        foreach (TransactionSellLine::where('transaction_id', $venda->id)->whereNotNull('so_line_id')->get(['so_line_id', 'quantity']) as $linha) {
            $this->updateSalesOrderLine($linha->so_line_id, 0, $linha->quantity);
        }
        if (! empty($venda->sales_order_ids)) {
            $this->updateSalesOrderStatus($venda->sales_order_ids);
        }
    }

    /**
     * Returns the line for combo product
     *
     * @param  array  $combo_items
     * @param  object  $parent_sell_line
     * @return array
     */
    private function __makeLinesForComboProduct($combo_items, $parent_sell_line)
    {
        $combo_lines = [];

        //Calculate the percentage change in price.
        $combo_total_price = 0;
        foreach ($combo_items as $key => $value) {
            $sell_price_inc_tax = Variation::findOrFail($value['variation_id'])->sell_price_inc_tax;

            $combo_items[$key]['unit_price_inc_tax'] = $sell_price_inc_tax;
            $combo_total_price += $value['quantity'] * $sell_price_inc_tax;
        }
        $change_percent = $this->get_percent($combo_total_price, $parent_sell_line->unit_price_inc_tax * $parent_sell_line->quantity);

        foreach ($combo_items as $value) {
            $price = $this->calc_percentage($value['unit_price_inc_tax'], $change_percent, $value['unit_price_inc_tax']);

            $combo_lines[] = new TransactionSellLine([
                'product_id' => $value['product_id'],
                'variation_id' => $value['variation_id'],
                'quantity' => $value['quantity'],
                'unit_price_before_discount' => $price,
                'unit_price' => $price,
                'line_discount_type' => null,
                'line_discount_amount' => 0,
                'item_tax' => 0,
                'tax_id' => null,
                'unit_price_inc_tax' => $price,
                'sub_unit_id' => null,
                'discount_id' => null,
                'parent_sell_line_id' => $parent_sell_line->id,
                'children_type' => 'combo',
            ]);
        }

        return $combo_lines;
    }

    /**
     * Edit transaction sell line
     *
     * @param  array  $product
     * @param  int  $location_id
     * @return list<mixed> ids das linhas que ficam na venda
     */
    public function editSellLine($product, $location_id, $status_before, $multiplier = 1, $uf_data = true, $business_id = null, bool $manter_ausentes = false)
    {
        //Get the old order quantity
        $sell_line = TransactionSellLine::with(['product', 'warranties'])
                    ->find($product['transaction_sell_lines_id']);
        //Tier 0: linha de venda de outra empresa não é editada (404)
        if ($business_id !== null && ! DB::table('transaction_sell_lines as l')
            ->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('l.id', $product['transaction_sell_lines_id'])
            ->where('t.business_id', $business_id)
            ->exists()) {
            abort(404);
        }

        $product = \App\Services\Suprimentos\SeriesDaVenda::textoDoItem($product, $sell_line->sell_line_note);
        $old_qty = $sell_line->quantity;
        $edit_ids[] = $product['transaction_sell_lines_id'];
        //Adjust quanity
        // UC-VEXC-05: o pedido de venda não baixou estoque ao nascer; mudar a quantidade dele não mexe no saldo.
        $baixou_estoque = $status_before != 'draft'
            && DB::table('transactions')->where('id', $sell_line->transaction_id)->value('type') !== 'sales_order';
        if ($baixou_estoque) {
            $new_qty = $this->num_uf($product['quantity']) * $multiplier;
            $difference = $sell_line->quantity - $new_qty;
            $this->adjustQuantity($location_id, $product['product_id'], $product['variation_id'], $difference);
        }

        $uf_unit_price = $uf_data ? $this->num_uf($product['unit_price']) : $product['unit_price'];
        $unit_price_before_discount = $uf_unit_price / $multiplier;
        $unit_price = $unit_price_before_discount;
        if (! empty($product['line_discount_type']) && $product['line_discount_amount']) {
            $discount_amount = $uf_data ? $this->num_uf($product['line_discount_amount']) : $product['line_discount_amount'];
            if ($product['line_discount_type'] == 'fixed') {
                $unit_price = $unit_price_before_discount - ($discount_amount / $multiplier);
            } elseif ($product['line_discount_type'] == 'percentage') {
                $unit_price = ((100 - $discount_amount) * $unit_price_before_discount) / 100;
            }
        }
        $line_discount_amount = 0;
        if (! empty($product['line_discount_amount'])) {
            $line_discount_amount = $uf_data ? $this->num_uf($product['line_discount_amount']) : $product['line_discount_amount'];

            if ($product['line_discount_type'] == 'fixed') {
                $line_discount_amount = $line_discount_amount / $multiplier;
            }
        }

        //Update sell lines.
        $colunas = ['product_id' => $product['product_id'],
            'variation_id' => $product['variation_id'],
            'quantity' => $uf_data ? $this->num_uf($product['quantity']) * $multiplier : $product['quantity'] * $multiplier,
            'unit_price_before_discount' => $unit_price_before_discount,
            'unit_price' => $unit_price,
            'line_discount_type' => ! empty($product['line_discount_type']) ? $product['line_discount_type'] : null,
            'line_discount_amount' => $line_discount_amount,
            'item_tax' => $uf_data ? $this->num_uf($product['item_tax']) / $multiplier : $product['item_tax'] / $multiplier,
            'tax_id' => $product['tax_id'],
            'unit_price_inc_tax' => $uf_data ? $this->num_uf($product['unit_price_inc_tax']) / $multiplier : $product['unit_price_inc_tax'] / $multiplier,
            'sell_line_note' => ! empty($product['sell_line_note']) ? $product['sell_line_note'] : '',
            'sub_unit_id' => ! empty($product['sub_unit_id']) ? $product['sub_unit_id'] : null,
            'res_service_staff_id' => ! empty($product['res_service_staff_id']) ? $product['res_service_staff_id'] : null,
            'secondary_unit_quantity' => ! empty($product['secondary_unit_quantity']) ? $this->num_uf($product['secondary_unit_quantity']) : 0,
        ];
        $sell_line->fill($manter_ausentes ? \App\Services\Sells\CamposNaoEnviados::doItem($colunas, $product) : $colunas);
        $sell_line->save();

        //Set warranty
        if ($manter_ausentes && ! array_key_exists('warranty_id', $product)) {
            // UC-SEDIT-24: o pedido não falou de garantia; a do item fica.
        } elseif (! empty($product['warranty_id'])) {
            $warranty_ids = $sell_line->warranties->pluck('warranty_id')->toArray();
            if (! in_array($product['warranty_id'], $warranty_ids)) {
                $warranty_ids[] = $product['warranty_id'];
                $sell_line->warranties()->sync(array_filter($warranty_ids));
            }
        } else {
            $sell_line->warranties()->sync([]);
        }

        //Adjust the sell line for combo items.
        if (isset($product['product_type']) && $product['product_type'] == 'combo' && ! empty($product['combo'])) {
            //$this->editSellLineCombo($sell_line, $location_id, $sell_line->quantity, $new_qty);

            //Assign combo product sell line to $edit_ids so that it will not get deleted
            foreach ($product['combo'] as $combo_line) {
                $edit_ids[] = $combo_line['transaction_sell_lines_id'];
            }

            $adjust_stock = $baixou_estoque;
            $this->updateEditedSellLineCombo($product['combo'], $location_id, $adjust_stock);
        }

        $this->updateSalesOrderLine($sell_line->so_line_id, $sell_line->quantity, $old_qty);

        return $edit_ids;
    }

    /**
     * Delete the products removed and increment product stock.
     *
     * @param  array  $transaction_line_ids
     * @param  int  $location_id
     * @return bool
     */
    public function deleteSellLines($transaction_line_ids, $location_id, $adjust_qty = true)
    {
        if (! empty($transaction_line_ids)) {
            $sell_lines = TransactionSellLine::whereIn('id', $transaction_line_ids)
                        ->get();

            //Adjust quanity

            foreach ($sell_lines as $line) {
                if ($adjust_qty) {
                    $this->adjustQuantity($location_id, $line->product_id, $line->variation_id, $line->quantity);
                }

                //Update purchase order line quantity received
                $this->updateSalesOrderLine($line->so_line_id, 0, $line->quantity);
            }

            // US-ESTOQUE-018: o item que sai da venda não segura a peça.
            foreach ($sell_lines->groupBy('transaction_id') as $venda_id => $da_venda) {
                app(\App\Services\Suprimentos\SeriesDaVenda::class)->soltar((int) $venda_id, $da_venda->pluck('id')->all());
            }

            //unset so_line_id if set
            TransactionSellLine::whereIn('so_line_id', $transaction_line_ids)
                    ->update(['so_line_id' => null]);

            TransactionSellLine::whereIn('id', $transaction_line_ids)
                ->delete();
        }
    }

    /**
     * Adjust the quantity of product and its variation
     *
     * @param  int  $location_id
     * @param  int  $product_id
     * @param  int  $variation_id
     * @param  float  $increment_qty
     * @return bool
     */
    private function adjustQuantity($location_id, $product_id, $variation_id, $increment_qty)
    {
        if ($increment_qty != 0) {
            // Kit não tem saldo próprio (D-30, Util::temSaldoProprio).
            if ($this->temSaldoProprio(Product::find($product_id))) {
                //Adjust Quantity in variations location table
                VariationLocationDetails::where('variation_id', $variation_id)
                ->where('product_id', $product_id)
                ->where('location_id', $location_id)
                ->increment('qty_available', $increment_qty);
            }
        }
    }

    /**
     * Add line for payment
     *
     * @param object/int $transaction
     * @param  array  $payments
     * @return bool
     */
    public function createOrUpdatePaymentLines($transaction, $payments, $business_id = null, $user_id = null, $uf_data = true)
    {
        $payments_formatted = [];
        $edit_ids = [0];
        $account_transactions = [];

        if (! is_object($transaction)) {
            $transaction = Transaction::findOrFail($transaction);
        }

        //If status is draft don't add payment
        if ($transaction->status == 'draft') {
            return true;
        }
        $c = 0;
        $prefix_type = 'sell_payment';
        if ($transaction->type == 'purchase') {
            $prefix_type = 'purchase_payment';
        }
        // Com adiantamento na lista, o saldo é lido com trava: o mesmo sinal não paga duas vendas (US-FIN-096).
        $com_saldo = collect($payments)->contains(fn ($p) => ($p['method'] ?? null) === 'advance');
        if ($com_saldo) {
            app(\App\Domain\Devolucao\Services\CreditoDoCliente::class)->vencerDoCliente((int) $transaction->business_id, (int) $transaction->contact_id);
        }
        $contact_balance = Contact::where('id', $transaction->contact_id)
            ->when($com_saldo, fn ($q) => $q->lockForUpdate())
            ->value('balance');
        // Soma das linhas "Adiantamento" novas desta gravação. Cada linha passava sozinha contra o
        // saldo, então duas linhas que juntas passavam do saldo eram aceitas (UC-SADI-03).
        $advance_somado = 0.0;
        if ($com_saldo) {
            // As linhas editadas primeiro: o saldo que elas devolvem ou usam vale para as novas (UC-VLOJ-645).
            $payments = collect($payments)->sortBy(fn ($p) => empty($p['payment_id']) ? 1 : 0)->values()->all();
        }
        $denominations = [];
        foreach ($payments as $payment) {
            //Check if transaction_sell_lines_id is set.
            if (! empty($payment['payment_id'])) {
                $edit_ids[] = $payment['payment_id'];
                $this->editPaymentLine($payment, $transaction, $uf_data);
            } else {
                $payment_amount = $uf_data ? $this->num_uf($payment['amount']) : $payment['amount'];
                if ($payment['method'] == 'advance') {
                    $contact_balance = $edit_ids === [0] ? $contact_balance : Contact::where('id', $transaction->contact_id)->lockForUpdate()->value('balance');
                    $advance_somado += (float) $payment_amount;
                    // Em centavos, para 0,1 + 0,2 não passar de 0,30 por arredondamento de float.
                    if (round($advance_somado * 100) > round((float) $contact_balance * 100)) {
                        throw new AdvanceBalanceNotAvailable(__('lang_v1.required_advance_balance_not_available'));
                    }
                }
                //If amount is 0 then skip.
                if ($payment_amount != 0) {
                    $prefix_type = 'sell_payment';
                    if ($transaction->type == 'purchase') {
                        $prefix_type = 'purchase_payment';
                    }
                    $ref_count = $this->setAndGetReferenceCount($prefix_type, $business_id);
                    //Generate reference number
                    $payment_ref_no = $this->generateReferenceNumber($prefix_type, $ref_count, $business_id);

                    if (! empty($payment['paid_on'])) {
                        $paid_on = $uf_data ? $this->uf_date($payment['paid_on'], true) : $payment['paid_on'];
                    } else {
                        $paid_on = \Carbon::now()->toDateTimeString();
                    }

                    if (! empty($payment['account_id']) && $payment['method'] != 'advance') {
                        \App\Account::exigirDaEmpresa($payment['account_id'], $transaction->business_id);
                    }

                    $payment_data = [
                        'amount' => $payment_amount,
                        'method' => $payment['method'],
                        'business_id' => $transaction->business_id,
                        'is_return' => isset($payment['is_return']) ? $payment['is_return'] : 0,
                        'card_transaction_number' => isset($payment['card_transaction_number']) ? $payment['card_transaction_number'] : null,
                        'card_number' => isset($payment['card_number']) ? $payment['card_number'] : null,
                        'card_type' => isset($payment['card_type']) ? $payment['card_type'] : null,
                        'card_holder_name' => isset($payment['card_holder_name']) ? $payment['card_holder_name'] : null,
                        'card_month' => isset($payment['card_month']) ? $payment['card_month'] : null,
                        'card_security' => isset($payment['card_security']) ? $payment['card_security'] : null,
                        'cheque_number' => isset($payment['cheque_number']) ? $payment['cheque_number'] : null,
                        'bank_account_number' => isset($payment['bank_account_number']) ? $payment['bank_account_number'] : null,
                        'note' => isset($payment['note']) ? $payment['note'] : null,
                        'paid_on' => $paid_on,
                        'created_by' => empty($user_id) ? auth()->user()->id : $user_id,
                        'payment_for' => $transaction->contact_id,
                        'payment_ref_no' => $payment_ref_no,
                        'account_id' => ! empty($payment['account_id']) && $payment['method'] != 'advance' ? $payment['account_id'] : null,
                    ];

                    for ($i = 1; $i < 8; $i++) {
                        if ($payment['method'] == 'custom_pay_'.$i) {
                            // UC-VREM-12: a tela da venda manda `transaction_no`; o caixa antigo, `transaction_no_N`.
                            $payment_data['transaction_no'] = $payment["transaction_no_{$i}"] ?? $payment['transaction_no'] ?? null;
                        }
                    }

                    $payments_formatted[] = new TransactionPayment($payment_data);

                    if (! empty($payment['denominations'])) {
                        $denominations[$payment_ref_no] = $payment['denominations'];
                    }

                    $account_transactions[$c] = [];

                    //create account transaction
                    $payment_data['transaction_type'] = $transaction->type;
                    $account_transactions[$c] = $payment_data;

                    $c++;
                }
            }
        }

        //Delete the payment lines removed.
        if (! empty($edit_ids)) {
            $deleted_transaction_payments = $transaction->payment_lines()->whereNotIn('id', $edit_ids)->get();

            // Um a um: apagar em massa não avisa o Financeiro, e o título seguia com a baixa do pagamento retirado (US-FIN-096).
            $deleted_transaction_payments->each(fn (TransactionPayment $retirado) => $retirado->delete());

            //Fire delete transaction payment event
            foreach ($deleted_transaction_payments as $deleted_transaction_payment) {
                event(new TransactionPaymentDeleted($deleted_transaction_payment));
            }
        }

        if (! empty($payments_formatted)) {
            $transaction->payment_lines()->saveMany($payments_formatted);
            $payment_lines = $transaction->payment_lines;
            foreach ($account_transactions as $account_transaction) {
                $payment = $payment_lines->where('payment_ref_no', $account_transaction['payment_ref_no'])->first();

                if (! empty($payment)) {
                    event(new TransactionPaymentAdded($payment, $account_transaction));
                }
            }

            //add denominations

            if (! empty($denominations)) {
                foreach ($denominations as $key => $value) {
                    $payment = $payment_lines->where('payment_ref_no', $key)->first();
                    $this->addCashDenominations($payment, $value);
                }
            }
        }

        return true;
    }

    /**
     * Edit transaction payment line
     *
     * @param  array  $product
     * @return bool
     */
    public function editPaymentLine($payment, $transaction = null, $uf_data = true)
    {
        $payment_id = $payment['payment_id'];
        unset($payment['payment_id']);

        for ($i = 1; $i < 8; $i++) {
            if ($payment['method'] == 'custom_pay_'.$i) {
                $payment['transaction_no'] = $payment["transaction_no_{$i}"];
            }
            unset($payment["transaction_no_{$i}"]);
        }

        if (! empty($payment['paid_on'])) {
            $payment['paid_on'] = $uf_data ? $this->uf_date($payment['paid_on'], true) : $payment['paid_on'];
        }

        $denominations = ! empty($payment['denominations']) ? $payment['denominations'] : [];

        if (isset($payment['denominations'])) {
            unset($payment['denominations']);
        }

        $payment['amount'] = $uf_data ? $this->num_uf($payment['amount']) : $payment['amount'];

        // A linha editada tem que ser desta venda (Tier 0, ADR 0093): o payment_id vem do request.
        $tp = TransactionPayment::where('id', $payment_id)
                            ->where('transaction_id', $transaction->id)
                            ->firstOrFail();

        if (! empty($payment['paid_on'])) {
            $payment['paid_on'] = $this->comOsSegundos((string) $payment['paid_on'], $tp->getRawOriginal('paid_on'));
        }

        $transaction_type = ! empty($transaction->type) ? $transaction->type : null;

        \App\Account::exigirDaEmpresa($payment['account_id'] ?? null, $transaction->business_id);

        $paga_com_saldo = $this->acertarSaldoAoEditar($tp, $payment, (string) $transaction_type);
        $tp->update($payment);
        if ($paga_com_saldo) {
            $this->updateContactBalance($tp->payment_for, $tp->valorRecebido(), 'deduct');
            app(\App\Domain\Devolucao\Services\CreditoDoCliente::class)->consumir($tp);
        }

        if (! empty($denominations)) {
            $this->updateCashDenominations($tp, $denominations);
        }

        //event
        event(new TransactionPaymentUpdated($tp, $transaction->type));

        return true;
    }

    /**
     * UC-VLOJ-645: a linha editada que era, ou passa a ser, paga com o saldo do cliente. Antes o saldo não mudava: trocar dinheiro
     * por crédito quitava a venda de graça, e apagar o pagamento depois criava crédito do nada. O que a linha usava volta ao saldo
     * aqui; o que ela passa a usar é conferido aqui e sai logo depois de gravar (devolve true).
     *
     * @param  array<string, mixed>  $novo  já com `amount` em número
     */
    private function acertarSaldoAoEditar(TransactionPayment $tp, array $novo, string $tipo): bool
    {
        $forma = (string) ($tp->getAttributes()['method'] ?? ''); // crua: a lista de formas do banco não traz `advance`
        $era = $forma === 'advance';
        $vira = (string) ($novo['method'] ?? $forma) === 'advance';
        $mudou = $era !== $vira || abs((float) $novo['amount'] - (float) $tp->amount) >= 0.005;
        if (! $mudou || (! $era && ! $vira) || $tp->is_return || ! in_array($tipo, ['sell', 'purchase'], true)) {
            return false;
        }
        if (\App\Services\Loja\ValePresente::ehUso($tp)) {
            throw new \App\Services\Loja\LojaException('Pagamento com vale-presente não muda por aqui: apague o pagamento, que o saldo volta ao vale, e receba de novo.');
        }
        $credito = app(\App\Domain\Devolucao\Services\CreditoDoCliente::class);
        if ($era) {
            $this->updateContactBalance($tp->payment_for, $tp->valorRecebido(), 'add');
            $credito->desfazerUsos($tp);
        }
        if ($vira) {
            $credito->vencerDoCliente((int) $tp->business_id, (int) $tp->payment_for);
            $saldo = (float) Contact::where('business_id', $tp->business_id)->whereKey($tp->payment_for)->lockForUpdate()->value('balance');
            $usa = (float) $novo['amount'] + (float) $tp->acrescimo_multa + (float) $tp->acrescimo_juros;
            if (round($usa * 100) > round($saldo * 100)) {
                throw new AdvanceBalanceNotAvailable(__('lang_v1.required_advance_balance_not_available'));
            }
        }

        return $vira;
    }

    /**
     * Function to add cash denominations for a payment
     */
    public function addCashDenominations($payment, $all_denominations)
    {
        $business = Business::findOrFail($payment->business_id);
        $pos_settings = ! empty($business->pos_settings) ? json_decode($business->pos_settings, true) : [];

        $enable_cash_denomination_for_payment_methods = ! empty($pos_settings['enable_cash_denomination_for_payment_methods']) ? $pos_settings['enable_cash_denomination_for_payment_methods'] : [];
        //add cash denomination
        if (in_array($payment->method, $enable_cash_denomination_for_payment_methods) && ! empty($pos_settings['enable_cash_denomination_on']) && $pos_settings['enable_cash_denomination_on'] == 'all_screens') {
            $denominations = [];
            foreach ($all_denominations as $key => $value) {
                if (! empty($value)) {
                    $denominations[] = [
                        'business_id' => $payment->business_id,
                        'amount' => $key,
                        'total_count' => $value,
                    ];
                }
            }

            if (! empty($denominations)) {
                $payment->denominations()->createMany($denominations);
            }
        }
    }

    /**
     * Function to update cash denominations for a payment
     */
    public function updateCashDenominations($payment, $all_denominations)
    {
        $business = Business::findOrFail($payment->business_id);
        $pos_settings = ! empty($business->pos_settings) ? json_decode($business->pos_settings, true) : [];

        $denominations = [];

        $enable_cash_denomination_for_payment_methods = ! empty($pos_settings['enable_cash_denomination_for_payment_methods']) ? $pos_settings['enable_cash_denomination_for_payment_methods'] : [];
        //add cash denomination
        if (in_array($payment->method, $enable_cash_denomination_for_payment_methods) && ! empty($pos_settings['enable_cash_denomination_on']) && $pos_settings['enable_cash_denomination_on'] == 'all_screens') {
            foreach ($all_denominations as $key => $value) {
                if (! empty($value)) {
                    CashDenomination::updateOrCreate(
                        ['business_id' => $payment->business_id, 'model_id' => $payment->id, 'model_type' => \App\TransactionPayment::class, 'amount' => $key],
                        ['total_count' => $value]
                    );
                    $denominations[] = $key;
                }
            }
        }

        //delete not included denominations
        CashDenomination::where('business_id', $payment->business_id)
                        ->where('model_type', \App\TransactionPayment::class)
                        ->where('model_id', $payment->id)
                        ->whereNotIn('amount', $denominations)
                        ->delete();
    }

    /**
     * Get payment line for a transaction
     *
     * @param  int  $transaction_id
     * @return bool
     */
    public function getPaymentDetails($transaction_id)
    {
        $payment_lines = TransactionPayment::where('transaction_id', $transaction_id)->with(['denominations'])
                    ->get()->toArray();

        return $payment_lines;
    }

    /**
     * Gives the receipt details in proper format.
     *
     * @param  int  $transaction_id
     * @param  int  $location_id
     * @param  object  $invoice_layout
     * @param  array  $business_details
     * @param  array  $receipt_details
     * @param  string  $receipt_printer_type
     * @return array
     */
    public function getReceiptDetails($transaction_id, $location_id, $invoice_layout, $business_details, $location_details, $receipt_printer_type)
    {
        $il = $invoice_layout;

        $transaction = Transaction::find($transaction_id);
        $transaction_type = $transaction->type;

        $output = [
            'header_text' => isset($il->header_text) ? $il->header_text : '',
            'business_name' => ($il->show_business_name == 1) ? $business_details->name : '',
            'location_name' => ($il->show_location_name == 1) ? $location_details->name : '',
            'sub_heading_line1' => trim($il->sub_heading_line1),
            'sub_heading_line2' => trim($il->sub_heading_line2),
            'sub_heading_line3' => trim($il->sub_heading_line3),
            'sub_heading_line4' => trim($il->sub_heading_line4),
            'sub_heading_line5' => trim($il->sub_heading_line5),
            'table_product_label' => $il->table_product_label,
            'table_qty_label' => $il->table_qty_label,
            'table_unit_price_label' => $il->table_unit_price_label,
            'table_subtotal_label' => $il->table_subtotal_label,
        ];

        //Display name
        $output['display_name'] = $output['business_name'];
        if (! empty($output['location_name'])) {
            if (! empty($output['display_name'])) {
                $output['display_name'] .= ', ';
            }
            $output['display_name'] .= $output['location_name'];
        }

        //Codes
        if (! empty($business_details->code_label_1) && ! empty($business_details->code_1)) {
            $output['code_label_1'] = $business_details->code_label_1;
            $output['code_1'] = $business_details->code_1;
        }

        if (! empty($business_details->code_label_1) && ! empty($business_details->code_1)) {
            $output['code_label_2'] = $business_details->code_label_2;
            $output['code_2'] = $business_details->code_2;
        }

        if ($il->show_letter_head == 1) {
            $output['letter_head'] = ! empty($il->letter_head) &&
            file_exists(public_path('uploads/invoice_logos/'.$il->letter_head)) ?
            asset('uploads/invoice_logos/'.$il->letter_head) : null;
        }

        //Logo
        $output['logo'] = $il->show_logo != 0 && ! empty($il->logo) && file_exists(public_path('uploads/invoice_logos/'.$il->logo)) ? asset('uploads/invoice_logos/'.$il->logo) : false;

        //Address
        $output['address'] = '';
        $temp = [];
        if ($il->show_landmark == 1) {
            $temp[] = $location_details->landmark;
        }
        if ($il->show_city == 1 && ! empty($location_details->city)) {
            $temp[] = $location_details->city;
        }
        if ($il->show_state == 1 && ! empty($location_details->state)) {
            $temp[] = $location_details->state;
        }
        if ($il->show_zip_code == 1 && ! empty($location_details->zip_code)) {
            $temp[] = $location_details->zip_code;
        }
        if ($il->show_country == 1 && ! empty($location_details->country)) {
            $temp[] = $location_details->country;
        }
        if (! empty($temp)) {
            $output['address'] .= implode(', ', $temp);
        }

        $output['website'] = $location_details->website;
        $output['location_custom_fields'] = '';
        $temp = [];
        $location_custom_field_settings = ! empty($il->location_custom_fields) ? $il->location_custom_fields : [];
        if (! empty($location_details->custom_field1) && in_array('custom_field1', $location_custom_field_settings)) {
            $temp[] = $location_details->custom_field1;
        }
        if (! empty($location_details->custom_field2) && in_array('custom_field2', $location_custom_field_settings)) {
            $temp[] = $location_details->custom_field2;
        }
        if (! empty($location_details->custom_field3) && in_array('custom_field3', $location_custom_field_settings)) {
            $temp[] = $location_details->custom_field3;
        }
        if (! empty($location_details->custom_field4) && in_array('custom_field4', $location_custom_field_settings)) {
            $temp[] = $location_details->custom_field4;
        }
        if (! empty($temp)) {
            $output['location_custom_fields'] .= implode(', ', $temp);
        }

        //Tax Info
        if ($il->show_tax_1 == 1 && ! empty($business_details->tax_number_1)) {
            $output['tax_label1'] = ! empty($business_details->tax_label_1) ? $business_details->tax_label_1.': ' : '';

            $output['tax_info1'] = $business_details->tax_number_1;
        }
        if ($il->show_tax_2 == 1 && ! empty($business_details->tax_number_2)) {
            if (! empty($output['tax_info1'])) {
                $output['tax_info1'] .= ', ';
            }

            $output['tax_label2'] = ! empty($business_details->tax_label_2) ? $business_details->tax_label_2.': ' : '';

            $output['tax_info2'] = $business_details->tax_number_2;
        }

        //Shop Contact Info
        $output['contact'] = '';
        if ($il->show_mobile_number == 1 && ! empty($location_details->mobile)) {
            $output['contact'] .= '<b>'.__('contact.mobile').':</b> '.$location_details->mobile;
        }
        if ($il->show_alternate_number == 1 && ! empty($location_details->alternate_number)) {
            if (empty($output['contact'])) {
                $output['contact'] .= __('contact.mobile').': '.$location_details->alternate_number;
            } else {
                $output['contact'] .= ', '.$location_details->alternate_number;
            }
        }
        if ($il->show_email == 1 && ! empty($location_details->email)) {
            if (! empty($output['contact'])) {
                $output['contact'] .= "\n";
            }
            $output['contact'] .= '<br>'.__('business.email').': '.$location_details->email;
        }

        //Customer show_customer
        $customer = Contact::find($transaction->contact_id);

        $output['customer_info'] = '';
        $output['customer_tax_number'] = '';
        $output['customer_tax_label'] = '';
        $output['customer_custom_fields'] = '';
        if ($il->show_customer == 1) {
            $output['customer_label'] = ! empty($il->customer_label) ? $il->customer_label : '';
            $output['customer_name'] = ! empty($customer->name) ? $customer->name : $customer->supplier_business_name;
            $output['customer_mobile'] = $customer->mobile;

            if ($receipt_printer_type != 'printer') {
                $output['customer_info'] .= $customer->contact_address;
                if (! empty($customer->contact_address)) {
                    $output['customer_info'] .= '<br>';
                }
                $output['customer_info'] .= '<b>'.__('contact.mobile').'</b>: '.$customer->mobile;
                if (! empty($customer->landline)) {
                    $output['customer_info'] .= ', '.$customer->landline;
                }
            }

            $output['customer_tax_number'] = $customer->tax_number;
            $output['customer_tax_label'] = ! empty($il->client_tax_label) ? $il->client_tax_label : '';

            $temp = [];
            $customer_custom_fields_settings = ! empty($il->contact_custom_fields) ? $il->contact_custom_fields : [];
            $contact_custom_labels = $this->getCustomLabels($business_details, 'contact');
            if (! empty($customer->custom_field1) && in_array('custom_field1', $customer_custom_fields_settings)) {
                if (! empty($contact_custom_labels['custom_field_1'])) {
                    $temp[] = $contact_custom_labels['custom_field_1'].': '.$customer->custom_field1;
                } else {
                    $temp[] = $customer->custom_field1;
                }
            }
            if (! empty($customer->custom_field2) && in_array('custom_field2', $customer_custom_fields_settings)) {
                if (! empty($contact_custom_labels['custom_field_2'])) {
                    $temp[] = $contact_custom_labels['custom_field_2'].': '.$customer->custom_field2;
                } else {
                    $temp[] = $customer->custom_field2;
                }
            }
            if (! empty($customer->custom_field3) && in_array('custom_field3', $customer_custom_fields_settings)) {
                if (! empty($contact_custom_labels['custom_field_3'])) {
                    $temp[] = $contact_custom_labels['custom_field_3'].': '.$customer->custom_field3;
                } else {
                    $temp[] = $customer->custom_field3;
                }
            }
            if (! empty($customer->custom_field4) && in_array('custom_field4', $customer_custom_fields_settings)) {
                if (! empty($contact_custom_labels['custom_field_4'])) {
                    $temp[] = $contact_custom_labels['custom_field_4'].': '.$customer->custom_field4;
                } else {
                    $temp[] = $customer->custom_field1;
                }
            }
            if (! empty($temp)) {
                $output['customer_custom_fields'] .= implode('<br>', $temp);
            }

            //To be used in pdfs
            $customer_address = [];
            if (! empty($customer->supplier_business_name)) {
                $customer_address[] = $customer->supplier_business_name;
            }
            if (! empty($customer->address_line_1)) {
                $customer_address[] = '<br>'.$customer->address_line_1;
            }
            if (! empty($customer->address_line_2)) {
                $customer_address[] = '<br>'.$customer->address_line_2;
            }
            if (! empty($customer->city)) {
                $customer_address[] = '<br>'.$customer->city;
            }
            if (! empty($customer->state)) {
                $customer_address[] = $customer->state;
            }
            if (! empty($customer->country)) {
                $customer_address[] = $customer->country;
            }
            if (! empty($customer->zip_code)) {
                $customer_address[] = '<br>'.$customer->zip_code;
            }
            if (! empty(trim($customer->name))) {
                $customer_address[] = '<br>'.$customer->name;
            }
            if (! empty($customer->mobile)) {
                $customer_address[] = '<br>'.$customer->mobile;
            }
            if (! empty($customer->landline)) {
                $customer_address[] = $customer->landline;
            }

            $output['customer_info_address'] = '';
            if (! empty($customer_address)) {
                $output['customer_info_address'] = implode(', ', $customer_address);
            }
        }

        if ($il->show_reward_point == 1) {
            $output['customer_rp_label'] = $business_details->rp_name;
            $output['customer_total_rp'] = $customer->total_rp;
        }

        $output['client_id'] = '';
        $output['client_id_label'] = '';
        if ($il->show_client_id == 1) {
            $output['client_id_label'] = ! empty($il->client_id_label) ? $il->client_id_label : '';
            $output['client_id'] = ! empty($customer->contact_id) ? $customer->contact_id : '';
        }

        //Sales person info
        $output['sales_person'] = '';
        $output['sales_person_label'] = '';
        if ($il->show_sales_person == 1) {
            $output['sales_person_label'] = ! empty($il->sales_person_label) ? $il->sales_person_label : '';
            $output['sales_person'] = ! empty($transaction->sales_person->user_full_name) ? $transaction->sales_person->user_full_name : '';
        }

        //commission agent info
        $output['commission_agent'] = '';
        $output['commission_agent_label'] = '';
        if ($il->show_commission_agent == 1) {
            $output['commission_agent_label'] = ! empty($il->commission_agent_label) ? $il->commission_agent_label : '';
            $output['commission_agent'] = ! empty($transaction->sale_commission_agent->user_full_name) ? $transaction->sale_commission_agent->user_full_name : '';
        }

        //Invoice info
        $output['invoice_no'] = $transaction->invoice_no;
        $output['invoice_no_prefix'] = $il->invoice_no_prefix;
        $output['shipping_address'] = ! empty($transaction->shipping_address()) ? $transaction->shipping_address() : $transaction->shipping_address;

        // Quanto a venda ainda cobra (UC-VSHOW-49): a bonificação não cobra, e a devolução por acertar aparece. Nulo fora da venda fechada.
        $cobranca = $transaction_type == 'sell' && $transaction->status == 'final' ? app(\App\Services\Sells\CobrancaDaVenda::class)->de($transaction) : null;
        $sem_divida = $cobranca !== null && $cobranca['falta'] <= 0;

        //Heading & invoice label, when quotation use the quotation heading.
        if ($transaction_type == 'sell_return') {
            $output['invoice_heading'] = $il->cn_heading;
            $output['invoice_no_prefix'] = $il->cn_no_label;

            //Parent sell details(return_parent_id)
            $output['parent_invoice_no'] = Transaction::find($transaction->return_parent_id)->invoice_no;
            $output['parent_invoice_no_prefix'] = $il->invoice_no_prefix;
        } elseif ($transaction->status == 'draft' && $transaction->sub_status == 'proforma' && ! empty($il->common_settings['proforma_heading'])) {
            $output['invoice_heading'] = $il->common_settings['proforma_heading'];
        } elseif ($transaction->status == 'draft' && $transaction->is_quotation == 1) {
            $output['invoice_heading'] = $il->quotation_heading;
            $output['invoice_no_prefix'] = $il->quotation_no_prefix;
        } elseif ($transaction_type == 'sales_order') {
            $output['invoice_heading'] = ! empty($il->common_settings['sales_order_heading']) ? $il->common_settings['sales_order_heading'] : __('lang_v1.sales_order');
            $output['invoice_no_prefix'] = $il->quotation_no_prefix;
        } else {
            $output['invoice_heading'] = $il->invoice_heading;
            if ($transaction->payment_status == 'paid' && ! empty($il->invoice_heading_paid)) {
                $output['invoice_heading'] .= ' '.$il->invoice_heading_paid;
            } elseif (in_array($transaction->payment_status, ['due', 'partial']) && ! $sem_divida && ! empty($il->invoice_heading_not_paid)) {
                $output['invoice_heading'] .= ' '.$il->invoice_heading_not_paid;
            }
        }

        $output['date_label'] = $il->date_label;
        if (blank($il->date_time_format)) {
            // Wagner 2026-05-27 (Larissa recibo 23:47 vs real 18:00): trocado
            // format_date (que adicionava +3h "intencional") por format_date_no_shift.
            // Pra recibo, valor do DB deve ser exibido fielmente (Carbon::parse direto).
            $output['invoice_date'] = $this->format_date_no_shift($transaction->transaction_date, true, $business_details);
        } else {
            $output['invoice_date'] = \Carbon::createFromFormat('Y-m-d H:i:s', $transaction->transaction_date)->format($il->date_time_format);
        }

        $output['transaction_date'] = $transaction->transaction_date;
        $output['date_time_format'] = $business_details->date_format;
        $output['currency_symbol'] = $business_details->currency_symbol;

        $output['hide_price'] = ! empty($il->common_settings['hide_price']) ? true : false;

        if (! empty($il->common_settings['show_due_date']) && $transaction->payment_status != 'paid' && ! $sem_divida) {
            $output['due_date_label'] = ! empty($il->common_settings['due_date_label']) ? $il->common_settings['due_date_label'] : '';
            $due_date = $transaction->due_date;
            if (! empty($due_date)) {
                if (blank($il->date_time_format)) {
                    $output['due_date'] = $this->format_date($due_date->toDateTimeString(), true, $business_details);
                } else {
                    $output['due_date'] = \Carbon::createFromFormat('Y-m-d H:i:s', $due_date->toDateTimeString())->format($il->date_time_format);
                }
            }
        }

        $show_currency = true;
        if ($receipt_printer_type == 'printer' && trim($business_details->currency_symbol) != '$') {
            $show_currency = false;
        }

        //Invoice product lines
        $is_lot_number_enabled = $business_details->enable_lot_number;
        $is_product_expiry_enabled = $business_details->enable_product_expiry;

        $output['lines'] = [];
        $total_exempt = 0;
        if (in_array($transaction_type, ['sell', 'sales_order'])) {
            $sell_line_relations = ['modifiers', 'sub_unit', 'warranties'];

            if ($is_lot_number_enabled == 1) {
                $sell_line_relations[] = 'lot_details';
            }

            $lines = $transaction->sell_lines()->whereNull('parent_sell_line_id')->with($sell_line_relations)->get();

            foreach ($lines as $key => $value) {
                if (! empty($value->sub_unit_id)) {
                    $formated_sell_line = $this->recalculateSellLineTotals($business_details->id, $value);

                    $lines[$key] = $formated_sell_line;
                }
            }

            $output['item_discount_label'] = $il->common_settings['item_discount_label'] ?? '';

            $output['discounted_unit_price_label'] = $il->common_settings['discounted_unit_price_label'] ?? '';

            $output['show_base_unit_details'] = ! empty($il->common_settings['show_base_unit_details']);

            $output['tax_summary_label'] = $il->common_settings['tax_summary_label'] ?? '';
            $details = $this->_receiptDetailsSellLines($lines, $il, $business_details);

            $output['lines'] = $details['lines'];
            $output['taxes'] = [];
            $total_quantity = 0;
            $total_line_discount = 0;
            $total_line_taxes = 0;
            $subtotal_exc_tax = 0;
            $unique_items = [];
            foreach ($details['lines'] as $line) {
                if (! empty($line['group_tax_details'])) {
                    foreach ($line['group_tax_details'] as $tax_group_detail) {
                        if (! isset($output['taxes'][$tax_group_detail['name']])) {
                            $output['taxes'][$tax_group_detail['name']] = 0;
                        }
                        $output['taxes'][$tax_group_detail['name']] += $tax_group_detail['calculated_tax'];
                    }
                } elseif (! empty($line['tax_id'])) {
                    if (! isset($output['taxes'][$line['tax_name']])) {
                        $output['taxes'][$line['tax_name']] = 0;
                    }

                    $output['taxes'][$line['tax_name']] += ($line['tax_unformatted'] * $line['quantity_uf']);
                }

                if (! empty($line['tax_id']) && $line['tax_percent'] == 0) {
                    $total_exempt += $line['line_total_uf'];
                }
                $subtotal_exc_tax += $line['line_total_exc_tax_uf'];
                $total_quantity += $line['quantity_uf'];
                $total_line_discount += ($line['line_discount_uf'] * $line['quantity_uf']);
                $total_line_taxes += ($line['tax_unformatted'] * $line['quantity_uf']);
                if (! empty($line['variation_id']) && ! in_array($line['variation_id'], $unique_items)) {
                    $unique_items[] = $line['variation_id'];
                }
            }

            if (! empty($il->common_settings['total_quantity_label'])) {
                $output['total_quantity_label'] = $il->common_settings['total_quantity_label'];
                $output['total_quantity'] = $this->num_f($total_quantity, false, $business_details, true);
            }

            if (! empty($il->common_settings['total_items_label'])) {
                $output['total_items_label'] = $il->common_settings['total_items_label'];
                $output['total_items'] = count($unique_items);
            }

            $output['subtotal_exc_tax'] = $this->num_f($subtotal_exc_tax, true, $business_details);
            $output['total_line_discount'] = ! empty($total_line_discount) ? $this->num_f($total_line_discount, true, $business_details) : 0;
        } elseif ($transaction_type == 'sell_return') {
            $parent_sell = Transaction::find($transaction->return_parent_id);
            $lines = $parent_sell->sell_lines;

            foreach ($lines as $key => $value) {
                if (! empty($value->sub_unit_id)) {
                    $formated_sell_line = $this->recalculateSellLineTotals($business_details->id, $value);

                    $lines[$key] = $formated_sell_line;
                }
            }

            $details = $this->_receiptDetailsSellReturnLines($lines, $il, $business_details);
            $output['lines'] = $details['lines'];

            $output['taxes'] = [];
            foreach ($details['lines'] as $line) {
                if (! empty($line['group_tax_details'])) {
                    foreach ($line['group_tax_details'] as $tax_group_detail) {
                        if (! isset($output['taxes'][$tax_group_detail['name']])) {
                            $output['taxes'][$tax_group_detail['name']] = 0;
                        }
                        $output['taxes'][$tax_group_detail['name']] += $tax_group_detail['calculated_tax'];
                    }
                }
            }
        }

        //show cat code
        $output['show_cat_code'] = $il->show_cat_code;
        $output['cat_code_label'] = $il->cat_code_label;

        //Subtotal
        $output['subtotal_label'] = $il->sub_total_label.':';
        $output['subtotal'] = ($transaction->total_before_tax != 0) ? $this->num_f($transaction->total_before_tax, $show_currency, $business_details) : 0;
        $output['subtotal_unformatted'] = ($transaction->total_before_tax != 0) ? $transaction->total_before_tax : 0;

        //round off
        $output['round_off_label'] = ! empty($il->round_off_label) ? $il->round_off_label.':' : __('lang_v1.round_off').':';
        $output['round_off'] = $this->num_f($transaction->round_off_amount, $show_currency, $business_details);
        $output['round_off_amount'] = $transaction->round_off_amount;
        $output['total_exempt'] = $this->num_f($total_exempt, $show_currency, $business_details);
        $output['total_exempt_uf'] = $total_exempt;

        $taxed_subtotal = $output['subtotal_unformatted'] - $total_exempt;
        $output['taxed_subtotal'] = $this->num_f($taxed_subtotal, $show_currency, $business_details);

        //Discount
        $discount_amount = $this->num_f($transaction->discount_amount, $show_currency, $business_details);
        $output['line_discount_label'] = $invoice_layout->discount_label;
        $output['discount_label'] = $invoice_layout->discount_label;
        $output['discount_label'] .= ($transaction->discount_type == 'percentage') ? ' <small>('.$this->num_f($transaction->discount_amount, false, $business_details).'%)</small> :' : '';

        if ($transaction->discount_type == 'percentage') {
            $discount = ($transaction->discount_amount / 100) * $transaction->total_before_tax;
        } else {
            $discount = $transaction->discount_amount;
        }
        $output['discount'] = ($discount != 0) ? $this->num_f($discount, $show_currency, $business_details) : 0;

        //reward points
        if ($business_details->enable_rp == 1 && ! empty($transaction->rp_redeemed)) {
            $output['reward_point_label'] = $business_details->rp_name;
            $output['reward_point_amount'] = $this->num_f($transaction->rp_redeemed_amount, $show_currency, $business_details);
        }

        //Format tax
        if (! empty($output['taxes'])) {
            $total_tax = 0;
            foreach ($output['taxes'] as $key => $value) {
                $total_tax += $value;

                $output['taxes'][$key] = $this->num_f($value, $show_currency, $business_details);
            }

            $output['taxes'][trans('lang_v1.total_tax')] = $this->num_f($total_tax, $show_currency, $business_details);
        }

        //Order Tax
        $tax = $transaction->tax;
        $output['tax_label'] = $invoice_layout->tax_label;
        $output['line_tax_label'] = $invoice_layout->tax_label;
        if (! empty($tax) && ! empty($tax->name)) {
            $output['tax_label'] .= ' ('.$tax->name.')';
        }
        $output['tax_label'] .= ':';
        $output['tax'] = ($transaction->tax_amount != 0) ? $this->num_f($transaction->tax_amount, $show_currency, $business_details) : 0;

        if ($transaction->tax_amount != 0 && $tax->is_tax_group) {
            $transaction_group_tax_details = $this->groupTaxDetails($tax, $transaction->tax_amount);

            $output['group_tax_details'] = [];
            foreach ($transaction_group_tax_details as $value) {
                $output['group_tax_details'][$value['name']] = $this->num_f($value['calculated_tax'], $show_currency, $business_details);
            }
        }

        //Shipping charges
        $output['shipping_charges'] = ($transaction->shipping_charges != 0) ? $this->num_f($transaction->shipping_charges, $show_currency, $business_details) : 0;
        $output['shipping_charges_label'] = trans('sale.shipping_charges');
        //Shipping details
        $output['shipping_details'] = $transaction->shipping_details;
        $output['delivered_to'] = $transaction->delivered_to;
        $output['shipping_details_label'] = trans('sale.shipping_details');
        $output['packing_charge_label'] = trans('lang_v1.packing_charge');
        $output['packing_charge'] = ($transaction->packing_charge != 0) ? $this->num_f($transaction->packing_charge, $show_currency, $business_details) : 0;

        //Total
        if ($transaction_type == 'sell_return') {
            $output['total_label'] = $invoice_layout->cn_amount_label.':';
            $output['total'] = $this->num_f($transaction->final_total, $show_currency, $business_details);
        } else {
            $output['total_label'] = $invoice_layout->total_label.':';
            $output['total'] = $this->num_f($transaction->final_total, $show_currency, $business_details);
        }
        if (! empty($il->common_settings['show_total_in_words'])) {
            $word_format = isset($il->common_settings['num_to_word_format']) ? $il->common_settings['num_to_word_format'] : 'international';
            $output['total_in_words'] = $this->numToWord($transaction->final_total, null, $word_format);
        }

        $output['total_unformatted'] = $transaction->final_total;

        //Paid & Amount due, only if final
        if ($transaction_type == 'sell' && $transaction->status == 'final') {
            // O recebido na tela do Financeiro também é pago: sem ele, o recibo cobrava de novo o cliente (UC-SH-21).
            $noNucleo = (float) $this->getTotalPaid($transaction->id);
            $paid_amount = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)
                ->pagoNaTela((int) $transaction->business_id, (int) $transaction->id, $noNucleo, (float) $transaction->final_total);
            // Pago a mais (troco não lançado) segue como sempre foi; o que falta é o que a venda ainda cobra.
            $due = round($transaction->final_total - $paid_amount, 4);
            $due = $due > 0 ? min($due, $cobranca['falta']) : $due;

            $output['total_paid'] = ($paid_amount == 0) ? 0 : $this->num_f($paid_amount, $show_currency, $business_details);
            $output['total_paid_label'] = $il->paid_label;
            $output['total_due'] = ($due == 0) ? 0 : $this->num_f($due, $show_currency, $business_details);
            $output['total_due_label'] = $il->total_due_label;
            // UC-VSHOW-49: abaixo do que falta, a devolução por acertar e o que fica a pagar. A dívida não muda.
            $output['fecho_da_devolucao'] = [];
            if ($cobranca['a_descontar'] > 0 && $due > 0 && ! empty($il->total_due_label)) {
                $output['fecho_da_devolucao'] = [
                    'Devolução a descontar' => $this->num_f($cobranca['a_descontar'], $show_currency, $business_details),
                    'Fica a pagar' => $this->num_f(max(0, round($due - $cobranca['a_descontar'], 2)), $show_currency, $business_details),
                ];
            }

            if ($il->show_previous_bal == 1) {
                $all_due = $this->getContactDue($transaction->contact_id);
                if (! empty($all_due)) {
                    $output['all_bal_label'] = $il->prev_bal_label;
                    $output['all_due'] = $this->num_f($all_due, $show_currency, $business_details);
                }
            }

            //Get payment details
            $output['payments'] = [];
            if ($il->show_payments == 1) {
                $payments = $transaction->payment_lines->toArray();
                $payment_types = $this->payment_types($transaction->location_id, true);
                if (! empty($payments)) {
                    foreach ($payments as $value) {
                        $method = ! empty($payment_types[$value['method']]) ? $payment_types[$value['method']] : '';
                        if ($value['method'] == 'cash') {
                            $output['payments'][] =
                                ['method' => $method.($value['is_return'] == 1 ? ' ('.$il->change_return_label.')(-)' : ''),
                                    'amount' => $this->num_f($value['amount'], $show_currency, $business_details),
                                    'date' => $this->format_date($value['paid_on'], false, $business_details),
                                ];
                            if ($value['is_return'] == 1) {
                            }
                        } elseif ($value['method'] == 'card') {
                            $output['payments'][] =
                                ['method' => $method.(! empty($value['card_transaction_number']) ? (', Transaction Number:'.$value['card_transaction_number']) : ''),
                                    'amount' => $this->num_f($value['amount'], $show_currency, $business_details),
                                    'date' => $this->format_date($value['paid_on'], false, $business_details),
                                ];
                        } elseif ($value['method'] == 'cheque') {
                            $output['payments'][] =
                                ['method' => $method.(! empty($value['cheque_number']) ? (', Cheque Number:'.$value['cheque_number']) : ''),
                                    'amount' => $this->num_f($value['amount'], $show_currency, $business_details),
                                    'date' => $this->format_date($value['paid_on'], false, $business_details),
                                ];
                        } elseif ($value['method'] == 'bank_transfer') {
                            $output['payments'][] =
                                ['method' => $method.(! empty($value['bank_account_number']) ? (', Account Number:'.$value['bank_account_number']) : ''),
                                    'amount' => $this->num_f($value['amount'], $show_currency, $business_details),
                                    'date' => $this->format_date($value['paid_on'], false, $business_details),
                                ];
                        } elseif ($value['method'] == 'advance') {
                            $output['payments'][] =
                                ['method' => $method,
                                    'amount' => $this->num_f($value['amount'], $show_currency, $business_details),
                                    'date' => $this->format_date($value['paid_on'], false, $business_details),
                                ];
                        } elseif ($value['method'] == 'other') {
                            $output['payments'][] =
                                ['method' => $method,
                                    'amount' => $this->num_f($value['amount'], $show_currency, $business_details),
                                    'date' => $this->format_date($value['paid_on'], false, $business_details),
                                ];
                        }

                        for ($i = 1; $i < 8; $i++) {
                            if ($value['method'] == "custom_pay_{$i}") {
                                $output['payments'][] =
                                    ['method' => $method.(! empty($value['transaction_no']) ? (', '.trans('lang_v1.transaction_no').':'.$value['transaction_no']) : ''),
                                        'amount' => $this->num_f($value['amount'], $show_currency, $business_details),
                                        'date' => $this->format_date($value['paid_on'], false, $business_details),
                                    ];
                            }
                        }
                    }
                }
                if ($cobranca['a_descontar'] > 0 && $output['fecho_da_devolucao'] === []) { // a empresa não imprime a falta: sai entre os pagamentos
                    $output['payments'][] = ['method' => 'Devolução a descontar', 'amount' => $this->num_f($cobranca['a_descontar'], $show_currency, $business_details), 'date' => '-'];
                }
                if (round($paid_amount - $noNucleo, 2) > 0) {
                    $dia = app(\App\Services\Sells\RecebidoPeloFinanceiro::class)->ultimoDia((int) $transaction->business_id, (int) $transaction->id);
                    $output['payments'][] = [
                        'method' => 'Recebido',
                        'amount' => $this->num_f($paid_amount - $noNucleo, $show_currency, $business_details),
                        'date' => $dia === null ? '-' : $this->format_date($dia, false, $business_details),
                    ];
                }
            }
        }

        $output['additional_expenses'] = [];

        if (! empty($transaction->additional_expense_value_1) && ! empty($transaction->additional_expense_key_1)) {
            $output['additional_expenses'][$transaction->additional_expense_key_1] = $this->num_f($transaction->additional_expense_value_1, $show_currency, $business_details);
        }
        if (! empty($transaction->additional_expense_value_2) && ! empty($transaction->additional_expense_key_2)) {
            $output['additional_expenses'][$transaction->additional_expense_key_2] = $this->num_f($transaction->additional_expense_value_2, $show_currency, $business_details);
        }
        if (! empty($transaction->additional_expense_value_3) && ! empty($transaction->additional_expense_key_3)) {
            $output['additional_expenses'][$transaction->additional_expense_key_3] = $this->num_f($transaction->additional_expense_value_3, $show_currency, $business_details);
        }
        if (! empty($transaction->additional_expense_value_4) && ! empty($transaction->additional_expense_key_4)) {
            $output['additional_expenses'][$transaction->additional_expense_key_4] = $this->num_f($transaction->additional_expense_value_4, $show_currency, $business_details);
        }

        //Check for barcode
        $output['barcode'] = ($il->show_barcode == 1) ? $transaction->invoice_no : false;

        //Additional notes
        $output['additional_notes'] = $transaction->additional_notes;
        $output['footer_text'] = $invoice_layout->footer_text;

        //Barcode related information.
        $output['show_barcode'] = ! empty($il->show_barcode) ? true : false;

        if (in_array($transaction_type, ['sell', 'sales_order'])) {
            //Qr code related information.
            $output['show_qr_code'] = ! empty($il->show_qr_code) ? true : false;

            $zatca_qr = ! empty($il->common_settings['zatca_qr']) ? true : false;

            if ($zatca_qr) {
                $total_order_tax = $transaction->tax_amount + $total_line_taxes;
                $qr_code_text = $this->_zatca_qr_text($business_details->name, $business_details->tax_number_1, $transaction->transaction_date, $transaction->final_total, $total_order_tax);
            } else {
                $is_label_enabled = ! empty($il->common_settings['show_qr_code_label']) ? true : false;
                $qr_code_details = [];
                $qr_code_fields = ! empty($il->qr_code_fields) ? $il->qr_code_fields : [];

                if (in_array('business_name', $qr_code_fields)) {
                    $qr_code_details[] = $is_label_enabled ? __('business.business').': '.$business_details->name : $business_details->name;
                }
                if (in_array('address', $qr_code_fields)) {
                    $qr_code_details[] = $is_label_enabled ? __('business.address').': '.$location_details->name.', '.$output['address'] : $location_details->name.' '.str_replace(',', '', $output['address']);
                }
                if (in_array('tax_1', $qr_code_fields)) {
                    $qr_code_details[] = $is_label_enabled ? $business_details->tax_label_1.': '.$business_details->tax_number_1 : $business_details->tax_number_1;
                }
                if (in_array('tax_2', $qr_code_fields)) {
                    $qr_code_details[] = $is_label_enabled ? $business_details->tax_label_2.' '.$business_details->tax_number_2 : $business_details->tax_number_2;
                }
                if (in_array('invoice_no', $qr_code_fields)) {
                    $qr_code_details[] = $is_label_enabled ? $il->invoice_no_prefix.': '.$transaction->invoice_no : $transaction->invoice_no;
                }
                if (in_array('invoice_datetime', $qr_code_fields)) {
                    $qr_code_details[] = $is_label_enabled ? $output['date_label'].': '.$output['invoice_date'] : $output['invoice_date'];
                }
                if (in_array('subtotal', $qr_code_fields)) {
                    $qr_code_details[] = $is_label_enabled ? $output['subtotal_label'].' '.$output['subtotal'] : $output['subtotal'];
                }
                if (in_array('total_amount', $qr_code_fields)) {
                    $qr_code_details[] = $is_label_enabled ? $output['total_label'].' '.$output['total'] : $output['total'];
                }
                if (in_array('total_tax', $qr_code_fields)) {
                    $total_order_tax = $transaction->tax_amount + $total_line_taxes;
                    $total_order_tax_formatted = $this->num_f($total_order_tax, $show_currency, $business_details);
                    $qr_code_details[] = $is_label_enabled ? __('sale.tax').': '.$total_order_tax_formatted : $total_order_tax_formatted;
                }
                if (in_array('customer_name', $qr_code_fields)) {
                    $cust_label = $il->customer_label ?? __('contact.customer');
                    $qr_code_details[] = $is_label_enabled ? $cust_label.': '.$customer->full_name : $customer->full_name;
                }
                if (in_array('invoice_url', $qr_code_fields)) {
                    $qr_code_details[] = $this->getInvoiceUrl($transaction->id, $business_details->id);
                }

                $output['qr_code_details'] = $qr_code_details;

                $qr_code_text = $is_label_enabled ? implode(', ', $qr_code_details) : implode(' ', $qr_code_details);
            }

            if ($transaction->status == 'final') {
                $output['qr_code_text'] = $qr_code_text;
            }
        }
        //Module related information.
        $il->module_info = ! empty($il->module_info) ? json_decode($il->module_info, true) : [];
        if (! empty($il->module_info['tables']) && $this->isModuleEnabled('tables')) {
            //Table label & info
            $output['table_label'] = null;
            $output['table'] = null;
            if (isset($il->module_info['tables']['show_table'])) {
                $output['table_label'] = ! empty($il->module_info['tables']['table_label']) ? $il->module_info['tables']['table_label'] : '';
                if (! empty($transaction->res_table_id)) {
                    $table = ResTable::find($transaction->res_table_id);
                }

                //res_table_id
                $output['table'] = ! empty($table->name) ? $table->name : '';
            }
        }

        if (! empty($il->module_info['types_of_service']) && $this->isModuleEnabled('types_of_service') && ! empty($transaction->types_of_service_id)) {
            //Table label & info
            $output['types_of_service_label'] = null;
            $output['types_of_service'] = null;
            if (isset($il->module_info['types_of_service']['show_types_of_service'])) {
                $output['types_of_service_label'] = ! empty($il->module_info['types_of_service']['types_of_service_label']) ? $il->module_info['types_of_service']['types_of_service_label'] : '';
                $output['types_of_service'] = $transaction->types_of_service->name;
            }

            if (isset($il->module_info['types_of_service']['show_tos_custom_fields'])) {
                $types_of_service_custom_labels = $this->getCustomLabels($business_details, 'types_of_service');
                $output['types_of_service_custom_fields'] = [];
                if (! empty($transaction->service_custom_field_1)) {
                    $tos_custom_label_1 = $types_of_service_custom_labels['custom_field_1'] ?? __('lang_v1.service_custom_field_1');
                    $output['types_of_service_custom_fields'][$tos_custom_label_1] = $transaction->service_custom_field_1;
                }
                if (! empty($transaction->service_custom_field_2)) {
                    $tos_custom_label_2 = $types_of_service_custom_labels['custom_field_2'] ?? __('lang_v1.service_custom_field_2');
                    $output['types_of_service_custom_fields'][$tos_custom_label_2] = $transaction->service_custom_field_2;
                }
                if (! empty($transaction->service_custom_field_3)) {
                    $tos_custom_label_3 = $types_of_service_custom_labels['custom_field_3'] ?? __('lang_v1.service_custom_field_3');
                    $output['types_of_service_custom_fields'][$tos_custom_label_3] = $transaction->service_custom_field_3;
                }
                if (! empty($transaction->service_custom_field_4)) {
                    $tos_custom_label_4 = $types_of_service_custom_labels['custom_field_4'] ?? __('lang_v1.service_custom_field_4');
                    $output['types_of_service_custom_fields'][$tos_custom_label_4] = $transaction->service_custom_field_4;
                }

                if (! empty($transaction->service_custom_field_5)) {
                    $tos_custom_label_5 = $types_of_service_custom_labels['custom_field_5'] ?? __('lang_v1.service_custom_field_5');
                    $output['types_of_service_custom_fields'][$tos_custom_label_5] = $transaction->service_custom_field_5;
                }

                if (! empty($transaction->service_custom_field_6)) {
                    $tos_custom_label_6 = $types_of_service_custom_labels['custom_field_6'] ?? __('lang_v1.service_custom_field_6');
                    $output['types_of_service_custom_fields'][$tos_custom_label_6] = $transaction->service_custom_field_6;
                }
            }
        }

        if (! empty($il->module_info['service_staff']) && $this->isModuleEnabled('service_staff')) {
            //Waiter label & info
            $output['service_staff_label'] = null;
            $output['service_staff'] = null;
            if (isset($il->module_info['service_staff']['show_service_staff'])) {
                $output['service_staff_label'] = ! empty($il->module_info['service_staff']['service_staff_label']) ? $il->module_info['service_staff']['service_staff_label'] : '';
                if (! empty($transaction->res_waiter_id)) {
                    $waiter = \App\User::find($transaction->res_waiter_id);
                }

                //res_table_id
                $output['service_staff'] = ! empty($waiter->id) ? implode(' ', [$waiter->first_name, $waiter->last_name]) : '';
            }
        }

        //Repair module details
        if (! empty($il->module_info['repair']) && $transaction->sub_type == 'repair') {
            if (! empty($il->module_info['repair']['show_repair_status'])) {
                $output['repair_status_label'] = $il->module_info['repair']['repair_status_label'];
                $output['repair_status'] = '';
                if (! empty($transaction->repair_status_id)) {
                    $repair_status = \Modules\Repair\Entities\RepairStatus::find($transaction->repair_status_id);
                    $output['repair_status'] = $repair_status->name;
                }
            }

            if (! empty($il->module_info['repair']['show_repair_warranty'])) {
                $output['repair_warranty_label'] = $il->module_info['repair']['repair_warranty_label'];
                $output['repair_warranty'] = '';
                if (! empty($transaction->repair_warranty_id)) {
                    $repair_warranty = \App\Warranty::find($transaction->repair_warranty_id);
                    $output['repair_warranty'] = $repair_warranty->name;
                }
            }

            if (! empty($il->module_info['repair']['show_serial_no'])) {
                $output['serial_no_label'] = $il->module_info['repair']['serial_no_label'];
                $output['repair_serial_no'] = $transaction->repair_serial_no;
            }

            if (! empty($il->module_info['repair']['show_defects'])) {
                $output['defects_label'] = $il->module_info['repair']['defects_label'];
                $output['repair_defects'] = $transaction->repair_defects;
            }

            if (! empty($il->module_info['repair']['show_model'])) {
                $output['model_no_label'] = $il->module_info['repair']['model_no_label'];

                $output['repair_model_no'] = '';

                if (! empty($transaction->repair_model_id)) {
                    $device_model = \Modules\Repair\Entities\DeviceModel::find($transaction->repair_model_id);

                    if (! empty($device_model)) {
                        $output['repair_model_no'] = $device_model->name;
                    }
                }
            }

            if (! empty($il->module_info['repair']['show_repair_checklist'])) {
                $output['repair_checklist_label'] = $il->module_info['repair']['repair_checklist_label'];
                $output['checked_repair_checklist'] = $transaction->repair_checklist;

                $checklists = [];
                if (! empty($transaction->repair_model_id)) {
                    $model = \Modules\Repair\Entities\DeviceModel::find($transaction->repair_model_id);

                    if (! empty($model) && ! empty($model->repair_checklist)) {
                        $checklists = explode('|', $model->repair_checklist);
                    }
                }

                $output['repair_checklist'] = $checklists;
            }

            if (! empty($il->module_info['repair']['show_device'])) {
                $output['device_label'] = $il->module_info['repair']['device_label'];
                $device = \App\Category::find($transaction->repair_device_id);

                $output['repair_device'] = '';
                if (! empty($device)) {
                    $output['repair_device'] = $device->name;
                }
            }

            if (! empty($il->module_info['repair']['show_brand'])) {
                $output['brand_label'] = $il->module_info['repair']['brand_label'];
                $brand = \App\Brands::find($transaction->repair_brand_id);
                $output['repair_brand'] = '';
                if (! empty($brand)) {
                    $output['repair_brand'] = $brand->name;
                }
            }
        }

        //Custom fields
        $custom_labels = json_decode($business_details['custom_labels']);

        //shipping custom fields
        if (! empty($custom_labels->shipping->custom_field_1)) {
            $output['shipping_custom_field_1_label'] = $custom_labels->shipping->custom_field_1;
            $output['shipping_custom_field_1_value'] = $transaction['shipping_custom_field_1'];
        }

        if (! empty($custom_labels->shipping->custom_field_2)) {
            $output['shipping_custom_field_2_label'] = $custom_labels->shipping->custom_field_2;
            $output['shipping_custom_field_2_value'] = $transaction['shipping_custom_field_2'];
        }

        if (! empty($custom_labels->shipping->custom_field_3)) {
            $output['shipping_custom_field_3_label'] = $custom_labels->shipping->custom_field_3;
            $output['shipping_custom_field_3_value'] = $transaction['shipping_custom_field_3'];
        }

        if (! empty($custom_labels->shipping->custom_field_4)) {
            $output['shipping_custom_field_4_label'] = $custom_labels->shipping->custom_field_4;
            $output['shipping_custom_field_4_value'] = $transaction['shipping_custom_field_4'];
        }

        //Sell custom fields
        if (! empty($custom_labels->shipping->custom_field_5)) {
            $output['shipping_custom_field_5_label'] = $custom_labels->shipping->custom_field_5;
            $output['shipping_custom_field_5_value'] = $transaction['shipping_custom_field_5'];
        }


        $is_show_sell_custom_fields1 = ! empty($il->common_settings['sell_custom_fields1']) ? true : false;
        if (! empty($custom_labels->sell->custom_field_1) && $is_show_sell_custom_fields1) {
            $output['sell_custom_field_1_label'] = $custom_labels->sell->custom_field_1;
            $output['sell_custom_field_1_value'] = $transaction['custom_field_1'];
        }

        $is_show_sell_custom_fields2 = ! empty($il->common_settings['sell_custom_fields2']) ? true : false;
        if (! empty($custom_labels->sell->custom_field_2) && $is_show_sell_custom_fields2) {
            $output['sell_custom_field_2_label'] = $custom_labels->sell->custom_field_2;
            $output['sell_custom_field_2_value'] = $transaction['custom_field_2'];
        }

        $is_show_sell_custom_fields3 = ! empty($il->common_settings['sell_custom_fields3']) ? true : false;
        if (! empty($custom_labels->sell->custom_field_3) && $is_show_sell_custom_fields3) {
            $output['sell_custom_field_3_label'] = $custom_labels->sell->custom_field_3;
            $output['sell_custom_field_3_value'] = $transaction['custom_field_3'];
        }

        $is_show_sell_custom_fields4 = ! empty($il->common_settings['sell_custom_fields4']) ? true : false;
        if (! empty($custom_labels->sell->custom_field_4) && $is_show_sell_custom_fields4) {
            $output['sell_custom_field_4_label'] = $custom_labels->sell->custom_field_4;
            $output['sell_custom_field_4_value'] = $transaction['custom_field_4'];
        }

        

        // location custom fields
        if (in_array('custom_field1', $location_custom_field_settings) && ! empty($location_details->custom_field1) && ! empty($custom_labels->location->custom_field_1)) {
            $output['location_custom_field_1_label'] = $custom_labels->location->custom_field_1;
            $output['location_custom_field_1_value'] = $location_details->custom_field1;
        }

        if (in_array('custom_field2', $location_custom_field_settings) && ! empty($location_details->custom_field2) && ! empty($custom_labels->location->custom_field_2)) {
            $output['location_custom_field_2_label'] = $custom_labels->location->custom_field_2;
            $output['location_custom_field_2_value'] = $location_details->custom_field2;
        }

        if (in_array('custom_field3', $location_custom_field_settings) && ! empty($location_details->custom_field3) && ! empty($custom_labels->location->custom_field_3)) {
            $output['location_custom_field_3_label'] = $custom_labels->location->custom_field_3;
            $output['location_custom_field_3_value'] = $location_details->custom_field3;
        }

        if (in_array('custom_field4', $location_custom_field_settings) && ! empty($location_details->custom_field4) && ! empty($custom_labels->location->custom_field_4)) {
            $output['location_custom_field_4_label'] = $custom_labels->location->custom_field_4;
            $output['location_custom_field_4_value'] = $location_details->custom_field4;
        }

        //Used in pdfs
        if (! empty($transaction->sales_order_ids)) {
            $sale_orders = Transaction::where('type', 'sales_order')
                            ->find($transaction->sales_order_ids);

            $output['sale_orders_invoice_no'] = implode(', ', $sale_orders->pluck('invoice_no')->toArray());
            $sale_orders_invoice_date = [];
            foreach ($sale_orders as $sale_order) {
                if (blank($il->date_time_format)) {
                    $sale_orders_invoice_date[] = $this->format_date($sale_order->transaction_date, true);
                } else {
                    $sale_orders_invoice_date[] = \Carbon::createFromFormat('Y-m-d H:i:s', $sale_order->transaction_date)->format($il->date_time_format);
                }
            }
            $output['sale_orders_invoice_date'] = implode(', ', $sale_orders_invoice_date);
        }

        if (! empty($transaction->prefer_payment_method)) {
            $payment_types = $this->payment_types(null, true, $transaction->business_id);
            $output['preferred_payment_method'] = $payment_types[$transaction->prefer_payment_method];
        }

        if (! empty($transaction->prefer_payment_account)) {
            $output['preferred_account_details'] = $transaction->preferredAccount->account_details;
        }

        //export custom fields
        $output['is_export'] = $transaction->is_export;
        $export_custom_fields_info = $transaction->export_custom_fields_info;
        if (! empty($transaction->is_export)) {
            $output['export_custom_fields_info']['export_custom_field_1'] = $export_custom_fields_info['export_custom_field_1'] ?? '';
            $output['export_custom_fields_info']['export_custom_field_2'] = $export_custom_fields_info['export_custom_field_2'] ?? '';
            $output['export_custom_fields_info']['export_custom_field_3'] = $export_custom_fields_info['export_custom_field_3'] ?? '';
            $output['export_custom_fields_info']['export_custom_field_4'] = $export_custom_fields_info['export_custom_field_4'] ?? '';
            $output['export_custom_fields_info']['export_custom_field_5'] = $export_custom_fields_info['export_custom_field_5'] ?? '';
            $output['export_custom_fields_info']['export_custom_field_6'] = $export_custom_fields_info['export_custom_field_6'] ?? '';
        }

        $output['design'] = $il->design;
        $output['table_tax_headings'] = ! empty($il->table_tax_headings) ? array_filter(json_decode($il->table_tax_headings), 'strlen') : null;

        return (object) $output;
    }

    /**
     * This QR code is used in saudi arabia, TLV format
     * https://github.com/SallaApp/ZATCA/blob/master/src/Tag.php
     * Need to validate the qr code from mobile app
     *
     * @return string
     */
    protected function _zatca_qr_text($seller, $tax_number, $invoice_date, $invoice_total_amount, $invoice_tax_amount)
    {
        $string = '';

        //$seller = 'Salla';
        //$tax_number = '1234567891';
        //$invoice_date = '2021-07-12T14:25:09Z';
        //$invoice_total_amount = '100.00';
        //$invoice_tax_amount = '15.00';

        $invoice_total_amount = round($invoice_total_amount, 2);
        //$invoice_date = \Carbon::parse($invoice_date)->toIso8601ZuluString();
        $invoice_date = \Carbon::parse($invoice_date)->toIso8601String();

        $string .= $this->toHex(1).$this->toHex(strlen($seller)).($seller);
        $string .= $this->toHex(2).$this->toHex(strlen($tax_number)).($tax_number);
        $string .= $this->toHex(3).$this->toHex(strlen($invoice_date)).($invoice_date);
        $string .= $this->toHex(4).$this->toHex(strlen($invoice_total_amount)).($invoice_total_amount);
        $string .= $this->toHex(5).$this->toHex(strlen($invoice_tax_amount)).($invoice_tax_amount);

        return base64_encode($string);
    }

    /**
     * To convert the string value to hex.
     *
     * @param $value
     * @return false|string
     */
    protected function toHex($value)
    {
        return pack('H*', sprintf('%02X', $value));
    }

    /**
     * Returns each line details for sell invoice display
     *
     * @return array
     */
    protected function _receiptDetailsSellLines($lines, $il, $business_details)
    {
        $is_lot_number_enabled = $business_details->enable_lot_number;
        $is_product_expiry_enabled = $business_details->enable_product_expiry;

        $output_lines = [];
        //$output_taxes = ['taxes' => []];
        $product_custom_fields_settings = ! empty($il->product_custom_fields) ? $il->product_custom_fields : [];

        $is_warranty_enabled = ! empty($business_details->common_settings['enable_product_warranty']) ? true : false;
        $primeira = collect($lines)->first();
        $medidas = $primeira === null ? [] : \App\Services\Sells\MedidasDaLinhaV3::textosDaVenda((int) $business_details->id, (int) $primeira->transaction_id);

        foreach ($lines as $line) {
            $product = $line->product;
            $variation = $line->variations;
            $product_variation = $line->variations->product_variation;
            $unit = $line->product->unit;
            $brand = $line->product->brand;
            $cat = $line->product->category;
            $tax_details = TaxRate::find($line->tax_id);

            $unit_name = ! empty($unit->short_name) ? $unit->short_name : '';
            $base_unit_name = $unit_name;
            $base_unit_multiplier = ! empty($line->multiplier) && $line->multiplier != 1 ? $line->multiplier : 1;
            if (! empty($line->sub_unit->short_name)) {
                $unit_name = $line->sub_unit->short_name;
            }
            $base_unit_price = $line->unit_price_inc_tax / $base_unit_multiplier;

            $show_product_description = $il->common_settings['show_product_description'] ?? null;
            $line_array = [
                //Field for 1st column
                'name' => $product->name,
                'product_description' => ! empty($show_product_description) ? $product->product_description : null,
                'variation' => (empty($variation->name) || $variation->name == 'DUMMY') ? '' : $variation->name,
                'product_variation' => (empty($product_variation->name) || $product_variation->name == 'DUMMY') ? '' : $product_variation->name,
                //Field for 2nd column
                'quantity' => $this->num_f($line->quantity, false, $business_details, true),
                'quantity_uf' => $line->quantity,
                'units' => $unit_name,

                'base_unit_name' => $base_unit_name,
                'base_unit_multiplier' => ! empty($line->multiplier) && $line->multiplier != 1 ? $this->num_f($line->multiplier, false, $business_details) : 1,
                'orig_quantity' => $this->num_f($line->orig_quantity, false, $business_details, true),
                'unit_price' => $this->num_f($line->unit_price, false, $business_details),
                'unit_price_uf' => $line->unit_price,
                'tax' => $this->num_f($line->item_tax, false, $business_details),
                'tax_id' => $line->tax_id,
                'tax_unformatted' => $line->item_tax,
                'tax_name' => ! empty($tax_details) ? $tax_details->name : null,
                'tax_percent' => ! empty($tax_details) ? $tax_details->amount : null,

                //Field for 3rd column
                'unit_price_inc_tax' => $this->num_f($line->unit_price_inc_tax, false, $business_details),
                'unit_price_inc_tax_uf' => $line->unit_price_inc_tax,
                'unit_price_exc_tax' => $this->num_f($line->unit_price, false, $business_details),
                'base_unit_price' => $this->num_f($base_unit_price, false, $business_details),
                'price_exc_tax' => $line->quantity * $line->unit_price,
                'unit_price_before_discount' => $this->num_f($line->unit_price_before_discount, false, $business_details),
                'unit_price_before_discount_uf' => $line->unit_price_before_discount,
                //Fields for 4th column
                'line_total' => $this->num_f($line->unit_price_inc_tax * $line->quantity, false, $business_details),
                'line_total_uf' => $line->unit_price_inc_tax * $line->quantity,
                'line_total_exc_tax' => $this->num_f($line->unit_price * $line->quantity, false, $business_details),
                'line_total_exc_tax_uf' => $line->unit_price * $line->quantity,
                'variation_id' => $variation->id,
            ];

            $temp = [];

            if (! empty($product->product_custom_field1) && in_array('product_custom_field1', $product_custom_fields_settings)) {
                $temp[] = $product->product_custom_field1;
            }
            if (! empty($product->product_custom_field2) && in_array('product_custom_field2', $product_custom_fields_settings)) {
                $temp[] = $product->product_custom_field2;
            }
            if (! empty($product->product_custom_field3) && in_array('product_custom_field3', $product_custom_fields_settings)) {
                $temp[] = $product->product_custom_field3;
            }
            if (! empty($product->product_custom_field4) && in_array('product_custom_field4', $product_custom_fields_settings)) {
                $temp[] = $product->product_custom_field4;
            }
            if (! empty($temp)) {
                $line_array['product_custom_fields'] = implode(',', $temp);
            }

            //Group product taxes by name.
            if (! empty($tax_details)) {
                if ($tax_details->is_tax_group) {
                    $group_tax_details = $this->groupTaxDetails($tax_details, $line->quantity * $line->item_tax);

                    $line_array['group_tax_details'] = $group_tax_details;

                    foreach ($group_tax_details as $value) {
                        if (! isset($output_taxes['taxes'][$value['name']])) {
                            $output_taxes['taxes'][$value['name']] = 0;
                        }
                        $output_taxes['taxes'][$value['name']] += $value['amount'];
                    }
                } else {
                    $tax_name = $tax_details->name;
                    if (! isset($output_taxes['taxes'][$tax_name])) {
                        $output_taxes['taxes'][$tax_name] = 0;
                    }
                    $output_taxes['taxes'][$tax_name] += ($line->quantity * $line->item_tax);
                }
            }

            $line_array['line_discount'] = method_exists($line, 'get_discount_amount') ? $this->num_f($line->get_discount_amount(), false, $business_details) : 0;
            $line_array['line_discount_uf'] = method_exists($line, 'get_discount_amount') ? $line->get_discount_amount() : 0;

            if ($line->line_discount_type == 'percentage') {
                $line_array['line_discount'] .= ' ('.$this->num_f($line->line_discount_amount, false, $business_details).'%)';

                $line_array['line_discount_percent'] = $this->num_f($line->line_discount_amount, false, $business_details);
            }

            $line_array['total_line_discount'] = $this->num_f($line_array['line_discount_uf'] * $line_array['quantity_uf'], false, $business_details);

            if ($il->show_brand == 1) {
                $line_array['brand'] = ! empty($brand->name) ? $brand->name : '';
            }
            if ($il->show_sku == 1) {
                $line_array['sub_sku'] = ! empty($variation->sub_sku) ? $variation->sub_sku : '';
            }
            if ($il->show_image == 1) {
                $media = $variation->media;
                if (count($media)) {
                    $first_img = $media->first();
                    $line_array['image'] = ! empty($first_img->display_url) ? $first_img->display_url : asset('/img/default.png');
                } else {
                    $line_array['image'] = $product->image_url;
                }
            }
            if ($il->show_cat_code == 1) {
                $line_array['cat_code'] = ! empty($cat->short_code) ? $cat->short_code : '';
            }
            if ($il->show_sale_description == 1) {
                $line_array['sell_line_note'] = ! empty($line->sell_line_note) ? nl2br(e($line->sell_line_note)) : '';
            }
            // Item vendido por medida diz "3 peças de 0,73 × 2,37 m" (UC-VSHOW-50), mesmo que a empresa não imprima a observação.
            if (isset($medidas[(int) $line->id])) {
                $line_array['sell_line_note'] = implode('<br>', array_filter([e($medidas[(int) $line->id]), $line_array['sell_line_note'] ?? '']));
            }
            if ($is_lot_number_enabled == 1 && $il->show_lot == 1) {
                $line_array['lot_number'] = ! empty($line->lot_details->lot_number) ? $line->lot_details->lot_number : null;
                $line_array['lot_number_label'] = __('lang_v1.lot');
            }

            if ($is_product_expiry_enabled == 1 && $il->show_expiry == 1) {
                $line_array['product_expiry'] = ! empty($line->lot_details->exp_date) ? $this->format_date($line->lot_details->exp_date, false, $business_details) : null;
                $line_array['product_expiry_label'] = __('lang_v1.expiry');
            }

            //Set warranty data if enabled
            if ($is_warranty_enabled && ! empty($line->warranties->first())) {
                $warranty = $line->warranties->first();
                if (! empty($il->common_settings['show_warranty_name'])) {
                    $line_array['warranty_name'] = $warranty->name;
                }
                if (! empty($il->common_settings['show_warranty_description'])) {
                    $line_array['warranty_description'] = $warranty->description;
                }
                if (! empty($il->common_settings['show_warranty_exp_date'])) {
                    $line_array['warranty_exp_date'] = $warranty->getEndDate($line->transaction->transaction_date);
                }
            }

            //If modifier is set set modifiers line to parent sell line
            if (! empty($line->modifiers)) {
                foreach ($line->modifiers as $modifier_line) {
                    $product = $modifier_line->product;
                    $variation = $modifier_line->variations;
                    $unit = $modifier_line->product->unit;
                    $brand = $modifier_line->product->brand;
                    $cat = $modifier_line->product->category;

                    $modifier_line_array = [
                        //Field for 1st column
                        'name' => $product->name,
                        'variation' => (empty($variation->name) || $variation->name == 'DUMMY') ? '' : $variation->name,
                        //Field for 2nd column
                        'quantity' => $this->num_f($modifier_line->quantity, false, $business_details),
                        'units' => ! empty($unit->short_name) ? $unit->short_name : '',

                        //Field for 3rd column
                        'unit_price_inc_tax' => $this->num_f($modifier_line->unit_price_inc_tax, false, $business_details),
                        'unit_price_exc_tax' => $this->num_f($modifier_line->unit_price, false, $business_details),
                        'price_exc_tax' => $modifier_line->quantity * $modifier_line->unit_price,

                        //Fields for 4th column
                        'line_total' => $this->num_f($modifier_line->unit_price_inc_tax * $line->quantity, false, $business_details),
                    ];

                    if ($il->show_sku == 1) {
                        $modifier_line_array['sub_sku'] = ! empty($variation->sub_sku) ? $variation->sub_sku : '';
                    }
                    if ($il->show_cat_code == 1) {
                        $modifier_line_array['cat_code'] = ! empty($cat->short_code) ? $cat->short_code : '';
                    }
                    if ($il->show_sale_description == 1) {
                        $modifier_line_array['sell_line_note'] = ! empty($line->sell_line_note) ? nl2br(e($line->sell_line_note)) : '';
                    }

                    $line_array['modifiers'][] = $modifier_line_array;
                }
            }

            $output_lines[] = $line_array;
        }

        return ['lines' => $output_lines];
    }

    /**
     * Returns each line details for sell return invoice display
     *
     * @return array
     */
    protected function _receiptDetailsSellReturnLines($lines, $il, $business_details)
    {
        $is_lot_number_enabled = $business_details->enable_lot_number;
        $is_product_expiry_enabled = $business_details->enable_product_expiry;

        $output_lines = [];
        $output_taxes = ['taxes' => []];
        foreach ($lines as $line) {
            if ($line->children_type === 'combo') {
                continue; // UC-EST-21: a peça volta com o kit, que já está no comprovante
            }
            //Group product taxes by name.
            $tax_details = TaxRate::find($line->tax_id);
            // if (!empty($tax_details)) {
            //     if ($tax_details->is_tax_group) {
            //         $group_tax_details = $this->groupTaxDetails($tax_details, $line->quantity_returned * $line->item_tax);
            //         foreach ($group_tax_details as $key => $value) {
            //             if (!isset($output_taxes['taxes'][$key])) {
            //                 $output_taxes['taxes'][$key] = 0;
            //             }
            //             $output_taxes['taxes'][$key] += $value;
            //         }
            //     } else {
            //         $tax_name = $tax_details->name;
            //         if (!isset($output_taxes['taxes'][$tax_name])) {
            //             $output_taxes['taxes'][$tax_name] = 0;
            //         }
            //         $output_taxes['taxes'][$tax_name] += ($line->quantity_returned * $line->item_tax);
            //     }
            // }

            $product = $line->product;
            $variation = $line->variations;
            $unit = $line->product->unit;
            $brand = $line->product->brand;
            $cat = $line->product->category;

            $unit_name = ! empty($unit->short_name) ? $unit->short_name : '';
            if (! empty($line->sub_unit->short_name)) {
                $unit_name = $line->sub_unit->short_name;
            }

            $line_array = [
                //Field for 1st column
                'name' => $product->name,
                'variation' => (empty($variation->name) || $variation->name == 'DUMMY') ? '' : $variation->name,
                //Field for 2nd column
                'quantity' => $this->num_f($line->quantity_returned, false, $business_details, true),
                'units' => $unit_name,

                'unit_price' => $this->num_f($line->unit_price, false, $business_details),
                'tax' => $this->num_f($line->item_tax, false, $business_details),
                'tax_name' => ! empty($tax_details) ? $tax_details->name : null,

                //Field for 3rd column
                'unit_price_inc_tax' => $this->num_f($line->unit_price_inc_tax, false, $business_details),
                'unit_price_exc_tax' => $this->num_f($line->unit_price, false, $business_details),

                //Fields for 4th column
                'line_total' => $this->num_f($line->unit_price_inc_tax * $line->quantity_returned, false, $business_details),
            ];
            $line_array['line_discount'] = 0;

            //Group product taxes by name.
            if (! empty($tax_details)) {
                if ($tax_details->is_tax_group) {
                    $group_tax_details = $this->groupTaxDetails($tax_details, $line->quantity * $line->item_tax);

                    $line_array['group_tax_details'] = $group_tax_details;

                    // foreach ($group_tax_details as $key => $value) {
                    //     if (!isset($output_taxes['taxes'][$key])) {
                    //         $output_taxes['taxes'][$key] = 0;
                    //     }
                    //     $output_taxes['taxes'][$key] += $value;
                    // }
                }
                // else {
                //     $tax_name = $tax_details->name;
                //     if (!isset($output_taxes['taxes'][$tax_name])) {
                //         $output_taxes['taxes'][$tax_name] = 0;
                //     }
                //     $output_taxes['taxes'][$tax_name] += ($line->quantity * $line->item_tax);
                // }
            }

            if ($il->show_brand == 1) {
                $line_array['brand'] = ! empty($brand->name) ? $brand->name : '';
            }
            if ($il->show_sku == 1) {
                $line_array['sub_sku'] = ! empty($variation->sub_sku) ? $variation->sub_sku : '';
            }
            if ($il->show_cat_code == 1) {
                $line_array['cat_code'] = ! empty($cat->short_code) ? $cat->short_code : '';
            }
            if ($il->show_sale_description == 1) {
                $line_array['sell_line_note'] = ! empty($line->sell_line_note) ? $line->sell_line_note : '';
            }
            // if ($is_lot_number_enabled == 1 && $il->show_lot == 1) {
            //     $line_array['lot_number'] = !empty($line->lot_details->lot_number) ? $line->lot_details->lot_number : null;
            //     $line_array['lot_number_label'] = __('lang_v1.lot');
            // }

            // if ($is_product_expiry_enabled == 1 && $il->show_expiry == 1) {
            //     $line_array['product_expiry'] = !empty($line->lot_details->exp_date) ? $this->format_date($line->lot_details->exp_date) : null;
            //     $line_array['product_expiry_label'] = __('lang_v1.expiry');
            // }

            $output_lines[] = $line_array;
        }

        return ['lines' => $output_lines, 'taxes' => $output_taxes];
    }

    /**
     * Gives the invoice number for a Final/Draft invoice
     *
     * @param  int  $business_id
     * @param  string  $status
     * @param  string  $location_id
     * @return string
     */
    public function getInvoiceNumber($business_id, $status, $location_id, $invoice_scheme_id = null, $sale_type = null)
    {
        if ($status == 'final') {
            if (DB::transactionLevel() === 0) {
                $contadores = $this->contadoresDaVenda((int) $business_id, $location_id, $status, $invoice_scheme_id, $sale_type); // UC-VNUM-03

                return DB::transaction(function () use ($contadores, $business_id, $status, $location_id, $invoice_scheme_id, $sale_type) {
                    $this->travarContadores($contadores);

                    return $this->getInvoiceNumber($business_id, $status, $location_id, $invoice_scheme_id, $sale_type);
                });
            }
            if (empty($invoice_scheme_id)) {
                $scheme = $this->getInvoiceScheme($business_id, $location_id);
            } else {
                $scheme = InvoiceScheme::where('business_id', $business_id)
                                        ->find($invoice_scheme_id);
            }
            // UC-VNUM-01: relê o contador travando a linha dele. Lido solto, duas vendas no mesmo instante saíam com o mesmo
            // número. A gravação lá embaixo já segurava esta linha até o fim da venda; agora a leitura também segura. Venda
            // desfeita devolve o número, como sempre: não nasce buraco.
            $scheme = InvoiceScheme::whereKey($scheme->id)->lockForUpdate()->first();

            if ($scheme->scheme_type == 'blank') {
                $prefix = $scheme->prefix;
            } else {
                $prefix = $scheme->prefix.date('Y').config('constants.invoice_scheme_separator');
            }

            //Count
            if($scheme->number_type == 'sequential'){
                $count = $scheme->start_number + $scheme->invoice_count;
            } elseif($scheme->number_type == 'random'){
                $max = (int)str_pad(1, $scheme->total_digits, '1');
                $count = rand(1000, 9*$max);
            }
            $count = str_pad((string) $count, $scheme->total_digits, '0', STR_PAD_LEFT);

            //Prefix + count
            $invoice_no = $prefix.$count;

            //Increment the invoice count
            $scheme->invoice_count = $scheme->invoice_count + 1;
            $scheme->save();

            return $invoice_no;
        } elseif ($status == 'draft') {
            $ref_count = $this->setAndGetReferenceCount('draft', $business_id);
            $invoice_no = $this->generateReferenceNumber('draft', $ref_count, $business_id);

            return $invoice_no;
        } elseif ($sale_type == 'sales_order') {
            $ref_count = $this->setAndGetReferenceCount('sales_order', $business_id);
            $invoice_no = $this->generateReferenceNumber('sales_order', $ref_count, $business_id);

            return $invoice_no;
        } else {
            return Str::random(5);
        }
    }

    /**
     * UC-VNUM-03: os contadores que a venda vai usar. Chame ANTES de abrir a gravação e passe o resultado a
     * `travarContadores()` logo depois de abrir.
     *
     * Por que em dois passos: a primeira leitura comum dentro da gravação fixa o que ela enxerga. Se outro caixa grava
     * depois disso, o MariaDB (11.6.2 em diante) recusa a trava do contador com o erro 1020 e a venda se perde. Com a
     * trava na frente, o segundo caixa espera a vez e lê o que o primeiro deixou.
     *
     * @return array{esquema: int|null, referencias: list<int>}
     */
    public function contadoresDaVenda(int $business_id, mixed $location_id, ?string $status, mixed $invoice_scheme_id = null, ?string $sale_type = null): array
    {
        $esquema = null;
        if ($status === 'final') {
            $daEmpresa = fn () => InvoiceScheme::where('business_id', $business_id);
            $pedido = $invoice_scheme_id ?: BusinessLocation::where('business_id', $business_id)->where('id', $location_id)->value('invoice_scheme_id');
            $esquema = ($pedido ? $daEmpresa()->whereKey($pedido)->value('id') : null) ?? $daEmpresa()->where('is_default', 1)->value('id');
        }
        $tipo = match (true) {
            $status === 'final' => 'sell_payment',
            $status === 'draft' => 'draft',
            $sale_type === 'sales_order' => 'sales_order',
            default => null,
        };
        $referencias = $tipo === null ? [] : \App\ReferenceCount::where('business_id', $business_id)->where('ref_type', $tipo)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return ['esquema' => $esquema === null ? null : (int) $esquema, 'referencias' => array_values($referencias)];
    }

    /** @param array{esquema: int|null, referencias: list<int>} $contadores de `contadoresDaVenda()`, sempre nesta ordem para não haver impasse */
    public function travarContadores(array $contadores): void
    {
        if ($contadores['esquema'] !== null) {
            InvoiceScheme::whereKey($contadores['esquema'])->lockForUpdate()->value('id');
        }
        foreach ($contadores['referencias'] as $id) {
            \App\ReferenceCount::whereKey($id)->lockForUpdate()->value('id');
        }
    }

    private function getInvoiceScheme($business_id, $location_id)
    {
        $scheme_id = BusinessLocation::where('business_id', $business_id)
                    ->where('id', $location_id)
                    ->first()
                    ->invoice_scheme_id;
        if (! empty($scheme_id) && $scheme_id != 0) {
            $scheme = InvoiceScheme::find($scheme_id);
        }

        //Check if scheme is not found then return default scheme
        if (empty($scheme)) {
            $scheme = InvoiceScheme::where('business_id', $business_id)
                    ->where('is_default', 1)
                    ->first();
        }

        return $scheme;
    }

    /**
     * Gives the list of products for a purchase transaction
     *
     * @param  int  $business_id
     * @param  int  $transaction_id
     * @return array
     */
    public function getPurchaseProducts($business_id, $transaction_id)
    {
        $products = Transaction::join('purchase_lines as pl', 'transactions.id', '=', 'pl.transaction_id')
                            ->leftjoin('products as p', 'pl.product_id', '=', 'p.id')
                            ->leftjoin('variations as v', 'pl.variation_id', '=', 'v.id')
                            ->where('transactions.business_id', $business_id)
                            ->where('transactions.id', $transaction_id)
                            ->where('transactions.type', 'purchase')
                            ->select('p.id as product_id', 'p.name as product_name', 'v.id as variation_id', 'v.name as variation_name', 'pl.quantity as quantity', 'pl.exp_date', 'pl.lot_number')
                            ->get();

        return $products;
    }

    /**
     * Gives the total purchase amount for a business within the date range passed
     *
     * @param  int  $business_id
     * @param  int  $transaction_id
     * @return array
     */
    public function getPurchaseTotals($business_id, $start_date = null, $end_date = null, $location_id = null, $user_id = null, $permitted_locations = null)
    {
        $query = Transaction::where('business_id', $business_id)
                        ->where('type', 'purchase')
                        ->select(
                            DB::raw('SUM(final_total) as final_total_sum'),
                            //DB::raw("SUM(final_total - tax_amount) as total_exc_tax"),
                            DB::raw('SUM((SELECT COALESCE(SUM(tp.amount), 0) FROM transaction_payments as tp WHERE tp.transaction_id=transactions.id)) as total_paid'),
                            DB::raw('SUM(total_before_tax) as total_before_tax_sum'),
                            DB::raw('SUM(shipping_charges) as total_shipping_charges'),
                            DB::raw('SUM(additional_expense_value_1 + additional_expense_value_2 + additional_expense_value_3 + additional_expense_value_4) as total_expense')
                        );

        //Check for permitted locations of a user
        if(!empty($permitted_locations)) {
                       if ($permitted_locations != 'all') {
                $query->whereIn('transactions.location_id', $permitted_locations);
            }
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereDate('transaction_date', '>=', $start_date)
                ->whereDate('transaction_date', '<=', $end_date);
        }

        if (empty($start_date) && ! empty($end_date)) {
            $query->whereDate('transaction_date', '<=', $end_date);
        }

        //Filter by the location
        if (! empty($location_id)) {
            $query->where('transactions.location_id', $location_id);
        }

        //Filter by the location
        if (! empty($user_id)) {
            $query->where('transactions.created_by', $user_id);
        }

        $purchase_details = $query->first();

        $output['total_purchase_inc_tax'] = $purchase_details->final_total_sum;
        //$output['total_purchase_exc_tax'] = $purchase_details->sum('total_exc_tax');
        $output['total_purchase_exc_tax'] = $purchase_details->total_before_tax_sum;
        $output['purchase_due'] = $purchase_details->final_total_sum -
                                    $purchase_details->total_paid;
        if ($output['purchase_due'] > 0) { // a compra paga na tela do Financeiro não é mais "a pagar" (UC-SH-21)
            $output['purchase_due'] -= app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebidoSoNoFinanceiro((int) $business_id, $query);
        }
        $output['total_shipping_charges'] = $purchase_details->total_shipping_charges;
        $output['total_additional_expense'] = $purchase_details->total_expense;

        return $output;
    }

    public function getTotalPurchaseReturnPaid($business_id, $start_date = null, $end_date = null, $location_id = null, $created_by = null)
    {
        $query = TransactionPayment::join('transactions as t', 't.id', 'transaction_payments.transaction_id')
                                ->where('t.type', 'purchase_return')
                                ->where('t.business_id', $business_id)
                                ->select(
                                    DB::raw('SUM(transaction_payments.amount) as total_paid')
                                );
        //Check for permitted locations of a user
        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereDate('t.transaction_date', '>=', $start_date)
                ->whereDate('t.transaction_date', '<=', $end_date);
        }

        if (empty($start_date) && ! empty($end_date)) {
            $query->whereDate('t.transaction_date', '<=', $end_date);
        }

        //Filter by the location
        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }

        if (! empty($created_by)) {
            $query->where('t.created_by', $created_by);
        }
        $total_purchase_return_paid = $query->first()->total_paid ?? 0;

        return $total_purchase_return_paid;
    }

    public function getTotalSellReturnPaid($business_id, $start_date = null, $end_date = null, $location_id = null, $created_by = null)
    {
        $query = TransactionPayment::join('transactions as t', 't.id', 'transaction_payments.transaction_id')
                                ->where('t.type', 'sell_return')
                                ->where('t.business_id', $business_id)
                                ->select(
                                    DB::raw('SUM(transaction_payments.amount) as total_paid')
                                );
        //Check for permitted locations of a user
        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereDate('t.transaction_date', '>=', $start_date)
                ->whereDate('t.transaction_date', '<=', $end_date);
        }

        if (empty($start_date) && ! empty($end_date)) {
            $query->whereDate('t.transaction_date', '<=', $end_date);
        }

        //Filter by the location
        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }

        if (! empty($created_by)) {
            $query->where('t.created_by', $created_by);
        }

        $total_sell_return_paid = $query->first()->total_paid ?? 0;

        return $total_sell_return_paid;
    }

    /**
     * Gives the total sell amount for a business within the date range passed
     *
     * @param  int  $business_id
     * @param  int  $transaction_id
     * @return array
     */
    public function getSellTotals($business_id, $start_date = null, $end_date = null, $location_id = null, $created_by = null, $permitted_locations = null, ?callable $limite = null)
    {
        $query = Transaction::where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'sell')
                    ->where('transactions.status', 'final')
                    ->select(
                        DB::raw('SUM(final_total) as total_sell'),
                        DB::raw('SUM(final_total - tax_amount) as total_exc_tax'),
                        DB::raw('SUM(final_total - (SELECT COALESCE(SUM(IF(tp.is_return = 1, -1*tp.amount, tp.amount)), 0) FROM transaction_payments as tp WHERE tp.transaction_id = transactions.id) )  as total_due'),
                        DB::raw('SUM(total_before_tax) as total_before_tax'),
                        DB::raw('SUM(shipping_charges) as total_shipping_charges'),
                        DB::raw('SUM(additional_expense_value_1 + additional_expense_value_2 + additional_expense_value_3 + additional_expense_value_4) as total_expense')
                    );

        // P-154 — bonificação não é receita nem valor a receber.
        Transaction::filtrarSemBonificacao($query, 'transactions.sub_type');

        //Check for permitted locations of a user
        if(!empty($permitted_locations)) {
            if ($permitted_locations != 'all') {
                $query->whereIn('transactions.location_id', $permitted_locations);
            }
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereDate('transactions.transaction_date', '>=', $start_date)
                ->whereDate('transactions.transaction_date', '<=', $end_date);
        }

        if (empty($start_date) && ! empty($end_date)) {
            $query->whereDate('transactions.transaction_date', '<=', $end_date);
        }

        //Filter by the location
        if (! empty($location_id)) {
            $query->where('transactions.location_id', $location_id);
        }

        if (! empty($created_by)) {
            $query->where('transactions.created_by', $created_by);
        }
        if ($limite !== null) {
            $limite($query);
        }

        $sell_details = $query->first();

        $output['total_sell_inc_tax'] = $sell_details->total_sell;
        //$output['total_sell_exc_tax'] = $sell_details->sum('total_exc_tax');
        $output['total_sell_exc_tax'] = $sell_details->total_before_tax;
        $output['invoice_due'] = $sell_details->total_due;
        // A venda recebida pelo Financeiro não tem pagamento no núcleo: sem isto ela seguia "a receber" (UC-SH-19).
        if ((float) $output['invoice_due'] > 0) {
            $output['invoice_due'] -= app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebidoSoNoFinanceiro((int) $business_id, $query);
        }
        $output['total_shipping_charges'] = $sell_details->total_shipping_charges;
        $output['total_additional_expense'] = $sell_details->total_expense;

        return $output;
    }

    public function getTotalLedgerDiscount($business_id, $start_date = null, $end_date = null)
    {
        $query = Transaction::where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'ledger_discount')
                    ->where('transactions.status', 'final')
                    ->select(
                        DB::raw('SUM(IF(sub_type="sell_discount", final_total, 0)) as total_sell_discount'),
                        DB::raw('SUM(IF(sub_type="purchase_discount", final_total, 0)) as total_purchase_discount')
                    );

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereDate('transactions.transaction_date', '>=', $start_date)
                ->whereDate('transactions.transaction_date', '<=', $end_date);
        }

        if (empty($start_date) && ! empty($end_date)) {
            $query->whereDate('transactions.transaction_date', '<=', $end_date);
        }

        $sell_details = $query->first();

        $output['total_sell_discount'] = $sell_details->total_sell_discount;
        $output['total_purchase_discount'] = $sell_details->total_purchase_discount;

        return $output;
    }

    /**
     * Gives the total input tax for a business within the date range passed
     *
     * @param  int  $business_id
     * @param  string  $start_date default null
     * @param  string  $end_date default null
     * @return float
     */
    public function getInputTax($business_id, $start_date = null, $end_date = null, $location_id = null, $contact_id = null)
    {
        //Calculate purchase taxes
        $query1 = Transaction::where('transactions.business_id', $business_id)
                        ->leftjoin('tax_rates as T', 'transactions.tax_id', '=', 'T.id')
                        ->whereIn('type', ['purchase', 'purchase_return'])
                        ->whereNotNull('transactions.tax_id')
                        ->select(
                            DB::raw("SUM( IF(type='purchase', transactions.tax_amount, -1 * transactions.tax_amount) ) as transaction_tax"),
                            'T.name as tax_name',
                            'T.id as tax_id',
                            'T.is_tax_group'
                        );

        //Calculate purchase line taxes
        $query2 = Transaction::where('transactions.business_id', $business_id)
                        ->leftjoin('purchase_lines as pl', 'transactions.id', '=', 'pl.transaction_id')
                        ->leftjoin('tax_rates as T', 'pl.tax_id', '=', 'T.id')
                        ->where('type', 'purchase')
                        ->whereNotNull('pl.tax_id')
                        ->select(
                            DB::raw('SUM( (pl.quantity - pl.quantity_returned) * pl.item_tax ) as product_tax'),
                            'T.name as tax_name',
                            'T.id as tax_id',
                            'T.is_tax_group'
                        );

        //Check for permitted locations of a user
        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query1->whereIn('transactions.location_id', $permitted_locations);
            $query2->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query1->whereBetween(DB::raw('date(transaction_date)'), [$start_date, $end_date]);
            $query2->whereBetween(DB::raw('date(transaction_date)'), [$start_date, $end_date]);
        }

        if (! empty($location_id)) {
            $query1->where('transactions.location_id', $location_id);
            $query2->where('transactions.location_id', $location_id);
        }

        if (! empty($contact_id)) {
            $query1->where('transactions.contact_id', $contact_id);
            $query2->where('transactions.contact_id', $contact_id);
        }

        $transaction_tax_details = $query1->groupBy('T.id')
                                    ->get();

        $product_tax_details = $query2->groupBy('T.id')
                                    ->get();
        $tax_details = [];
        foreach ($transaction_tax_details as $transaction_tax) {
            $tax_details[$transaction_tax->tax_id]['tax_name'] = $transaction_tax->tax_name;
            $tax_details[$transaction_tax->tax_id]['tax_amount'] = $transaction_tax->transaction_tax;

            $tax_details[$transaction_tax->tax_id]['is_tax_group'] = false;
            if ($transaction_tax->is_tax_group == 1) {
                $tax_details[$transaction_tax->tax_id]['is_tax_group'] = true;
            }
        }

        foreach ($product_tax_details as $product_tax) {
            if (! isset($tax_details[$product_tax->tax_id])) {
                $tax_details[$product_tax->tax_id]['tax_name'] = $product_tax->tax_name;
                $tax_details[$product_tax->tax_id]['tax_amount'] = $product_tax->product_tax;

                $tax_details[$product_tax->tax_id]['is_tax_group'] = false;
                if ($product_tax->is_tax_group == 1) {
                    $tax_details[$product_tax->tax_id]['is_tax_group'] = true;
                }
            } else {
                $tax_details[$product_tax->tax_id]['tax_amount'] += $product_tax->product_tax;
            }
        }

        //If group tax add group tax details
        foreach ($tax_details as $key => $value) {
            if ($value['is_tax_group']) {
                $tax_details[$key]['group_tax_details'] = $this->groupTaxDetails($key, $value['tax_amount']);
            }
        }

        $output['tax_details'] = $tax_details;
        $output['total_tax'] = $transaction_tax_details->sum('transaction_tax') + $product_tax_details->sum('product_tax');

        return $output;
    }

    /**
     * Gives the total output tax for a business within the date range passed
     *
     * @param  int  $business_id
     * @param  string  $start_date default null
     * @param  string  $end_date default null
     * @return float
     */
    public function getOutputTax($business_id, $start_date = null, $end_date = null, $location_id = null, $contact_id = null)
    {
        //Calculate sell taxes
        $query1 = Transaction::where('transactions.business_id', $business_id)
                        ->leftjoin('tax_rates as T', 'transactions.tax_id', '=', 'T.id')
                        ->whereIn('type', ['sell', 'sell_return'])
                        ->whereNotNull('transactions.tax_id')
                        ->where('transactions.status', '=', 'final')
                        ->select(
                            DB::raw("SUM( IF(type='sell', transactions.tax_amount, -1 * transactions.tax_amount) ) as transaction_tax"),
                            'T.name as tax_name',
                            'T.id as tax_id',
                            'T.is_tax_group'
                        );

        //Calculate sell line taxes
        $query2 = Transaction::where('transactions.business_id', $business_id)
                        ->leftjoin('transaction_sell_lines as tsl', 'transactions.id', '=', 'tsl.transaction_id')
                        ->leftjoin('tax_rates as T', 'tsl.tax_id', '=', 'T.id')
                        ->where('type', 'sell')
                        ->whereNotNull('tsl.tax_id')
                        ->where('transactions.status', '=', 'final')
                        ->select(
                            DB::raw('SUM( (tsl.quantity - tsl.quantity_returned) * tsl.item_tax ) as product_tax'),
                            'T.name as tax_name',
                            'T.id as tax_id',
                            'T.is_tax_group'
                        );

        ///Check for permitted locations of a user
        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query1->whereIn('transactions.location_id', $permitted_locations);
            $query2->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query1->whereBetween(DB::raw('date(transaction_date)'), [$start_date, $end_date]);
            $query2->whereBetween(DB::raw('date(transaction_date)'), [$start_date, $end_date]);
        }

        if (! empty($location_id)) {
            $query1->where('transactions.location_id', $location_id);
            $query2->where('transactions.location_id', $location_id);
        }

        if (! empty($contact_id)) {
            $query1->where('transactions.contact_id', $contact_id);
            $query2->where('transactions.contact_id', $contact_id);
        }

        $transaction_tax_details = $query1->groupBy('T.id')
                                    ->get();

        $product_tax_details = $query2->groupBy('T.id')
                                    ->get();
        $tax_details = [];
        foreach ($transaction_tax_details as $transaction_tax) {
            $tax_details[$transaction_tax->tax_id]['tax_name'] = $transaction_tax->tax_name;
            $tax_details[$transaction_tax->tax_id]['tax_amount'] = $transaction_tax->transaction_tax;

            $tax_details[$transaction_tax->tax_id]['is_tax_group'] = false;
            if ($transaction_tax->is_tax_group == 1) {
                $tax_details[$transaction_tax->tax_id]['is_tax_group'] = true;
            }
        }

        foreach ($product_tax_details as $product_tax) {
            if (! isset($tax_details[$product_tax->tax_id])) {
                $tax_details[$product_tax->tax_id]['tax_name'] = $product_tax->tax_name;
                $tax_details[$product_tax->tax_id]['tax_amount'] = $product_tax->product_tax;

                $tax_details[$product_tax->tax_id]['is_tax_group'] = false;
                if ($product_tax->is_tax_group == 1) {
                    $tax_details[$product_tax->tax_id]['is_tax_group'] = true;
                }
            } else {
                $tax_details[$product_tax->tax_id]['tax_amount'] += $product_tax->product_tax;
            }
        }

        //If group tax add group tax details
        // foreach ($tax_details as $key => $value) {
        //     if ($value['is_tax_group']) {
        //         $tax_details[$key]['group_tax_details'] = $this->groupTaxDetails($key, $value['tax_amount']);
        //     }
        // }

        $output['tax_details'] = $tax_details;
        $output['total_tax'] = $transaction_tax_details->sum('transaction_tax') + $product_tax_details->sum('product_tax');

        return $output;
    }

    /**
     * Gives the total expense tax for a business within the date range passed
     *
     * @param  int  $business_id
     * @param  string  $start_date default null
     * @param  string  $end_date default null
     * @return float
     */
    public function getExpenseTax($business_id, $start_date = null, $end_date = null, $location_id = null, $contact_id = null)
    {
        //Calculate expense taxes
        $query = Transaction::where('transactions.business_id', $business_id)
                        ->leftjoin('tax_rates as T', 'transactions.tax_id', '=', 'T.id')
                        ->where('type', 'expense')
                        ->whereNotNull('transactions.tax_id')
                        ->select(
                            DB::raw('SUM(transactions.tax_amount) as transaction_tax'),
                            'T.name as tax_name',
                            'T.id as tax_id',
                            'T.is_tax_group'
                        );

        //Check for permitted locations of a user
        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereBetween(DB::raw('date(transaction_date)'), [$start_date, $end_date]);
        }

        if (! empty($location_id)) {
            $query->where('transactions.location_id', $location_id);
        }

        if (! empty($contact_id)) {
            $query->where('transactions.contact_id', $contact_id);
        }

        $transaction_tax_details = $query->groupBy('T.id')
                                    ->get();

        $tax_details = [];
        foreach ($transaction_tax_details as $transaction_tax) {
            $tax_details[$transaction_tax->tax_id]['tax_name'] = $transaction_tax->tax_name;
            $tax_details[$transaction_tax->tax_id]['tax_amount'] = $transaction_tax->transaction_tax;

            $tax_details[$transaction_tax->tax_id]['is_tax_group'] = false;
            if ($transaction_tax->is_tax_group == 1) {
                $tax_details[$transaction_tax->tax_id]['is_tax_group'] = true;
            }
        }

        //If group tax add group tax details
        foreach ($tax_details as $key => $value) {
            if ($value['is_tax_group']) {
                $tax_details[$key]['group_tax_details'] = $this->groupTaxDetails($key, $value['tax_amount']);
            }
        }

        $output['tax_details'] = $tax_details;
        $output['total_tax'] = $transaction_tax_details->sum('transaction_tax');

        return $output;
    }

    /**
     * Gives total sells of current FY month-wise
     *
     * @param  int  $business_id
     * @param  string  $start
     * @param  string  $end
     * @return Obj
     */
    public function getSellsCurrentFy($business_id, $start, $end)
    {
        $query = Transaction::leftjoin('transactions as SR', function ($join) {
            $join->on('SR.return_parent_id', '=', 'transactions.id')
                                    ->where('SR.type', 'sell_return');
        })
                            ->where('transactions.business_id', $business_id)
                            ->where('transactions.type', 'sell')
                            ->where('transactions.status', 'final')
                            // Até antes do dia seguinte: `$end` vem sem hora, e num BETWEEN o último dia parava em 00:00.
                            ->where('transactions.transaction_date', '>=', $start)
                            ->where('transactions.transaction_date', '<', \Carbon::parse($end)->addDay()->toDateString());

        //Check for permitted locations of a user
        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }

        $query->select(
            DB::raw("DATE_FORMAT(transactions.transaction_date, '%m-%Y') as yearmonth"),
            DB::raw('SUM( transactions.final_total - COALESCE(SR.final_total, 0)) as total_sells'),
            DB::raw("DATE_FORMAT(transactions.transaction_date, '%Y-%m-%d') as date"),
            'transactions.location_id'
        )->groupBy('transactions.location_id')
        ->groupBy(DB::raw('date(transactions.transaction_date)'));

        $sells = $query->get();

        return $sells;
    }

    /**
     * Retrives expense report
     *
     * @param  int  $business_id
     * @param  array  $filters
     * @param  string  $type = by_category (by_category or total)
     * @return Obj
     */
    public function getExpenseReport(
        $business_id,
        $filters = [],
        $type = 'by_category'
    ) {
        $query = Transaction::leftjoin('expense_categories AS ec', 'transactions.expense_category_id', '=', 'ec.id')
                            ->where('transactions.business_id', $business_id)
                            ->whereIn('type', ['expense', 'expense_refund']);
        // ->where('payment_status', 'paid');

        // $filters['permitted_locations'] = User::permitted_locations(): 'all' não filtra; uma lista
        // filtra, e lista VAZIA (nenhum local) não devolve nada. Antes lia-se um $permitted_locations
        // nunca definido e o filtro nunca rodava: quem só tinha um local via as despesas de todos.
        // Ausente = sem filtro, para chamador que não é de usuário.
        $permitted_locations = $filters['permitted_locations'] ?? null;
        if (is_array($permitted_locations)) {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }
       

        if (! empty($filters['location_id'])) {
            $query->where('transactions.location_id', $filters['location_id']);
        }

        if (! empty($filters['created_by'])) {
            $query->where('transactions.created_by', $filters['created_by']);
        }

        if (! empty($filters['expense_for'])) {
            $query->where('transactions.expense_for', $filters['expense_for']);
        }

        if (isset($filters['expense_for_pessoas'])) {
            $query->whereIn('transactions.expense_for', $filters['expense_for_pessoas']);
        }

        if (! empty($filters['category'])) {
            $query->where('ec.id', $filters['category']);
        }

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $query->whereBetween(DB::raw('date(transaction_date)'), [$filters['start_date'],
                $filters['end_date'], ]);
        }

        //Check tht type of report and return data accordingly
        if ($type == 'by_category') {
            $expenses = $query->select(
                DB::raw("SUM( IF(transactions.type='expense_refund', -1 * final_total, final_total) ) as total_expense"),
                'ec.name as category'
            )
                        ->groupBy('expense_category_id')
                        ->get();
        } elseif ($type == 'total') {
            $expenses = $query->select(
                DB::raw("SUM( IF(transactions.type='expense_refund', -1 * final_total, final_total) ) as total_expense")
            )
                        ->first();
        }

        return $expenses;
    }

    /**
     * Get total paid amount for a transaction
     *
     * @param  int  $transaction_id
     * @return int
     */
    public function getTotalPaid($transaction_id)
    {
        $total_paid = TransactionPayment::where('transaction_id', $transaction_id)
                ->select(DB::raw('SUM(IF( is_return = 0, amount, amount*-1))as total_paid'))
                ->first()
                ->total_paid;

        return $total_paid;
    }

    /**
     * Calculates the payment status and returns back.
     *
     * @param  int  $transaction_id
     * @param  float  $final_amount = null
     * @return string
     */
    public function calculatePaymentStatus($transaction_id, $final_amount = null)
    {
        $total_paid = $this->getTotalPaid($transaction_id);

        if (is_null($final_amount)) {
            $final_amount = Transaction::find($transaction_id)->final_total;
        }

        $status = 'due';
        if ($final_amount <= $total_paid) {
            $status = 'paid';
        } elseif ($total_paid > 0 && $final_amount > $total_paid) {
            $status = 'partial';
        }

        return $status;
    }

    /**
     * Update the payment status for purchase or sell transactions. Returns
     * the status
     *
     * @param  int  $transaction_id
     * @return string
     */
    public function updatePaymentStatus($transaction_id, $final_amount = null)
    {
        $status = $this->calculatePaymentStatus($transaction_id, $final_amount);

        $transaction = Transaction::find($transaction_id);
        // UC-SH-19: venda recebida pelo Financeiro (baixa sem transaction_payments) não volta a `due`
        // quando o núcleo recalcula. Só segura a situação que o Financeiro gravou e ainda sustenta.
        // US-FIN-096: vale também para a compra e a despesa pagas pelo Financeiro.
        if (in_array($transaction->type, ['sell', 'purchase', 'expense'], true)) {
            $status = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->manter(
                (int) $transaction->business_id,
                (int) $transaction->id,
                (string) $transaction->payment_status,
                $status,
                $final_amount ?? $transaction->final_total,
            );
        }
        $transaction->payment_status = $status;
        $transaction->save();

        $moduleUtil = new ModuleUtil();

        $moduleUtil->getModuleData('after_payment_status_updated', ['transaction' => $transaction]);

        return $status;
    }

    /**
     * Purchase currency details
     *
     * @param  int  $business_id
     * @return object
     */
    public function purchaseCurrencyDetails($business_id)
    {
        $business = Business::find($business_id);
        $output = ['purchase_in_diff_currency' => false,
            'p_exchange_rate' => 1,
            'decimal_seperator' => '.',
            'thousand_seperator' => ',',
            'symbol' => '',
        ];

        //Check if diff currency is used or not.
        if ($business->purchase_in_diff_currency == 1) {
            $output['purchase_in_diff_currency'] = true;
            $output['p_exchange_rate'] = $business->p_exchange_rate;

            $currency_id = $business->purchase_currency_id;
        } else {
            $output['purchase_in_diff_currency'] = false;
            $output['p_exchange_rate'] = 1;
            $currency_id = $business->currency_id;
        }

        $currency = Currency::find($currency_id);
        $output['thousand_separator'] = $currency->thousand_separator;
        $output['decimal_separator'] = $currency->decimal_separator;
        $output['symbol'] = $currency->symbol;
        $output['code'] = $currency->code;
        $output['name'] = $currency->currency;

        return (object) $output;
    }

    /**
     * Pay contact due at once
     *
     * @param  TransactionPayment  $parent_payment
     * @param  string  $type
     * @param  array{partes: list<array<string, mixed>>, sobra: int}|null  $plano  como a dívida se divide (venda)
     * @return float|int  o que sobrou do recebimento
     */
    public function payAtOnce($parent_payment, $type, ?array $plano = null)
    {

        // UC-VLOJ-10..12: receber da cliente baixa também o título do Financeiro. Compra segue o caminho de antes.
        if ($type == 'sell' && app(\App\Services\Loja\RecebimentoDaDivida::class)->ligada((int) $parent_payment->business_id)) {
            return app(\App\Services\Loja\RecebimentoDaDivida::class)->distribuir($parent_payment, $plano);
        }

        //Get all unpaid transaction for the contact
        $types = ['opening_balance', $type];

        if ($type == 'purchase_return') {
            $types = [$type];
        }

        $due_transactions = Transaction::where('contact_id', $parent_payment->payment_for)
                                ->whereIn('type', $types)
                                ->where('payment_status', '!=', 'paid')
                                ->whereRaw(\App\Services\Pessoas\LojasDaPessoa::sql())
                                ->orderBy('transaction_date', 'asc')
                                ->get();

        $total_amount = $parent_payment->amount;
        $financeiro = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);

        if ($due_transactions->count()) {
            foreach ($due_transactions as $transaction) {
                $transaction_before = $transaction->replicate();
                //If sell check status is final
                if ($transaction->type == 'sell' && $transaction->status != 'final') {
                    continue;
                }
                if ($total_amount > 0) {
                    // O que o Financeiro já recebeu, compensou ou agrupou não se paga de novo aqui (US-FIN-096).
                    $due = $financeiro->falta((int) $transaction->business_id, (int) $transaction->id, $transaction->final_total) / 100;
                    if ($due <= 0) {
                        continue;
                    }

                    $now = \Carbon::now()->toDateTimeString();

                    $array = [
                        'transaction_id' => $transaction->id,
                        'business_id' => $parent_payment->business_id,
                        'method' => $parent_payment->method,
                        'transaction_no' => $parent_payment->method,
                        'card_transaction_number' => $parent_payment->card_transaction_number,
                        'card_number' => $parent_payment->card_number,
                        'card_type' => $parent_payment->card_type,
                        'card_holder_name' => $parent_payment->card_holder_name,
                        'card_month' => $parent_payment->card_month,
                        'card_year' => $parent_payment->card_year,
                        'card_security' => $parent_payment->card_security,
                        'cheque_number' => $parent_payment->cheque_number,
                        'bank_account_number' => $parent_payment->bank_account_number,
                        'paid_on' => $parent_payment->paid_on,
                        'created_by' => $parent_payment->created_by,
                        'payment_for' => $parent_payment->payment_for,
                        'parent_id' => $parent_payment->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    $prefix_type = 'purchase_payment';
                    if (in_array($transaction->type, ['sell', 'sell_return'])) {
                        $prefix_type = 'sell_payment';
                    }
                    $ref_count = $this->setAndGetReferenceCount($prefix_type, $parent_payment->business_id);
                    //Generate reference number
                    $payment_ref_no = $this->generateReferenceNumber($prefix_type, $ref_count, $parent_payment->business_id);
                    $array['payment_ref_no'] = $payment_ref_no;

                    if ($due <= $total_amount) {
                        $array['amount'] = $due;
                        // Antes de mudar a situação e um a um: é a criação que baixa o título no Financeiro (US-FIN-096).
                        TransactionPayment::create($array);

                        //Update transaction status to paid
                        $transaction->payment_status = 'paid';
                        $transaction->save();

                        if ($transaction->type == 'sell') {
                            $moduleUtil = new ModuleUtil();
                            $moduleUtil->getModuleData('after_sale_saved', ['transaction' => $transaction, 'input' => []]);
                        }

                        $total_amount = $total_amount - $due;

                        $this->activityLog($transaction, 'payment_edited', $transaction_before);
                    } else {
                        $array['amount'] = $total_amount;
                        TransactionPayment::create($array);

                        //Update transaction status to partial
                        $transaction->payment_status = 'partial';
                        $transaction->save();
                        $total_amount = 0;
                        $this->activityLog($transaction, 'payment_edited', $transaction_before);

                        break;
                    }
                }
            }
        }

        return $total_amount;
    }

    /**
     * Add a mapping between purchase & sell lines.
     * NOTE: Don't use request variable here, request variable don't exist while adding
     * dummybusiness via command line
     *
     * @param  array  $business
     * @param  array  $transaction_lines
     * @param  string  $mapping_type = purchase (purchase or stock_adjustment)
     * @param  bool  $check_expiry = true
     * @param  int  $purchase_line_id (default: null)
     * @return object
     */
    public function mapPurchaseSell($business, $transaction_lines, $mapping_type = 'purchase', $check_expiry = true, $purchase_line_id = null)
    {
        if (empty($transaction_lines)) {
            return false;
        }

        if (! empty($business['pos_settings']) && ! is_array($business['pos_settings'])) {
            $business['pos_settings'] = json_decode($business['pos_settings'], true);
        }
        $allow_overselling = ! empty($business['pos_settings']['allow_overselling']) ?
                            true : false;

        //Set flag to check for expired items during SELLING only.
        $stop_selling_expired = false;
        if ($check_expiry) {
            if (session()->has('business') && request()->session()->get('business')['enable_product_expiry'] == 1 && request()->session()->get('business')['on_product_expiry'] == 'stop_selling') {
                if ($mapping_type == 'purchase') {
                    $stop_selling_expired = true;
                }
            }
        }

        $regras = app(\App\Services\Suprimentos\RegrasDeSuprimentos::class);
        $semVencido = $mapping_type === 'production_purchase' && empty($purchase_line_id) && $regras->ligada((int) $business['id'], 'vencido_nao_entra_na_fabricacao');
        $vencePrimeiro = $regras->ligada((int) $business['id'], 'vence_primeiro_sai_primeiro');
        // US-ESTOQUE-012: o que está bloqueado, sem conferência ou com terceiro não sai (só a perda, por ajuste).
        if ($mapping_type !== 'stock_adjustment') {
            app(\App\Services\Suprimentos\MercadoriaPresa::class)->exigirLivre((int) $business['id'], (int) $business['location_id'], $transaction_lines);
        }
        // US-ESTOQUE-091: o prazo de validade que o cliente da venda aceita, por linha.
        $prazo_do_cliente = app(\App\Services\Suprimentos\PrazoDoCliente::class);
        $prazos = $mapping_type === 'purchase' ? $prazo_do_cliente->dasLinhas((int) $business['id'], $transaction_lines) : [];
        $qty_selling = null;
        foreach ($transaction_lines as $line) {
            //Check if stock is not enabled then no need to assign purchase & sell.
            //Kit não é casado com compra: quem é casado são as linhas dos componentes (D-30).
            $product = Product::find($line->product_id);
            if (empty($product) || ! $this->temSaldoProprio($product)) {
                continue;
            }

            $qty_sum_query = $this->get_pl_quantity_sum_string('PL');

            //Get purchase lines, only for products with enable stock.
            $query = Transaction::join('purchase_lines AS PL', 'transactions.id', '=', 'PL.transaction_id')
                ->where('transactions.business_id', $business['id'])
                ->where('transactions.location_id', $business['location_id'])
                ->whereIn('transactions.type', ['purchase', 'purchase_transfer',
                    'opening_stock', 'production_purchase', ])
                ->where('transactions.status', 'received')
                ->whereRaw("( $qty_sum_query ) < PL.quantity")
                ->where('PL.product_id', $line->product_id)
                ->where('PL.variation_id', $line->variation_id);

            //If product expiry is enabled then check for on expiry conditions
            if ($stop_selling_expired && empty($purchase_line_id)) {
                $stop_before = request()->session()->get('business')['stop_selling_before'];
                $expiry_date = \Carbon::today()->addDays((int) $stop_before)->toDateString();
                $query->where(function ($q) use ($expiry_date) {
                    $q->whereNull('PL.exp_date')
                        ->orWhereRaw('PL.exp_date > ?', [$expiry_date]);
                });
            }

            // US-ESTOQUE-014: vencido não vira insumo. A data do lote ainda vale no próprio dia.
            $vencidos = $semVencido ? (clone $query)->where('PL.exp_date', '<', \Carbon::today()->toDateString()) : null;
            if ($semVencido) {
                $query->where(fn ($q) => $q->whereNull('PL.exp_date')->orWhere('PL.exp_date', '>=', \Carbon::today()->toDateString()));
            }

            //If lot number present consider only lot number purchase line
            if (! empty($line->lot_no_line_id)) {
                $query->where('PL.id', $line->lot_no_line_id);
            }

            //If purchase_line_id is given consider only that purchase line
            if (! empty($purchase_line_id)) {
                $query->where('PL.id', $purchase_line_id);
            }

            $prazo = $prazos[(int) $line->id] ?? null;
            $curtos = $prazo === null ? null : $prazo_do_cliente->separar($query, (int) $business['id'], (int) $line->variation_id, $prazo);

            // US-ESTOQUE-009: com a regra da empresa, o lote que vence antes sai antes; sem validade, por último.
            if ($vencePrimeiro) {
                $query->orderByRaw('PL.exp_date IS NULL')->orderBy('PL.exp_date');
            }
            //Sort according to LIFO or FIFO
            if ($business['accounting_method'] == 'lifo') {
                $query = $query->orderBy('transaction_date', 'desc');
            } else {
                $query = $query->orderBy('transaction_date', 'asc');
            }

            $rows = $query->select(
                'PL.id as purchase_lines_id',
                DB::raw("(PL.quantity - ( $qty_sum_query )) AS quantity_available"),
                'PL.quantity_sold as quantity_sold',
                'PL.quantity_adjusted as quantity_adjusted',
                'PL.quantity_returned as quantity_returned',
                'PL.mfg_quantity_used as mfg_quantity_used',
                'transactions.invoice_no'
                    )->get();
            $rows = $this->lotesComSaldoDeAgora($rows, $qty_sum_query);

            $purchase_sell_map = [];
            // UC-EST-23: zerado a cada linha. Sem isto a ligação da 1ª linha era gravada de novo a cada
            // linha seguinte, e excluir o ajuste soltava o lote várias vezes.
            $purchase_adjustment_map = [];

            //Iterate over the rows, assign the purchase line to sell lines.
            $qty_selling = $line->quantity;
            foreach ($rows as $k => $row) {
                $qty_allocated = 0;

                //Check if qty_available is more or equal
                if ($qty_selling <= $row->quantity_available) {
                    $qty_allocated = $qty_selling;
                    $qty_selling = 0;
                } else {
                    $qty_selling = $qty_selling - $row->quantity_available;
                    $qty_allocated = $row->quantity_available;
                }

                //Check for sell mapping or stock adjsutment mapping
                if ($mapping_type == 'stock_adjustment') {
                    //Mapping of stock adjustment
                    if ($qty_allocated != 0) {
                        $purchase_adjustment_map[] =
                            ['stock_adjustment_line_id' => $line->id,
                                'purchase_line_id' => $row->purchase_lines_id,
                                'quantity' => $qty_allocated,
                                'created_at' => \Carbon::now(),
                                'updated_at' => \Carbon::now(),
                            ];

                        //Update purchase line
                        PurchaseLine::where('id', $row->purchase_lines_id)
                            ->update(['quantity_adjusted' => $row->quantity_adjusted + $qty_allocated]);
                    }
                } elseif ($mapping_type == 'purchase') {
                    //Mapping of purchase
                    if ($qty_allocated != 0) {
                        $purchase_sell_map[] = ['sell_line_id' => $line->id,
                            'purchase_line_id' => $row->purchase_lines_id,
                            'quantity' => $qty_allocated,
                            'created_at' => \Carbon::now(),
                            'updated_at' => \Carbon::now(),
                        ];
                        //Update purchase line
                        PurchaseLine::where('id', $row->purchase_lines_id)
                            ->update(['quantity_sold' => $row->quantity_sold + $qty_allocated]);
                    }
                } elseif ($mapping_type == 'production_purchase') {
                    //Mapping of purchase
                    if ($qty_allocated != 0) {
                        $purchase_sell_map[] = ['sell_line_id' => $line->id,
                            'purchase_line_id' => $row->purchase_lines_id,
                            'quantity' => $qty_allocated,
                            'created_at' => \Carbon::now(),
                            'updated_at' => \Carbon::now(),
                        ];

                        //Update purchase line
                        PurchaseLine::where('id', $row->purchase_lines_id)
                            ->update(['mfg_quantity_used' => $row->mfg_quantity_used + $qty_allocated]);
                    }
                }

                if ($qty_selling == 0) {
                    break;
                }
            }

            if (! ($qty_selling == 0 || is_null($qty_selling))) {
                //If overselling not allowed through exception else create mapping with blank purchase_line_id
                $soVencido = $vencidos !== null && $vencidos->exists();
                $recusaDoPrazo = $curtos === null ? null : $prazo_do_cliente->recusa($curtos, $qty_sum_query, (int) $line->variation_id, (float) $qty_selling, (int) $prazo);
                if (! $allow_overselling || $soVencido || $recusaDoPrazo !== null) {
                    $variation = Variation::find($line->variation_id);
                    $mismatch_name = $product->name;
                    if (! empty($variation->sub_sku)) {
                        $mismatch_name .= ' '.'SKU: '.$variation->sub_sku;
                    }
                    if (! empty($qty_selling)) {
                        $mismatch_name .= ' '.'Quantity: '.abs($qty_selling);
                    }

                    if ($recusaDoPrazo !== null) {
                        $mismatch_error = $recusaDoPrazo;
                    } elseif ($mapping_type == 'purchase') {
                        // UC-VLOJ-809: em português, com a loja, e o número da condicional quando a peça está com uma cliente.
                        $mismatch_error = app(\App\Services\Loja\FaltaDeSaldo::class)
                            ->mensagem((int) $business['id'], (int) $business['location_id'], (int) $line->variation_id, round(abs((float) $qty_selling), 4));

                        if ($stop_selling_expired) {
                            $mismatch_error .= ' '.__('lang_v1.available_stock_expired');
                        }
                    } elseif ($mapping_type == 'stock_adjustment') {
                        $mismatch_error = trans(
                            'messages.purchase_stock_adjustment_mismatch_exception',
                            ['product' => $mismatch_name]
                        );
                    } else {
                        $mismatch_error = trans(
                            'lang_v1.quantity_mismatch_exception',
                            ['product' => $mismatch_name]
                        );
                        if ($soVencido) {
                            $mismatch_error .= ' Lote vencido não é usado na fabricação.';
                        }
                    }

                    $business_name = optional(Business::find($business['id']))->name;
                    $location_name = optional(BusinessLocation::find($business['location_id']))->name;
                    \Log::emergency($mismatch_error.' Business: '.$business_name.' Location: '.$location_name);
                    // Passa a variação que falhou pro frontend contornar a linha exata.
                    throw new PurchaseSellMismatch($mismatch_error, $line->variation_id ? (int) $line->variation_id : null,
                        $recusaDoPrazo !== null ? 'Falta lote com a validade que este cliente aceita.' : null);
                } else {
                    //Mapping with no purchase line
                    $sem_lote = [
                        'purchase_line_id' => 0,
                        'quantity' => $qty_selling,
                        'created_at' => \Carbon::now(),
                        'updated_at' => \Carbon::now(),
                    ];
                    // UC-EST-23: a linha do ajuste não é linha de venda; gravar o id dela em `sell_line_id`
                    // apontava para uma venda qualquer.
                    if ($mapping_type == 'stock_adjustment') {
                        $purchase_adjustment_map[] = ['stock_adjustment_line_id' => $line->id] + $sem_lote;
                    } else {
                        $purchase_sell_map[] = ['sell_line_id' => $line->id] + $sem_lote;
                    }
                }
            }

            //Insert the mapping
            if (! empty($purchase_adjustment_map)) {
                TransactionSellLinesPurchaseLines::insert($purchase_adjustment_map);
            }
            if (! empty($purchase_sell_map)) {
                TransactionSellLinesPurchaseLines::insert($purchase_sell_map);
            }
        }
        app(\App\Services\Estoque\CustoDaTransferencia::class)->dasLinhas((int) $business['id'], $mapping_type, $transaction_lines);
    }

    /**
     * Relê os lotes escolhidos travando cada um (UC-VLOJ-25). A leitura acima é a do começo da transação: com dois
     * caixas na última peça, o segundo ainda via o lote cheio, gravava e o estoque ia a −1. Aqui ele espera o
     * primeiro confirmar e lê o que sobrou. A trava é pela chave primária, só nos lotes desta variação e loja.
     *
     * @param  \Illuminate\Support\Collection<int, mixed>  $rows
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    private function lotesComSaldoDeAgora($rows, string $qty_sum_query)
    {
        if ($rows->isEmpty()) {
            return $rows;
        }
        $agora = DB::table('purchase_lines as PL')->whereIn('PL.id', $rows->pluck('purchase_lines_id')->all())->orderBy('PL.id')->lockForUpdate()
            ->get(['PL.id', 'PL.quantity_sold', 'PL.quantity_adjusted', 'PL.quantity_returned', 'PL.mfg_quantity_used',
                DB::raw("(PL.quantity - ( {$qty_sum_query} )) AS quantity_available")])->keyBy('id');

        return $rows->filter(function ($row) use ($agora) {
            $lote = $agora->get($row->purchase_lines_id);
            foreach (['quantity_sold', 'quantity_adjusted', 'quantity_returned', 'mfg_quantity_used', 'quantity_available'] as $campo) {
                $row->{$campo} = $lote->{$campo} ?? 0;
            }

            return $row->quantity_available > 0;
        })->values();
    }

    /**
     * F => D (Delete all mapping lines, decrease the qty sold.)
     * D => F (Call the mapPurchaseSell function)
     * F => F (Check for quantity of existing product, call mapPurchase for new products.)
     *
     * @param  string  $status_before
     * @param  object  $transaction
     * @param  array  $business
     * @param  array  $deleted_line_ids = [] //deleted sell lines ids.
     * @return void
     */
    public function adjustMappingPurchaseSell(
        $status_before,
        $transaction,
        $business,
        $deleted_line_ids = []
    ) {
        if ($status_before == 'final' && $transaction->status == 'draft') {
            //Get sell lines used for the transaction.
            $sell_purchases = Transaction::join('transaction_sell_lines AS SL', 'transactions.id', '=', 'SL.transaction_id')
                    ->join('transaction_sell_lines_purchase_lines as TSP', 'SL.id', '=', 'TSP.sell_line_id')
                    ->where('transactions.id', $transaction->id)
                    ->select('TSP.purchase_line_id', 'TSP.quantity', 'TSP.id')
                    ->get()
                    ->toArray();

            //Included the deleted sell lines
            if (! empty($deleted_line_ids)) {
                $deleted_sell_purchases = TransactionSellLinesPurchaseLines::whereIn('sell_line_id', $deleted_line_ids)
                            ->select('purchase_line_id', 'quantity', 'id')
                            ->get()
                            ->toArray();

                $sell_purchases = $sell_purchases + $deleted_sell_purchases;
            }

            //TODO: Optimize the query to take our of loop.
            $sell_purchase_ids = [];
            if (! empty($sell_purchases)) {
                //Decrease the quantity sold of products
                foreach ($sell_purchases as $row) {
                    PurchaseLine::where('id', $row['purchase_line_id'])
                        ->decrement('quantity_sold', $row['quantity']);

                    $sell_purchase_ids[] = $row['id'];
                }

                //Delete the lines.
                TransactionSellLinesPurchaseLines::whereIn('id', $sell_purchase_ids)
                    ->delete();
            }
        } elseif ($status_before == 'draft' && $transaction->status == 'final') {
            $this->mapPurchaseSell($business, $transaction->sell_lines, 'purchase');
        } elseif ($status_before == 'final' && $transaction->status == 'final') {
            //Handle deleted line
            if (! empty($deleted_line_ids)) {
                $deleted_sell_purchases = TransactionSellLinesPurchaseLines::whereIn('sell_line_id', $deleted_line_ids)
                            ->select('sell_line_id', 'quantity')
                            ->get();
                if (! empty($deleted_sell_purchases)) {
                    foreach ($deleted_sell_purchases as $value) {
                        $this->mapDecrementPurchaseQuantity($value->sell_line_id, $value->quantity);
                    }
                }
            }

            //Check for update quantity, new added rows, deleted rows.
            $sell_purchases = Transaction::join('transaction_sell_lines AS SL', 'transactions.id', '=', 'SL.transaction_id')
                    ->leftjoin('transaction_sell_lines_purchase_lines as TSP', 'SL.id', '=', 'TSP.sell_line_id')
                    ->where('transactions.id', $transaction->id)
                    ->select(
                        'TSP.id as slpl_id',
                        'TSP.purchase_line_id',
                        'TSP.quantity AS tsp_quantity',
                        'TSP.id as tsp_id',
                        'SL.*'
                    )
                    ->get();

            $deleted_sell_lines = [];
            $new_sell_lines = [];
            $processed_sell_lines = [];

            foreach ($sell_purchases as $line) {
                if (empty($line->slpl_id)) {
                    $new_sell_lines[] = $line;
                } else {
                    //Skip if already processed.
                    if (in_array($line->slpl_id, $processed_sell_lines)) {
                        continue;
                    }
                    $processed_sell_lines[] = $line->slpl_id;

                    $total_sold_entry = TransactionSellLinesPurchaseLines::where('sell_line_id', $line->id)
                        ->select(DB::raw('SUM(quantity) AS quantity'))
                        ->first();

                    if ($total_sold_entry->quantity != $line->quantity) {
                        if ($line->quantity > $total_sold_entry->quantity) {
                            //If quantity is increased add it to new sell lines by decreasing tsp_quantity
                            $line_temp = $line;
                            $line_temp->quantity = $line_temp->quantity - $total_sold_entry->quantity;
                            $new_sell_lines[] = $line_temp;
                        } elseif ($line->quantity < $total_sold_entry->quantity) {
                            $decrement_qty = $total_sold_entry->quantity - $line->quantity;

                            $this->mapDecrementPurchaseQuantity($line->id, $decrement_qty);
                        }
                    }
                }
            }

            //Add mapping for new sell lines and for incremented quantity
            if (! empty($new_sell_lines)) {
                $this->mapPurchaseSell($business, $new_sell_lines);
            }
        }
    }

    /**
     * Decrease the purchase quantity from
     * transaction_sell_lines_purchase_lines and purchase_lines.quantity_sold
     *
     * @param  int  $sell_line_id
     * @param  int  $decrement_qty
     * @return void
     */
    private function mapDecrementPurchaseQuantity($sell_line_id, $decrement_qty)
    {
        $sell_purchase_line = TransactionSellLinesPurchaseLines::where('sell_line_id', $sell_line_id)
                                ->orderBy('id', 'desc')
                                ->get();

        foreach ($sell_purchase_line as $row) {
            if ($row->quantity > $decrement_qty) {
                PurchaseLine::where('id', $row->purchase_line_id)
                    ->decrement('quantity_sold', $decrement_qty);

                $row->quantity = $row->quantity - $decrement_qty;
                $row->save();
                break;
            }

            // UC-EST-24: a ligação inteira sai; o lote devolve só o que ela tinha (antes devolvia o
            // corte todo, e o lote ficava com venda negativa).
            PurchaseLine::where('id', $row->purchase_line_id)
                ->decrement('quantity_sold', $row->quantity);
            $row->delete();

            $decrement_qty = $decrement_qty - $row->quantity;
            if ($decrement_qty <= 0) {
                break;
            }
        }
    }

    /**
     * Decrement quantity adjusted in product line according to
     * transaction_sell_lines_purchase_lines
     * Used in delete of stock adjustment
     *
     * @param  array  $line_ids
     * @return bool
     */
    public function mapPurchaseQuantityForDeleteStockAdjustment($line_ids)
    {
        if (empty($line_ids)) {
            return true;
        }

        $map_line = TransactionSellLinesPurchaseLines::whereIn('stock_adjustment_line_id', $line_ids)
                            ->orderBy('id', 'desc')
                            ->get();

        foreach ($map_line as $row) {
            PurchaseLine::where('id', $row->purchase_line_id)
                ->decrement('quantity_adjusted', $row->quantity);
        }

        //Delete the tslp line.
        TransactionSellLinesPurchaseLines::whereIn('stock_adjustment_line_id', $line_ids)
            ->delete();

        return true;
    }

    /**
     * Adjust the existing mapping between purchase & sell on edit of
     * purchase
     *
     * @param  string  $before_status
     * @param  object  $transaction
     * @param  object  $delete_purchase_lines
     * @return void
     */
    public function adjustMappingPurchaseSellAfterEditingPurchase($before_status, $transaction, $delete_purchase_lines)
    {
        if ($before_status == 'received' && $transaction->status == 'received') {
            //Check if there is some irregularities between purchase & sell and make appropiate adjustment.

            //Get all purchase line having irregularities.
            $purchase_lines = Transaction::join(
                'purchase_lines AS PL',
                'transactions.id',
                '=',
                'PL.transaction_id'
            )
                    ->join(
                        'transaction_sell_lines_purchase_lines AS TSPL',
                        'PL.id',
                        '=',
                        'TSPL.purchase_line_id'
                    )
                    ->groupBy('TSPL.purchase_line_id')
                    ->where('transactions.id', $transaction->id)
                    ->havingRaw('SUM(TSPL.quantity) > MAX(PL.quantity)')
                    ->select(['TSPL.purchase_line_id AS id',
                        DB::raw('SUM(TSPL.quantity) AS tspl_quantity'),
                        DB::raw('MAX(PL.quantity) AS pl_quantity'),
                    ])
                    ->get()
                    ->toArray();
        } elseif ($before_status == 'received' && $transaction->status != 'received') {
            //Delete sell for those & add new sell or throw error.
            $purchase_lines = Transaction::join(
                'purchase_lines AS PL',
                'transactions.id',
                '=',
                'PL.transaction_id'
            )
                    ->join(
                        'transaction_sell_lines_purchase_lines AS TSPL',
                        'PL.id',
                        '=',
                        'TSPL.purchase_line_id'
                    )
                    ->groupBy('TSPL.purchase_line_id')
                    ->where('transactions.id', $transaction->id)
                    ->select(['TSPL.purchase_line_id AS id',
                        DB::raw('MAX(PL.quantity) AS pl_quantity'),
                    ])
                    ->get()
                    ->toArray();
        } else {
            return true;
        }

        //Get detail of purchase lines deleted
        if (! empty($delete_purchase_lines)) {
            $purchase_lines = $delete_purchase_lines->toArray() + $purchase_lines;
        }

        //All sell lines & Stock adjustment lines.
        $sell_lines = [];
        $stock_adjustment_lines = [];
        foreach ($purchase_lines as $purchase_line) {
            $tspl_quantity = isset($purchase_line['tspl_quantity']) ? $purchase_line['tspl_quantity'] : 0;
            $pl_quantity = isset($purchase_line['pl_quantity']) ? $purchase_line['pl_quantity'] : $purchase_line['quantity'];

            $extra_sold = abs($tspl_quantity - $pl_quantity);

            //Decrease the quantity from transaction_sell_lines_purchase_lines or delete it if zero
            $tspl = TransactionSellLinesPurchaseLines::where('purchase_line_id', $purchase_line['id'])
                ->leftjoin(
                    'transaction_sell_lines AS SL',
                    'transaction_sell_lines_purchase_lines.sell_line_id',
                    '=',
                    'SL.id'
                )
                ->leftjoin(
                    'stock_adjustment_lines AS SAL',
                    'transaction_sell_lines_purchase_lines.stock_adjustment_line_id',
                    '=',
                    'SAL.id'
                )
                ->orderBy('transaction_sell_lines_purchase_lines.id', 'desc')
                ->select(['SL.product_id AS sell_product_id',
                    'SL.variation_id AS sell_variation_id',
                    'SL.id AS sell_line_id',
                    'SAL.product_id AS adjust_product_id',
                    'SAL.variation_id AS adjust_variation_id',
                    'SAL.id AS adjust_line_id',
                    'transaction_sell_lines_purchase_lines.quantity',
                    'transaction_sell_lines_purchase_lines.purchase_line_id', 'transaction_sell_lines_purchase_lines.id as tslpl_id', ])
                ->get();

            foreach ($tspl as $row) {
                if ($row->quantity <= $extra_sold) {
                    if (! empty($row->sell_line_id)) {
                        $sell_lines[] = (object) ['id' => $row->sell_line_id,
                            'quantity' => $row->quantity,
                            'product_id' => $row->sell_product_id,
                            'variation_id' => $row->sell_variation_id,
                        ];
                        PurchaseLine::where('id', $row->purchase_line_id)
                            ->decrement('quantity_sold', $row->quantity);
                    } else {
                        $stock_adjustment_lines[] =
                            (object) ['id' => $row->adjust_line_id,
                                'quantity' => $row->quantity,
                                'product_id' => $row->adjust_product_id,
                                'variation_id' => $row->adjust_variation_id,
                            ];
                        PurchaseLine::where('id', $row->purchase_line_id)
                            ->decrement('quantity_adjusted', $row->quantity);
                    }

                    $extra_sold = $extra_sold - $row->quantity;
                    TransactionSellLinesPurchaseLines::where('id', $row->tslpl_id)->delete();
                } else {
                    if (! empty($row->sell_line_id)) {
                        $sell_lines[] = (object) ['id' => $row->sell_line_id,
                            'quantity' => $extra_sold,
                            'product_id' => $row->sell_product_id,
                            'variation_id' => $row->sell_variation_id,
                        ];
                        PurchaseLine::where('id', $row->purchase_line_id)
                            ->decrement('quantity_sold', $extra_sold);
                    } else {
                        $stock_adjustment_lines[] =
                            (object) ['id' => $row->adjust_line_id,
                                'quantity' => $extra_sold,
                                'product_id' => $row->adjust_product_id,
                                'variation_id' => $row->adjust_variation_id,
                            ];

                        PurchaseLine::where('id', $row->purchase_line_id)
                            ->decrement('quantity_adjusted', $extra_sold);
                    }

                    TransactionSellLinesPurchaseLines::where('id', $row->tslpl_id)->update(['quantity' => $row->quantity - $extra_sold]);

                    $extra_sold = 0;
                }

                if ($extra_sold == 0) {
                    break;
                }
            }
        }

        $business = Business::find($transaction->business_id)->toArray();
        $business['location_id'] = $transaction->location_id;

        //Allocate the sold lines to purchases.
        if (! empty($sell_lines)) {
            $sell_lines = (object) $sell_lines;
            $this->mapPurchaseSell($business, $sell_lines, 'purchase');
        }

        //Allocate the stock adjustment lines to purchases.
        if (! empty($stock_adjustment_lines)) {
            $stock_adjustment_lines = (object) $stock_adjustment_lines;
            $this->mapPurchaseSell($business, $stock_adjustment_lines, 'stock_adjustment');
        }
    }

    /**
     * Check if transaction can be edited based on business     transaction_edit_days
     *
     * @param  int/object $transaction
     * @param  int|string|null  $edit_duration  texto numérico vem de sessão gravada antes do UC-EMP-30
     * @return bool
     */
    public function canBeEdited($transaction, $edit_duration)
    {
        if (! is_object($transaction)) {
            $transaction = Transaction::find($transaction);
        }
        if (empty($transaction)) {
            return false;
        }

        $date = \Carbon::parse($transaction->transaction_date)
                    ->addDays((int) $edit_duration);

        $today = today();

        if ($date->gte($today)) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Calculates total stock on the given date
     *
     * @param  int  $business_id
     * @param  string  $date
     * @param  int  $location_id
     * @param  bool  $is_opening = false
     * @return float
     */
    public function getOpeningClosingStock($business_id, $date, $location_id, $is_opening = false, $by_sale_price = false, $filters = [], $permitted_locations = null)
    {
        $query = PurchaseLine::join(
            'transactions as purchase',
            'purchase_lines.transaction_id',
            '=',
            'purchase.id'
        )
        ->where('purchase.type', '!=', 'purchase_order')
        ->where('purchase.business_id', $business_id);

        $price_query_part = '(purchase_lines.purchase_price + 
                            COALESCE(purchase_lines.item_tax, 0))';

        if ($by_sale_price) {
            $price_query_part = 'v.sell_price_inc_tax';
        }

        $query->leftjoin('variations as v', 'v.id', '=', 'purchase_lines.variation_id')
                ->leftjoin('products as p', 'p.id', '=', 'purchase_lines.product_id');

        if (! empty($filters['category_id'])) {
            $query->where('p.category_id', $filters['category_id']);
        }
        if (! empty($filters['sub_category_id'])) {
            $query->where('p.sub_category_id', $filters['sub_category_id']);
        }
        if (! empty($filters['brand_id'])) {
            $query->where('p.brand_id', $filters['brand_id']);
        }
        if (! empty($filters['unit_id'])) {
            $query->where('p.unit_id', $filters['unit_id']);
        }
        if (! empty($filters['user_id'])) {
            $query->where('purchase.created_by', $filters['user_id']);
        }

        //If opening
        if ($is_opening) {
            $next_day = \Carbon::createFromFormat('Y-m-d', $date)->addDay()->format('Y-m-d');

            $query->where(function ($query) use ($date, $next_day) {
                $query->whereRaw("date(transaction_date) <= '$date'")
                    ->orWhereRaw("date(transaction_date) = '$next_day' AND purchase.type='opening_stock' ");
            });
        } else {
            $query->whereRaw("date(transaction_date) <= '$date'");
        }

        $query->select(
            DB::raw("SUM((purchase_lines.quantity - purchase_lines.quantity_returned - purchase_lines.quantity_adjusted -
                            (SELECT COALESCE(SUM(tspl.quantity - tspl.qty_returned), 0) FROM 
                            transaction_sell_lines_purchase_lines AS tspl
                            JOIN transaction_sell_lines as tsl ON 
                            tspl.sell_line_id=tsl.id 
                            JOIN transactions as sale ON 
                            tsl.transaction_id=sale.id 
                            WHERE tspl.purchase_line_id = purchase_lines.id AND 
                            date(sale.transaction_date) <= '$date') ) * $price_query_part
                        ) as stock")
        );

        //Check for permitted locations of a user
        if(!empty($permitted_locations)) {
            if ($permitted_locations != 'all') {
                $query->whereIn('purchase.location_id', $permitted_locations);
            }
        }

        if (! empty($location_id)) {
            $query->where('purchase.location_id', $location_id);
        }

        // UC-VLOJ-29: transferência ainda não recebida não conta duas vezes (chave `transito_fora_do_saldo`).
        app(\App\Services\Loja\EstoqueEmTransito::class)->semEntradaQueNaoSaiu((int) $business_id, $query, 'purchase');

        $details = $query->first();

        return $details->stock;
    }

    /**
     * Gives the total sell commission for a commission agent within the date range passed
     *
     * @param  int  $business_id
     * @param  string  $start_date
     * @param  string  $end_date
     * @param  int  $location_id
     * @param  int  $commission_agent
     * @return array
     */
    public function getTotalSellCommission($business_id, $start_date = null, $end_date = null, $location_id = null, $commission_agent = null, ?array $regras = null)
    {
        // Escolhas da empresa (App\Services\Sells\RegrasDeComissao); `$regras` permite simular outra.
        $regras ??= app(\App\Services\Sells\RegrasDeComissao::class)->daEmpresa((int) $business_id);
        $fator = $regras['sem_desconto'] ? ' * '.\App\Services\Sells\RegrasDeComissao::fatorDoDesconto('t') : '';

        //Query to sum total sell without line tax and order tax
        $query = TransactionSellLine::leftjoin('transactions as t', 'transaction_sell_lines.transaction_id', '=', 't.id')
                            ->where('t.business_id', $business_id)
                            ->where('t.type', 'sell')
                            ->where('t.status', 'final');
        // Quem leva parte da venda, e quanto: comissão dividida (oficina) ou venda dividida (loja, UC-VLOJ-425).
        $parte = empty($commission_agent) ? '1' : \App\Services\Sells\RegrasDeComissao::soDaPessoa($query, 't', (int) $business_id, (int) $commission_agent, $regras['divide']);
        // Devolução onda 4 (2026-12-09): o abatimento também sai da base da comissão.
        $query->select(DB::raw('SUM( '.$parte.' * ((transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) * transaction_sell_lines.unit_price - '.\App\Domain\Devolucao\Services\AbatimentoNaComissao::porLinha('transaction_sell_lines', 't').')'.$fator.' ) as final_total'));

        //Check for permitted locations of a user
        $permitted_locations = \App\Services\Loja\VendaDividida::emTodasAsLojas((int) $business_id, $commission_agent, $location_id) ? 'all' : auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereBetween(DB::raw('date(t.transaction_date)'), [$start_date, $end_date]);
        }

        //Filter by the location
        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }

        $sell_details = $query->get();

        $output['total_sales_with_commission'] = $sell_details->sum('final_total');

        return $output;
    }

    public function getTotalPaymentWithCommission($business_id, $start_date = null, $end_date = null, $location_id = null, $commission_agent = null, ?array $regras = null)
    {
        $regras ??= app(\App\Services\Sells\RegrasDeComissao::class)->daEmpresa((int) $business_id);
        $query = TransactionPayment::join('transactions as t',
            'transaction_payments.transaction_id', '=', 't.id')
                            ->where('t.business_id', $business_id)
                            ->where('t.type', 'sell')
                            ->where('t.status', 'final');
        $parte = empty($commission_agent) ? '1' : \App\Services\Sells\RegrasDeComissao::soDaPessoa($query, 't', (int) $business_id, (int) $commission_agent, $regras['divide']);
        $query->select(DB::raw('SUM('.$parte.' * IF( is_return = 0, amount, amount*-1)) as total_paid'));

        //Check for permitted locations of a user
        $permitted_locations = \App\Services\Loja\VendaDividida::emTodasAsLojas((int) $business_id, $commission_agent, $location_id) ? 'all' : auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('t.location_id', $permitted_locations);
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereBetween(DB::raw('date(paid_on)'), [$start_date, $end_date]);
        }

        //Filter by the location
        if (! empty($location_id)) {
            $query->where('t.location_id', $location_id);
        }

        $payment_details = $query->first();

        $aMais = $this->recebidoAMaisParaComissao((int) $business_id, function ($sales) use ($permitted_locations, $location_id) {
            $sales->when($permitted_locations != 'all', fn ($q) => $q->whereIn('t.location_id', $permitted_locations))
                ->when(! empty($location_id), fn ($q) => $q->where('t.location_id', $location_id));
        }, ! empty($start_date) && ! empty($end_date) ? [$start_date, $end_date] : null, $regras['divide']);

        $output['total_payment_with_commission'] = (float) $payment_details->total_paid
            + (empty($commission_agent) ? array_sum($aMais) : ($aMais[(int) $commission_agent] ?? 0.0));

        return $output;
    }

    /**
     * O que falta aos pagamentos da venda para virar "recebido" na comissão por recebimento, por vendedor (US-FIN-096):
     * mais o que entrou direto no Financeiro, menos o que foi devolvido ao cliente na devolução dessas vendas.
     * Com a venda ou a comissão dividida (UC-VLOJ-425, UC-COMI-14), cada pessoa leva só a parte dela.
     *
     * @param  callable(\Illuminate\Database\Query\Builder): mixed  $filtro  sobre `transactions as t` (a venda)
     * @param  array{0: string, 1: string}|null  $periodo  data do recebimento ou do reembolso
     * @return array<int, float> vendedor => valor (0 = venda sem vendedor)
     */
    public function recebidoAMaisParaComissao(int $business_id, callable $filtro, ?array $periodo, bool $divide = false): array
    {
        $porVenda = $this->recebidoAMaisPorVenda($business_id, $filtro, $periodo);
        $total = [];
        foreach (array_chunk(array_keys($porVenda), 1000) as $ids) {
            $partes = DB::query()->fromSub(\App\Services\Sells\RegrasDeComissao::partes($business_id, $divide), 'pt')
                ->whereIn('pt.venda_id', $ids)->get()->groupBy('venda_id');
            foreach ($ids as $id) {
                foreach ($partes[$id] ?? [(object) ['pessoa_id' => 0, 'parte' => 1]] as $p) {
                    $total[(int) $p->pessoa_id] = ($total[(int) $p->pessoa_id] ?? 0.0) + $porVenda[$id] * (float) $p->parte;
                }
            }
        }

        return $total;
    }

    /**
     * O mesmo, por venda.
     *
     * @return array<int, float> venda => valor
     */
    public function recebidoAMaisPorVenda(int $business_id, callable $filtro, ?array $periodo): array
    {
        $vendas = function () use ($business_id, $filtro) {
            $q = DB::table('transactions as t')->where('t.business_id', $business_id)->where('t.type', 'sell')->where('t.status', 'final');
            $filtro($q);

            return $q;
        };
        $total = [];
        $entradas = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->entradasForaDaVenda($business_id, $periodo[0] ?? null, $periodo[1] ?? null);
        foreach (array_chunk(array_keys($entradas), 1000) as $ids) {
            foreach ($vendas()->whereIn('t.id', $ids)->pluck('t.id') as $id) {
                $total[(int) $id] = $entradas[(int) $id] / 100;
            }
        }
        // UC-VLOJ-13: com a chave, a parcela a pagar da devolução só sai da base no dia em que o Financeiro a paga.
        if (app(\App\Services\Loja\RegrasDaLoja::class)->ligada($business_id, 'comissao_desconta_devolucao')) {
            foreach (app(\App\Services\Loja\ReembolsoNaComissao::class)->porVenda($business_id, $periodo[0] ?? null, $periodo[1] ?? null, $filtro) as $venda => $valor) {
                $total[(int) $venda] = ($total[(int) $venda] ?? 0.0) - $valor;
            }

            return $total;
        }
        $reembolsos = $vendas()
            ->join('transactions as sr', fn ($j) => $j->on('sr.return_parent_id', '=', 't.id')->where('sr.type', 'sell_return')->where('sr.business_id', $business_id))
            ->join('transaction_payments as tp', 'tp.transaction_id', '=', 'sr.id')
            ->when($periodo !== null, fn ($q) => $q->whereBetween(DB::raw('date(tp.paid_on)'), $periodo))
            ->groupBy('t.id')->selectRaw('t.id, SUM(IF(tp.is_return = 0, tp.amount, tp.amount * -1)) as soma')->get();
        foreach ($reembolsos as $r) {
            $total[(int) $r->id] = ($total[(int) $r->id] ?? 0.0) - (float) $r->soma;
        }

        return $total;
    }

    /**
     * Add Sell transaction
     *
     * @param  int  $business_id
     * @param  array  $input
     * @param  float  $invoice_total
     * @param  int  $user_id
     * @return bool
     */
    public function createSellReturnTransaction($business_id, $input, $invoice_total, $user_id)
    {
        $transaction = Transaction::create([
            'business_id' => $business_id,
            'location_id' => $input['location_id'],
            'type' => 'sell_return',
            'status' => 'final',
            'contact_id' => $input['contact_id'],
            'customer_group_id' => $input['customer_group_id'],
            'ref_no' => $input['ref_no'],
            'total_before_tax' => $invoice_total['total_before_tax'],
            'transaction_date' => $input['transaction_date'],
            'tax_id' => null,
            'discount_type' => $input['discount_type'],
            'discount_amount' => $this->num_uf($input['discount_amount']),
            'tax_amount' => $invoice_total['tax'],
            'final_total' => $this->num_uf($input['final_total']),
            'additional_notes' => ! empty($input['additional_notes']) ? $input['additional_notes'] : null,
            'created_by' => $user_id,
            'is_quotation' => isset($input['is_quotation']) ? $input['is_quotation'] : 0,
        ]);

        return $transaction;
    }

    public function groupTaxDetails($tax, $amount)
    {
        if (! is_object($tax)) {
            $tax = TaxRate::find($tax);
        }

        if (! empty($tax)) {
            $sub_taxes = $tax->sub_taxes;

            $sum = $tax->sub_taxes->sum('amount');

            $details = [];
            
            foreach ($sub_taxes as $sub_tax) {
                if ($sum != 0) {
                    $calculated_tax = ($amount / $sum) * $sub_tax->amount;
                } else {
                    // Handle the case where $sum is zero. For example, you might set calculated_tax to 0.
                    $calculated_tax = 0;
                }
            
                $details[] = [
                    'id' => $sub_tax->id,
                    'name' => $sub_tax->name,
                    'amount' => $sub_tax->amount,
                    'calculated_tax' => $calculated_tax,
                ];
            }

            return $details;
        } else {
            return [];
        }
    }

    public function sumGroupTaxDetails($group_tax_details)
    {
        $output = [];

        foreach ($group_tax_details as $group_tax_detail) {
            if (! isset($output[$group_tax_detail['name']])) {
                $output[$group_tax_detail['name']] = 0;
            }
            $output[$group_tax_detail['name']] += $group_tax_detail['calculated_tax'];
        }

        return $output;
    }

    /**
     * Retrieves all available lot numbers of a product from variation id
     *
     * @param  int  $variation_id
     * @param  int  $business_id
     * @param  int  $location_id
     * @return bool
     */
    public function getLotNumbersFromVariation($variation_id, $business_id, $location_id, $exclude_empty_lot = false)
    {
        $query = PurchaseLine::join(
            'transactions as T',
            'purchase_lines.transaction_id',
            '=',
            'T.id'
        )
                                        ->where('T.business_id', $business_id)
                                        ->where('T.location_id', $location_id)
                                        ->where('purchase_lines.variation_id', $variation_id);

        //If expiry is disabled
        if (request()->session()->get('business.enable_product_expiry') == 0) {
            $query->whereNotNull('purchase_lines.lot_number');
        }
        if ($exclude_empty_lot) {
            $query->whereRaw('(purchase_lines.quantity_sold + purchase_lines.quantity_adjusted + purchase_lines.quantity_returned) < purchase_lines.quantity');
        } else {
            $query->whereRaw('(purchase_lines.quantity_sold + purchase_lines.quantity_adjusted + purchase_lines.quantity_returned) <= purchase_lines.quantity');
        }

        $purchase_lines = $query->select('purchase_lines.id as purchase_line_id', 'lot_number', 'purchase_lines.exp_date as exp_date', DB::raw('(purchase_lines.quantity - (purchase_lines.quantity_sold + purchase_lines.quantity_adjusted + purchase_lines.quantity_returned)) AS qty_available'))->get();

        return $purchase_lines;
    }

    /**
     * Checks if credit limit of a customer is exceeded
     *
     * @param  array  $input
     * @param  int  $exclude_transaction_id (For update sell)
     * @return mixed
     * if exceeded returns credit_limit else false
     */
    public function isCustomerCreditLimitExeeded(
        $input,
        $exclude_transaction_id = null,
        $uf_number = true
    ) {
        //If draft ignore credit limit check
        if ($input['status'] == 'draft' || (isset($input['type']) && $input['type'] == 'sales_order')) {
            return false;
        }
        // UC-V480: bonificação é entrega sem cobrança, não gasta o limite de ninguém.
        if (($input['sub_type'] ?? null) === Transaction::SUB_TYPE_BONIFICACAO) {
            return false;
        }

        $contact = Contact::find($input['contact_id']);
        // Chave `limite_de_credito` (UC-VLOJ-04..06): desligada, a conta de sempre, logo abaixo, sem mudar nada.
        if ($contact !== null && app(\App\Services\Loja\RegrasDaLoja::class)->ligada((int) $contact->business_id, 'limite_de_credito')) {
            return $this->limitePelaDividaDeHoje($input, $contact, $exclude_transaction_id, $uf_number);
        }

        $final_total = $uf_number ? $this->num_uf($input['final_total']) : $input['final_total'];
        $curr_total_payment = 0;
        $is_credit_sale = isset($input['is_credit_sale']) && $input['is_credit_sale'] == 1 ? true : false;
        if (! empty($input['payment']) && ! $is_credit_sale) {
            foreach ($input['payment'] as $payment) {
                $curr_total_payment += $this->num_uf($payment['amount']);
            }
        }

        //If not credit sell ignore credit limit check
        if ($final_total <= $curr_total_payment) {
            return false;
        }

        $credit_limit = Contact::find($input['contact_id'])->credit_limit;

        if ($credit_limit == null) {
            return false;
        }

        $query = Contact::where('contacts.id', $input['contact_id'])
                ->leftjoin('transactions AS t', 'contacts.id', '=', 't.contact_id');

        //Exclude transaction id if update transaction
        if (! empty($exclude_transaction_id)) {
            $query->where('t.id', '!=', $exclude_transaction_id);
        }

        // Venda a venda, porque o que o Financeiro recebeu também conta: quem já pagou por lá não segue devendo aqui (US-FIN-096).
        $vendas = Transaction::filtrarSemBonificacao($query->where('t.status', 'final')->where('t.type', 'sell'), 't.sub_type')->select(
            't.id', 't.business_id', 't.final_total',
            DB::raw('(SELECT SUM(IF(is_return = 1,-1*amount,amount)) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id) as invoice_paid')
        )->toBase()->get();
        $centavos = fn ($v): int => (int) round(((float) $v) * 100);
        $em_aberto = $vendas->isEmpty() ? [] : app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->dividas(
            (int) $vendas->first()->business_id,
            $vendas->mapWithKeys(fn ($v) => [(int) $v->id => $centavos($v->final_total) - $centavos($v->invoice_paid)])->all(),
            $vendas->mapWithKeys(fn ($v) => [(int) $v->id => $centavos($v->final_total)])->all(),
        );

        $curr_due = $final_total - $curr_total_payment;

        $total_due = round(array_sum($em_aberto) / 100 + $curr_due, 2);

        if ($total_due <= $credit_limit) {
            return false;
        }

        return $credit_limit;
    }

    /**
     * A conta do limite com a chave `limite_de_credito` ligada: a dívida desconta o recebido no Financeiro e o que
     * a loja deve por devolução.
     *
     * @return mixed o limite, se a venda passa dele; false se cabe
     */
    private function limitePelaDividaDeHoje(array $input, Contact $contact, mixed $exclude_transaction_id, bool $uf_number): mixed
    {
        $curr_due = $this->ficaAReceber($input, $uf_number);
        $credit_limit = $contact->credit_limit;
        if ($curr_due <= 0 || $credit_limit == null) {
            return false;
        }
        $total_due = round(app(\App\Services\Loja\DividaDoCliente::class)
            ->total((int) $contact->business_id, (int) $contact->id, $exclude_transaction_id ? (int) $exclude_transaction_id : null) + $curr_due, 4);

        return $total_due <= $credit_limit ? false : $credit_limit;
    }

    /**
     * Quanto esta venda deixa a receber: total menos o que está sendo pago nela. Zero = à vista.
     */
    public function ficaAReceber(array $input, bool $uf_number = true): float
    {
        $final_total = $uf_number ? $this->num_uf($input['final_total']) : $input['final_total'];
        $curr_total_payment = 0;
        $is_credit_sale = isset($input['is_credit_sale']) && $input['is_credit_sale'] == 1 ? true : false;
        if (! empty($input['payment']) && ! $is_credit_sale) {
            foreach ($input['payment'] as $payment) {
                $curr_total_payment += $this->num_uf($payment['amount']);
            }
        }

        return round((float) $final_total - (float) $curr_total_payment, 4);
    }

    /**
     * Creates a new opening balance transaction for a contact
     *
     * @param  int  $business_id
     * @param  int  $contact_id
     * @param  int  $amount
     * @return void
     */
    public function createOpeningBalanceTransaction($business_id, $contact_id, $amount, $created_by, $uf_data = true)
    {
        $business_location = BusinessLocation::where('business_id', $business_id)
                                                        ->first();
        $final_amount = $uf_data ? $this->num_uf($amount) : $amount;
        $ob_data = [
            'business_id' => $business_id,
            'location_id' => $business_location->id,
            'type' => 'opening_balance',
            'status' => 'final',
            'payment_status' => 'due',
            'contact_id' => $contact_id,
            'transaction_date' => \Carbon::now(),
            'total_before_tax' => $final_amount,
            'final_total' => $final_amount,
            'created_by' => $created_by,
        ];
        //Update reference count
        $ob_ref_count = $this->setAndGetReferenceCount('opening_balance', $business_id);
        //Generate reference number
        $ob_data['ref_no'] = $this->generateReferenceNumber('opening_balance', $ob_ref_count, $business_id);
        //Create opening balance transaction
        Transaction::create($ob_data);
    }

    /**
     * Updates quantity sold in purchase line for sell return
     *
     * @param  obj  $sell_line
     * @param  decimal  $new_quantity
     * @param  decimal  $old_quantity
     * @return void
     */
    public function updateQuantitySoldFromSellLine($sell_line, $new_quantity, $old_quantity, $uf_number = true)
    {
        $new_quantity = $uf_number ? $this->num_uf($new_quantity) : $new_quantity;
        $old_quantity = $uf_number ? $this->num_uf($old_quantity) : $old_quantity;
        $qty_difference = $new_quantity - $old_quantity;

        if ($qty_difference != 0) {
            $qty_left_to_update = $qty_difference;
            $sell_line_purchase_lines = TransactionSellLinesPurchaseLines::where('sell_line_id', $sell_line->id)->get();

            //Return from each purchase line
            foreach ($sell_line_purchase_lines as $tslpl) {
                //If differnce is +ve decrease quantity sold
                if ($qty_difference > 0) {
                    if ($tslpl->qty_returned < $tslpl->quantity) {
                        //Quantity that can be returned from sell line purchase line
                        $tspl_qty_left_to_return = $tslpl->quantity - $tslpl->qty_returned;

                        $purchase_line = PurchaseLine::find($tslpl->purchase_line_id);
                        if ($qty_left_to_update <= $tspl_qty_left_to_return) {
                            if (! empty($purchase_line)) {
                                $purchase_line->quantity_sold -= $qty_left_to_update;
                                $purchase_line->save();
                            }

                            $tslpl->qty_returned += $qty_left_to_update;
                            $tslpl->save();
                            break;
                        } else {
                            if (! empty($purchase_line)) {
                                $purchase_line->quantity_sold -= $tspl_qty_left_to_return;
                                $purchase_line->save();
                            }

                            $tslpl->qty_returned += $tspl_qty_left_to_return;
                            $tslpl->save();
                            $qty_left_to_update -= $tspl_qty_left_to_return;
                        }
                    }
                } //If differnce is -ve increase quantity sold
                elseif ($qty_difference < 0) {
                    $purchase_line = PurchaseLine::find($tslpl->purchase_line_id);

                    if (! empty($purchase_line)) {
                        $tspl_qty_to_return = $tslpl->qty_returned + $qty_left_to_update;
                        if ($tspl_qty_to_return >= 0) {
                            $purchase_line->quantity_sold -= $qty_left_to_update;
                            $purchase_line->save();

                            $tslpl->qty_returned += $qty_left_to_update;
                            $tslpl->save();
                            break;
                        } else {
                            $purchase_line->quantity_sold += $tslpl->quantity;
                            $purchase_line->save();

                            $tslpl->qty_returned = 0;
                            $tslpl->save();
                            $qty_left_to_update += $tslpl->quantity;
                        }
                    }
                }
            }
        }
    }

    /**
     * Check if return exist for a particular purchase or sell
     *
     * @param  id  $transacion_id
     * @return bool
     */
    public function isReturnExist($transacion_id)
    {
        return Transaction::where('return_parent_id', $transacion_id)->exists();
    }

    /**
     * Recalculates sell line data according to subunit data
     *
     * @param  int  $unit_id
     * @return array
     */
    public function recalculateSellLineTotals($business_id, $sell_line)
    {
        $unit_details = $this->getSubUnits($business_id, $sell_line->product->unit->id);

        $sub_unit = null;
        $sub_unit_id = $sell_line->sub_unit_id;
        foreach ($unit_details as $key => $value) {
            if ($key == $sub_unit_id) {
                $sub_unit = $value;
            }
        }

        if (! empty($sub_unit)) {
            $multiplier = ! empty($sub_unit['multiplier']) ? $sub_unit['multiplier'] : 1;

            if ($sell_line->line_discount_type == 'fixed') {
                $sell_line->line_discount_amount = $sell_line->line_discount_amount * $multiplier;
            }
            $sell_line->orig_quantity = $sell_line->quantity;
            $sell_line->multiplier = $multiplier;
            $sell_line->quantity = $sell_line->quantity / $multiplier;
            $sell_line->unit_price_before_discount = $sell_line->unit_price_before_discount * $multiplier;
            $sell_line->unit_price = $sell_line->unit_price * $multiplier;
            $sell_line->unit_price_inc_tax = $sell_line->unit_price_inc_tax * $multiplier;
            $sell_line->item_tax = $sell_line->item_tax * $multiplier;
            $sell_line->quantity_returned = $sell_line->quantity_returned / $multiplier;

            $sell_line->unit_details = $unit_details;
        }

        return $sell_line;
    }

    /**
     * Check if lot number is used in any sell
     *
     * @param  obj  $transaction
     * @return bool
     */
    public function isLotUsed($transaction)
    {
        foreach ($transaction->purchase_lines as $purchase_line) {
            $exists = TransactionSellLine::where('lot_no_line_id', $purchase_line->id)->exists();
            if ($exists) {
                return true;
            }
        }

        return false;
    }

    /**
     * Creates recurring invoice from existing sale
     *
     * @param  obj  $transaction, bool $is_draft
     * @return obj $recurring_invoice
     */
    public function createRecurringInvoice($transaction, $is_draft = false)
    {
        $data = $transaction->toArray();

        unset($data['id']);
        unset($data['created_at']);
        unset($data['updated_at']);
        if ($is_draft) {
            $data['status'] = 'draft';
        }
        $data['payment_status'] = 'due';
        $data['recur_parent_id'] = $transaction->id;
        $data['is_recurring'] = 0;
        $data['recur_interval'] = null;
        $data['recur_interval_type'] = null;
        $data['recur_repetitions'] = 0;
        $data['recur_stopped_on'] = null;
        $data['transaction_date'] = \Carbon::now();

        if (isset($data['invoice_token'])) {
            $data['invoice_token'] = null;
        }

        if (isset($data['woocommerce_order_id'])) {
            $data['woocommerce_order_id'] = null;
        }

        if (isset($data['recurring_invoices'])) {
            unset($data['recurring_invoices']);
        }

        if (isset($data['sell_lines'])) {
            unset($data['sell_lines']);
        }

        if (isset($data['business'])) {
            unset($data['business']);
        }

        $data['invoice_no'] = $this->getInvoiceNumber($transaction->business_id, $data['status'], $data['location_id']);
        unset($data['sales_order_ids']);

        $recurring_invoice = Transaction::create($data);

        $recurring_sell_lines = [];

        foreach ($transaction->sell_lines as $sell_line) {
            $sell_line_data = $sell_line->toArray();

            unset($sell_line_data['id']);
            unset($sell_line_data['created_at']);
            unset($sell_line_data['updated_at']);
            unset($sell_line_data['product']);

            if (isset($sell_line_data['quantity_returned'])) {
                unset($sell_line_data['quantity_returned']);
            }
            if (isset($sell_line_data['lot_no_line_id'])) {
                unset($sell_line_data['lot_no_line_id']);
            }
            if (isset($sell_line_data['woocommerce_line_items_id'])) {
                unset($sell_line_data['woocommerce_line_items_id']);
            }
            unset($sell_line_data['so_line_id'], $sell_line_data['so_quantity_invoiced']); // US-ESTOQUE-092: a repetição não é parte do pedido
            $recurring_sell_lines[] = $sell_line_data;
        }

        $recurring_invoice->sell_lines()->createMany($recurring_sell_lines);

        return $recurring_invoice;
    }

    /**
     * Retrieves and sum total amount paid for a transaction
     *
     * @param  int  $transaction_id
     */
    public function getTotalAmountPaid($transaction_id)
    {
        $paid = TransactionPayment::where(
            'transaction_id',
            $transaction_id
        )->sum('amount');

        return $paid;
    }

    /**
     * Calculates transaction totals for the given transaction types
     *
     * @param  int  $business_id
     * @param  array  $transaction_types
     * available types = ['purchase_return', 'sell_return', 'expense',
     * 'stock_adjustment', 'sell_transfer', 'purchase', 'sell']
     * @param  string  $start_date = null
     * @param  string  $end_date = null
     * @param  int  $location_id = null
     * @param  int  $created_by = null
     * @return array
     */
    public function getTransactionTotals(
        $business_id,
        $transaction_types,
        $start_date = null,
        $end_date = null,
        $location_id = null,
        $created_by = null,
        $permitted_locations = null,
        ?callable $limite = null
        ) {
        $query = Transaction::where('transactions.business_id', $business_id);
        if ($limite !== null) {
            $limite($query);
        }

        //Check for permitted locations of a user
        if(!empty($permitted_locations)) {
            if ($permitted_locations != 'all') {
                //if payroll check employees's work location
                if (in_array('payroll', $transaction_types)) {
                    $query->leftjoin('users as u1', 'u1.id', '=', 'transactions.expense_for')
                        ->whereIn('u1.location_id', $permitted_locations);
                } else {
                    $query->whereIn('transactions.location_id', $permitted_locations);
                }
            }
        }

        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereDate('transactions.transaction_date', '>=', $start_date)
                ->whereDate('transactions.transaction_date', '<=', $end_date);
        }

        if (empty($start_date) && ! empty($end_date)) {
            $query->whereDate('transactions.transaction_date', '<=', $end_date);
        }

        //Filter by the location
        if (! empty($location_id)) {
            //if payroll check employees's work location
            if (in_array('payroll', $transaction_types)) {
                $query->leftjoin('users as u', 'u.id', '=', 'transactions.expense_for')
                    ->where('u.location_id', $location_id);
            } else {
                $query->where('transactions.location_id', $location_id);
            }
        }

        //Filter by created_by
        if (! empty($created_by)) {
            $query->where('transactions.created_by', $created_by);
        }

        if (in_array('purchase_return', $transaction_types)) {
            $query->addSelect(
                DB::raw("SUM(IF(transactions.type='purchase_return', final_total, 0)) as total_purchase_return_inc_tax"),
                DB::raw("SUM(IF(transactions.type='purchase_return', total_before_tax, 0)) as total_purchase_return_exc_tax")
            );
        }

        if (in_array('sell_return', $transaction_types)) {
            $query->addSelect(
                DB::raw("SUM(IF(transactions.type='sell_return', final_total, 0)) as total_sell_return_inc_tax"),
                DB::raw("SUM(IF(transactions.type='sell_return', total_before_tax, 0)) as total_sell_return_exc_tax"),
                DB::raw("SUM(IF(transactions.type='sell_return', IF(discount_type = 'percentage', COALESCE(discount_amount, 0)*total_before_tax/100, COALESCE(discount_amount, 0)), 0)) as total_sell_return_discount")
            );
        }

        if (in_array('sell_transfer', $transaction_types)) {
            $query->addSelect(
                DB::raw("SUM(IF(transactions.type='sell_transfer', shipping_charges, 0)) as total_transfer_shipping_charges")

            );
        }

        if (in_array('expense', $transaction_types)) {
            $query->addSelect(
                DB::raw("SUM(IF(transactions.type='expense', final_total, 0)) as total_expense")
            );

            $query->addSelect(
                DB::raw("SUM(IF(transactions.type='expense_refund', final_total, 0)) as total_expense_refund")
            );
        }

        if (in_array('payroll', $transaction_types)) {
            $query->addSelect(
                DB::raw("SUM(IF(transactions.type='payroll', final_total, 0)) as total_payroll")
            );
        }

        if (in_array('stock_adjustment', $transaction_types)) {
            $query->addSelect(
                DB::raw("SUM(IF(transactions.type='stock_adjustment', final_total, 0)) as total_adjustment"),
                DB::raw("SUM(IF(transactions.type='stock_adjustment', total_amount_recovered, 0)) as total_recovered")
            );
        }

        if (in_array('purchase', $transaction_types)) {
            $query->addSelect(
                DB::raw("SUM(IF(transactions.type='purchase', IF(discount_type = 'percentage', COALESCE(discount_amount, 0)*total_before_tax/100, COALESCE(discount_amount, 0)), 0)) as total_purchase_discount")
            );
        }

        if (in_array('sell', $transaction_types)) {
            $query->addSelect(
                DB::raw("SUM(IF(transactions.type='sell' AND transactions.status='final', IF(discount_type = 'percentage', COALESCE(discount_amount, 0)*total_before_tax/100, COALESCE(discount_amount, 0)), 0)) as total_sell_discount"),
                DB::raw("SUM(IF(transactions.type='sell' AND transactions.status='final', rp_redeemed_amount, 0)) as total_reward_amount"),
                DB::raw("SUM(IF(transactions.type='sell' AND transactions.status='final', round_off_amount, 0)) as total_sell_round_off")
            );
        }

        $transaction_totals = $query->first();
        $output = [];

        if (in_array('purchase_return', $transaction_types)) {
            $output['total_purchase_return_inc_tax'] = ! empty($transaction_totals->total_purchase_return_inc_tax) ?
                $transaction_totals->total_purchase_return_inc_tax : 0;

            $output['total_purchase_return_exc_tax'] =
                ! empty($transaction_totals->total_purchase_return_exc_tax) ?
                $transaction_totals->total_purchase_return_exc_tax : 0;
        }

        if (in_array('sell_return', $transaction_types)) {
            $output['total_sell_return_inc_tax'] =
                ! empty($transaction_totals->total_sell_return_inc_tax) ?
                $transaction_totals->total_sell_return_inc_tax : 0;

            $output['total_sell_return_exc_tax'] =
                ! empty($transaction_totals->total_sell_return_exc_tax) ?
                $transaction_totals->total_sell_return_exc_tax : 0;

            $output['total_sell_return_discount'] =
                ! empty($transaction_totals->total_sell_return_discount) ?
                $transaction_totals->total_sell_return_discount : 0;
        }

        if (in_array('sell_transfer', $transaction_types)) {
            $output['total_transfer_shipping_charges'] =
                ! empty($transaction_totals->total_transfer_shipping_charges) ?
                $transaction_totals->total_transfer_shipping_charges : 0;
        }

        if (in_array('expense', $transaction_types)) {
            $total_expense = ! empty($transaction_totals->total_expense) ?
                $transaction_totals->total_expense : 0;
            $total_expense_refund = ! empty($transaction_totals->total_expense_refund) ?
                $transaction_totals->total_expense_refund : 0;
            $output['total_expense'] = $total_expense - $total_expense_refund;
        }

        if (in_array('payroll', $transaction_types)) {
            $output['total_payroll'] =
                ! empty($transaction_totals->total_payroll) ?
                $transaction_totals->total_payroll : 0;
        }

        if (in_array('stock_adjustment', $transaction_types)) {
            $output['total_adjustment'] =
                ! empty($transaction_totals->total_adjustment) ?
                $transaction_totals->total_adjustment : 0;

            $output['total_recovered'] =
                ! empty($transaction_totals->total_recovered) ?
                $transaction_totals->total_recovered : 0;
        }

        if (in_array('purchase', $transaction_types)) {
            $output['total_purchase_discount'] =
                ! empty($transaction_totals->total_purchase_discount) ?
                $transaction_totals->total_purchase_discount : 0;
        }

        if (in_array('sell', $transaction_types)) {
            $output['total_sell_discount'] =
                ! empty($transaction_totals->total_sell_discount) ?
                $transaction_totals->total_sell_discount : 0;

            $output['total_reward_amount'] =
                ! empty($transaction_totals->total_reward_amount) ?
                $transaction_totals->total_reward_amount : 0;

            $output['total_sell_round_off'] =
                ! empty($transaction_totals->total_sell_round_off) ?
                $transaction_totals->total_sell_round_off : 0;
        }

        return $output;
    }

    public function getGrossProfit($business_id, $start_date = null, $end_date = null, $location_id = null, $user_id = null, $permitted_locations)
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
        // P-154 — bonificação não entra no lucro bruto como venda.
        Transaction::filtrarSemBonificacao($query, 'sale.sub_type');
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

        if (! empty($start_date) && ! empty($end_date) && $start_date != $end_date) {
            $query->whereDate('sale.transaction_date', '>=', $start_date)
                ->whereDate('sale.transaction_date', '<=', $end_date);
        }
        if (! empty($start_date) && ! empty($end_date) && $start_date == $end_date) {
            $query->whereDate('sale.transaction_date', $end_date);
        }

        if(!empty($permitted_locations)) {
            if ($permitted_locations != 'all') {
                $query->whereIn('sale.location_id', $permitted_locations);
            }
        }

        //Filter by the location
        if (! empty($location_id)) {
            $query->where('sale.location_id', $location_id);
        }

        if (! empty($user_id)) {
            $query->where('sale.created_by', $user_id);
        }

        $gross_profit_obj = $query->first();

        $gross_profit = ! empty($gross_profit_obj->gross_profit) ? $gross_profit_obj->gross_profit : 0;

        //KNOWS ISSUE: If products are returned then also the discount gets applied for it.

        // US-PCP-035 (ADR 0482 D15): o material gasto nas OS é custo das vendas, na empresa que não desligou a regra.
        $material_da_os = app(\App\Services\Relatorios\MaterialGastoNaOs::class)->noLucro((int) $business_id, $start_date, $end_date, $location_id, $user_id, $permitted_locations);

        return $material_da_os == 0.0 ? $gross_profit : $gross_profit - $material_da_os;
    }

    /**
     * Calculates reward points to be earned from an order
     *
     * @return int
     */
    public function calculateRewardPoints($business_id, $total, int $contact_id = 0, ?Transaction $venda = null)
    {
        if (session()->has('business')) {
            $business = session()->get('business');
        } else {
            $business = Business::find($business_id);
        }
        $total_points = 0;

        if ($business->enable_rp == 1) {
            //check if order total elegible for reward
            if ($business->min_order_total_for_rp > $total) {
                return $total_points;
            }
            $amount_per_unit_point = $business->amount_for_unit_rp;

            $total_points = floor($total / $amount_per_unit_point);
            // Fidelidade por nível (UC-VLOJ-510): com a chave desligada o multiplicador é 1 e a conta é a de sempre.
            $nivel = app(\App\Services\Loja\FidelidadePorNivel::class)->multiplicador((int) $business_id, $contact_id, $venda);
            if ($nivel > 1) {
                $total_points = floor(round($total / $amount_per_unit_point * $nivel, 6));
            }

            if (! empty($business->max_rp_per_order) && $business->max_rp_per_order < $total_points) {
                $total_points = $business->max_rp_per_order;
            }
        }

        return $total_points;
    }

    /**
     * Updates reward point of a customer
     *
     * @return void
     */
    public function updateCustomerRewardPoints(
        $customer_id,
        $earned,
        $earned_before = 0,
        $redeemed = 0,
        $redeemed_before = 0
    ) {
        $customer = Contact::find($customer_id);

        //Return if walk in customer
        if ($customer->is_default == 1) {
            return false;
        }

        $total_earned = $earned - $earned_before;
        $total_redeemed = $redeemed - $redeemed_before;

        $diff = $total_earned - $total_redeemed;

        $customer_points = empty($customer->total_rp) ? 0 : $customer->total_rp;
        $total_points = $customer_points + $diff;

        $customer->total_rp = $total_points;
        $customer->total_rp_used += $total_redeemed;
        $customer->save();
    }

    /**
     * Calculates reward points to be redeemed from an order
     *
     * @return array
     */
    public function getRewardRedeemDetails($business_id, $customer_id)
    {
        if (session()->has('business')) {
            $business = session()->get('business');
        } else {
            $business = Business::find($business_id);
        }
        $details = ['points' => 0, 'amount' => 0];

        $customer = Contact::where('business_id', $business_id)
                                        ->find($customer_id);
        $customer_reward_points = $customer->total_rp;

        //If zero reward point or walk in customer return blank values
        if (empty($customer_reward_points) || $customer->is_default == 1) {
            return $details;
        }

        $min_reward_point_required = $business->min_redeem_point;

        if (! empty($min_reward_point_required) && $customer_reward_points < $min_reward_point_required) {
            return $details;
        }

        $max_redeem_point = $business->max_redeem_point;

        if (! empty($max_redeem_point) && $max_redeem_point <= $customer_reward_points) {
            $customer_reward_points = $max_redeem_point;
        }

        $amount_per_unit_point = $business->redeem_amount_per_unit_rp;

        $equivalent_amount = $customer_reward_points * $amount_per_unit_point;

        $details = ['points' => $customer_reward_points, 'amount' => $equivalent_amount];

        return $details;
    }

    /**
     * Checks whether a reward point date is expired
     *
     * @return bool
     */
    public function isRewardExpired($date, $business_id)
    {
        if (session()->has('business')) {
            $business = session()->get('business');
        } else {
            $business = Business::find($business_id);
        }

        $is_expired = false;

        if (! empty($business->rp_expiry_period)) {
            $expiry_date = \Carbon::parse($date);
            if ($business->rp_expiry_type == 'month') {
                $expiry_date = $expiry_date->addMonths((int) $business->rp_expiry_period);
            } elseif ($business->rp_expiry_type == 'year') {
                $expiry_date = $expiry_date->addYears((int) $business->rp_expiry_period);
            }

            if ($expiry_date->format('Y-m-d') >= \Carbon::now()->format('Y-m-d')) {
                $is_expired = true;
            }
        }

        return $is_expired;
    }

    /**
     * Function to delete sale
     *
     * @param  int  $business_id
     * @param  int  $transaction_id
     * @return array
     */
    /**
     * P-076 — quem tem só `draft.delete` exclui rascunho pela lista de rascunhos.
     *
     * Os dois `destroy` de venda (`SellController` atende `DELETE /sells/{id}`, usado pela lista
     * React; `SellPosController` atende o Excluir da lista Blade `sale_pos/draft`) aceitavam só
     * as permissões de excluir venda, então o Excluir de rascunho dava 403 para quem tinha só
     * `draft.delete`. A regra mora aqui, num lugar só, e os dois chamam.
     *
     * Vale só para rascunho comum (status `draft`, fora cotação) da empresa da sessão; com
     * `draft.view_own` sem `draft.view_all`, só o rascunho que o próprio usuário criou. Venda
     * finalizada segue exigindo as permissões de antes; cotação tem regra própria em
     * `podeExcluirComoCotacao`. Não mexe em valor nem estoque:
     * só decide se o `destroy` prossegue; quem apaga continua sendo `deleteSale`.
     */
    public function podeExcluirComoRascunho($user, $business_id, $transaction_id): bool
    {
        if (empty($user) || ! $user->can('draft.delete')) {
            return false;
        }

        $rascunho = Transaction::where('business_id', $business_id)
            ->where('id', $transaction_id)
            ->where('type', 'sell')
            ->where('status', 'draft')
            ->where(function ($q) {
                $q->whereNull('sub_status')->orWhere('sub_status', '!=', 'quotation');
            })
            ->first(['id', 'created_by']);

        if (empty($rascunho)) {
            return false;
        }

        return $user->can('draft.view_all') || (int) $rascunho->created_by === (int) $user->id;
    }

    /**
     * Mesmo caso do `podeExcluirComoRascunho`, para cotação: a lista de cotações mostra Excluir
     * para quem tem `quotation.delete`, e os dois `destroy` recusavam essa permissão (403).
     *
     * Vale só para cotação (status `draft`, `sub_status` `quotation`) da empresa da sessão; com
     * `quotation.view_own` sem `quotation.view_all`, só a cotação que o próprio usuário criou —
     * o mesmo recorte da lista. Não mexe em valor nem estoque: só decide se o `destroy` prossegue.
     */
    public function podeExcluirComoCotacao($user, $business_id, $transaction_id): bool
    {
        if (empty($user) || ! $user->can('quotation.delete')) {
            return false;
        }

        $cotacao = Transaction::where('business_id', $business_id)
            ->where('id', $transaction_id)
            ->where('type', 'sell')
            ->where('status', 'draft')
            ->where('sub_status', 'quotation')
            ->first(['id', 'created_by']);

        if (empty($cotacao)) {
            return false;
        }

        return $user->can('quotation.view_all') || (int) $cotacao->created_by === (int) $user->id;
    }

    public function deleteSale($business_id, $transaction_id, bool $pelo_acerto = false)
    {
        // Consignação (onda 8): a venda do acerto só sai pelo cancelamento do acerto, que confere o
        // caixa fechado e devolve a mercadoria ao revendedor. Vale para /sells, /pos e a API.
        $trava = $pelo_acerto ? null : app(\App\Domain\Devolucao\Services\TravaDaConsignacao::class)->daVenda((int) $business_id, (int) $transaction_id);
        if ($trava !== null) {
            return ['success' => false, 'msg' => $trava];
        }

        //Check if return exist then not allowed
        if ($this->isReturnExist($transaction_id)) {
            $output = [
                'success' => false,
                'msg' => __('lang_v1.return_exist'),
            ];

            return $output;
        }

        $transaction = Transaction::where('id', $transaction_id)
                    ->where('business_id', $business_id)
                    ->whereIn('type', ['sell', 'sales_order'])
                    ->with(['sell_lines', 'payment_lines'])
                    ->first();

        if (! empty($transaction)) {
            // UC-VEXC-01..04: cancelada, com nota, com baixa no Financeiro ou com cobrança aberta não se exclui.
            $recusa = $pelo_acerto ? null : app(\App\Services\Sells\ExclusaoDaVenda::class)->recusa($transaction);
            if ($recusa !== null) {
                return ['success' => false, 'msg' => $recusa];
            }

            $log_properities = [
                'id' => $transaction->id,
                'invoice_no' => $transaction->invoice_no,
            ];
            $log_type = $transaction->type == 'sales_order' ? 'so_deleted' : 'sell_deleted';
            $this->activityLog($transaction, $log_type, null, $log_properities);
            \App\Services\Acesso\LancamentosApagados::guardar($transaction); // UC-SEGU-37

            //If status is draft direct delete transaction
            if ($transaction->status == 'draft') {
                foreach ($transaction->sell_lines as $sell_line) {
                    $this->updateSalesOrderLine($sell_line->so_line_id, 0, $sell_line->quantity);
                }
                $sales_order_ids = $transaction->sales_order_ids ?? [];
                if (! empty($sales_order_ids)) {
                    $this->updateSalesOrderStatus($sales_order_ids);
                }

                // UC-EST-25: o rascunho que já concluiu a produção baixou o saldo pela reserva; devolve.
                app(\App\Services\Sells\ReservaConsumidaDaVenda::class)->devolver((int) $business_id, (int) $transaction->id);

                $transaction->delete();
            } elseif ($transaction->getRawOriginal('type') === 'sales_order') {
                // UC-VEXC-05: o pedido de venda nunca baixou estoque nem lote; excluir não devolve nada.
                $this->deleteSellLines($transaction->sell_lines()->pluck('id')->toArray(), $transaction->location_id, false);
                $transaction->delete();
            } else {
                $business = Business::findOrFail($business_id);
                $transaction_payments = $transaction->payment_lines;
                $deleted_sell_lines = $transaction->sell_lines;
                $deleted_sell_lines_ids = $deleted_sell_lines->pluck('id')->toArray();
                $this->deleteSellLines(
                    $deleted_sell_lines_ids,
                    $transaction->location_id
                );

                $this->updateCustomerRewardPoints($transaction->contact_id, 0, $transaction->rp_earned, 0, $transaction->rp_redeemed);

                $transaction->status = 'draft';
                $business_data = ['id' => $business_id,
                    'accounting_method' => $business->accounting_method,
                    'location_id' => $transaction->location_id,
                ];

                $this->adjustMappingPurchaseSell('final', $transaction, $business_data, $deleted_sell_lines_ids);

                $sales_order_ids = $transaction->sales_order_ids ?? [];

                if (! empty($sales_order_ids)) {
                    $this->updateSalesOrderStatus($sales_order_ids);
                }

                //Delete Cash register transactions
                // UC-SCAIXA-20: turno fechado não se altera; ali a entrada e a saída do dinheiro ficam como foram.
                if (! app(\App\Services\Sells\TurnoDoCaixa::class)->emTurnoFechado((int) $transaction->id)) {
                    $transaction->cash_register_payments()->delete();
                }

                $transaction->delete();

                foreach ($transaction_payments as $payment) {
                    event(new TransactionPaymentDeleted($payment));
                }
            }
        }

        $output = [
            'success' => true,
            'msg' => __('lang_v1.sale_delete_success'),
        ];

        return $output;
    }

    /**
     * common function to get
     * list purchase
     *
     * @param  int  $business_id
     * @return object
     */
    public function getListPurchases($business_id)
    {
        // US-COM-009 hotfix R1 (AUDIT-SENIOR-2026-05-25) — JOIN com `contacts` e
        // `business_locations` AGORA usa closure com scope `business_id` explícito
        // (defense-in-depth ADR 0093 IRREVOGÁVEL Garantia 5). Antes vazava
        // `contacts.supplier_business_name` cross-tenant via filtro `?q=` em
        // `Modules/Compras/Services/ComprasService::listarCompras` (MultiTenantTest
        // cenário 4). WHERE em `transactions.business_id` abaixo continua, mas o
        // JOIN sem scope permitia atacante injetar match em linha do outro tenant.
        $purchases = Transaction::leftJoin('contacts', function ($join) use ($business_id) {
            $join->on('transactions.contact_id', '=', 'contacts.id')
                ->where('contacts.business_id', '=', $business_id);
        })
                    ->join(
                        'business_locations AS BS',
                        function ($join) use ($business_id) {
                            $join->on('transactions.location_id', '=', 'BS.id')
                                ->where('BS.business_id', '=', $business_id);
                        }
                    )
                    ->leftJoin(
                        'transaction_payments AS TP',
                        'transactions.id',
                        '=',
                        'TP.transaction_id'
                    )
                    ->leftJoin(
                        'transactions AS PR',
                        'transactions.id',
                        '=',
                        'PR.return_parent_id'
                    )
                    ->leftJoin('users as u', 'transactions.created_by', '=', 'u.id')
                    ->where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'purchase')
                    ->select(
                        'transactions.id',
                        'transactions.document',
                        'transactions.transaction_date',
                        'transactions.ref_no',
                        'contacts.name',
                        'contacts.supplier_business_name',
                        'transactions.status',
                        'transactions.payment_status',
                        'transactions.final_total',
                        'BS.name as location_name',
                        'transactions.pay_term_number',
                        'transactions.pay_term_type',
                        'PR.id as return_transaction_id',
                        DB::raw('SUM(TP.amount) as amount_paid'),
                        DB::raw('(SELECT SUM(TP2.amount) FROM transaction_payments AS TP2 WHERE
                        TP2.transaction_id=PR.id ) as return_paid'),
                        DB::raw('COUNT(PR.id) as return_exists'),
                        DB::raw('COALESCE(PR.final_total, 0) as amount_return'),
                        DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) as added_by")
                    )
                    ->groupBy('transactions.id');

        return $purchases;
    }

        /**
     * common function to get
     * list expenses
     *
     * @param  int  $business_id
     * @return object
     */
    public function getListExpenses($business_id)
    {
        // US-COM-009 hotfix R1 (AUDIT-SENIOR-2026-05-25) — JOIN com `contacts` e
        // `business_locations` AGORA usa closure com scope `business_id` explícito
        // (defense-in-depth ADR 0093 Garantia 5). `expense_categories` também tem
        // `business_id`. `users`, `tax_rates` mantidos sem scope (não expõem PII
        // cross-tenant via filtro nesta listagem).
        $expenses = Transaction::leftJoin('expense_categories AS ec', function ($join) use ($business_id) {
            $join->on('transactions.expense_category_id', '=', 'ec.id')
                ->where('ec.business_id', '=', $business_id);
        })
            ->leftJoin('expense_categories AS esc', function ($join) use ($business_id) {
                $join->on('transactions.expense_sub_category_id', '=', 'esc.id')
                    ->where('esc.business_id', '=', $business_id);
            })
            ->join(
                'business_locations AS bl',
                function ($join) use ($business_id) {
                    $join->on('transactions.location_id', '=', 'bl.id')
                        ->where('bl.business_id', '=', $business_id);
                }
            )
            ->leftJoin('tax_rates as tr', 'transactions.tax_id', '=', 'tr.id')
            ->leftJoin('users AS U', 'transactions.expense_for', '=', 'U.id')
            ->leftJoin('users AS usr', 'transactions.created_by', '=', 'usr.id')
            ->leftJoin('contacts AS c', function ($join) use ($business_id) {
                $join->on('transactions.contact_id', '=', 'c.id')
                    ->where('c.business_id', '=', $business_id);
            })
            ->leftJoin(
                'transaction_payments AS TP',
                'transactions.id',
                '=',
                'TP.transaction_id'
            )
            ->where('transactions.business_id', $business_id)
            ->whereIn('transactions.type', ['expense', 'expense_refund'])
            ->select(
                'transactions.id',
                'transactions.document',
                'transaction_date',
                'ref_no',
                'ec.name as category',
                'esc.name as sub_category',
                'payment_status',
                'additional_notes',
                'final_total',
                'transactions.is_recurring',
                'transactions.recur_interval',
                'transactions.recur_interval_type',
                'transactions.recur_repetitions',
                'transactions.subscription_repeat_on',
                'bl.name as location_name',
                DB::raw("CONCAT(COALESCE(U.surname, ''),' ',COALESCE(U.first_name, ''),' ',COALESCE(U.last_name,'')) as expense_for"),
                DB::raw("CONCAT(tr.name ,' (', tr.amount ,' )') as tax"),
                DB::raw('SUM(TP.amount) as amount_paid'),
                DB::raw("CONCAT(COALESCE(usr.surname, ''),' ',COALESCE(usr.first_name, ''),' ',COALESCE(usr.last_name,'')) as added_by"),
                'transactions.recur_parent_id',
                'c.name as contact_name',
                'transactions.type'
            )
            ->with(['recurring_parent'])
            ->groupBy('transactions.id');
        return $expenses;
    }
    /**
     * common function to get
     * list sell
     *
     * @param  int  $business_id
     * @return object
     */
    public function getListSells($business_id, $sale_type = 'sell')
    {
        // US-COM-009 hotfix R1 (AUDIT-SENIOR-2026-05-25) — JOIN com `contacts` e
        // `business_locations` AGORA usa closure com scope `business_id` explícito
        // (defense-in-depth ADR 0093 Garantia 5). MESMO bug do getListPurchases:
        // SELECT inclui `contacts.name/mobile/supplier_business_name` cross-tenant.
        // `res_tables`, `transaction_sell_lines` (FK em transactions já scopeada),
        // `users` mantidos sem scope (semantic = info do criador/garçom/entregador
        // — não exposição PII de outro tenant via filtro `?q=`).
        $sells = Transaction::leftJoin('contacts', function ($join) use ($business_id) {
            $join->on('transactions.contact_id', '=', 'contacts.id')
                ->where('contacts.business_id', '=', $business_id);
        })
                // ->leftJoin('transaction_payments as tp', 'transactions.id', '=', 'tp.transaction_id')
                ->leftJoin('transaction_sell_lines as tsl', function ($join) {
                    $join->on('transactions.id', '=', 'tsl.transaction_id')
                        ->whereNull('tsl.parent_sell_line_id');
                })
                ->leftJoin('users as u', 'transactions.created_by', '=', 'u.id')
                ->leftJoin('users as ss', 'transactions.res_waiter_id', '=', 'ss.id')
                ->leftJoin('users as dp', 'transactions.delivery_person', '=', 'dp.id')
                ->leftJoin('res_tables as tables', 'transactions.res_table_id', '=', 'tables.id')
                ->join(
                    'business_locations AS bl',
                    function ($join) use ($business_id) {
                        $join->on('transactions.location_id', '=', 'bl.id')
                            ->where('bl.business_id', '=', $business_id);
                    }
                )
                ->leftJoin(
                    'transactions AS SR',
                    'transactions.id',
                    '=',
                    'SR.return_parent_id'
                )
                ->leftJoin(
                    'types_of_services AS tos',
                    'transactions.types_of_service_id',
                    '=',
                    'tos.id'
                )
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', $sale_type)
                ->select(
                    'transactions.id',
                    'transactions.transaction_date',
                    'transactions.type',
                    'transactions.is_direct_sale',
                    'transactions.invoice_no',
                    'transactions.invoice_no as invoice_no_text',
                    'contacts.name',
                    'contacts.mobile',
                    'contacts.contact_id',
                    'contacts.supplier_business_name',
                    'transactions.status',
                    'transactions.payment_status',
                    'transactions.final_total',
                    'transactions.tax_amount',
                    'transactions.discount_amount',
                    'transactions.discount_type',
                    'transactions.total_before_tax',
                    'transactions.rp_redeemed',
                    'transactions.rp_redeemed_amount',
                    'transactions.rp_earned',
                    'transactions.types_of_service_id',
                    'transactions.shipping_status',
                    'transactions.pay_term_number',
                    'transactions.pay_term_type',
                    'transactions.additional_notes',
                    'transactions.staff_note',
                    'transactions.shipping_details',
                    'transactions.document',
                    'transactions.shipping_custom_field_1',
                    'transactions.shipping_custom_field_2',
                    'transactions.shipping_custom_field_3',
                    'transactions.shipping_custom_field_4',
                    'transactions.shipping_custom_field_5',
                    'transactions.custom_field_1',
                    'transactions.custom_field_2',
                    'transactions.custom_field_3',
                    'transactions.custom_field_4',
                    DB::raw('DATE_FORMAT(transactions.transaction_date, "%Y/%m/%d") as sale_date'),
                    DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) as added_by"),
                    DB::raw('(SELECT SUM(IF(TP.is_return = 1,-1*TP.amount,TP.amount)) FROM transaction_payments AS TP WHERE
                        TP.transaction_id=transactions.id) as total_paid'),
                    'bl.name as business_location',
                    DB::raw('COUNT(SR.id) as return_exists'),
                    DB::raw('(SELECT SUM(TP2.amount) FROM transaction_payments AS TP2 WHERE
                        TP2.transaction_id=SR.id ) as return_paid'),
                    DB::raw('COALESCE(SR.final_total, 0) as amount_return'),
                    'SR.id as return_transaction_id',
                    'tos.name as types_of_service_name',
                    'transactions.service_custom_field_1',
                    DB::raw('COUNT( DISTINCT tsl.id) as total_items'),
                    DB::raw("CONCAT(COALESCE(ss.surname, ''),' ',COALESCE(ss.first_name, ''),' ',COALESCE(ss.last_name,'')) as waiter"),
                    'tables.name as table_name',
                    DB::raw('SUM(tsl.quantity - tsl.so_quantity_invoiced) as so_qty_remaining'),
                    'transactions.is_export',
                    DB::raw("CONCAT(COALESCE(dp.surname, ''),' ',COALESCE(dp.first_name, ''),' ',COALESCE(dp.last_name,'')) as delivery_person")
                );

        if ($sale_type == 'sell') {
            $sells->where('transactions.status', 'final');
        }

        return $sells;
    }

    /**
     * Function to get ledger details
     */
    public function getLedgerDetails($contact_id, $start, $end, $format = 'format_1', $location_id = null, $line_details = false)
    {
        $business_id = request()->session()->get('user.business_id');

        // Sem período vale o histórico inteiro. Com data vazia as consultas de "antes do início" não
        // filtravam nada e cada venda entrava duas vezes no saldo; sem formato os pagamentos não eram
        // lidos. É assim que a gaveta do cliente abre a tela (UC-CLED-11).
        $inicio_pedido = $start;
        $fim_pedido = $end;
        $start = $start ?: '1900-01-01';
        $end = $end ?: '2999-12-31';
        $format = $format ?: 'format_1';

        //Get sum of totals before start date
        $previous_transaction_sums = $this->__transactionQuery($contact_id, $start, null, $location_id)
                ->select(
                    DB::raw("SUM(IF(type = 'purchase', final_total, 0)) as total_purchase"),
                    DB::raw("SUM(IF(type = 'sell' AND status = 'final', final_total, 0)) as total_invoice"),
                    DB::raw("SUM(IF(type = 'sell_return', final_total, 0)) as total_sell_return"),
                    DB::raw("SUM(IF(type = 'purchase_return', final_total, 0)) as total_purchase_return"),
                    DB::raw("SUM(IF(type = 'opening_balance', final_total, 0)) as total_opening_balance"),
                    DB::raw("SUM(IF(type = 'ledger_discount', final_total, 0)) as total_ledger_discount")
                )->first();

        //Get payment totals before start date
        $prev_payments = $this->__paymentQuery($contact_id, $start, null, $location_id)
                            ->select('transaction_payments.*', 'bl.name as location_name', 't.type as transaction_type', 'is_advance')
                                    ->get()
                                    ->concat($this->pagosSoNoFinanceiro((int) $contact_id, $start, null, $location_id));

        $prev_total_invoice_paid = $prev_payments->where('transaction_type', 'sell')->where('is_return', 0)->sum('amount');
        $prev_total_ob_paid = $prev_payments->where('transaction_type', 'opening_balance')->where('is_return', 0)->sum('amount');
        $prev_total_sell_change_return = $prev_payments->where('transaction_type', 'sell')->where('is_return', 1)->sum('amount');
        $prev_total_sell_change_return = ! empty($prev_total_sell_change_return) ? $prev_total_sell_change_return : 0;
        $prev_total_invoice_paid -= $prev_total_sell_change_return;
        $prev_total_purchase_paid = $prev_payments->where('transaction_type', 'purchase')->where('is_return', 0)->sum('amount');
        $prev_total_sell_return_paid = $prev_payments->where('transaction_type', 'sell_return')->sum('amount');
        $prev_total_purchase_return_paid = $prev_payments->where('transaction_type', 'purchase_return')->sum('amount');
        //$prev_total_advance_payment = $prev_payments->where('is_advance', 1)->sum('amount');
        $prev_total_advance_payment = $this->__paymentQuery($contact_id, $start, null, $location_id)
                                        ->select('bl.name as location_name',
                                                't.type as transaction_type',
                                                'is_advance',
                                                'transaction_payments.id',
                                                DB::raw('(transaction_payments.amount - COALESCE((SELECT SUM(amount) from transaction_payments as TP where TP.parent_id = transaction_payments.id), 0)) as amount')
                                        )
                                        ->where('is_advance', 1)
                                        ->get()
                                        ->sum('amount');

        $total_prev_paid = $prev_total_invoice_paid + $prev_total_purchase_paid - $prev_total_sell_return_paid - $prev_total_purchase_return_paid + $prev_total_ob_paid + $prev_total_advance_payment;

        $total_prev_invoice = $previous_transaction_sums->total_purchase + $previous_transaction_sums->total_invoice - $previous_transaction_sums->total_sell_return - $previous_transaction_sums->total_purchase_return + $previous_transaction_sums->total_opening_balance - $previous_transaction_sums->total_ledger_discount;
        //$total_prev_paid = $prev_payments_sum->total_paid;
        $beginning_balance = $total_prev_invoice - $total_prev_paid;

        $contact = Contact::find($contact_id);

        $with = ['location'];
        if ($line_details) {
            $with = ['location', 'sell_lines', 'sell_lines.sub_unit', 'sell_lines.product',
                'sell_lines.variations', 'sell_lines.product.unit', 'sell_lines.variations.product_variation',
                'sell_lines.line_tax', 'purchase_lines', 'purchase_lines.product', 'purchase_lines.variations',
                'purchase_lines.variations.product_variation', 'purchase_lines.line_tax',
                'purchase_lines.product.unit', 'purchase_lines.product.unit.sub_units', ];
        }
        //Get transaction totals between dates
        $transaction_query = $this->__transactionQuery($contact_id, $start, $end, $location_id)
                            ->with(['location'])
                            ->select('transactions.*');

        if ($format == 'format_2') {
            $transaction_query->leftjoin('transaction_payments as tp', 'tp.transaction_id', '=', 'transactions.id')
                            ->addSelect(DB::raw('COALESCE(SUM(tp.amount), 0) as total_paid'))
                            ->groupBy('transactions.id');
        }

        $transactions = $transaction_query->get();
        if ($format == 'format_2') {
            app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->completarPago((int) request()->session()->get('user.business_id'),
                $transactions->whereIn('type', ['sell', 'purchase']));
        }
        $transaction_types = Transaction::transactionTypes();
        $ledger = [];

        $opening_balance = 0;
        $opening_balance_paid = 0;
        $ledger_discount = 0;

        foreach ($transactions as $transaction) {
            if ($transaction->type == 'opening_balance') {
                //Skip opening balance, it will be added in the end
                $opening_balance += $transaction->final_total;

                continue;
            }

            if ($transaction->type == 'ledger_discount') {
                $ledger_discount += $transaction->final_total;
            }

            $temp_array = [
                'date' => $transaction->transaction_date,
                'ref_no' => in_array($transaction->type, ['sell', 'sell_return']) ? $transaction->invoice_no : $transaction->ref_no,
                'type' => $transaction_types[$transaction->type],
                'location' => $transaction->location->name ?? '',
                'payment_status' => ! in_array($transaction->type, ['ledger_discount']) ? __('lang_v1.'.$transaction->payment_status) : '',
                'total' => '',
                'payment_method' => '',
                'debit' => in_array($transaction->type, ['sell', 'purchase_return']) || ($transaction->sub_type == 'purchase_discount') ? $transaction->final_total : '',
                'credit' => in_array($transaction->type, ['purchase', 'sell_return']) || ($transaction->sub_type == 'sell_discount') ? $transaction->final_total : '',
                'others' => $transaction->additional_notes,
                'transaction_id' => $transaction->id,
                'transaction_type' => $transaction->type,
            ];

            if ($format == 'format_2') {
                $temp_array['final_total'] = $transaction->final_total;
                $temp_array['total_due'] = $transaction->final_total - $transaction->total_paid;
                $temp_array['due_date'] = $transaction->due_date;
                $temp_array['payment_status'] = $transaction->payment_status;
            }

            if ($format == 'format_3') {
                foreach ($transaction->sell_lines as $key => $value) {
                    if (! empty($value->sub_unit_id)) {
                        $formated_sell_line = $this->recalculateSellLineTotals($business_id, $value);
                        $transaction->sell_lines[$key] = $formated_sell_line;
                    }
                }
                $productUtil = new \App\Utils\ProductUtil();
                foreach ($transaction->purchase_lines as $key => $value) {
                    if (! empty($value->sub_unit_id)) {
                        $formated_purchase_line = $productUtil->changePurchaseLineUnit($value, $business_id);
                        $transaction->purchase_lines[$key] = $formated_purchase_line;
                    }
                }

                $temp_array['sell_lines'] = $transaction->sell_lines;
                $temp_array['purchase_lines'] = $transaction->purchase_lines;
            }

            $ledger[] = $temp_array;
        }

        $invoice_sum = $transactions->where('type', 'sell')->sum('final_total');
        $purchase_sum = $transactions->where('type', 'purchase')->sum('final_total');
        $sell_return_sum = $transactions->where('type', 'sell_return')->sum('final_total');
        $purchase_return_sum = $transactions->where('type', 'purchase_return')->sum('final_total');

        // Get payment totals between dates. O format_2 (resumido) não lista pagamento, mas o total abate.
        $payments = $this->__paymentQuery($contact_id, $start, $end, $location_id)
                        ->select('transaction_payments.*', 'bl.name as location_name', 't.type as transaction_type', 't.ref_no', 't.invoice_no')
                        ->get()
                        ->concat($this->pagosSoNoFinanceiro((int) $contact_id, $start, $end, $location_id));

        $paymentTypes = $this->payment_types(null, true, $business_id);

        $total_reverse_payment = 0;

        foreach ($payments as $payment) {
            if ($payment->transaction_type == 'opening_balance') {
                $opening_balance_paid += $payment->amount;
            }

            if ($contact->type == 'customer' && $payment->is_advance == 0 && empty($payment->transaction_id) && $payment->payment_type == 'debit') {
                $total_reverse_payment += $payment->amount;
            }
            if ($contact->type == 'supplier' && $payment->is_advance == 0 && empty($payment->transaction_id) && $payment->payment_type == 'credit') {
                $total_reverse_payment += $payment->amount;
            }

            //Hide all the adjusted payments because it has already been summed as advance payment
            if (! empty($payment->parent_id) || $format == 'format_2') {
                continue;
            }

            $ref_no = in_array($payment->transaction_type, ['sell', 'sell_return']) ? $payment->invoice_no : $payment->ref_no;
            $note = $payment->note;
            if (! empty($ref_no)) {
                $note .= '<small>'.__('account.payment_for').': '.$ref_no.'</small>';
            }

            if ($payment->is_advance == 1) {
                $note .= '<small>'.__('lang_v1.advance_payment').'</small>';
            }

            if ($payment->is_return == 1) {
                $note .= '<small>('.__('lang_v1.change_return').')</small>';
            }

            $ledger[] = [
                'date' => $payment->paid_on,
                'ref_no' => $payment->payment_ref_no,
                'type' => $transaction_types['payment'],
                'location' => $payment->location_name,
                'payment_status' => '',
                'total' => '',
                'payment_method' => ! empty($paymentTypes[$payment->method]) ? $paymentTypes[$payment->method] : '',
                'payment_method_key' => $payment->method,
                'debit' => in_array($payment->transaction_type, ['purchase', 'sell_return']) || ($payment->is_advance == 1 && $contact->type == 'supplier') || (in_array($payment->transaction_type, ['sell', 'purchase_return', 'opening_balance']) && $payment->is_return == 1) || $payment->payment_type == 'debit' ? $payment->amount : '',
                'credit' => (in_array($payment->transaction_type, ['sell', 'purchase_return', 'opening_balance']) || ($payment->is_advance == 1 && in_array($contact->type, ['customer', 'both']))) && $payment->is_return == 0 || $payment->payment_type == 'credit' ? $payment->amount : '',
                'others' => $note,
            ];
        }

        $total_excess_advance_payment = $this->__paymentQuery($contact_id, $start, $end, $location_id)
                                    ->select(
                                            DB::raw('(transaction_payments.amount - COALESCE((SELECT SUM(amount) from transaction_payments as TP where TP.parent_id = transaction_payments.id), 0)) as amount')
                                    )
                                    ->where('is_advance', 1)
                                    ->get()
                                    ->sum('amount');
        $total_advance_payment = $this->__paymentQuery($contact_id, $start, $end, $location_id)
                                ->select(
                                        DB::raw('SUM(transaction_payments.amount) as amount')
                                )
                                ->where('method', 'advance')
                                ->get()
                                ->sum('amount');

        $total_invoice_paid = ! empty($payments) ? $payments->where('transaction_type', 'sell')->where('is_return', 0)->sum('amount') : 0;
        $total_sell_change_return = ! empty($payments) ? $payments->where('transaction_type', 'sell')->where('is_return', 1)->sum('amount') : 0;
        $total_sell_change_return = ! empty($total_sell_change_return) ? $total_sell_change_return : 0;
        $total_invoice_paid -= $total_sell_change_return;
        $total_purchase_paid = ! empty($payments) ? $payments->where('transaction_type', 'purchase')->where('is_return', 0)->sum('amount') : 0;
        $total_sell_return_paid = ! empty($payments) ? $payments->where('transaction_type', 'sell_return')->sum('amount') : 0;
        $total_purchase_return_paid = ! empty($payments) ? $payments->where('transaction_type', 'purchase_return')->sum('amount') : 0;

        $total_invoice_paid += $opening_balance_paid;

        $start_date = $this->format_date($inicio_pedido);
        $end_date = $this->format_date($fim_pedido);

        $total_invoice = $invoice_sum - $sell_return_sum;
        $total_purchase = $purchase_sum - $purchase_return_sum;

        $opening_balance_due = $opening_balance;
        $total_paid = $total_invoice_paid + $total_purchase_paid - $total_sell_return_paid - $total_purchase_return_paid + $total_excess_advance_payment - $total_advance_payment;

        $total_transactions_paid = $total_invoice_paid + $total_purchase_paid - $total_sell_return_paid - $total_purchase_return_paid;

        $curr_due = $total_invoice + $total_purchase - $total_transactions_paid + $beginning_balance + $opening_balance_due;

        //Sort by date
        if (! empty($ledger)) {
            usort($ledger, function ($a, $b) {
                $t1 = strtotime($a['date']);
                $t2 = strtotime($b['date']);

                return $t1 - $t2;
            });
        }

        $total_opening_bal = $beginning_balance + $opening_balance_due;
        if ($format != 'format_2') {
            //Add Beginning balance & openining balance to ledger
            $ledger = array_merge([[
                'date' => $inicio_pedido,
                'ref_no' => '',
                'type' => __('lang_v1.opening_balance'),
                'location' => '',
                'payment_status' => '',
                'total' => '',
                'payment_method' => '',
                'debit' => $contact->type == 'customer' ? abs($total_opening_bal) : '',
                'credit' => $contact->type == 'supplier' ? abs($total_opening_bal) : '',
                'others' => '',
                'final_total' => abs($total_opening_bal),
                'total_due' => 0,
                'due_date' => null,
            ]], $ledger);
        }

        $bal = 0;
        // Saldo da linha em NÚMERO, para tela e planilha: `balance` é texto pronto ("1.234,56 Dr") e
        // `(float)` dele perde o milhar. Positivo = em aberto, o mesmo sinal de `balance_due`.
        $sinalEmAberto = $contact->type == 'supplier' ? -1 : 1;
        $saldoEmAberto = $total_opening_bal;
        foreach ($ledger as $key => $val) {
            $credit = ! empty($val['credit']) ? $val['credit'] : 0;
            $debit = ! empty($val['debit']) ? $val['debit'] : 0;

            //Skip advance method payment because it is already added in customer advance payment
            if (! empty($val['payment_method_key']) && $val['payment_method_key'] == 'advance') {
                $credit = 0;
                $debit = 0;
            }

            $bal += ($credit - $debit);
            $balance = $this->num_f(abs($bal));

            if ($bal < 0) {
                $balance .= ' '.__('lang_v1.dr');
            } elseif ($bal > 0) {
                $balance .= ' '.__('lang_v1.cr');
            }

            $ledger[$key]['balance'] = $balance;

            if ($format == 'format_2') {
                // Resumido: o que falta NESTE documento, como no PDF (não há linha de pagamento para acumular).
                $ledger[$key]['balance_value'] = round($sinalEmAberto * ($debit <=> $credit) * (float) $val['total_due'], 2);

                continue;
            }

            // A 1ª linha é o próprio saldo inicial, que já está no ponto de partida.
            if ($key > 0) {
                $saldoEmAberto += $sinalEmAberto * ($debit - $credit);
            }
            $ledger[$key]['balance_value'] = round((float) $saldoEmAberto, 2);
        }

        //Get Overall transaction
        $overall_transaction_sums = $this->__transactionQuery($contact_id, null, null, $location_id)
                ->select(
                    DB::raw("SUM(IF(type = 'purchase', final_total, 0)) as total_purchase"),
                    DB::raw("SUM(IF(type = 'sell' AND status = 'final', final_total, 0)) as total_invoice"),
                    DB::raw("SUM(IF(type = 'sell_return', final_total, 0)) as total_sell_return"),
                    DB::raw("SUM(IF(type = 'purchase_return', final_total, 0)) as total_purchase_return"),
                    DB::raw("SUM(IF(type = 'opening_balance', final_total, 0)) as total_opening_balance"),
                    DB::raw("SUM(IF(type = 'ledger_discount', final_total, 0)) as total_ledger_discount")
                )->first();
        $total_overall_invoice = $overall_transaction_sums->total_invoice - $overall_transaction_sums->total_sell_return + $overall_transaction_sums->total_opening_balance - $overall_transaction_sums->total_ledger_discount;
        $total_overall_purchase = $overall_transaction_sums->total_purchase - $overall_transaction_sums->total_purchase_return;
        $overall_ledger_discount = $overall_transaction_sums->total_ledger_discount;

        //Get Overall transaction payment
        $overall_payments = $this->__paymentQuery($contact_id, null, null, $location_id)
                            ->select('transaction_payments.*', 'bl.name as location_name', 't.type as transaction_type', 'is_advance')
                                    ->get()
                                    ->concat($this->pagosSoNoFinanceiro((int) $contact_id, null, null, $location_id));
        $overall_total_invoice_paid = $overall_payments->where('transaction_type', 'sell')->where('is_return', 0)->sum('amount');
        $overall_total_ob_paid = $overall_payments->where('transaction_type', 'opening_balance')->where('is_return', 0)->sum('amount');
        $overall_total_sell_change_return = $overall_payments->where('transaction_type', 'sell')->where('is_return', 1)->sum('amount');
        $overall_total_sell_change_return = ! empty($overall_total_sell_change_return) ? $overall_total_sell_change_return : 0;
        $overall_total_invoice_paid -= $overall_total_sell_change_return;
        $overall_total_purchase_paid = $overall_payments->where('transaction_type', 'purchase')->where('is_return', 0)->sum('amount');
        $overall_total_sell_return_paid = $overall_payments->where('transaction_type', 'sell_return')->sum('amount');
        $overall_total_purchase_return_paid = $overall_payments->where('transaction_type', 'purchase_return')->sum('amount');
        
        $overall_total_advance_payment = $this->__paymentQuery($contact_id, null, null, $location_id)
                                        ->select('bl.name as location_name',
                                                't.type as transaction_type',
                                                'is_advance',
                                                'transaction_payments.id',
                                                DB::raw('(transaction_payments.amount - COALESCE((SELECT SUM(amount) from transaction_payments as TP where TP.parent_id = transaction_payments.id), 0)) as amount')
                                        )
                                        ->where('is_advance', 1)
                                        ->get()
                                        ->sum('amount');

        $total_overall_paid_customer = $overall_total_invoice_paid - $overall_total_sell_return_paid + $overall_total_ob_paid; //Add '+ $overall_total_advance_payment'

        $total_overall_paid_supplier = $overall_total_purchase_paid - $overall_total_purchase_return_paid;
        $overall_due = $total_overall_invoice + $total_overall_purchase - $total_overall_paid_customer - $total_overall_paid_supplier - $overall_ledger_discount;

        $output = [
            'ledger' => $ledger,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'total_invoice' => $total_invoice,
            'total_purchase' => $total_purchase,
            'beginning_balance' => $beginning_balance + $opening_balance_due,
            'balance_due' => $curr_due,
            'total_paid' => $total_paid,
            'total_reverse_payment' => $total_reverse_payment,
            'ledger_discount' => $ledger_discount,

            'all_total_invoice' => $total_overall_invoice,
            'all_invoice_paid' => $total_overall_paid_customer,
            // 'all_total_paid' => $all_total_paid,
            'all_total_purchase' => $total_overall_purchase,
            'all_purchase_paid' => $total_overall_paid_supplier,
            'all_balance_due' => $overall_due,
            'all_ledger_discount' => $overall_ledger_discount,
        ];

        return $output;
    }

    /**
     * Query to get transaction totals for a customer
     */
    private function __transactionQuery($contact_id, $start, $end = null, $location_id = null)
    {
        $business_id = request()->session()->get('user.business_id');
        $transaction_type_keys = array_keys(Transaction::transactionTypes());

        $query = Transaction::where('transactions.contact_id', $contact_id)
                        ->where('transactions.business_id', $business_id)
                        ->whereNotIn('transactions.status', ['draft', 'cancelled'])
                        ->whereRaw(\App\Services\Pessoas\LojasDaPessoa::sql())
                        ->whereIn('transactions.type', $transaction_type_keys);

        if (! empty($start) && ! empty($end)) {
            $query->whereDate(
                'transactions.transaction_date',
                '>=',
                $start
            )
                ->whereDate('transactions.transaction_date', '<=', $end)->get();
        }

        if (! empty($location_id)) {
            $query->where('transactions.location_id', $location_id);
        }

        if (! empty($start) && empty($end)) {
            $query->whereDate('transactions.transaction_date', '<', $start);
        }

        return $query;
    }

    /**
     * O que o contato pagou (ou recebeu) só pela tela do Financeiro, com a forma das linhas de `__paymentQuery`, para o
     * extrato contar o mesmo que a lista e a ficha (UC-SH-21). Datas como lá: início e fim, ou só "antes do início".
     *
     * @return \Illuminate\Support\Collection<int, TransactionPayment>
     */
    private function pagosSoNoFinanceiro(int $contact_id, ?string $start, ?string $end = null, $location_id = null): \Illuminate\Support\Collection
    {
        $business_id = (int) request()->session()->get('user.business_id');
        $contas = $this->__transactionQuery($contact_id, null, null, $location_id)->whereIn('transactions.type', ['sell', 'purchase']);
        $linhas = collect(app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->lancamentosSoNoFinanceiro($business_id, $contas))
            ->filter(fn (array $l) => empty($start) || (empty($end) ? $l['dia'] < $start : $l['dia'] >= $start && $l['dia'] <= $end));
        $donas = $linhas->isEmpty() ? collect() : Transaction::where('transactions.business_id', $business_id)
            ->leftJoin('business_locations as bl', 'bl.id', '=', 'transactions.location_id')->whereIn('transactions.id', $linhas->pluck('conta')->unique()->all())
            ->get(['transactions.id', 'transactions.type', 'transactions.ref_no', 'transactions.invoice_no', 'bl.name as location_name'])->keyBy('id');

        return $linhas->values()->map(function (array $l) use ($donas, $contact_id): TransactionPayment {
            $conta = $donas[$l['conta']];

            return (new TransactionPayment)->forceFill([
                'transaction_id' => $conta->id, 'amount' => $l['valor'], 'paid_on' => $l['dia'].' 00:00:00', 'method' => null, 'is_return' => 0,
                'is_advance' => 0, 'parent_id' => null, 'payment_for' => $contact_id, 'payment_type' => null, 'payment_ref_no' => '',
                'note' => $conta->type === 'sell' ? 'Recebido no Financeiro. ' : 'Pago no Financeiro. ',
                'transaction_type' => $conta->type, 'location_name' => (string) $conta->getAttribute('location_name'),
                'ref_no' => $conta->ref_no, 'invoice_no' => $conta->invoice_no,
            ]);
        });
    }

    /**
     * Query to get payment details for a customer
     */
    private function __paymentQuery($contact_id, $start, $end = null, $location_id = null)
    {
        $business_id = request()->session()->get('user.business_id');

        $query = TransactionPayment::leftJoin(
            'transactions as t',
            'transaction_payments.transaction_id',
            '=',
            't.id'
        )
            ->leftJoin('business_locations as bl', 't.location_id', '=', 'bl.id')
            ->where('transaction_payments.payment_for', $contact_id)
            ->whereNot('t.type', 'expense') // use to not diaplay expense in payment list in ledger
            ->whereRaw(\App\Services\Pessoas\LojasDaPessoa::sql('t'));
        //->whereNull('transaction_payments.parent_id');

        if (! empty($start) && ! empty($end)) {
            $query->whereDate('paid_on', '>=', $start)
                        ->whereDate('paid_on', '<=', $end);
        }

        if (! empty($start) && empty($end)) {
            $query->whereDate('paid_on', '<', $start);
        }

        if (! empty($location_id)) {
            //if location id present get all transaction with the location id and opening balance
            $query->where(function ($q) use ($location_id) {
                $q->where('transaction_payments.is_advance', 1)
                     ->orWhere('t.location_id', $location_id);
            });
        }

        return $query;
    }

    //
    public function getProfitLossDetails($business_id, $location_id, $start_date, $end_date, $user_id = null, $permitted_locations = null)
    {
        //For Opening stock date should be 1 day before
        $day_before_start_date = \Carbon::createFromFormat('Y-m-d', $start_date)->subDay()->format('Y-m-d');

        $filters = ['user_id' => $user_id];
        //Get Opening stock
        $opening_stock = $this->getOpeningClosingStock($business_id, $day_before_start_date, $location_id, true, false, $filters, $permitted_locations);

        //Get Closing stock
        $closing_stock = $this->getOpeningClosingStock(
            $business_id,
            $end_date,
            $location_id,
            false,
            false,
            $filters,
            $permitted_locations
        );

        //Get Purchase details
        $purchase_details = $this->getPurchaseTotals(
            $business_id,
            $start_date,
            $end_date,
            $location_id,
            $user_id,
            $permitted_locations
        );

        //Get Sell details
        $sell_details = $this->getSellTotals(
            $business_id,
            $start_date,
            $end_date,
            $location_id,
            $user_id,
            $permitted_locations
        );

        $transaction_types = [
            'purchase_return', 'sell_return', 'expense', 'stock_adjustment', 'sell_transfer', 'purchase', 'sell',
        ];

        $transaction_totals = $this->getTransactionTotals(
            $business_id,
            $transaction_types,
            $start_date,
            $end_date,
            $location_id,
            $user_id,
            $permitted_locations
        );

        $gross_profit = $this->getGrossProfit(
            $business_id,
            $start_date,
            $end_date,
            $location_id,
            $user_id,
            $permitted_locations
        );

        $data['total_purchase_shipping_charge'] = ! empty($purchase_details['total_shipping_charges']) ? $purchase_details['total_shipping_charges'] : 0;
        $data['total_sell_shipping_charge'] = ! empty($sell_details['total_shipping_charges']) ? $sell_details['total_shipping_charges'] : 0;

        $data['total_purchase_additional_expense'] = ! empty($purchase_details['total_additional_expense']) ? $purchase_details['total_additional_expense'] : 0;
        $data['total_sell_additional_expense'] = ! empty($sell_details['total_additional_expense']) ? $sell_details['total_additional_expense'] : 0;
        //Shipping
        $data['total_transfer_shipping_charges'] = ! empty($transaction_totals['total_transfer_shipping_charges']) ? $transaction_totals['total_transfer_shipping_charges'] : 0;
        //Discounts
        $total_purchase_discount = $transaction_totals['total_purchase_discount'];
        $total_sell_discount = $transaction_totals['total_sell_discount'];
        $total_reward_amount = $transaction_totals['total_reward_amount'];
        $total_sell_round_off = $transaction_totals['total_sell_round_off'];
        $total_sell_return_discount = $transaction_totals['total_sell_return_discount'];

        //Stocks
        $data['opening_stock'] = ! empty($opening_stock) ? $opening_stock : 0;
        $data['closing_stock'] = ! empty($closing_stock) ? $closing_stock : 0;

        //Purchase
        $data['total_purchase'] = ! empty($purchase_details['total_purchase_exc_tax']) ? $purchase_details['total_purchase_exc_tax'] : 0;
        $data['total_purchase_discount'] = ! empty($total_purchase_discount) ? $total_purchase_discount : 0;
        $data['total_purchase_return'] = $transaction_totals['total_purchase_return_exc_tax'];

        //Sales
        $data['total_sell'] = ! empty($sell_details['total_sell_exc_tax']) ? $sell_details['total_sell_exc_tax'] : 0;
        $data['total_sell_discount'] = ! empty($total_sell_discount) ? $total_sell_discount : 0;
        $data['total_sell_return_discount'] = ! empty($total_sell_return_discount) ? $total_sell_return_discount : 0;
        $data['total_sell_return'] = $transaction_totals['total_sell_return_exc_tax'];

        $data['total_sell_round_off'] = ! empty($total_sell_round_off) ? $total_sell_round_off : 0;

        //Expense
        $data['total_expense'] = $transaction_totals['total_expense'];

        //Stock adjustments
        $data['total_adjustment'] = $transaction_totals['total_adjustment'];
        $data['total_recovered'] = $transaction_totals['total_recovered'];

        // $data['closing_stock'] = $data['closing_stock'] - $data['total_adjustment'];

        $data['total_reward_amount'] = ! empty($total_reward_amount) ? $total_reward_amount : 0;

        $moduleUtil = new ModuleUtil();

        $module_parameters = [
            'business_id' => $business_id,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'location_id' => $location_id,
            'user_id' => $user_id,
            'permitted_locations' => $permitted_locations
        ];
        
        $modules_data = $moduleUtil->getModuleData('profitLossReportData', $module_parameters);

      
        $data['left_side_module_data'] = [];
        $data['right_side_module_data'] = [];
        $module_total = 0;
        if (! empty($modules_data)) {
            foreach ($modules_data as $module_data) {
                if (! empty($module_data[0])) {
                    foreach ($module_data[0] as $array) {
                        $data['left_side_module_data'][] = $array;
                        if (! empty($array['add_to_net_profit'])) {
                            $module_total -= $array['value'];
                        }
                    }
                }
                if (! empty($module_data[1])) {
                    foreach ($module_data[1] as $array) {
                        $data['right_side_module_data'][] = $array;
                        if (! empty($array['add_to_net_profit'])) {
                            $module_total += $array['value'];
                        }
                    }
                }
            }
        }

        // $data['net_profit'] = $module_total + $data['total_sell']
        //                         + $data['closing_stock']
        //                         - $data['total_purchase']
        //                         - $data['total_sell_discount']
        //                         + $data['total_sell_round_off']
        //                         - $data['total_reward_amount']
        //                         - $data['opening_stock']
        //                         - $data['total_expense']
        //                         + $data['total_recovered']
        //                         - $data['total_transfer_shipping_charges']
        //                         - $data['total_purchase_shipping_charge']
        //                         + $data['total_sell_shipping_charge']
        //                         + $data['total_purchase_discount']
        //                         + $data['total_purchase_return']
        //                         - $data['total_sell_return'];
        $data['net_profit'] = $module_total + $gross_profit
                                + ($data['total_sell_round_off'] + $data['total_recovered'] + $data['total_sell_shipping_charge'] + $data['total_purchase_discount'] + $data['total_sell_additional_expense'] + $data['total_sell_return_discount']
                                ) - ($data['total_reward_amount'] + $data['total_expense'] + $data['total_adjustment'] + $data['total_transfer_shipping_charges'] + $data['total_purchase_shipping_charge'] + $data['total_purchase_additional_expense'] + $data['total_sell_discount']
                                );

        //get gross profit from Project Module
        $module_parameters = [
            'business_id' => $business_id,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'location_id' => $location_id,
        ];
        $grossProfitData = $moduleUtil->getModuleData('grossProfit', $module_parameters);

        // if (! empty($project_module_data['Project']['gross_profit'])) {
        //     $gross_profit = $gross_profit + $project_module_data['Project']['gross_profit'];
        //     $data['gross_profit_label'] = __('project::lang.project_invoice');
        // }

        $data['gross_profit_label'] = [];
        if(! empty($grossProfitData)){
            foreach($grossProfitData as $value){
                $data['gross_profit_label'][] = $value['label'];
                $gross_profit = $gross_profit + $value['value'];
            }
        }

        $data['gross_profit'] = $gross_profit;
        $data['custo_material_os'] = app(\App\Services\Relatorios\MaterialGastoNaOs::class)->noLucro((int) $business_id, $start_date, $end_date, $location_id, $user_id, $permitted_locations);

        //get sub type for total sales
        $sales_by_subtype = Transaction::where('business_id', $business_id)
            ->where('type', 'sell')
            ->where('status', 'final');
        if (! empty($start_date) && ! empty($end_date)) {
            if ($start_date == $end_date) {
                $sales_by_subtype->whereDate('transaction_date', $end_date);
            } else {
                $sales_by_subtype->whereBetween(DB::raw('transaction_date'), [$start_date, $end_date]);
            }
        }
        $sales_by_subtype = $sales_by_subtype->select(DB::raw('SUM(total_before_tax) as total_before_tax'), 'sub_type')
            ->whereNotNull('sub_type')
            ->groupBy('transactions.sub_type')
            ->get();
        $data['total_sell_by_subtype'] = $sales_by_subtype;

        return $data;
    }

    /**
     * Creates recurring expense from existing expense
     *
     * @param  obj  $transaction
     * @return obj $recurring_invoice
     */
    public function createRecurringExpense($transaction)
    {
        $data = $transaction->toArray();

        unset($data['id']);
        unset($data['created_at']);
        unset($data['updated_at']);
        unset($data['ref_no']);
        $data['payment_status'] = 'due';
        $data['recur_parent_id'] = $transaction->id;
        $data['is_recurring'] = 0;
        $data['recur_interval'] = null;
        $data['recur_interval_type'] = null;
        $data['recur_repetitions'] = 0;
        $data['recur_stopped_on'] = null;
        $data['transaction_date'] = \Carbon::now();

        if (isset($data['recurring_invoices'])) {
            unset($data['recurring_invoices']);
        }

        if (isset($data['business'])) {
            unset($data['business']);
        }

        //Update reference count
        $ref_count = $this->setAndGetReferenceCount('expense', $transaction->business_id);
        //Generate reference number
        $data['ref_no'] = $this->generateReferenceNumber('expense', $ref_count, $transaction->business_id);

        $recurring_expense = Transaction::create($data);

        return $recurring_expense;
    }

    public function createExpense($request, $business_id, $user_id, $format_data = true)
    {
        $transaction_data = $request->only(['ref_no', 'transaction_date',
            'location_id', 'final_total', 'expense_for', 'additional_notes',
            'expense_category_id', 'tax_id', 'contact_id', ]);

        $transaction_data['business_id'] = $business_id;
        $transaction_data['created_by'] = $user_id;
        $transaction_data['type'] = ! empty($request->input('is_refund')) && $request->input('is_refund') == 1 ? 'expense_refund' : 'expense';
        $transaction_data['status'] = 'final';
        $transaction_data['payment_status'] = 'due';
        $transaction_data['final_total'] = $format_data ? $this->num_uf(
                $transaction_data['final_total']
            ) : $transaction_data['final_total'];
        if ($request->has('transaction_date')) {
            $transaction_data['transaction_date'] = $format_data ? $this->uf_date($transaction_data['transaction_date'], true) : $transaction_data['transaction_date'];
        } else {
            $transaction_data['transaction_date'] = \Carbon::now();
        }

        if ($request->has('expense_sub_category_id')) {
            $transaction_data['expense_sub_category_id'] = $request->input('expense_sub_category_id');
        }

        $transaction_data['total_before_tax'] = $transaction_data['final_total'];
        if (! empty($transaction_data['tax_id'])) {
            $tax_details = TaxRate::find($transaction_data['tax_id']);
            $transaction_data['total_before_tax'] = $this->calc_percentage_base($transaction_data['final_total'], $tax_details->amount);
            $transaction_data['tax_amount'] = $transaction_data['final_total'] - $transaction_data['total_before_tax'];
        }

        // `is_recurring` = 0 quer dizer que não se repete; só a presença do campo não basta.
        if ($request->boolean('is_recurring')) {
            $transaction_data['is_recurring'] = 1;
            $transaction_data['recur_interval'] = ! empty($request->input('recur_interval')) ? $request->input('recur_interval') : 1;
            $transaction_data['recur_interval_type'] = $request->input('recur_interval_type');
            $transaction_data['recur_repetitions'] = $request->input('recur_repetitions');
            $transaction_data['subscription_repeat_on'] = $request->input('recur_interval_type') == 'months' && ! empty($request->input('subscription_repeat_on')) ? $request->input('subscription_repeat_on') : null;
        }

        //Update reference count
        $ref_count = $this->setAndGetReferenceCount('expense', $business_id);
        //Generate reference number
        if (empty($transaction_data['ref_no'])) {
            $transaction_data['ref_no'] = $this->generateReferenceNumber('expense', $ref_count, $business_id);
        }

        //upload document
        $document_name = $this->uploadFile($request, 'document', 'documents');
        if (! empty($document_name)) {
            $transaction_data['document'] = $document_name;
        }

        $transaction = Transaction::create($transaction_data);

        $payments = ! empty($request->input('payment')) ? $request->input('payment') : [];
        //add expense payment
        $this->createOrUpdatePaymentLines($transaction, $payments, $business_id);

        //update payment status
        $this->updatePaymentStatus($transaction->id, $transaction->final_total);

        return $transaction;
    }

    public function updateExpense($request, $id, $business_id, $format_data = true)
    {
        $transaction_data = [];
        $transaction = Transaction::where('business_id', $business_id)
                                ->whereIn('type', ['expense', 'expense_refund'])
                                ->findOrFail($id);

        if ($request->has('ref_no')) {
            $transaction_data['ref_no'] = $request->input('ref_no');
        }
        if ($request->has('expense_for')) {
            $transaction_data['expense_for'] = $request->input('expense_for');
        }
        if ($request->has('contact_id')) {
            $transaction_data['contact_id'] = $request->input('contact_id');
        }
        if ($request->has('transaction_date')) {
            $transaction_data['transaction_date'] = $format_data ? $this->uf_date($request->input('transaction_date'), true) : $request->input('transaction_date');
        }
        if ($request->has('location_id')) {
            $transaction_data['location_id'] = $request->input('location_id');
        }
        if ($request->has('additional_notes')) {
            $transaction_data['additional_notes'] = $request->input('additional_notes');
        }

        if ($request->has('expense_sub_category_id')) {
            $transaction_data['expense_sub_category_id'] = $request->input('expense_sub_category_id');
        }

        if ($request->has('expense_category_id')) {
            $transaction_data['expense_category_id'] = $request->input('expense_category_id');
        }
        $final_total = $request->has('final_total') ? $request->input('final_total') : $transaction->final_total;
        if ($request->has('final_total')) {
            $transaction_data['final_total'] = $format_data ? $this->num_uf(
                $final_total
            ) : $final_total;
            $final_total = $transaction_data['final_total'];
        }

        $transaction_data['total_before_tax'] = $final_total;
        $tax_id = ! empty($request->input('tax_id')) ? $request->input('tax_id') : $transaction->tax_id;
        if (! empty($tax_id)) {
            $transaction_data['tax_id'] = $tax_id;
            $tax_details = TaxRate::find($tax_id);
            $transaction_data['total_before_tax'] = $this->calc_percentage_base($final_total, $tax_details->amount);
            $transaction_data['tax_amount'] = $final_total - $transaction_data['total_before_tax'];
        } else {
            $transaction_data['tax_id'] = null;
            $transaction_data['tax_amount'] = 0;
        }

        //upload document
        $document_name = $this->uploadFile($request, 'document', 'documents');
        if (! empty($document_name)) {
            $transaction_data['document'] = $document_name;
        }

        // UC-VAPI-04: no form, caixa desmarcada não vem e quer dizer não. Na API ($format_data = false), o que não veio fica
        // como está: antes, mudar o valor de uma despesa fixa pela API a fazia parar de se repetir.
        if ($format_data || $request->has('is_recurring')) {
            $transaction_data['is_recurring'] = $request->boolean('is_recurring') ? 1 : 0;
        }
        if ($format_data || $request->has('recur_interval')) {
            $transaction_data['recur_interval'] = ! empty($request->input('recur_interval')) ? $request->input('recur_interval') : 0;
        }
        $transaction_data['recur_interval_type'] = ! empty($request->input('recur_interval_type')) ? $request->input('recur_interval_type') : $transaction->recur_interval_type;
        $transaction_data['recur_repetitions'] = ! empty($request->input('recur_repetitions')) ? $request->input('recur_repetitions') : $transaction->recur_repetitions;
        $transaction_data['subscription_repeat_on'] = ! empty($request->input('subscription_repeat_on')) ? $request->input('subscription_repeat_on') : $transaction->subscription_repeat_on;

        $transaction->update($transaction_data);
        $transaction->save();

        //update payment status
        $this->updatePaymentStatus($transaction->id, $transaction->final_total);

        return $transaction;
    }

    /**
     * Updates contact balance
     *
     * @param  \App\Contact|int  $contact
     * @param  float  $amount
     * @param  string  $type [add, deduct]
     * @return void
     */
    public function updateContactBalance($contact, $amount, $type = 'add')
    {
        if (! is_object($contact)) {
            $contact = Contact::lockForUpdate()->findOrFail($contact);
        } else {
            // Saldo relido com trava: somar sobre o que a tela leu antes perderia o que outro pedido gravou (US-FIN-096).
            $contact->balance = Contact::withTrashed()->whereKey($contact->id)->lockForUpdate()->value('balance');
        }

        if ($type == 'add') {
            $contact->balance += $amount;
        } elseif ($type == 'deduct') {
            $contact->balance -= $amount;
        }
        $contact->save();
    }

    /**
     * Fila dos pagamentos pela ficha do contato: trava o contato e as contas em aberto dele antes de qualquer leitura,
     * para dois envios ao mesmo tempo não pagarem a mesma conta nem o mesmo saldo (US-FIN-096).
     */
    private function travarContasDoContato(int $business_id, int $contact_id): void
    {
        Contact::where('business_id', $business_id)->whereKey($contact_id)->lockForUpdate()->value('id');
        $financeiro = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
        Transaction::where('business_id', $business_id)->where('contact_id', $contact_id)
            ->whereIn('type', ['sell', 'purchase', 'opening_balance', 'purchase_return'])->where('payment_status', '!=', 'paid')
            ->orderBy('id')->lockForUpdate()->pluck('id')
            ->each(fn ($id) => $financeiro->travar($business_id, (int) $id));
    }

    public function payContact($request, $format_data = true)
    {
        $contact_id = $request->input('contact_id');
        $business_id = auth()->user()->business_id;
        $this->travarContasDoContato((int) $business_id, (int) $contact_id);
        $inputs = $request->only(['amount', 'method', 'note', 'card_number', 'card_holder_name',
            'card_transaction_number', 'card_type', 'card_month', 'card_year', 'card_security',
            'cheque_number', 'bank_account_number', ]);

        //payment type option is available on pay contact modal
        $is_reverse = $request->has('is_reverse') && $request->input('is_reverse') == 1 ? true : false;

        $payment_types = $this->payment_types();

        if (! array_key_exists($inputs['method'], $payment_types)) {
            throw new \Exception('Payment method not found');
        }
        $inputs['paid_on'] = $request->input('paid_on', \Carbon::now()->toDateTimeString());
        if ($format_data) {
            $inputs['paid_on'] = $this->uf_datetime_input($inputs['paid_on']); // ISO da tela nova, ou o formato da empresa
            $inputs['amount'] = $this->num_uf($inputs['amount']);
        }
        if (round((float) $inputs['amount'], 2) < 0.01) {
            throw new \App\Exceptions\PagamentoNaoAceito('Informe um valor maior que zero.');
        }

        $inputs['created_by'] = auth()->user()->id;
        $inputs['payment_for'] = $contact_id;
        $inputs['business_id'] = $business_id;

        if (! $is_reverse) {
            $inputs['is_advance'] = 1;
        }

        for ($i = 1; $i < 8; $i++) {
            if ($inputs['method'] == 'custom_pay_'.$i) {
                $inputs['transaction_no'] = $request->input("transaction_no_{$i}");
            }
        }

        $contact = Contact::where('business_id', $business_id)
                        ->findOrFail($contact_id);

        $due_payment_type = $request->input('due_payment_type');
        if (empty($due_payment_type)) {
            $due_payment_type = $contact->type == 'supplier' ? 'purchase' : 'sell';
        }

        $prefix_type = '';
        if ($contact->type == 'customer') {
            $prefix_type = 'sell_payment';
        } elseif ($contact->type == 'supplier') {
            $prefix_type = 'purchase_payment';
        }
        $ref_count = $this->setAndGetReferenceCount($prefix_type, $business_id);
        //Generate reference number
        $payment_ref_no = $this->generateReferenceNumber($prefix_type, $ref_count, $business_id);

        $inputs['payment_ref_no'] = $payment_ref_no;

        if (! empty($request->input('account_id'))) {
            \App\Account::exigirDaEmpresa($request->input('account_id'), $business_id);
            $inputs['account_id'] = $request->input('account_id');
        }

        //get payment type (creditor debit)
        $payment_type = AccountTransaction::getAccountTransactionType($due_payment_type);

        //if reverse payment
        if ($due_payment_type == 'sell' && $is_reverse) {
            $payment_type = 'debit';
        }
        if ($due_payment_type == 'purchase' && $is_reverse) {
            $payment_type = 'credit';
        }

        $inputs['payment_type'] = $payment_type;

        //Upload documents if added
        $inputs['document'] = $this->uploadFile($request, 'document', 'documents');

        // UC-VLOJ-590: parcela vencida leva a multa e os juros da loja; no pagamento, `amount` é só o que abate a dívida.
        $recebido = $inputs['amount'];
        $plano = null;
        if ($due_payment_type == 'sell' && ! $is_reverse && app(\App\Services\Loja\RecebimentoDaDivida::class)->ligada((int) $business_id)) {
            $em = \Carbon::parse($inputs['paid_on'])->toDateString();
            $plano = app(\App\Services\Loja\RecebimentoDaDivida::class)->plano((int) $business_id, (int) $contact_id, (float) $recebido, $em,
                \App\Services\Loja\CobrancaDoAtraso::dispensa($request, (int) $business_id));
            $inputs['note'] = \App\Services\Loja\CobrancaDoAtraso::juntarNota($inputs['note'] ?? null, $plano['nota']); // UC-VLOJ-630
            $acrescimo = \App\Services\Loja\CobrancaDoAtraso::campos($plano['partes'], $em, $inputs['note']);
            if ($acrescimo !== null) {
                $inputs = ['amount' => $acrescimo['amount'] + $plano['sobra'] / 100] + $acrescimo + $inputs;
            }
        }

        $parent_payment = TransactionPayment::create($inputs);

        $inputs['amount'] = $recebido; // na conta entra tudo o que a cliente pagou
        $inputs['transaction_type'] = $due_payment_type;

        event(new TransactionPaymentAdded($parent_payment, $inputs));

        //Distribute above payment among unpaid transactions
        if (! $is_reverse) {
            $excess_amount = $this->payAtOnce($parent_payment, $due_payment_type, $plano);
        }
        //Update excess amount
        if (! empty($excess_amount)) {
            $this->updateContactBalance($contact, $excess_amount);
        }

        return $parent_payment;
    }

    /**
     * Devolução de venda pelo caminho "total por linha" (tela atual, Blade e API do Connector).
     *
     * Desde a onda 1, passo 2 (ADR 0465), é um ADAPTADOR: confere o pedido como a onda 0 fazia
     * (linha da venda, preço e imposto da venda, desconto, lastro) e entrega a gravação ao serviço
     * de ocorrências (App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda). O total pedido que
     * aumentar vira uma ocorrência com a diferença; diminuir é recusado (cancela-se a ocorrência).
     * O sell_return continua um por venda, com o mesmo valor de antes.
     *
     * @param  string  $canal  `tela` (SellReturnController) ou `api` (Connector e demais chamadores)
     */
    public function addSellReturn($input, $business_id, $user_id, $uf_number = true, string $canal = 'api')
    {
        $discount = [
            'discount_type' => $input['discount_type'] ?? 'fixed',
            'discount_amount' => $input['discount_amount'] ?? 0,
        ];

        $business = Business::with(['currency'])->findOrFail($business_id);

        $productUtil = new \App\Utils\ProductUtil();

        //Get parent sale
        $sell = Transaction::where('business_id', $business_id)
                        ->with(['sell_lines', 'sell_lines.sub_unit', 'sell_lines.product.unit'])
                        ->findOrFail($input['transaction_id']);

        if ($sell->status === 'cancelled') { // UC-EST-80: o cancelamento já devolveu a mercadoria ao estoque
            throw new \App\Exceptions\SellReturnExceedsSold('Esta venda foi cancelada e a mercadoria já voltou ao estoque. Não há o que devolver.');
        }

        // VALOR PELO SERVIDOR (Onda 0 do roteiro "Devolução V3.2 em produção", 2026-12-02).
        // Antes, preço unitário e imposto vinham do request: um POST montado inflava a devolução,
        // e com ela o abate do título e o vale-troca. Agora:
        //   - toda linha devolvida tem que ser DESTA venda (antes a linha alheia pulava a trava de
        //     lastro abaixo e mesmo assim entrava no total);
        //   - o preço é o da linha da venda (na sub-unidade, como a tela mostra), arredondado na
        //     precisão da moeda, igual ao `preco_unitario_txt` que a tela manda — a dupla prova
        //     do total (Add.tsx) continua batendo centavo a centavo;
        //   - o imposto é o da venda; o desconto da devolução segue digitável, mas nunca negativo
        //     nem acima de 100%.
        $linhas_por_id = $sell->sell_lines->keyBy('id');
        $precisao = (int) ($business->currency_precision ?? 2);
        $pedido_digitado = [];
        $preco_da_linha = [];
        foreach ($input['products'] ?? [] as $linha_devolvida) {
            $sell_line_id = $linha_devolvida['sell_line_id'] ?? null;
            if (empty($sell_line_id) || ! $linhas_por_id->has($sell_line_id)) {
                throw new \App\Exceptions\SellReturnExceedsSold('Uma das linhas devolvidas não pertence a esta venda.');
            }
            $linha_da_venda = $linhas_por_id->get($sell_line_id);
            // UC-EST-21: a peça do kit volta junto com ele e não tem valor próprio a devolver. Quem posta
            // todas as linhas pode mandá-la com zero ou com o que já voltou.
            if (\App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda::ehPecaDeKit($linha_da_venda)) {
                $pedida = $uf_number ? (float) $this->num_uf($linha_devolvida['quantity']) : (float) $linha_devolvida['quantity'];
                if ($pedida > (float) $linha_da_venda->quantity_returned + 0.00001) {
                    throw new \App\Exceptions\SellReturnExceedsSold('Esta linha é peça de um kit e volta junto com ele: devolva o kit.');
                }

                continue;
            }
            $preco = (float) $linha_da_venda->unit_price_inc_tax;
            if (! empty($linha_da_venda->sub_unit_id)) {
                // recalculateSellLineTotals devolve a própria linha (o @return array dele está errado).
                /** @var \App\TransactionSellLine $linha_na_sub_unidade */
                $linha_na_sub_unidade = $this->recalculateSellLineTotals($business_id, clone $linha_da_venda);
                $preco = (float) $linha_na_sub_unidade->unit_price_inc_tax;
            }
            $pedido_digitado[(int) $sell_line_id] = $uf_number ? (float) $this->num_uf($linha_devolvida['quantity']) : (float) $linha_devolvida['quantity'];
            $preco_da_linha[(int) $sell_line_id] = round($preco, $precisao);
        }
        if ($pedido_digitado === []) {
            throw new \App\Exceptions\SellReturnExceedsSold('Informe ao menos uma quantidade a devolver.');
        }

        // O total da devolução cobre TODAS as linhas que têm devolução: a quantidade pedida, ou o
        // que já voltou quando a linha não veio no pedido (antes, a linha ausente sumia do total
        // e continuava devolvida no estoque).
        $produtos_pelo_servidor = [];
        $pecas_devolvidas_soltas = null;
        foreach ($linhas_por_id as $id => $linha_da_venda) {
            // UC-EST-21: da peça de kit só entra no total o que foi devolvido (e creditado) como linha solta,
            // no formato antigo. O que voltou junto com o kit já está no valor dele.
            if (\App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda::ehPecaDeKit($linha_da_venda)) {
                $pecas_devolvidas_soltas ??= app(\App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda::class)
                    ->devolvidoComoLinhaPropria((int) $business_id, (int) $sell->id);
                $solta = $pecas_devolvidas_soltas[(int) $id] ?? 0.0;
                if ($solta > 0) {
                    $produtos_pelo_servidor[] = ['quantity' => $solta, 'unit_price_inc_tax' => round((float) $linha_da_venda->unit_price_inc_tax, $precisao)];
                }

                continue;
            }
            $mult = ! empty($linha_da_venda->sub_unit) ? (float) $linha_da_venda->sub_unit->base_unit_multiplier : 1.0;
            if (array_key_exists((int) $id, $pedido_digitado)) {
                $produtos_pelo_servidor[] = ['quantity' => $pedido_digitado[(int) $id], 'unit_price_inc_tax' => $preco_da_linha[(int) $id]];
            } elseif ((float) $linha_da_venda->quantity_returned > 0) {
                $preco = (float) $linha_da_venda->unit_price_inc_tax;
                if (! empty($linha_da_venda->sub_unit_id)) {
                    /** @var \App\TransactionSellLine $linha_na_sub_unidade */
                    $linha_na_sub_unidade = $this->recalculateSellLineTotals($business_id, clone $linha_da_venda);
                    $preco = (float) $linha_na_sub_unidade->unit_price_inc_tax;
                }
                $produtos_pelo_servidor[] = [
                    'quantity' => (float) $linha_da_venda->quantity_returned / $mult,
                    'unit_price_inc_tax' => round($preco, $precisao),
                ];
            }
        }

        $valor_desconto = $uf_number ? $this->num_uf($discount['discount_amount']) : (float) $discount['discount_amount'];
        if ($valor_desconto < 0 || ($discount['discount_type'] === 'percentage' && $valor_desconto > 100)) {
            throw new \App\Exceptions\SellReturnExceedsSold('O desconto da devolução não pode ser negativo nem passar de 100%.');
        }

        $input['tax_id'] = $sell->tax_id;

        $invoice_total = $productUtil->calculateInvoiceTotal(
            $produtos_pelo_servidor,
            $input['tax_id'],
            ['discount_type' => $discount['discount_type'], 'discount_amount' => $valor_desconto],
            false
        );
        // UC-DVREG-34: ao centavo, como a venda foi cobrada.
        $invoice_total = app(\App\Domain\Devolucao\Services\CentavosDaDevolucao::class)->arredondar($invoice_total, $precisao);

        // LASTRO DA DEVOLUÇÃO (CU-DEV-08) — devolver mais do que foi vendido creditava estoque
        // sem lastro: medido em 2026-08-18, POST de 100 numa venda de 10 levava qty_available
        // de 10 para 110. A trava fica AQUI, no serviço, e não no controller, porque há DOIS
        // chamadores (varredura contada): SellReturnController@store e a API pública
        // Modules/Connector .../Api/SellController@addSellReturn. Travar só no web deixaria a
        // API — a superfície mais exposta — aberta.
        // Nada é gravado antes desta checagem: ela roda antes do create/update do sell_return.
        // Mesma coleção da conferência de valor acima (reusada para não acessar `$sell->sell_lines`
        // de novo, o que estouraria o `count` do padrão ignorado no phpstan-baseline.neon).
        $linhas_da_venda = $linhas_por_id;
        foreach ($input['products'] ?? [] as $linha_devolvida) {
            $sell_line_id = $linha_devolvida['sell_line_id'] ?? null;
            if (empty($sell_line_id) || ! $linhas_da_venda->has($sell_line_id)) {
                continue;
            }

            $sell_line = $linhas_da_venda->get($sell_line_id);
            $qtd_devolvida = $uf_number ? $this->num_uf($linha_devolvida['quantity']) : $linha_devolvida['quantity'];

            // Mesma conversão de unidade que o gravador aplica adiante (sub-unidade → base).
            $multiplicador = ! empty($sell_line->sub_unit) ? $sell_line->sub_unit->base_unit_multiplier : 1;
            $qtd_em_unidade_base = $qtd_devolvida * $multiplicador;

            // Comparação em FLOAT — `num_f` devolve string formatada pra exibição, e comparar
            // "100,00" > "10,00" é comparação lexicográfica (erra). Epsilon evita bloqueio
            // falso por arredondamento de ponto flutuante na conversão de sub-unidade.
            if (((float) $qtd_em_unidade_base) > ((float) $sell_line->quantity) + 0.00001) {
                // Formatação SEM `num_f`: ele lê `session('currency')` sem fallback (Util.php:116)
                // e estoura fora de request — a API do Connector e qualquer job cairiam num
                // ErrorException genérico em vez desta regra de negócio. Medido em 2026-08-18.
                $legivel = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, ',', '.'), '0'), ',');

                throw new \App\Exceptions\SellReturnExceedsSold(
                    'A quantidade devolvida ('.$legivel($qtd_em_unidade_base).') não pode ser maior '
                    .'que a vendida ('.$legivel($sell_line->quantity).') nesta linha da venda.'
                );
            }
        }

        // Total pedido por linha, na unidade base (como o quantity_returned).
        $pedido_base = [];
        foreach ($pedido_digitado as $id => $qtd) {
            $linha = $linhas_por_id->get($id);
            $mult = ! empty($linha->sub_unit) ? (float) $linha->sub_unit->base_unit_multiplier : 1.0;
            $pedido_base[$id] = $qtd * $mult;
        }

        $cabecalho = [
            'discount_type' => $discount['discount_type'],
            'discount_amount' => $valor_desconto,
            'tax_id' => $input['tax_id'],
            'invoice_no' => $input['invoice_no'] ?? null,
        ];
        if (! empty($input['transaction_date'])) {
            $cabecalho['transaction_date'] = $uf_number ? $this->uf_date($input['transaction_date'], true) : $input['transaction_date'];
        }

        // Daqui em diante, quem grava é o serviço de ocorrências (ADR 0465): diferença a mais vira
        // ocorrência efetivada; a menos é recusada (com a mensagem da NF-e quando a venda tem NF-e
        // de devolução, a trava da onda 0); sell_return, estoque, pontos e situação de pagamento
        // seguem a mesma conta de antes.
        return app(\App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda::class)->registrarTotalPorLinha(
            (int) $business_id,
            (int) $sell->id,
            $pedido_base,
            $invoice_total,
            $cabecalho,
            (int) $user_id,
            $canal === 'tela' ? 'tela' : 'api'
        );
    }

    /**
     * A venda tem NF-e de devolução que já consome saldo (autorizada, pendente, enviando ou em
     * contingência)? A NF-e de devolução guarda a nota de origem em
     * `metadata->devolucao->origem_id`, e a nota de origem é a NF-e da venda
     * (`nfe_emissoes.transaction_id`). Sem o módulo fiscal instalado, a resposta é não.
     *
     * Onda 0 do roteiro "Devolução V3.2 em produção": usada para travar reduzir ou excluir a
     * devolução depois da nota.
     */
    public function vendaTemNfeDeDevolucao(int $business_id, int $venda_id): bool
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('nfe_emissoes')) {
            return false;
        }

        $notas_da_venda = DB::table('nfe_emissoes')
            ->where('business_id', $business_id)
            ->where('transaction_id', $venda_id)
            ->pluck('id')
            ->all();
        if ($notas_da_venda === []) {
            return false;
        }

        return DB::table('nfe_emissoes')
            ->where('business_id', $business_id)
            ->whereIn('metadata->devolucao->origem_id', $notas_da_venda)
            ->whereIn('status', ['autorizada', 'pendente', 'enviando', 'contingencia'])
            ->exists();
    }

    public function updatePurchaseOrderStatus($purchase_order_ids = [])
    {
        foreach ($purchase_order_ids as $purchase_order_id) {
            $purchase_order = Transaction::with(['purchase_lines'])->find($purchase_order_id);

            if (empty($purchase_order)) {
                continue;
            }
            // UC-VLOJ-30: linha a linha. Pela soma, 7 P + 3 M fechava um pedido de 5 P + 5 M, e quem recebia 12 de 10
            // ficava parcial para sempre.
            $total_received = $purchase_order->purchase_lines->sum('po_quantity_purchased');
            $falta = $purchase_order->purchase_lines
                ->contains(fn ($linha) => (float) $linha->po_quantity_purchased < (float) $linha->quantity - 0.00005);

            // UC-EST-41: encerrado com saldo a receber continua encerrado (US-ESTOQUE-009).
            $status = $total_received == 0 ? 'ordered' : 'partial';
            if (! $falta || $purchase_order->getAttribute('pedido_encerrado_em') !== null) {
                $status = 'completed';
            }
            $purchase_order->status = $status;
            $purchase_order->save();
        }
    }

    /**
     * Get pdf content for given
     * transaction id
     *
     * @param  int  $business_id
     * @param  int  $transaction_id
     * @return array
     */
    public function getPdfContentsForGivenTransaction($business_id, $transaction_id)
    {
        //Get business details
        $businessUtil = new BusinessUtil();

        $business_details = $businessUtil->getDetails($business_id);

        //Get transaction
        $transaction = Transaction::findOrFail($transaction_id);

        //Get business location details
        $location_details = BusinessLocation::find($transaction->location_id);

        //Get invoice layout
        $invoice_layout_id = $location_details->invoice_layout_id;
        $invoice_layout = $businessUtil->invoiceLayout($business_id, $invoice_layout_id);

        //Check if printer setting is provided.
        $receipt_printer_type = $location_details->receipt_printer_type;

        //Get receipt details
        $receipt_details = $this->getReceiptDetails($transaction_id, $transaction->location_id, $invoice_layout, $business_details, $location_details, $receipt_printer_type);
        $currency_details = [
            'symbol' => $business_details->currency_symbol,
            'thousand_separator' => $business_details->thousand_separator,
            'decimal_separator' => $business_details->decimal_separator,
        ];
        $receipt_details->currency = $currency_details;

        return [
            'location_details' => $location_details,
            'receipt_details' => $receipt_details,
        ];
    }

    /**
     * Return mpdf object for
     * email attachment
     *
     * @param  int  $business_id
     * @param  int  $transaction_id
     * @param  bool  $is_email_attachment
     * @return object
     */
    public function getEmailAttachmentForGivenTransaction($business_id, $transaction_id, $is_email_attachment)
    {
        $receipt_contents = $this->getPdfContentsForGivenTransaction($business_id, $transaction_id);

        $receipt_details = $receipt_contents['receipt_details'];
        $location_details = $receipt_contents['location_details'];

        $blade_file = 'download_pdf';
        if (! empty($receipt_details->is_export)) {
            $blade_file = 'download_export_pdf';
        }

        //Generate pdf
        $body = view('sale_pos.receipts.'.$blade_file)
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
        $mpdf->SetTitle('INVOICE-'.$receipt_details->invoice_no.'.pdf');
        $mpdf->WriteHTML($body);

        return $mpdf;
    }

    public function updateSalesOrderStatus($sales_order_ids = [])
    {
        foreach ($sales_order_ids as $sales_order_id) {
            $sales_order = Transaction::with(['sell_lines'])->find($sales_order_id);

            // US-ESTOQUE-092: pedido cancelado não volta a abrir porque uma nota dele mudou.
            if (empty($sales_order) || $sales_order->getRawOriginal('status') === 'cancelled') {
                continue;
            }
            // Só os itens do pedido: a peça de kit não é faturada em separado, e o pedido com kit nunca concluía.
            // Falta contada item a item: o que passou num não completa o outro.
            $itens = $sales_order->sell_lines->whereNull('parent_sell_line_id');
            $falta = $itens->sum(fn ($l) => max(0.0, (float) $l->quantity - (float) $l->so_quantity_invoiced));

            $status = (float) $itens->sum('so_quantity_invoiced') < 0.00005 ? 'ordered' : 'partial';
            if ($falta < 0.00005) {
                $status = 'completed';
            }
            $sales_order->status = $status;
            $sales_order->save();
        }
    }

    /**
     * Venda da pessoa no período, para a meta. O último dia só entra inteiro na empresa que ligou `meta_ultimo_dia`.
     */
    public function getUserTotalSales($business_id, $user_id, $start_date, $end_date, ?array $regras = null)
    {
        $regras ??= app(\App\Services\Sells\RegrasDeComissao::class)->daEmpresa((int) $business_id);
        [$devolvido, $devolvido_sem_imposto] = $regras['meta_sem_devolucao'] ? self::devolvidoDaVenda('transactions') : ['0', '0'];

        $totals = Transaction::where('transactions.business_id', $business_id)
                                ->where('type', 'sell')
                                ->where('status', 'final')
                                ->when($regras['meta_ultimo_dia'] ?? false,
                                    fn ($q) => $q->whereDate('transaction_date', '>=', \Carbon::parse($start_date)->toDateString())
                                        ->whereDate('transaction_date', '<=', \Carbon::parse($end_date)->toDateString()),
                                    fn ($q) => $q->whereBetween('transaction_date', [$start_date, $end_date]));
        $parte = \App\Services\Sells\RegrasDeComissao::soDaPessoa($totals, 'transactions', (int) $business_id, (int) $user_id, false); // UC-VLOJ-425
        $totals = $totals->select(
                                    DB::raw("SUM({$parte} * (final_total - {$devolvido})) as total_sales"),
                                    DB::raw("SUM({$parte} * (total_before_tax - shipping_charges - {$devolvido_sem_imposto} - (SELECT SUM(item_tax*quantity) FROM transaction_sell_lines as tsl WHERE tsl.transaction_id=transactions.id))) as total_sales_without_tax")
                                )
                                ->first();

        return [
            'total_sales' => $totals->total_sales ?? 0,
            'total_sales_without_tax' => $totals->total_sales_without_tax ?? 0,
        ];
    }

    /**
     * SQL com o que foi devolvido de uma venda: total e valor sem o imposto da linha, como a meta usa.
     *
     * @return array{0:string, 1:string}
     */
    public static function devolvidoDaVenda(string $venda): array
    {
        return [
            "(SELECT COALESCE(SUM(dev.final_total), 0) FROM transactions AS dev WHERE dev.return_parent_id = {$venda}.id AND dev.business_id = {$venda}.business_id AND dev.type = 'sell_return' AND dev.status = 'final')",
            "(SELECT COALESCE(SUM(devl.quantity_returned * devl.unit_price), 0) FROM transaction_sell_lines AS devl WHERE devl.transaction_id = {$venda}.id)",
        ];
    }

    public function getSources($business_id)
    {
        $unique_sources = Transaction::where('business_id', $business_id)
                                    ->where('type', 'sell')
                                    ->select('source')
                                    ->groupBy('source')
                                    ->get();
        $sources = [];

        foreach ($unique_sources as $source) {
            if (! empty($source->source)) {
                $sources[$source->source] = $source->source;
            }
        }

        return $sources;
    }

    public function getPurchaseOrderPdf($business_id, $transaction_id)
    {
        $taxes = TaxRate::where('business_id', $business_id)
                                ->get();

        $purchase = Transaction::where('business_id', $business_id)
                    ->where('id', $transaction_id)
                    ->with(
                        'contact',
                        'purchase_lines',
                        'purchase_lines.product',
                        'purchase_lines.product.brand',
                        'purchase_lines.product.category',
                        'purchase_lines.variations',
                        'purchase_lines.variations.product_variation',
                        'location',
                        'payment_lines'
                    )
                    ->first();

        $location_details = BusinessLocation::find($purchase->location_id);
        $businessUtil = new BusinessUtil();
        $invoice_layout = $businessUtil->invoiceLayout($business_id, $location_details->invoice_layout_id);

        //Logo
        $logo = $invoice_layout->show_logo != 0 && ! empty($invoice_layout->logo) && file_exists(public_path('uploads/invoice_logos/'.$invoice_layout->logo)) ? asset('uploads/invoice_logos/'.$invoice_layout->logo) : false;

        $word_format = $invoice_layout->common_settings['num_to_word_format'] ? $invoice_layout->common_settings['num_to_word_format'] : 'international';
        $total_in_words = $this->numToWord($purchase->final_total, null, $word_format);

        $custom_labels = json_decode(session('business.custom_labels'), true);

        //Generate pdf
        $body = view('purchase_order.receipts.download_pdf')
                    ->with(compact('purchase', 'invoice_layout', 'location_details', 'logo', 'total_in_words', 'custom_labels', 'taxes'))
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
        $mpdf->SetWatermarkText($purchase->business->name, 0.1);
        $mpdf->showWatermarkText = true;
        $mpdf->SetTitle('PO-'.$purchase->ref_no.'.pdf');
        $mpdf->WriteHTML($body);

        return $mpdf;
    }

    /**
     * Return the registerReport .
     *
     * @return array
     */
    public function registerReport($business_id, $permitted_locations, $start_date = null, $end_date = null, $user_id = null)
    {
        $registers = CashRegister::leftjoin(
            'cash_register_transactions as ct',
            'ct.cash_register_id',
            '=',
            'cash_registers.id'
        )->join(
            'users as u',
            'u.id',
            '=',
            'cash_registers.user_id'
            )
            ->leftJoin(
                'business_locations as bl',
                'bl.id',
                '=',
                'cash_registers.location_id'
            )
            ->where('cash_registers.business_id', $business_id)
            ->select(
                'cash_registers.*',
                DB::raw(
                    "CONCAT(COALESCE(surname, ''), ' ', COALESCE(first_name, ''), ' ', COALESCE(last_name, ''), '<br>', COALESCE(u.email, '')) as user_name"
                ),
                'bl.name as location_name',
                DB::raw("SUM(IF(pay_method='cash', IF(transaction_type='sell', amount, 0), 0)) as total_cash_payment"),
                DB::raw("SUM(IF(pay_method='cheque', IF(transaction_type='sell', amount, 0), 0)) as total_cheque_payment"),
                DB::raw("SUM(IF(pay_method='card', IF(transaction_type='sell', amount, 0), 0)) as total_card_payment"),
                DB::raw("SUM(IF(pay_method='bank_transfer', IF(transaction_type='sell', amount, 0), 0)) as total_bank_transfer_payment"),
                DB::raw("SUM(IF(pay_method='other', IF(transaction_type='sell', amount, 0), 0)) as total_other_payment"),
                DB::raw("SUM(IF(pay_method='advance', IF(transaction_type='sell', amount, 0), 0)) as total_advance_payment"),
                DB::raw("SUM(IF(pay_method='custom_pay_1', IF(transaction_type='sell', amount, 0), 0)) as total_custom_pay_1"),
                DB::raw("SUM(IF(pay_method='custom_pay_2', IF(transaction_type='sell', amount, 0), 0)) as total_custom_pay_2"),
                DB::raw("SUM(IF(pay_method='custom_pay_3', IF(transaction_type='sell', amount, 0), 0)) as total_custom_pay_3"),
                DB::raw("SUM(IF(pay_method='custom_pay_4', IF(transaction_type='sell', amount, 0), 0)) as total_custom_pay_4"),
                DB::raw("SUM(IF(pay_method='custom_pay_5', IF(transaction_type='sell', amount, 0), 0)) as total_custom_pay_5"),
                DB::raw("SUM(IF(pay_method='custom_pay_6', IF(transaction_type='sell', amount, 0), 0)) as total_custom_pay_6"),
                DB::raw("SUM(IF(pay_method='custom_pay_7', IF(transaction_type='sell', amount, 0), 0)) as total_custom_pay_7")
            )->groupBy('cash_registers.id');

        if(!empty($permitted_locations)){
            if ($permitted_locations != 'all') {
                $registers->whereIn('cash_registers.location_id', $permitted_locations);
            }
        }

        if (! empty(request()->input('user_id'))) {
            $registers->where('cash_registers.user_id', request()->input('user_id'));
        }
        if (! empty(request()->input('status'))) {
            $registers->where('cash_registers.status', request()->input('status'));
        }
        // Uma data só também filtra: "de" sozinho é dali em diante, "até" sozinho é até ali.
        if (! empty($start_date)) {
            $registers->whereDate('cash_registers.created_at', '>=', $start_date);
        }
        if (! empty($end_date)) {
            $registers->whereDate('cash_registers.created_at', '<=', $end_date);
        }

        return $registers;
    }
}
