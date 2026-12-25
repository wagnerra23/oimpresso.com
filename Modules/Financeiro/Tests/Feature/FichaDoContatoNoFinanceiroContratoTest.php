<?php

declare(strict_types=1);

use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\RegrasDreDaEmpresa;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-096 — pagar pela ficha do contato, tirar pagamento na edição da venda e o troco: o título acompanha. Empresa 98.
 *
 * @covers-us US-FIN-096
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(fn () => $this->prepararDinheiro());

it('US-FIN-096 · pagar pela ficha baixa o título de cada venda paga, da mais antiga para a mais nova', function () {
    // 130 para vendas de 100 e 50: a primeira fecha, a segunda leva 30 e segue com 20.
    $a = $this->transacao('sell', 100, ['transaction_date' => now()->subDays(2)->toDateTimeString()]);
    $b = $this->transacao('sell', 50);
    $this->pagarPelaFicha('sell', '130');
    expect([$this->pago($a), $this->pago($b)])->toBe([100.0, 30.0])
        ->and([$this->situacao($a), $this->situacao($b)])->toBe(['paid', 'partial'])
        ->and($this->familia($b))->toBe(['aberto' => 20.0, 'baixado' => 30.0])
        ->and($this->familia($a)['aberto'])->toBe(0.0)
        ->and($this->saldoDoContato())->toBe(0.0);
    // Segundo caminho: o que entrou no livro do Financeiro é o que o cliente entregou.
    expect((float) DB::table('fin_caixa_movimentos')->where('created_by', $this->eu->id)->where('tipo', 'entrada')->sum('valor'))->toBe(130.0);
});

it('US-FIN-096 · com a regra de quitar pela baixa ligada, a venda paga pela ficha fica com o título quitado', function () {
    RegrasDreDaEmpresa::definir($this->biz, 'd2', true);
    $v = $this->transacao('sell', 100);
    $this->pagarPelaFicha('sell', '100');
    expect($this->familia($v))->toBe(['aberto' => 0.0, 'baixado' => 100.0])->and($this->tituloDe($v)->status)->toBe('quitado');
});

it('US-FIN-096 · pagar a compra pela ficha do fornecedor baixa a conta a pagar', function () {
    $this->contato = $this->novoContato('supplier');
    $c = $this->transacao('purchase', 100);
    $this->pagarPelaFicha('purchase', '40');
    expect($this->familia($c))->toBe(['aberto' => 60.0, 'baixado' => 40.0])->and($this->situacao($c))->toBe('partial');
});

it('US-FIN-096 · o que o Financeiro já recebeu não é pago de novo pela ficha: o excedente vira saldo', function () {
    // Venda de 100 com 40 no Financeiro; o cliente entrega 100: 60 fecham a venda e 40 ficam de saldo.
    $v = $this->transacao('sell', 100);
    $this->baixarTitulo((int) $this->tituloDe($v)->id, ['valor_baixa' => '40']);
    $janela = (string) $this->como()->get("/payments/pay-contact-due/{$this->contato}?type=sell", ['X-Requested-With' => 'XMLHttpRequest'])->getContent();
    preg_match('/<input[^>]*name="amount"[^>]*>/', $janela, $campo);
    expect($campo[0])->toContain('value="60,00"');
    $this->pagarPelaFicha('sell', '100');
    expect([$this->pago($v), $this->saldoDoContato(), $this->situacao($v)])->toBe([60.0, 40.0, 'paid']);
});

it('US-FIN-096 · a ficha recusa valor zero ou negativo e o envio repetido', function () {
    $v = $this->transacao('sell', 100);
    $this->pagarPelaFicha('sell', '0');
    $this->pagarPelaFicha('sell', '-10');
    expect($this->pago($v))->toBe(0.0)->and($this->saldoDoContato())->toBe(0.0);
    $chave = ['idempotency_key' => (string) Str::uuid()];
    $this->pagarPelaFicha('sell', '40', $chave);
    $this->pagarPelaFicha('sell', '40', $chave);
    expect($this->pago($v))->toBe(40.0)->and($this->saldoDoContato())->toBe(0.0);
});

it('US-FIN-096 · tirar um pagamento na edição da venda devolve o valor ao título', function () {
    // Pagos 40 e 25; a edição fica só com o de 25: faltam 75.
    $v = $this->transacao('sell', 100);
    $this->pagarNaOrigem($v, '40');
    $this->pagarNaOrigem($v, '25');
    $fica = DB::table('transaction_payments')->where('transaction_id', $v->id)->where('amount', 25)->first();
    $util = app(TransactionUtil::class);
    $util->createOrUpdatePaymentLines($v->fresh(), [['payment_id' => $fica->id, 'amount' => 25, 'method' => 'cash', 'paid_on' => $fica->paid_on]], $this->biz, $this->eu->id, false);
    $util->updatePaymentStatus($v->id);
    expect($this->pago($v))->toBe(25.0)->and($this->familia($v))->toBe(['aberto' => 75.0, 'baixado' => 25.0]);
});

it('US-FIN-096 · o troco não conta como recebido', function (bool $quitaPelaBaixa, float $dado, float $troco, float $aberto) {
    RegrasDreDaEmpresa::definir($this->biz, 'd2', $quitaPelaBaixa);
    $v = $this->transacao('sell', 100, ['payment_status' => null]);
    $util = app(TransactionUtil::class);
    $util->createOrUpdatePaymentLines($v, [['amount' => $dado, 'method' => 'cash'], ['amount' => $troco, 'method' => 'cash', 'is_return' => 1]], $this->biz, $this->eu->id, false);
    $util->updatePaymentStatus($v->id, 100);
    $liquido = $dado - $troco;
    expect($this->familia($v))->toBe(['aberto' => $aberto, 'baixado' => $liquido]);
    // Segundo caminho: entradas menos saídas no livro do caixa.
    $baixas = DB::table('fin_titulo_baixas')->where('titulo_id', $this->tituloDe($v)->id)->pluck('id');
    expect((float) DB::table('fin_caixa_movimentos')->where('origem_tipo', 'titulo_baixa')->whereIn('origem_id', $baixas)
        ->selectRaw("SUM(IF(tipo = 'entrada', valor, -valor)) s")->value('s'))->toBe($liquido);
})->with([
    'paga: 150 com 50 de troco' => [true, 150.0, 50.0, 0.0],
    'em parte: 120 com 30 de troco' => [false, 120.0, 30.0, 10.0],
]);
