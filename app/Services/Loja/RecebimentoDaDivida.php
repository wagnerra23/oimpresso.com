<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Transaction;
use App\TransactionPayment;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;

/**
 * "Receber a dívida do cliente": reparte um recebimento pelas vendas em aberto (UC-VLOJ-10..12).
 *
 * O que mudou em relação ao núcleo antigo (`payAtOnce`):
 *  - a falta de cada venda desconta o que o Financeiro já recebeu (DividaDoCliente);
 *  - a ordem é a do vencimento, parcela a parcela, e não a da data da venda;
 *  - cada parte é gravada com `create()`, como o pagamento comum da venda. O `insert()` em massa de antes não
 *    disparava o observer do Financeiro, e o título seguia cobrando o que já tinha entrado.
 *
 * O dinheiro entra uma vez: a conta do núcleo (AccountTransaction) é do pagamento pai, e o caixa do
 * Financeiro é das partes (o pai não tem venda, e o observer o ignora). As partes ficam sem `account_id`,
 * como sempre: com ele, editar a parte lançaria a conta de novo.
 */
final class RecebimentoDaDivida
{
    public function __construct(
        private readonly DividaDoCliente $divida,
        private readonly TransactionUtil $util,
        private readonly ModuleUtil $modulos,
    ) {}

    /** Reparte e devolve, em reais, o que sobrou (vira saldo da cliente). */
    public function distribuir(TransactionPayment $pai): float
    {
        $businessId = (int) $pai->business_id;
        $contactId = (int) $pai->payment_for;
        $resto = (int) round((float) $pai->amount * 100);

        /** @var array<int, array{venda: Transaction, valor: int}> $partes uma por venda, somando as parcelas dela */
        $partes = [];
        foreach ([...$this->saldosIniciais($businessId, $contactId), ...$this->divida->parcelas($businessId, $contactId)] as $p) {
            if ($resto <= 0) {
                break;
            }
            $valor = min($resto, $p['valor']);
            $id = (int) $p['venda']->id;
            $partes[$id] = ['venda' => $p['venda'], 'valor' => ($partes[$id]['valor'] ?? 0) + $valor];
            $resto -= $valor;
        }

        foreach ($partes as ['venda' => $venda, 'valor' => $valor]) {
            $this->pagar($pai, $venda, $valor);
        }

        return $resto / 100;
    }

    private function pagar(TransactionPayment $pai, Transaction $venda, int $valor): void
    {
        $antes = $venda->replicate();
        $numero = $this->util->setAndGetReferenceCount('sell_payment', $pai->business_id);
        TransactionPayment::create([
            'transaction_id' => $venda->id,
            'amount' => $valor / 100,
            'transaction_no' => $pai->method,
            'payment_ref_no' => $this->util->generateReferenceNumber('sell_payment', $numero, $pai->business_id),
            'parent_id' => $pai->id,
        ] + $pai->only([
            'business_id', 'method', 'card_transaction_number', 'card_number', 'card_type', 'card_holder_name', 'card_month',
            'card_year', 'card_security', 'cheque_number', 'bank_account_number', 'paid_on', 'created_by', 'payment_for',
        ]));

        // Mesma conta do pagamento comum: a situação considera o que o Financeiro recebeu.
        $situacao = $this->util->updatePaymentStatus($venda->id);
        $venda->refresh();
        if ($situacao === 'paid' && $venda->type === 'sell') {
            $this->modulos->getModuleData('after_sale_saved', ['transaction' => $venda, 'input' => []]);
        }
        $this->util->activityLog($venda, 'payment_edited', $antes);
    }

    /**
     * Saldo de abertura do cadastro: dívida anterior ao sistema, sem título nem parcela. Vem antes das vendas.
     *
     * @return list<array{venda: Transaction, valor: int, vencimento: string}>
     */
    private function saldosIniciais(int $businessId, int $contactId): array
    {
        return Transaction::query()->where('business_id', $businessId)->where('contact_id', $contactId)
            ->where('type', 'opening_balance')->where('payment_status', '!=', 'paid')->orderBy('transaction_date')->get()
            ->map(fn (Transaction $t) => ['venda' => $t, 'vencimento' => substr((string) $t->transaction_date, 0, 10),
                'valor' => (int) round(((float) $t->final_total - (float) $this->util->getTotalPaid($t->id)) * 100)])
            ->filter(fn (array $p) => $p['valor'] > 0)->values()->all();
    }
}
