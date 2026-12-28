<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Support\BancoDePix;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Parcela vencida não se quita sem multa e juros por nenhuma porta (chave `juros_no_crediario`), nem com data antiga.
 *
 * CONTA À MÃO (multa 2%, juros 8% ao mês, por dia sobre mês de 30 dias)
 *   100,00 vencida há 40 dias → 2,00 + 100 × 8% × 40/30 = 10,67 → 112,67
 *   60,00 no app → 2,00 + 10,67 + 47,33; faltam 52,67; 15 dias depois 52,67 × 8% × 15/30 = 2,11 → 54,78
 *   com data de 30 dias atrás (10 de atraso) → 2,00 + 2,67 = 104,67: 8,00 a menos
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    $mu = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(\App\Utils\ModuleUtil::class, $mu);
    $this->loja = new ClienteDaLojaFixture($this);
    $this->pessoa = $this->usuarioComPermissoes(['sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'direct_sell.access', 'direct_sell.update', 'sell.payments', 'edit_sell_payment',
        'edit_pos_payment', 'edit_product_price_from_sale_screen', 'access_all_locations', 'financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->loja->empresa);
    $this->loja->como($this->pessoa);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Porta');
    $this->ligar = function (bool $sim = true): void {
        foreach (['juros_no_crediario' => $sim, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 8] as $regra => $v) {
            app(RegrasDaLoja::class)->definir($this->loja->biz, $regra, $v);
        }
    };
    $this->baixas = fn () => DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)
        ->orderBy('b.id')->get(['b.valor_baixa', 'b.multa', 'b.juros'])->map(fn ($b) => [(float) $b->valor_baixa, (float) $b->multa, (float) $b->juros])->all();
    $this->chefe = fn () => $this->usuarioComPermissoes(['sell.payments', 'direct_sell.view', 'edit_sell_payment', 'access_all_locations', 'financeiro.juros.dispensar', 'financeiro.access',
        'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->loja->empresa);
    $this->peloApp = function (int $titulo, array $corpo, $quem = null) {
        Passport::actingAs($quem ?? $this->pessoa, [], 'api');

        return $this->postJson("/api/app/financeiro/lancamentos/{$titulo}/baixar", $corpo + ['pago_em' => now()->toDateString(), 'forma_pagamento' => 'pix'], ['Idempotency-Key' => (string) Str::uuid()]);
    };
    /** Editar a venda mandando pagamento, como o PDV e a tela antiga mandam (valores em pt-BR). */
    $this->editar = function (int $venda, array $pagamentos, array $extra = []) {
        $l = DB::table('transaction_sell_lines')->where('transaction_id', $venda)->first();
        $v = DB::table('transactions')->where('id', $venda)->first();
        $pt = fn ($n) => number_format((float) $n, 2, ',', '');

        return $this->from("/sells/{$venda}/edit")->put("/pos/{$venda}", $extra + [
            'transaction_date' => \Carbon\Carbon::parse($v->transaction_date)->format('d/m/Y H:i'), 'contact_id' => $v->contact_id, 'location_id' => $v->location_id, 'status' => 'final',
            'pay_term_number' => $v->pay_term_number, 'pay_term_type' => $v->pay_term_type, 'final_total' => $pt($v->final_total),
            'discount_type' => 'fixed', 'discount_amount' => $pt(0), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'change_return' => $pt(0),
            'products' => [['transaction_sell_lines_id' => $l->id, 'product_id' => $l->product_id, 'variation_id' => $l->variation_id, 'quantity' => $pt($l->quantity),
                'unit_price' => $pt($l->unit_price), 'unit_price_inc_tax' => $pt($l->unit_price_inc_tax), 'item_tax' => $pt(0), 'tax_id' => null,
                'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed', 'imei_number' => '']],
            'payment' => array_map(fn (array $p) => $p + ['method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i'), 'account_id' => '', 'note' => ''], $pagamentos),
        ]);
    };
    $this->pagos = fn (int $venda): array => DB::table('transaction_payments')->where('transaction_id', $venda)->where('is_return', 0)->orderBy('id')->pluck('amount')->map(fn ($v) => (float) $v)->all();
});

it('UC-VLOJ-626 · pelo app, 100,00 com 40 dias de atraso custa 112,67; em partes, paga multa e juros primeiro, e desfazer devolve a dívida inteira', function () {
    ($this->ligar)();
    $a = $this->loja->venderVencida($this->cliente, 100, 40);
    $titulo = (int) $this->loja->titulo($a)->id;
    Passport::actingAs($this->pessoa, [], 'api');
    $this->getJson("/api/app/financeiro/lancamentos/{$titulo}")->assertOk()->assertJson(['acrescimo' => ['dias' => 40, 'multa' => 2, 'juros' => 10.67, 'total' => 112.67]]);

    // Os 100,00 de antes, sem dizer quando vence o resto: recusa com a conta, e nada grava.
    ($this->peloApp)($titulo, ['valor_pago' => 100])->assertStatus(422)
        ->assertJsonPath('mensagem', 'Parcela vencida. Devido hoje: R$ 100,00 + R$ 2,00 de multa + R$ 10,67 de juros = R$ 112,67. Receba esse valor, ou escolha o vencimento do que vai faltar.');
    ($this->peloApp)($titulo, ['valor_pago' => 112.68])->assertStatus(422);
    ($this->peloApp)($titulo, ['valor_pago' => 100, 'dispensar_acrescimo' => true])->assertForbidden();
    expect(($this->baixas)())->toBe([])->and($this->loja->situacao($a))->toBe('due');

    ($this->peloApp)($titulo, ['valor_pago' => 112.67])->assertOk()->assertJsonPath('status', 'liquidado');
    expect(($this->baixas)())->toBe([[100.0, 2.0, 10.67]])->and($this->loja->situacao($a))->toBe('paid');

    // Em partes: 60,00 = 2,00 + 10,67 + 47,33. O restante (52,67) não paga a multa de novo.
    $b = $this->loja->venderVencida($this->cliente, 100, 40);
    $tb = (int) $this->loja->titulo($b)->id;
    ($this->peloApp)($tb, ['valor_pago' => 60, 'vencimento_restante' => now()->toDateString()])->assertOk();
    $resto = DB::table('fin_titulos')->where('titulo_pai_id', $tb)->sole();
    expect(array_slice(($this->baixas)(), 1))->toBe([[47.33, 2.0, 10.67]])->and((float) $resto->valor_aberto)->toBe(52.67);
    $this->travel(15)->days();
    expect($this->getJson("/api/app/financeiro/lancamentos/{$resto->id}")->json('acrescimo.total'))->toEqual(54.78);
    $this->travelBack();

    // Desfeito, a parcela volta a dever os 112,67 desde o vencimento.
    $this->postJson("/api/app/financeiro/lancamentos/{$tb}/estornar", [], ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJson(['acrescimo' => ['total' => 112.67]]);
    $liquido = array_slice(($this->baixas)(), 1);
    expect([round(array_sum(array_column($liquido, 0)), 2), round(array_sum(array_column($liquido, 1)), 2), round(array_sum(array_column($liquido, 2)), 2)])->toBe([0.0, 0.0, 0.0]);

    // Quem pode dispensar recebe só o principal, e fica escrito.
    ($this->peloApp)($tb, ['valor_pago' => 100, 'dispensar_acrescimo' => true], ($this->chefe)())->assertOk();
    expect((string) DB::table('fin_titulo_baixas')->where('titulo_id', $tb)->orderByDesc('id')->value('observacoes'))->toBe('Baixa pelo app · multa e juros dispensados: R$ 12,67');
});

it('UC-VLOJ-627 · editar a venda vencida não recebe por fora da multa, na venda direta nem no PDV; corrigir sem receber a mais segue', function (int $direta) {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);
    if ($direta === 0) {
        DB::table('transactions')->where('id', $venda)->update(['is_direct_sale' => 0]);
        DB::table('cash_registers')->insert(['business_id' => $this->loja->biz, 'location_id' => $this->loja->loc, 'user_id' => $this->pessoa->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }
    $r = ($this->editar)($venda, [['amount' => '100,00']]);
    $msg = $direta === 1 ? (string) session('status.msg') : (string) $r->json('msg');
    expect($msg)->toContain('deve hoje R$ 100,00 + R$ 2,00 de multa + R$ 10,67 de juros = R$ 112,67')->and(($this->pagos)($venda))->toBe([])->and($this->loja->situacao($venda))->toBe('due');

    // Parte recebida pelo caminho certo; a edição que devolve o mesmo pagamento passa, a que aumenta não.
    $this->postJson("/sells/{$venda}/quick-payment", ['amount' => 60, 'method' => 'cash'])->assertOk();
    $p = DB::table('transaction_payments')->where('transaction_id', $venda)->sole();
    ($this->editar)($venda, [['payment_id' => $p->id, 'amount' => '47,33']], ['staff_note' => 'ligou']);
    expect(($this->pagos)($venda))->toBe([47.33])->and((float) DB::table('transaction_payments')->where('id', $p->id)->value('acrescimo_juros'))->toBe(10.67);
    ($this->editar)($venda, [['payment_id' => $p->id, 'amount' => '100,00']]);
    ($this->editar)($venda, [['amount' => '47,33']]); // trocar o que levou multa por outro sem multa também não
    expect(($this->pagos)($venda))->toBe([47.33])->and($this->loja->aberto($venda))->toBe(52.67);
})->with([1, 0]);

it('UC-VLOJ-628 · aumentar um pagamento antigo depois do vencimento é recusado, e o que levou multa não muda de valor nem de dia', function () {
    ($this->ligar)();
    $venda = $this->loja->vender($this->cliente, 100); // vence em 30 dias
    $this->postJson("/sells/{$venda}/quick-payment", ['amount' => 10, 'method' => 'cash'])->assertOk();
    $p = DB::table('transaction_payments')->where('transaction_id', $venda)->sole();
    $mudar = fn (int $id, string $valor, string $dia) => $this->put("/payments/{$id}", ['amount' => $valor, 'method' => 'cash', 'paid_on' => $dia, 'note' => 'x']);
    $dia = \Carbon\Carbon::parse($p->paid_on)->format('d/m/Y H:i');
    $mudar((int) $p->id, '12,00', $dia)->assertSessionHas('status.success', true); // em dia, corrige como sempre

    $this->travel(70)->days(); // 40 de atraso: 88 × 2% = 1,76; 88 × 8% × 40/30 = 9,386… = 9,39
    $mudar((int) $p->id, '100,00', $dia)->assertSessionHas('status.success', false);
    expect(session('status.msg'))->toContain('deve hoje R$ 88,00 + R$ 1,76 de multa + R$ 9,39 de juros = R$ 99,15')->and(($this->pagos)($venda))->toBe([12.0]);
    $mudar((int) $p->id, '11,00', $dia)->assertSessionHas('status.success', true); // para menos, pode

    $this->postJson("/sells/{$venda}/quick-payment", ['amount' => 60, 'method' => 'cash'])->assertOk();
    $comMulta = DB::table('transaction_payments')->where('transaction_id', $venda)->orderByDesc('id')->first();
    $agora = now()->format('d/m/Y H:i');
    foreach ([['1,00', $agora], [number_format((float) $comMulta->amount, 2, ',', ''), $dia]] as [$valor, $quando]) {
        $mudar((int) $comMulta->id, $valor, $quando)->assertSessionHas('status.success', false);
        expect(session('status.msg'))->toBe('Este pagamento levou multa e juros. Para mudar o valor ou a data, apague e receba de novo.');
    }
    // Só a forma ou a observação: segue.
    $mudar((int) $comMulta->id, number_format((float) $comMulta->amount, 2, ',', ''), $agora)->assertSessionHas('status.success', true);
});

it('UC-VLOJ-629 · o link de pagamento cobra o principal com a multa e os juros do dia, e a baixa separa cada parte', function () {
    config(['financeiro.link_pagamento.enabled' => false, 'paymentgateway.lancar_pagamento_na_venda' => true, 'app.saas_owner_business_id' => 1]);
    ($this->ligar)();
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'link_de_pagamento', true);
    $venda = $this->loja->vender($this->cliente, 100); // vence em 30 dias
    $titulo = (int) $this->loja->titulo($venda)->id;
    $banco = BancoDePix::ligar($this->loja->biz, (int) $this->pessoa->id);
    $abrir = function () use ($titulo): string {
        $this->loja->como($this->pessoa);

        return (string) parse_url((string) $this->postJson("/financeiro/unificado/{$titulo}/link-pagamento")->assertOk()->json('url'), PHP_URL_PATH);
    };
    $this->post($abrir().'/pix'); // em dia: 100,00

    $this->travel(70)->days(); // 40 de atraso
    $r = $this->postJson("/financeiro/unificado/{$titulo}/link-pagamento")->assertOk();
    expect($r->json('mensagem'))->toContain('R$ 100,00')->toContain('está em R$ 112,67 hoje, com multa e juros');
    $caminho = (string) parse_url((string) $r->json('url'), PHP_URL_PATH);
    $this->get($caminho)->assertInertia(fn ($p) => $p->where('titulo.acrescimo.total', 112.67)->where('titulo.meio', null)->etc());
    $this->post($caminho.'/pix');
    $this->post($caminho.'/pix'); // de novo no mesmo dia: a mesma
    expect(array_map(fn ($i) => $i->valorCentavos, $banco->emitidas))->toBe([10000, 11267])
        ->and(DB::table('cobrancas')->where('business_id', $this->loja->biz)->orderBy('id')->pluck('status')->all())->toBe(['cancelada', 'emitida']);

    $this->travel(1)->days(); // 41 dias: 100 × 8% × 41/30 = 10,93
    $this->post($caminho.'/pix');
    expect(end($banco->emitidas)->valorCentavos)->toBe(11293)->and(DB::table('cobrancas')->where('business_id', $this->loja->biz)->where('status', 'emitida')->count())->toBe(1);

    BancoDePix::avisar($this->loja->biz, (int) DB::table('cobrancas')->where('business_id', $this->loja->biz)->max('id'));
    expect(($this->baixas)())->toBe([[100.0, 2.0, 10.93]])->and($this->loja->situacao($venda))->toBe('paid')->and(($this->pagos)($venda))->toBe([100.0])
        ->and(DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->loja->biz)->count())->toBe(0);
});

it('UC-VLOJ-630 · data de recebimento anterior a hoje não tira multa nem juros sem a permissão de dispensar, nas cinco telas', function () {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);
    $titulo = (int) $this->loja->titulo($venda)->id;
    $antes = now()->subDays(45);
    $conta = $this->loja->contaBancaria();
    $telas = [
        fn ($d) => $this->loja->receberDivida($this->cliente, '100,00', ['paid_on' => $d->format('d/m/Y H:i')]),
        fn ($d) => $this->post('/payments', ['transaction_id' => $venda, 'amount' => '100,00', 'method' => 'cash', 'paid_on' => $d->format('d/m/Y H:i')]),
        fn ($d) => $this->postJson("/sells/{$venda}/quick-payment", ['amount' => 100, 'method' => 'cash', 'paid_on' => $d->toDateString()]),
        fn ($d) => $this->post("/financeiro/unificado/{$titulo}/baixar", ['valor_baixa' => 100, 'meio_pagamento' => 'pix', 'conta_bancaria_id' => $conta, 'data_baixa' => $d->toDateString()]),
        fn ($d) => ($this->peloApp)($titulo, ['valor_pago' => 100, 'pago_em' => $d->toDateString()]),
    ];
    foreach ($telas as $tela) {
        $this->loja->como($this->pessoa);
        $r = $tela($antes);
        $texto = (string) session('status.msg').$r->getContent().implode(' ', session('errors')?->all() ?? []);
        expect(html_entity_decode(json_encode($texto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))->toContain('a multa e os juros ficam R$ 12,67 menores do que hoje');
        session()->forget(['status', 'errors']);
    }
    expect(($this->baixas)())->toBe([])->and($this->loja->situacao($venda))->toBe('due');

    // Dez dias de atraso em vez de quarenta: a multa entra, mas 8,00 de juros sairiam sem ninguém dizer.
    $this->loja->como($this->pessoa);
    $this->postJson("/sells/{$venda}/quick-payment", ['amount' => 104.67, 'method' => 'cash', 'paid_on' => now()->subDays(30)->toDateString()])->assertStatus(422);

    // Quem pode dispensar grava com a data, e fica escrito quanto saiu a menos.
    $this->loja->como(($this->chefe)());
    $this->postJson("/sells/{$venda}/quick-payment", ['amount' => 104.67, 'method' => 'cash', 'paid_on' => now()->subDays(30)->toDateString()])->assertOk();
    expect(($this->baixas)())->toBe([[100.0, 2.0, 2.67]])->and((string) DB::table('transaction_payments')->where('transaction_id', $venda)->value('note'))
        ->toBe('recebido com data de '.now()->subDays(30)->format('d/m/Y').': R$ 8,00 a menos de multa e juros');

    // Venda em dia com data de ontem: nada muda, ninguém precisa de permissão.
    $this->loja->como($this->pessoa);
    $emDia = $this->loja->vender($this->cliente, 50, [], ['transaction_date' => now()->subDays(5)->format('d/m/Y H:i')]);
    $this->postJson("/sells/{$emDia}/quick-payment", ['amount' => 50, 'method' => 'cash', 'paid_on' => now()->subDay()->toDateString()])->assertOk();
});

it('UC-VLOJ-627 · desligada, todas essas portas seguem como antes, e a vizinha não recebe pela venda da outra', function () {
    $a = $this->loja->venderVencida($this->cliente, 100, 40);
    $b = $this->loja->venderVencida($this->cliente, 100, 40);
    $c = $this->loja->venderVencida($this->cliente, 100, 40);
    ($this->peloApp)((int) $this->loja->titulo($a)->id, ['valor_pago' => 100, 'pago_em' => now()->subDays(45)->toDateString()])->assertOk()->assertJsonMissingPath('acrescimo');
    $this->loja->como($this->pessoa);
    ($this->editar)($b, [['amount' => '10,00']])->assertSessionHas('status.success', 1);
    $p = (int) DB::table('transaction_payments')->where('transaction_id', $b)->value('id');
    $this->put("/payments/{$p}", ['amount' => '100,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')])->assertSessionHas('status.success', true);
    $this->postJson("/sells/{$c}/quick-payment", ['amount' => 100, 'method' => 'cash', 'paid_on' => now()->subDays(45)->toDateString()])->assertOk();
    expect([$this->loja->situacao($a), $this->loja->situacao($b), $this->loja->situacao($c)])->toBe(['paid', 'paid', 'paid'])
        ->and(array_sum(array_column(($this->baixas)(), 1)) + array_sum(array_column(($this->baixas)(), 2)))->toBe(0.0);

    // [T0] a vizinha, com a chave dela ligada
    app(RegrasDaLoja::class)->definir((int) $this->loja->vizinha->id, 'juros_no_crediario', true);
    $d = $this->loja->venderVencida($this->cliente, 100, 40);
    $daVizinha = $this->usuarioComPermissoes(['sell.payments', 'edit_sell_payment', 'direct_sell.view', 'sell.update', 'financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.baixar', 'access_all_locations'], $this->loja->vizinha);
    ($this->peloApp)((int) $this->loja->titulo($d)->id, ['valor_pago' => 100], $daVizinha)->assertNotFound();
    $this->loja->como($daVizinha);
    $this->put("/payments/{$p}", ['amount' => '1,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')])->assertNotFound();
    expect($this->loja->aberto($d))->toBe(100.0)->and(($this->pagos)($b))->toBe([100.0]);
});
