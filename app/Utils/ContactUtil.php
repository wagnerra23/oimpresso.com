<?php

namespace App\Utils;

use App\Contact;
use App\Support\BR\EnderecoDoContato;
use App\Transaction;
use DB;

class ContactUtil extends Util
{
    /**
     * Returns Walk In Customer for a Business
     *
     * @param  int  $business_id
     * @return array/false
     */
    public function getWalkInCustomer($business_id, $array = true)
    {
        $contact = Contact::whereIn('type', ['customer', 'both'])
                    ->where('contacts.business_id', $business_id)
                    ->where('contacts.is_default', 1)
                    ->leftjoin('customer_groups as cg', 'cg.id', '=', 'contacts.customer_group_id')
                    ->select('contacts.*',
                        'cg.amount as discount_percent',
                        'cg.price_calculation_type',
                        'cg.selling_price_group_id'
                    )
                    ->first();

        if (! empty($contact)) {
            $contact->contact_address = $contact->contact_address;
            $output = $array ? $contact->toArray() : $contact;

            return $output;
        } else {
            return null;
        }
    }

    /**
     * Returns the customer group
     *
     * @param  int  $business_id
     * @param  int  $customer_id
     * @return array
     */
    public function getCustomerGroup($business_id, $customer_id)
    {
        $cg = [];

        if (empty($customer_id)) {
            return $cg;
        }

        $contact = Contact::leftjoin('customer_groups as CG', 'contacts.customer_group_id', 'CG.id')
            ->where('contacts.id', $customer_id)
            ->where('contacts.business_id', $business_id)
            ->select('CG.*')
            ->first();

        return $contact;
    }

    /**
     * Returns the contact info
     *
     * @param  int  $business_id
     * @param  int  $contact_id
     * @return \App\Contact|null  null quando o contato não existe NESTE business
     */
    public function getContactInfo($business_id, $contact_id)
    {
        $contact = Contact::where('contacts.id', $contact_id)
                    ->where('contacts.business_id', $business_id)
                    ->leftjoin('transactions AS t', fn ($j) => $j->on('contacts.id', '=', 't.contact_id')->whereRaw(\App\Services\Pessoas\LojasDaPessoa::sql('t')))
                    ->with(['business'])
                    ->select(
                        DB::raw("SUM(IF(t.type = 'purchase', final_total, 0)) as total_purchase"),
                        DB::raw("SUM(IF(t.type = 'sell' AND t.status = 'final', final_total, 0)) as total_invoice"),
                        DB::raw("SUM(IF(t.type = 'purchase', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as purchase_paid"),
                        DB::raw("SUM(IF(t.type = 'sell' AND t.status = 'final', (SELECT SUM(IF(is_return = 1,-1*amount,amount)) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as invoice_received"),
                        DB::raw("SUM(IF(t.type = 'opening_balance', final_total, 0)) as opening_balance"),
                        DB::raw("SUM(IF(t.type = 'opening_balance', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as opening_balance_paid"),
                        'contacts.*'
                    )->first();

        // Os SUM() sem GROUP BY fazem o MySQL devolver UMA linha mesmo quando nenhum contato
        // casa (id de outra empresa, ou inexistente): todas as colunas NULL. Sem esta guarda o
        // chamador recebia um Contact "vazio" em vez de null — o show() respondia 200 com a
        // tela em branco a quem pedisse um contato de outra empresa, onde o Tier 0 (ADR 0093)
        // manda 404. Não vazava dado (o where business_id segura), mas o contrato era falso.
        if ($contact === null || $contact->id === null) {
            return null;
        }

        $this->completarComOFinanceiro((int) $business_id, collect([$contact]));

        return $contact;
    }

    /**
     * Soma ao recebido e ao pago de cada contato o que só o Financeiro tem (UC-SH-21), no mesmo lugar para a ficha, as
     * listas e a API: `invoice_received` e `purchase_paid`, quando a consulta os trouxe. Numa vez para todos.
     *
     * @param  \Illuminate\Support\Collection<int, Contact>  $contatos
     */
    public function completarComOFinanceiro(int $business_id, \Illuminate\Support\Collection $contatos): void
    {
        foreach (['invoice_received' => 'sell', 'purchase_paid' => 'purchase'] as $campo => $tipo) {
            $porContato = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebidoSoNoFinanceiroPorContato($business_id,
                Transaction::where('transactions.business_id', $business_id)->whereIn('transactions.contact_id', $contatos->pluck('id')->all())
                    ->whereRaw(\App\Services\Pessoas\LojasDaPessoa::sql())->where('transactions.type', $tipo)->when($tipo === 'sell', fn ($q) => $q->where('transactions.status', 'final')));
            foreach ($contatos as $contato) {
                if (! empty($porContato[(int) $contato->id])) {
                    $contato->setAttribute($campo, (float) $contato->getAttribute($campo) + $porContato[(int) $contato->id]);
                }
            }
        }
    }

    public function createNewContact($input)
    {
        //Check Contact id
        $count = 0;
        if (! empty($input['contact_id'])) {
            $count = Contact::where('business_id', $input['business_id'])
                            ->where('contact_id', $input['contact_id'])
                            ->count();
        }
        if ($count == 0) {
            //Update reference count
            $ref_count = $this->setAndGetReferenceCount('contacts', $input['business_id']);

            if (empty($input['contact_id'])) {
                //Generate reference number
                $input['contact_id'] = $this->generateReferenceNumber('contacts', $ref_count, $input['business_id']);
            }

            $opening_balance = isset($input['opening_balance']) ? $input['opening_balance'] : 0;
            if (isset($input['opening_balance'])) {
                unset($input['opening_balance']);
            }

            //Assigned the user
            $assigned_to_users = [];
            if (! empty($input['assigned_to_users'])) {
                $assigned_to_users = $input['assigned_to_users'];
                unset($input['assigned_to_users']);
            }

            $contact = Contact::create($input);

            //Assigned the user
            if (! empty($assigned_to_users)) {
                $contact->userHavingAccess()->sync($assigned_to_users);
            }

            //Add opening balance
            if (! empty($opening_balance)) {
                $transactionUtil = new TransactionUtil();
                $transactionUtil->createOpeningBalanceTransaction($contact->business_id, $contact->id, $opening_balance, $contact->created_by, false);
            }

            $output = ['success' => true,
                'data' => $contact,
                'msg' => __('contact.added_success'),
            ];

            return $output;
        } else {
            throw new \Exception('Error Processing Request', 1);
        }
    }

    public function updateContact($input, $id, $business_id)
    {
        $count = 0;
        //Check Contact id
        if (! empty($input['contact_id'])) {
            $count = Contact::where('business_id', $business_id)
                    ->where('contact_id', $input['contact_id'])
                    ->where('id', '!=', $id)
                    ->count();
        }

        if ($count == 0) {
            //Get opening balance if exists
            $ob_transaction = Transaction::where('contact_id', $id)
                                    ->where('type', 'opening_balance')
                                    ->first();

            $opening_balance = isset($input['opening_balance']) ? $input['opening_balance'] : 0;
            if (isset($input['opening_balance'])) {
                unset($input['opening_balance']);
            }

            //Assigned the user
            $assigned_to_users = [];
            if (! empty($input['assigned_to_users'])) {
                $assigned_to_users = $input['assigned_to_users'];
                unset($input['assigned_to_users']);
            }

            $contact = Contact::where('business_id', $business_id)->findOrFail($id);
            // Salvar sem mexer não grava o endereço; o que a pessoa apagou ou trocou apaga também o valor da carga do Delphi.
            $endereco = fn (): array => array_filter(['o bairro' => EnderecoDoContato::bairro($contact), 'o CEP' => EnderecoDoContato::cep($contact), 'o número' => EnderecoDoContato::numero($contact)]);
            $antes = $endereco();
            $input = EnderecoDoContato::gravar($contact, $input, false);
            foreach ($input as $key => $value) {
                $contact->$key = $value;
            }
            $contact->save();

            //Assigned the user
            if (! empty($assigned_to_users)) {
                $contact->userHavingAccess()->sync($assigned_to_users);
            }

            //Opening balance update
            $transactionUtil = new TransactionUtil();
            if (! empty($ob_transaction)) {
                $opening_balance_paid = $transactionUtil->getTotalAmountPaid($ob_transaction->id);
                if (! empty($opening_balance_paid)) {
                    $opening_balance += $opening_balance_paid;
                }

                $ob_transaction->final_total = $opening_balance;
                $ob_transaction->save();
                //Update opening balance payment status
                $transactionUtil->updatePaymentStatus($ob_transaction->id, $ob_transaction->final_total);
            } else {
                //Add opening balance
                if (! empty($opening_balance)) {
                    $transactionUtil->createOpeningBalanceTransaction($business_id, $contact->id, $opening_balance, $contact->created_by, false);
                }
            }

            $output = ['success' => true,
                'msg' => __('contact.updated_success').$this->avisoDaRuaTrocada(array_keys(array_diff_key($antes, $endereco()))),
                'data' => $contact,
            ];
        } else {
            throw new \Exception('Error Processing Request', 1);
        }

        return $output;
    }

    /** @param list<string> $saiu o que era da rua antiga e não vale para a nova */
    private function avisoDaRuaTrocada(array $saiu): string
    {
        return $saiu === [] ? '' : ' Confira o endereço na ficha: '.\Illuminate\Support\Arr::join($saiu, ', ', ' e ').(count($saiu) === 1 ? ' ficou em branco.' : ' ficaram em branco.');
    }

    public function getContactQuery($business_id, $type, $contact_ids = [])
    {
        $query = Contact::leftjoin('transactions AS t', fn ($j) => $j->on('contacts.id', '=', 't.contact_id')->whereRaw(\App\Services\Pessoas\LojasDaPessoa::sql('t')))
                    ->leftjoin('customer_groups AS cg', 'contacts.customer_group_id', '=', 'cg.id')
                    ->where('contacts.business_id', $business_id);

        if ($type == 'supplier') {
            $query->onlySuppliers();
        } elseif ($type == 'customer') {
            $query->onlyCustomers();
        } else {
            if (auth()->check() && ((! auth()->user()->can('customer.view') && auth()->user()->can('customer.view_own'))) || (! auth()->user()->can('supplier.view') && auth()->user()->can('supplier.view_own'))) {
                $query->onlyOwnContact();
            }
        }
        if (! empty($contact_ids)) {
            $query->whereIn('contacts.id', $contact_ids);
        }

        $query->select([
            'contacts.*',
            'cg.name as customer_group',
            DB::raw("SUM(IF(t.type = 'opening_balance', final_total, 0)) as opening_balance"),
            DB::raw("SUM(IF(t.type = 'opening_balance', (SELECT SUM(IF(is_return = 1,-1*amount,amount)) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as opening_balance_paid"),
            DB::raw('MAX(DATE(transaction_date)) as max_transaction_date'),
            DB::raw("SUM(IF(t.type = 'ledger_discount', final_total, 0)) as total_ledger_discount"),
            't.transaction_date',
        ]);

        if (in_array($type, ['supplier', 'both'])) {
            $query->addSelect([
                DB::raw("SUM(IF(t.type = 'purchase', final_total, 0)) as total_purchase"),
                DB::raw("SUM(IF(t.type = 'purchase', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as purchase_paid"),
                DB::raw("SUM(IF(t.type = 'purchase_return', final_total, 0)) as total_purchase_return"),
                DB::raw("SUM(IF(t.type = 'purchase_return', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as purchase_return_paid"),
            ]);
        }

        if (in_array($type, ['customer', 'both'])) {
            $query->addSelect([
                DB::raw("SUM(IF(t.type = 'sell' AND t.status = 'final', final_total, 0)) as total_invoice"),
                DB::raw("SUM(IF(t.type = 'sell' AND t.status = 'final', (SELECT SUM(IF(is_return = 1,-1*amount,amount)) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as invoice_received"),
                DB::raw("SUM(IF(t.type = 'sell_return', final_total, 0)) as total_sell_return"),
                DB::raw("SUM(IF(t.type = 'sell_return', (SELECT SUM(amount) FROM transaction_payments WHERE transaction_payments.transaction_id=t.id), 0)) as sell_return_paid"),
            ]);
        }
        $query->groupBy('contacts.id');

        return $query;
    }
}
