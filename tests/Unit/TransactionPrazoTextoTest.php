<?php

declare(strict_types=1);

use App\Transaction;

/**
 * Venda a prazo com o prazo vindo do formulário como TEXTO ("30").
 *
 * Achado de 2026-12-09 no teste de usabilidade do Financeiro, em produção (biz=1):
 * POST /pos devolvia 500. O SellPosController@store monta a notificação "nova venda",
 * que lê o vencimento (Transaction::getDueDateAttribute); o pay_term_number ainda era a
 * string do request e o Carbon 3 lança TypeError em addDays("30"). O catch do store só pega
 * \Exception, então o TypeError derrubava a requisição e a venda a prazo não era gravada.
 *
 * Sem banco: o model é montado em memória, como o store o tem antes da notificação.
 */
uses(Tests\TestCase::class);

function prazoTextoVenda(string $prazo, string $tipo): Transaction
{
    return new Transaction([
        'transaction_date' => '2026-12-09 17:09:00',
        'pay_term_number' => $prazo,
        'pay_term_type' => $tipo,
        'payment_status' => 'due',
    ]);
}

test('vencimento de venda a prazo com prazo em texto soma os dias', function () {
    expect(prazoTextoVenda('30', 'days')->due_date->format('Y-m-d'))->toBe('2027-01-08');
});

test('vencimento de venda a prazo com prazo em texto soma os meses', function () {
    expect(prazoTextoVenda('2', 'months')->due_date->format('Y-m-d'))->toBe('2027-02-09');
});

test('situação da venda a prazo com prazo em texto é calculada sem erro', function () {
    // Venda de 2026-12-09 com 30 dias: vence em 2027-01-08. A situação depende de "hoje",
    // então só se exige que seja uma das duas situações possíveis de venda devida.
    expect(Transaction::getPaymentStatus(prazoTextoVenda('30', 'days')))->toBeIn(['due', 'overdue']);
});
