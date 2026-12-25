<?php

namespace App\Listeners;

use App\AccountTransaction;
use App\Events\TransactionPaymentAdded;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;

class AddAccountTransaction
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
     * Handle the event.
     *
     * @param  object  $event
     * @return void
     */
    public function handle(TransactionPaymentAdded $event)
    {
        //echo "<pre>";print_r($event->transactionPayment->toArray());exit;
        // UC-VLOJ-221: o vale-presente tem saldo próprio (App\Services\Loja\ValePresente); o da cliente não muda.
        if ($event->transactionPayment->method == 'advance' && ! \App\Services\Loja\ValePresente::ehUso($event->transactionPayment)) {
            // Adiantamento numa DEVOLUÇÃO é o vale-troca (US-VEST-021): a loja deve ao cliente,
            // então o saldo dele SOBE. Em venda/compra o adiantamento é usado e o saldo desce.
            // Onda 7 (Devolução V3.2): na devolução de COMPRA é o crédito com o fornecedor, que também sobe.
            $sobe = \App\Services\Sells\ValeTrocaService::ehVale($event->transactionPayment)
                || \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::ehCreditoDoFornecedor($event->transactionPayment);
            $sentido = $sobe ? 'add' : 'deduct';
            $this->transactionUtil->updateContactBalance($event->transactionPayment->payment_for, $event->transactionPayment->valorRecebido(), $sentido);
            // Devolução V3.2, onda 3: pagar com o saldo consome primeiro o crédito que vence antes.
            if ($sentido === 'deduct') {
                app(\App\Domain\Devolucao\Services\CreditoDoCliente::class)->consumir($event->transactionPayment);
            }
        }

        if (! $this->moduleUtil->isModuleEnabled('account', $event->transactionPayment->business_id)) {
            return true;
        }

        // //Create new account transaction
        if (! empty($event->formInput['account_id']) && $event->transactionPayment->method != 'advance') {
            $type = ! empty($event->transactionPayment->payment_type) ? $event->transactionPayment->payment_type : AccountTransaction::getAccountTransactionType($event->formInput['transaction_type']);
            $account_transaction_data = [
                'amount' => $event->formInput['amount'],
                'account_id' => $event->formInput['account_id'],
                'type' => $type,
                'operation_date' => $event->transactionPayment->paid_on,
                'created_by' => $event->transactionPayment->created_by,
                'transaction_id' => $event->transactionPayment->transaction_id,
                'transaction_payment_id' => $event->transactionPayment->id,
            ];

            //If change return then set type as debit
            if ($event->formInput['transaction_type'] == 'sell' && isset($event->formInput['is_return']) && $event->formInput['is_return'] == 1) {
                $account_transaction_data['type'] = 'debit';
            }

            if ($event->formInput['transaction_type'] == 'hms_booking' && isset($event->formInput['is_return']) && $event->formInput['is_return'] == 1) {
                $account_transaction_data['type'] = 'debit';
            }

            AccountTransaction::createAccountTransaction($account_transaction_data);
        }
    }
}
