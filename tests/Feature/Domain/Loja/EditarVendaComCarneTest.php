<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Mudar o valor de uma venda com carnê já entregue (PUT /pos/{id}, o que a tela Editar venda manda).
 *
 * CONTA À MÃO
 *   UC-597  100,00 em 4 × 25,00. Preço vai a 60,00 sem dizer nada das parcelas → recusa; seguem 4 × 25,00 = 100,00
 *   UC-598  a mesma mudança, refazendo em 3 → 20,00 × 3 = 60,00; em 7: 60 ÷ 7 = 8,57 × 6 = 51,42 + 8,58 = 60,00
 *   UC-599  100,00 em 4 × 25,00, a 1ª paga na venda e a 2ª no Financeiro. Refazer o resto em 3, sem mudar o total:
 *           100 − 25 − 25 = 50,00 → 16,66 + 16,66 + 16,68. Pago 50 + aberto 50 = 100
 *   UC-614  sem a chave `crediario`: 100,00 em 4 × 25,00, preço vai a 60,00 → grava, e fica uma conta de 60,00, como antes
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', true);
    $this->pessoa = $this->usuarioComPermissoes(['sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'direct_sell.access', 'direct_sell.update',
        'edit_product_price_from_sale_screen', 'sell.payments', 'access_all_locations'], $this->loja->empresa);
    $this->loja->como($this->pessoa);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Edição');
    $plano = fn (float ...$valores) => array_map(fn ($v, $i) => ['valor' => number_format($v, 2, '.', ''),
        'vencimento' => now()->addMonthsNoOverflow($i + 1)->toDateString(), 'forma_pagamento' => 'outro'], $valores, array_keys($valores));
    $this->venda = $this->loja->vender($this->cliente, 100, [], ['parcelas_plano' => $plano(25, 25, 25, 25)]);
    /** Parcelas vivas: [número, em aberto, vencimento]. */
    $this->parcelas = fn (?int $venda = null) => DB::table('fin_titulos')->where('business_id', $this->loja->biz)->where('origem', 'venda')->where('origem_id', $venda ?? $this->venda)
        ->whereIn('status', ['aberto', 'parcial'])->orderByRaw('COALESCE(parcela_numero, 1)')->get()
        ->map(fn ($t) => [(int) ($t->parcela_numero ?? 1), (float) $t->valor_aberto, substr((string) $t->vencimento, 0, 10)])->all();
    $this->editar = function (float $preco, array $extra = [], ?int $venda = null) {
        $id = $venda ?? $this->venda;
        $l = DB::table('transaction_sell_lines')->where('transaction_id', $id)->first();
        $v = DB::table('transactions')->where('id', $id)->first();
        $pt = fn ($n) => number_format((float) $n, 4, ',', '');

        return $this->from("/sells/{$id}/edit")->put("/pos/{$id}", $extra + [
            'transaction_date' => (string) $v->transaction_date, 'contact_id' => $v->contact_id, 'location_id' => $v->location_id, 'status' => 'final',
            'pay_term_number' => $v->pay_term_number, 'pay_term_type' => $v->pay_term_type,
            'discount_type' => 'fixed', 'discount_amount' => $pt(0), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
            'products' => [['transaction_sell_lines_id' => $l->id, 'product_id' => $l->product_id, 'variation_id' => $l->variation_id, 'quantity' => $pt(1),
                'unit_price' => $pt($preco), 'unit_price_inc_tax' => $pt($preco), 'item_tax' => $pt(0), 'tax_id' => null,
                'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed', 'imei_number' => '']],
        ]);
    };
    $this->total = fn (?int $venda = null) => (float) DB::table('transactions')->where('id', $venda ?? $this->venda)->value('final_total');
    $this->mes = fn (int $m) => now()->addMonthsNoOverflow($m)->toDateString();
});

it('UC-VLOJ-597 · mudar o total da venda com carnê sem refazer as parcelas é recusado com o motivo, e nada muda', function () {
    $antes = ($this->parcelas)();
    expect(array_column($antes, 1))->toBe([25.0, 25.0, 25.0, 25.0]);

    ($this->editar)(60)->assertRedirect("/sells/{$this->venda}/edit")->assertSessionHas('status.success', 0)
        ->assertSessionHas('status.msg', 'Esta venda tem carnê em 4 parcelas, R$ 100,00 ao todo. Com a mudança o total vai para R$ 60,00: refaça as parcelas.');
    expect(($this->total)())->toBe(100.0)->and(($this->parcelas)())->toBe($antes);

    // Sem mudar o total, a edição segue como antes e o carnê fica.
    ($this->editar)(100, ['staff_note' => 'ligou'])->assertSessionHas('status.success', 1);
    expect(($this->parcelas)())->toBe($antes);
});

it('UC-VLOJ-598 · refazendo, a soma é o novo total, a tela mostra o carnê e o papel sai com as parcelas novas', function () {
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Sells/Edit', 'X-Inertia-Partial-Data' => 'form'])->get("/sells/{$this->venda}/edit")->assertOk()
        ->assertJsonPath('props.form.carne.parcelas.0', ['numero' => 1, 'valor' => 25, 'vencimento' => ($this->mes)(1), 'recebida' => false])->assertJsonCount(4, 'props.form.carne.parcelas');
    $this->flushHeaders();

    ($this->editar)(60, ['refazer_parcelas' => ['quantidade' => 3, 'primeiro' => ($this->mes)(2)]])->assertSessionHas('status.success', 1);
    expect(($this->total)())->toBe(60.0);
    expect(($this->parcelas)())->toBe([[1, 20.0, ($this->mes)(2)], [2, 20.0, now()->addMonthsNoOverflow(2)->addMonthsNoOverflow(1)->toDateString()], [3, 20.0, now()->addMonthsNoOverflow(2)->addMonthsNoOverflow(2)->toDateString()]]);
    $this->get("/sells/{$this->venda}/carne")->assertOk()->assertSee('20,00')->assertDontSee('25,00');

    ($this->editar)(60, ['refazer_parcelas' => ['quantidade' => 7, 'primeiro' => ($this->mes)(1)]])->assertSessionHas('status.success', 1);
    $valores = array_column(($this->parcelas)(), 1);
    expect($valores)->toBe([8.57, 8.57, 8.57, 8.57, 8.57, 8.57, 8.58])->and(round(array_sum($valores), 2))->toBe(60.0);

    // Pedido torto é recusado com o motivo, e nada muda.
    foreach ([['quantidade' => 0, 'primeiro' => ($this->mes)(1)], ['quantidade' => 49, 'primeiro' => ($this->mes)(1)], ['quantidade' => 2, 'primeiro' => 'ontem'], ['quantidade' => [2], 'primeiro' => ['x']], 'tudo'] as $ruim) {
        ($this->editar)(50, ['refazer_parcelas' => $ruim])->assertSessionHas('status.success', 0);
        expect((string) session('status.msg'))->toContain('parcelas')->and(($this->total)())->toBe(60.0);
    }
    expect(array_column(($this->parcelas)(), 1))->toBe($valores);
});

it('UC-VLOJ-599 · com parcela já paga, refazer deixa a paga como está e reparte só o resto', function () {
    $this->postJson("/sells/{$this->venda}/quick-payment", ['amount' => 25, 'method' => 'cash'])->assertOk();
    $segunda = (int) DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $this->venda)->where('parcela_numero', 2)->value('id');
    $this->loja->como($this->loja->gerente);
    $this->post("/financeiro/unificado/{$segunda}/baixar", ['valor_baixa' => 25, 'meio_pagamento' => 'pix', 'conta_bancaria_id' => $this->loja->contaBancaria()])->assertSessionHasNoErrors();
    $this->loja->como($this->pessoa);
    expect($this->loja->aberto($this->venda))->toBe(50.0);

    ($this->editar)(100, ['refazer_parcelas' => ['quantidade' => 3, 'primeiro' => ($this->mes)(3)]])->assertSessionHas('status.success', 1);

    $abertas = ($this->parcelas)();
    expect(array_column($abertas, 1))->toBe([16.66, 16.66, 16.68])->and($abertas[0][2])->toBe(($this->mes)(3));
    // Segundo caminho: baixas (25 + 25) + aberto = total da venda; a paga no Financeiro segue quitada.
    $baixado = (float) DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)->sum('b.valor_baixa');
    expect(round($baixado + $this->loja->aberto($this->venda), 2))->toBe(100.0)->and(DB::table('fin_titulos')->where('id', $segunda)->value('status'))->toBe('quitado');

    // Com pagamento, o total segue travado, como sempre.
    ($this->editar)(60, ['refazer_parcelas' => ['quantidade' => 2, 'primeiro' => ($this->mes)(1)]])->assertSessionHas('status.success', 0);
    expect(($this->total)())->toBe(100.0);
});

it('UC-VLOJ-601 · a devolução e a venda sem carnê seguem como hoje; a vizinha não mexe', function () {
    $semCarne = $this->loja->vender($this->cliente, 100);
    ($this->editar)(60, [], $semCarne)->assertSessionHas('status.success', 1);
    expect([($this->total)($semCarne), $this->loja->aberto($semCarne)])->toBe([60.0, 60.0]);

    $this->loja->como($this->loja->vendedora);
    $this->loja->devolver($this->venda, ['opcao' => 'abater'])->assertOk();
    $this->flushHeaders();
    expect(($this->total)())->toBe(100.0);

    $this->loja->como($this->usuarioComPermissoes(['sell.update', 'direct_sell.access', 'access_all_locations'], $this->loja->vizinha));
    ($this->editar)(10, [], $semCarne);
    expect(($this->total)($semCarne))->toBe(60.0);
});

it('UC-VLOJ-602 · recusa na tela React volta para a edição com o motivo, também em venda do PDV e quando falta dado no pedido', function () {
    $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];
    $this->withHeaders($inertia);
    DB::table('transactions')->where('id', $this->venda)->update(['is_direct_sale' => 0]);
    ($this->editar)(60)->assertRedirect("/sells/{$this->venda}/edit")->assertSessionHas('status.msg', fn (string $m) => str_contains($m, 'refaça as parcelas'));
    // Venda cancelada: a mesma mensagem da trava, na tela.
    DB::table('transactions')->where('id', $this->venda)->update(['status' => 'cancelled']);
    ($this->editar)(60)->assertRedirect("/sells/{$this->venda}/edit")->assertSessionHas('status.msg', \App\Services\Sells\TravaDaVenda::MSG_CANCELADA);
    // Pedido quebrado logo no começo, antes de a venda ser lida: também é redirect com aviso, nunca erro 500 nem JSON solto.
    $this->from("/sells/{$this->venda}/edit")->put("/pos/{$this->venda}", ['products' => [['quantity' => 1]]])->assertRedirect("/sells/{$this->venda}/edit")->assertSessionHas('status.success', 0);
});

it('UC-VLOJ-603 · salvar a edição de venda já paga não apaga o pagamento', function () {
    $paga = $this->loja->vender($this->cliente, 100, ['cash' => 100]);
    $ler = fn () => DB::table('transaction_payments')->where('transaction_id', $paga)->pluck('amount')->map(fn ($v) => (float) $v)->all();
    expect($ler())->toBe([100.0]);
    ($this->editar)(100, ['staff_note' => 'endereço conferido'], $paga)->assertSessionHas('status.success', 1);
    expect([$ler(), $this->loja->situacao($paga)])->toBe([[100.0], 'paid']);
});

it('UC-VLOJ-614 · sem a chave do crediário, a edição da venda em parcelas segue como antes: grava e não recusa', function () {
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', null);
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Sells/Edit', 'X-Inertia-Partial-Data' => 'form'])->get("/sells/{$this->venda}/edit")->assertOk()->assertJsonMissingPath('props.form.carne');
    $this->flushHeaders();

    ($this->editar)(60)->assertSessionHas('status.success', 1);
    expect(($this->total)())->toBe(60.0)->and(array_column(($this->parcelas)(), 1))->toBe([60.0]);
});
