<?php

declare(strict_types=1);

use App\Services\Sells\PlanoDeParcelasDaVenda;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-096 — a venda agrupada e a parcela recebida em parte dizem a mesma coisa na venda e no Financeiro. Empresa 98.
 *
 * @covers-us US-FIN-096
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(fn () => $this->prepararDinheiro());

it('US-FIN-096 · agrupar não é receber; receber a parcela do grupo paga as vendas dele', function () {
    [$a, $b] = [$this->transacao('sell', 60), $this->transacao('sell', 40)];
    $this->agruparTitulos([(int) $this->tituloDe($a)->id, (int) $this->tituloDe($b)->id]);
    expect([$this->situacao($a), $this->situacao($b)])->toBe(['due', 'due']);
    $grupo = $this->parcelaDoGrupo((int) $this->tituloDe($a)->id);
    expect((float) $grupo->valor_total)->toBe(100.0);
    $this->baixarTitulo((int) $grupo->id);
    expect([$this->situacao($a), $this->situacao($b)])->toBe(['paid', 'paid']);
    // Editar a venda depois não cancela o título nem a reabre.
    \App\Transaction::findOrFail($a->id)->update(['pay_term_number' => 60]);
    app(\App\Utils\TransactionUtil::class)->updatePaymentStatus($a->id);
    expect($this->situacao($a))->toBe('paid')->and($this->tituloDe($a)->status)->toBe('quitado');
});

it('US-FIN-096 · venda agrupada recusa pagamento e diz onde dar a baixa', function () {
    [$a, $b] = [$this->transacao('sell', 60), $this->transacao('sell', 40)];
    $this->agruparTitulos([(int) $this->tituloDe($a)->id, (int) $this->tituloDe($b)->id]);
    $grupo = $this->parcelaDoGrupo((int) $this->tituloDe($a)->id);
    $this->pagarNaOrigem($a, '60');
    expect($this->pago($a))->toBe(0.0)->and(session('status')['msg'])->toContain((string) $grupo->numero);
    $janela = json_decode((string) $this->como()->get("/payments/add_payment/{$a->id}", ['X-Requested-With' => 'XMLHttpRequest'])->getContent(), true);
    expect($janela['view'])->toBe('')->and($janela['msg'])->toContain((string) $grupo->numero);
    expect((float) DB::table('fin_titulos')->where('id', $grupo->id)->value('valor_aberto'))->toBe(100.0);
});

it('US-FIN-096 · desfazer o agrupamento devolve as vendas a receber', function () {
    [$v, $c] = [$this->transacao('sell', 60), $this->transacao('purchase', 60)];
    $this->agruparTitulos([(int) $this->tituloDe($v)->id, (int) $this->tituloDe($c)->id]);
    // Compensadas inteiras: nada a receber nem a pagar, dos dois lados.
    expect([$this->situacao($v), $this->situacao($c)])->toBe(['paid', 'paid']);
    $g = (int) DB::table('fin_titulo_agrupamento_itens')->where('titulo_id', $this->tituloDe($v)->id)->value('agrupamento_id');
    $this->como()->post("/financeiro/unificado/agrupamentos/{$g}/desfazer", ['motivo' => 'teste']);
    expect([$this->situacao($v), $this->situacao($c)])->toBe(['due', 'due'])
        ->and([$this->familia($v)['aberto'], $this->familia($c)['aberto']])->toBe([60.0, 60.0]);
});

it('US-FIN-096 · venda contra compra: a compra está paga na hora e a venda, quando o saldo entra', function () {
    // 100 a receber contra 30 a pagar: parcela de 70. A compra já se compensou; da venda, 30 de 100.
    [$v, $c] = [$this->transacao('sell', 100), $this->transacao('purchase', 30)];
    $this->agruparTitulos([(int) $this->tituloDe($v)->id, (int) $this->tituloDe($c)->id]);
    $grupo = $this->parcelaDoGrupo((int) $this->tituloDe($v)->id);
    expect((float) $grupo->valor_total)->toBe(70.0)->and([$this->situacao($v), $this->situacao($c)])->toBe(['partial', 'paid']);
    $this->baixarTitulo((int) $grupo->id);
    expect($this->situacao($v))->toBe('paid');
});

it('US-FIN-096 · agrupamento dentro de agrupamento chega até a venda', function () {
    [$a, $b, $c] = [$this->transacao('sell', 60), $this->transacao('sell', 40), $this->transacao('sell', 50)];
    $this->agruparTitulos([(int) $this->tituloDe($a)->id, (int) $this->tituloDe($b)->id]);
    $primeiro = $this->parcelaDoGrupo((int) $this->tituloDe($a)->id);
    $this->agruparTitulos([(int) $primeiro->id, (int) $this->tituloDe($c)->id]);
    $segundo = $this->parcelaDoGrupo((int) $primeiro->id);
    expect((float) $segundo->valor_total)->toBe(150.0);
    $this->baixarTitulo((int) $segundo->id);
    expect([$this->situacao($a), $this->situacao($b), $this->situacao($c)])->toBe(['paid', 'paid', 'paid']);
});

it('US-FIN-096 · parcela recebida em parte não volta ao valor cheio', function () {
    // 90 em 3 × 30; 10 da 2ª no Financeiro (faltam 80); 30 pela venda (faltam 50: 20 da 2ª e 30 da 3ª).
    $v = $this->transacao('sell', 90);
    app(PlanoDeParcelasDaVenda::class)->gravar($v, array_map(fn (int $m) => ['valor' => '30.00',
        'vencimento' => now()->addDays(30 * $m)->toDateString(), 'forma_pagamento' => 'pix'], [1, 2, 3]));
    $parcelas = fn () => DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $v->id)->where('status', '!=', 'cancelado')->orderBy('id')->get();
    $this->baixarTitulo((int) $parcelas()[1]->id, ['valor_baixa' => '10']);
    expect($this->familia($v)['aberto'])->toBe(80.0);
    $this->pagarNaOrigem($v, '30');
    expect($parcelas()->pluck('valor_aberto')->map(fn ($x) => (float) $x)->all())->toBe([0.0, 20.0, 30.0]);
    // O que passa da 1ª abate as seguintes na ordem: 25 = 20 da 2ª + 5 da 3ª. Faltam 25.
    $this->pagarNaOrigem($v, '25');
    expect($this->familia($v)['aberto'])->toBe(25.0)->and($this->situacao($v))->toBe('partial');
    $this->pagarNaOrigem($v, '25');
    expect($this->familia($v)['aberto'])->toBe(0.0)->and($this->situacao($v))->toBe('paid');
    // Segundo caminho: 80 pela venda + 10 no Financeiro.
    expect($this->pago($v))->toBe(80.0);
});

it('US-FIN-096 · o coberto em parte no grupo reparte sem perder centavo, em parcelas da mesma venda e em vendas diferentes', function (array $parcelas, float $compra, array $porConta) {
    $servico = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
    // Contra uma compra, a venda já está coberta no valor dela: parcelas da mesma venda mostram pago exatamente isso.
    $v = $this->transacao('sell', array_sum($parcelas));
    app(PlanoDeParcelasDaVenda::class)->gravar($v, array_map(fn (float $valor, int $i) => ['valor' => number_format($valor, 2, '.', ''),
        'vencimento' => now()->addDays(30 * ($i + 1))->toDateString(), 'forma_pagamento' => 'pix'], $parcelas, array_keys($parcelas)));
    $ids = DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $v->id)->where('status', '!=', 'cancelado')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    expect($ids)->toHaveCount(count($parcelas));
    $this->agruparTitulos([...$ids, (int) $this->tituloDe($this->transacao('purchase', $compra))->id]);
    expect($servico->pago($this->biz, (int) $v->id, 0))->toBe($compra);
    $this->baixarTitulo((int) $this->parcelaDoGrupo($ids[0])->id);
    expect($servico->pago($this->biz, (int) $v->id, 0))->toEqual(array_sum($parcelas))->and($this->situacao($v))->toBe('paid');

    // Uma venda por conta: a sobra vai da última para trás, e pedir uma de cada vez ou todas juntas dá o mesmo.
    $vendas = array_map(fn (float $valor) => $this->transacao('sell', $valor), $parcelas);
    $this->agruparTitulos([...array_map(fn ($x) => (int) $this->tituloDe($x)->id, $vendas), (int) $this->tituloDe($this->transacao('purchase', $compra))->id]);
    $sozinhas = array_map(fn ($x) => $servico->pago($this->biz, (int) $x->id, 0), $vendas);
    expect($sozinhas)->toEqual($porConta)->and(round(array_sum($sozinhas), 2))->toBe($compra);
    $juntas = $servico->pagos($this->biz, array_fill_keys(array_map(fn ($x) => (int) $x->id, $vendas), 0));
    expect(array_values(array_map(fn (int $c) => $c / 100, $juntas)))->toEqual($porConta);
})->with([
    'duas contas' => [[33.33, 66.67], 10.0, [3.33, 6.67]],
    'três iguais, sobram dois centavos' => [[10.0, 10.0, 10.0], 0.05, [0.01, 0.02, 0.02]],
    'a última é de um centavo e não passa dela' => [[33.33, 33.33, 0.01], 50.0, [24.99, 25.0, 0.01]],
]);
