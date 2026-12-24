<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-096 — receber e pagar na venda, na compra e na despesa: valor recusado, envio repetido, sinal, permissão e o
 * que o Financeiro já recebeu. Empresa 98, fictícia; a vizinha é a 99.
 *
 * @covers-us US-FIN-096
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(fn () => $this->prepararDinheiro());

/** Valor sugerido na janela de pagamento. */
function rnoSugerido(object $t, int $transacaoId): array
{
    $r = json_decode((string) $t->como()->get("/payments/add_payment/{$transacaoId}", ['X-Requested-With' => 'XMLHttpRequest'])->getContent(), true);
    preg_match('/<input[^>]*name="amount"[^>]*>/', $r['view'] ?? '', $campo);
    preg_match('/\svalue="([^"]*)"/', $campo[0] ?? '', $valor);

    return ['status' => $r['status'], 'valor' => $valor[1] ?? null, 'msg' => $r['msg'] ?? null];
}

it('US-FIN-096 · valor zero, negativo ou acima do que falta não grava pagamento', function (string $tipo, string $valor) {
    $tx = $this->transacao($tipo, 100);
    $this->pagarNaOrigem($tx, $valor)->assertRedirect();
    expect(session('status')['success'])->toBeFalse()
        ->and($this->pago($tx))->toBe(0.0)
        ->and($this->situacao($tx))->toBe('due')
        ->and((float) $this->tituloDe($tx)->valor_aberto)->toBe(100.0);
})->with(['sell', 'purchase', 'expense'])->with(['0', '-50', '100,01', '1000']);

it('US-FIN-096 · recebe em partes até fechar no centavo e recusa o que passa', function () {
    // 33,33 + 33,33 + 33,34 = 100,00. Depois do segundo faltam 33,34: 33,35 é recusado.
    $v = $this->transacao('sell', 100);
    $this->pagarNaOrigem($v, '33,33');
    $this->pagarNaOrigem($v, '33,33');
    $this->pagarNaOrigem($v, '33,35');
    expect($this->pago($v))->toBe(66.66)->and(session('status')['msg'])->toContain('33,34');
    $this->pagarNaOrigem($v, '33,34');
    expect($this->pago($v))->toBe(100.0)->and($this->situacao($v))->toBe('paid')->and($this->familia($v)['baixado'])->toBe(100.0);
});

it('US-FIN-096 · o mesmo envio repetido grava um pagamento só, e o recusado pode ser reenviado', function () {
    $v = $this->transacao('sell', 100);
    $chave = ['idempotency_key' => (string) Str::uuid()];
    $this->pagarNaOrigem($v, '500', $chave); // recusado: a chave volta a valer
    $this->pagarNaOrigem($v, '40', $chave);
    $this->pagarNaOrigem($v, '40', $chave);
    expect($this->pago($v))->toBe(40.0)->and($this->familia($v))->toBe(['aberto' => 60.0, 'baixado' => 40.0]);
    // Outra janela, outra chave: um segundo pagamento igual, de verdade, entra.
    $this->pagarNaOrigem($v, '40', ['idempotency_key' => (string) Str::uuid()]);
    expect($this->pago($v))->toBe(80.0);
});

it('US-FIN-096 · a janela de pagamento leva a chave do envio', function () {
    $v = $this->transacao('sell', 100);
    $view = json_decode((string) $this->como()->get("/payments/add_payment/{$v->id}", ['X-Requested-With' => 'XMLHttpRequest'])->getContent(), true)['view'];
    expect($view)->toMatch('/name="idempotency_key"[^>]*value="[0-9a-f-]{36}"/');
});

it('US-FIN-096 · corrigir um pagamento respeita o que falta na conta', function () {
    // 100 com 40 + 30 pagos: o de 40 pode ir até 70 (40 + os 30 que faltam), nunca 71.
    $v = $this->transacao('sell', 100);
    $this->pagarNaOrigem($v, '40');
    $this->pagarNaOrigem($v, '30');
    $id = DB::table('transaction_payments')->where('transaction_id', $v->id)->orderBy('id')->value('id');
    $corpo = ['method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')];
    $this->como()->put("/payments/{$id}", ['amount' => '71'] + $corpo);
    $this->como()->put("/payments/{$id}", ['amount' => '-1'] + $corpo);
    expect($this->pago($v))->toBe(70.0);
    $this->como()->put("/payments/{$id}", ['amount' => '70'] + $corpo);
    expect($this->pago($v))->toBe(100.0)->and($this->situacao($v))->toBe('paid');
});

it('US-FIN-096 · o sinal do cliente paga uma venda só', function () {
    DB::table('contacts')->where('id', $this->contato)->update(['balance' => 100]);
    [$a, $b] = [$this->transacao('sell', 100), $this->transacao('sell', 100)];
    $this->pagarNaOrigem($a, '100', ['method' => 'advance']);
    $this->pagarNaOrigem($b, '100', ['method' => 'advance']);
    expect([$this->pago($a), $this->pago($b), $this->saldoDoContato()])->toBe([100.0, 0.0, 0.0]);
    // Apagar o pagamento devolve o sinal ao cliente e o valor ao título.
    $this->apagarPagamento($a);
    expect([$this->pago($a), $this->saldoDoContato(), (float) $this->tituloDe($a)->valor_aberto])->toBe([0.0, 100.0, 100.0]);
});

it('US-FIN-096 · fornecedor pago adiantado vira saldo, e a compra é paga com ele', function () {
    // Sem compra em aberto, os 100 viram saldo do fornecedor. A compra de 80 usa 80: sobram 20.
    $this->contato = $this->novoContato('supplier');
    $this->pagarPelaFicha('purchase', '100');
    expect($this->saldoDoContato())->toBe(100.0);
    $c = $this->transacao('purchase', 80);
    $this->pagarNaOrigem($c, '80', ['method' => 'advance']);
    expect([$this->pago($c), $this->situacao($c), $this->saldoDoContato(), $this->familia($c)['aberto']])->toBe([80.0, 'paid', 20.0, 0.0]);
});

it('US-FIN-096 · a janela e o limite descontam o que o Financeiro já recebeu', function (string $tipo) {
    // 100 com 40 já baixados no Financeiro: a janela sugere 60 e recusa 60,01.
    $tx = $this->transacao($tipo, 100);
    $this->baixarTitulo((int) $this->tituloDe($tx)->id, ['valor_baixa' => '40']);
    expect(rnoSugerido($this, (int) $tx->id)['valor'])->toBe('60,00');
    $this->pagarNaOrigem($tx, '60,01');
    expect($this->pago($tx))->toBe(0.0);
    $this->pagarNaOrigem($tx, '60');
    // Segundo caminho: 60 na origem + 40 no Financeiro = 100, e nada mais em aberto.
    expect([$this->pago($tx), $this->situacao($tx), $this->familia($tx)['aberto']])->toBe([60.0, 'paid', 0.0]);
})->with(['sell', 'purchase', 'expense']);

it('US-FIN-096 · a permissão é a do tipo da conta', function (string $tipo, string $permissao, bool $pode) {
    $tx = $this->transacao($tipo, 100);
    $this->eu = $this->usuarioComPermissoes([$permissao], $this->seededTenant());
    $r = $this->pagarNaOrigem($tx, '40');
    expect($r->status())->toBe($pode ? 302 : 403)->and($this->pago($tx))->toBe($pode ? 40.0 : 0.0);
})->with([
    ['sell', 'sell.payments', true], ['sell', 'purchase.payments', false], ['sell', 'view_own_expense', false],
    ['purchase', 'purchase.payments', true], ['purchase', 'sell.payments', false], ['purchase', 'view_own_expense', false],
    ['expense', 'all_expense.access', true], ['expense', 'sell.payments', false], ['expense', 'view_own_expense', false],
]);

it('US-FIN-096 · quem vê só as próprias despesas paga a que lançou', function () {
    $this->eu = $this->usuarioComPermissoes(['view_own_expense'], $this->seededTenant());
    $d = $this->transacao('expense', 100);
    $this->pagarNaOrigem($d, '40')->assertRedirect();
    expect($this->pago($d))->toBe(40.0);
});

it('US-FIN-096 · quem só apaga ou corrige pagamento de venda não mexe no de compra', function () {
    $c = $this->transacao('purchase', 100);
    $this->pagarNaOrigem($c, '40');
    $id = DB::table('transaction_payments')->where('transaction_id', $c->id)->value('id');
    $outro = $this->usuarioComPermissoes(['delete_sell_payment', 'edit_sell_payment'], $this->seededTenant());
    $this->apagarPagamento($c, $outro)->assertForbidden();
    $this->como($outro)->put("/payments/{$id}", ['amount' => '10', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')])->assertForbidden();
    expect($this->pago($c))->toBe(40.0);
});

it('US-FIN-096 · a conta da empresa vizinha não recebe pagamento daqui', function () {
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $alheia = $this->transacao('sell', 100, ['business_id' => $vizinha, 'location_id' => null, 'contact_id' => null]);
    $this->pagarNaOrigem($alheia, '40');
    expect($this->pago($alheia))->toBe(0.0)->and($this->situacao($alheia))->toBe('due');
});
