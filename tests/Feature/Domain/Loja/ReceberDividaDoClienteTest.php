<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * "Receber a dívida do cliente" (POST /payments/pay-contact-due): o valor cobre as vendas em aberto, da que
 * vence antes para a que vence depois, e o título do Financeiro acompanha.
 *
 * CONTA À MÃO
 *   UC-10  100 + 100, recebe 150 → 1ª quitada, 2ª com 50 em aberto · 150 no caixa, uma vez
 *   UC-11  160, 60 já no Financeiro, recebe 130 → 100 quitam a venda, 30 viram saldo da cliente · caixa 60 + 100
 *   UC-12  A (vendida antes, vence em 60 dias) e B (vence em 10): recebe 100 → B quitada, A intacta
 *          parcelada P: 3 × 40 (vence em 5, 20 e 70 dias) + A: recebe 180 → P1 40, P2 40, A 100; sobra P3 40
 *   UC-615 sem a chave, o núcleo de sempre: A (mais antiga, vence depois) quita primeiro, e o título não muda
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', true);
    $this->loja->como($this->loja->vendedora);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Dívida');
    $this->saldo = fn () => (float) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    /** Entradas no caixa do Financeiro pelos recebimentos destas vendas. */
    $this->caixa = fn (int ...$vendas) => (float) DB::table('fin_caixa_movimentos as m')->join('fin_titulo_baixas as b', 'b.id', '=', 'm.origem_id')
        ->join('transaction_payments as p', 'p.id', '=', 'b.transaction_payment_id')
        ->where('m.business_id', $this->loja->biz)->where('m.origem_tipo', 'titulo_baixa')->where('m.tipo', 'entrada')
        ->whereIn('p.transaction_id', $vendas)->sum('m.valor');
    $this->pagos = fn (int $venda) => DB::table('transaction_payments')->where('transaction_id', $venda)->orderBy('id')->pluck('amount')
        ->map(fn ($v) => (float) $v)->all();
});

it('UC-VLOJ-10 · recebe 150 de duas vendas de 100: a 1ª quita e a 2ª fica com 50, na venda e no título', function () {
    $a = $this->loja->vender($this->cliente, 100);
    $b = $this->loja->vender($this->cliente, 100);

    $this->loja->receberDivida($this->cliente, '150,00')->assertSessionHas('status.success', true);

    expect([$this->loja->situacao($a), $this->loja->aberto($a), ($this->pagos)($a)])->toBe(['paid', 0.0, [100.0]]);
    expect([$this->loja->situacao($b), $this->loja->aberto($b), ($this->pagos)($b)])->toBe(['partial', 50.0, [50.0]]);
    expect(($this->caixa)($a, $b))->toBe(150.0)->and(($this->saldo)())->toBe(0.0);
    // Segundo caminho: recebido (pai) = soma das partes = baixas ativas nos títulos.
    $pai = DB::table('transaction_payments')->where('payment_for', $this->cliente)->whereNull('transaction_id')->sole();
    expect((float) $pai->amount)->toBe(150.0)
        ->and((float) DB::table('transaction_payments')->where('parent_id', $pai->id)->sum('amount'))->toBe(150.0)
        ->and((float) DB::table('fin_titulo_baixas')->whereIn('titulo_id', [$this->loja->titulo($a)->id, $this->loja->titulo($b)->id])->sum('valor_baixa'))->toBe(150.0);

    // O resto quita, e receber de novo sem dívida vira saldo da cliente, sem pagamento a mais na venda.
    $this->loja->receberDivida($this->cliente, '50,00');
    $this->loja->receberDivida($this->cliente, '20,00');
    expect([$this->loja->situacao($b), $this->loja->aberto($b), ($this->pagos)($b), ($this->saldo)()])->toBe(['paid', 0.0, [50.0, 50.0], 20.0]);
});

it('UC-VLOJ-11 · o que o Financeiro já recebeu não é cobrado de novo; a sobra vira saldo da cliente', function () {
    $venda = $this->loja->vender($this->cliente, 160);
    $this->loja->receberNoFinanceiro($venda, 60);

    $this->loja->receberDivida($this->cliente, '130,00');

    expect([$this->loja->situacao($venda), $this->loja->aberto($venda), ($this->pagos)($venda)])->toBe(['paid', 0.0, [100.0]]);
    expect(($this->saldo)())->toBe(30.0)->and(($this->caixa)($venda))->toBe(100.0);
    // Segundo caminho: tudo o que baixou nos títulos desta cliente é o valor da venda.
    expect((float) DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')
        ->where('t.cliente_id', $this->cliente)->sum('b.valor_baixa'))->toBe(160.0);
});

it('UC-VLOJ-12 · a ordem é pelo vencimento, parcela a parcela, e a vizinha não é tocada', function () {
    $a = $this->loja->vender($this->cliente, 100, [], ['transaction_date' => now()->subDays(5)->format('d/m/Y H:i'), 'pay_term_number' => 65]);
    $b = $this->loja->vender($this->cliente, 100, [], ['pay_term_number' => 10]);
    // [T0] venda da vizinha com o mesmo número de cliente: não pode receber este dinheiro.
    $alheia = (int) DB::table('transactions')->insertGetId(['business_id' => $this->loja->vizinha->id, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'contact_id' => $this->cliente, 'transaction_date' => now()->subYear(), 'final_total' => 70, 'total_before_tax' => 70,
        'created_by' => $this->loja->gerente->id, 'created_at' => now(), 'updated_at' => now()]);

    $this->loja->receberDivida($this->cliente, '100,00');
    expect([$this->loja->situacao($a), $this->loja->situacao($b)])->toBe(['due', 'paid']);
    expect([$this->loja->aberto($a), $this->loja->aberto($b), $this->loja->situacao($alheia), ($this->pagos)($alheia)])->toBe([100.0, 0.0, 'due', []]);

    $p = $this->loja->vender($this->cliente, 120);
    $this->loja->parcelar($p, [[5, 40.0], [20, 40.0], [70, 40.0]]);
    expect($this->loja->aberto($p))->toBe(120.0);

    $this->loja->receberDivida($this->cliente, '180,00');
    expect([$this->loja->situacao($p), $this->loja->aberto($p), $this->loja->situacao($a), $this->loja->aberto($a)])->toBe(['partial', 40.0, 'paid', 0.0]);
    // A parcela que sobrou é a última, com o vencimento dela.
    expect(substr((string) DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $p)->whereIn('status', ['aberto', 'parcial'])->sole()->vencimento, 0, 10))
        ->toBe(now()->addDays(70)->toDateString());
    expect(($this->saldo)())->toBe(0.0);

    // Saldo de abertura do cadastro (dívida de antes do sistema) vem primeiro: 30 dele, 20 da venda.
    $this->cliente = $this->loja->cliente('Cliente Fictícia Abertura');
    $abertura = (int) DB::table('transactions')->insertGetId(['business_id' => $this->loja->biz, 'location_id' => $this->loja->loc, 'type' => 'opening_balance',
        'status' => 'final', 'payment_status' => 'due', 'contact_id' => $this->cliente, 'transaction_date' => now(), 'final_total' => 30,
        'total_before_tax' => 30, 'created_by' => $this->loja->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    $venda = $this->loja->vender($this->cliente, 100);
    $this->loja->receberDivida($this->cliente, '50,00');
    expect([$this->loja->situacao($abertura), ($this->pagos)($abertura), $this->loja->situacao($venda), $this->loja->aberto($venda)])->toBe(['paid', [30.0], 'partial', 80.0]);
});

it('UC-VLOJ-615 · sem a chave, receber a dívida segue o núcleo: pela data da venda, e não pelo vencimento', function () {
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', null);
    app(RegrasDaLoja::class)->definir((int) $this->loja->vizinha->id, 'crediario', true); // [T0]
    $a = $this->loja->vender($this->cliente, 100, [], ['transaction_date' => now()->subDays(5)->format('d/m/Y H:i'), 'pay_term_number' => 65]);
    $b = $this->loja->vender($this->cliente, 100, [], ['pay_term_number' => 10]);

    // A janela da ficha mostra a mesma conta que o recebimento vai usar.
    $resumo = fn () => (float) $this->getJson("/payments/pay-contact-due/{$this->cliente}")->assertOk()->json('total');
    expect($resumo())->toBe(200.0);
    $this->flushHeaders();
    $this->loja->receberDivida($this->cliente, '150,00')->assertSessionHas('status.success', true);
    expect([$this->loja->situacao($a), ($this->pagos)($a), $this->loja->situacao($b), ($this->pagos)($b)])->toBe(['paid', [100.0], 'partial', [50.0]]);
    expect([$this->loja->aberto($a), $this->loja->aberto($b), ($this->caixa)($a, $b), ($this->saldo)()])->toBe([0.0, 50.0, 150.0, 0.0]); // o título acompanha (US-FIN-096)
    expect($resumo())->toBe(50.0);
});
