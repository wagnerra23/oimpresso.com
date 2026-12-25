<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TransactionPaymentDeleted;
use App\Services\Loja\PixNoCaixa;
use Illuminate\Support\Facades\DB;

/** Pagamento em Pix removido da venda: o Pix confirmado no caixa volta para a lista dos sem venda (UC-VLOJ-541). */
class SoltarPixDoCaixa
{
    public function handle(TransactionPaymentDeleted $event): void
    {
        $p = $event->transactionPayment;
        if (! empty($p->transaction_id)) {
            // Depois de gravar: na edição da venda a linha antiga sai antes de a nova entrar.
            DB::afterCommit(fn () => PixNoCaixa::soltar((int) $p->business_id, (int) $p->transaction_id));
        }
    }
}
