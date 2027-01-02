<?php

declare(strict_types=1);
// Cobre UC-FCH-01 a UC-FCH-07 UC-FCH-10 e UC-FCH-11 (resources/js/Pages/Relatorios/FechamentoCaixa/Index.casos.md).

use App\CashRegister;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Support\CenarioDeLojas;
use Tests\Support\EstoqueFixture;

/**
 * O fechamento de caixa como página (UC-FCH). A dupla prova: os números da Page são os que a janela da clássica recebe
 * (`viewData` do mesmo endereço, pedido por XHR) e a conta à mão. Tenant 98 (ADR 0358), só dado fictício.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory): rode com DB_CONNECTION=mysql.');
    }
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-FCH-'.uniqid());
    $this->pessoa = $this->usuarioComPermissoes(['view_cash_register', 'close_cash_register', 'register_report.view', 'access_all_locations'], $this->empresa);
    CenarioDeLojas::entrar($this, $this->pessoa);
});

/**
 * Um turno com troco 100, vendas de 60 (dinheiro, com 5 de troco) e 40 (cartão), vale de 50, devolução de 10, despesa de 20
 * e uma venda de 200 paga só em parte. Esperado: 100 + 55 + 30 + 50 − 10 − 20 = 205.
 */
function fchTurno($t, ?int $empresa = null, ?int $loja = null, string $status = 'open'): CashRegister
{
    $empresa ??= $t->biz;
    $loja ??= $t->loja;
    $quando = ['created_at' => '2026-12-30 14:05:00', 'updated_at' => '2026-12-30 14:05:00'];
    $caixa = CashRegister::create(['business_id' => $empresa, 'location_id' => $loja, 'user_id' => $t->pessoa->id, 'status' => $status,
        'closed_at' => $status === 'close' ? '2026-12-30 22:10:00' : null, 'closing_amount' => $status === 'close' ? 200 : 0,
        'total_card_slips' => $status === 'close' ? 1 : 0, 'denominations' => $status === 'close' ? ['50' => 4, '0.5' => null] : null,
        'closing_note' => $status === 'close' ? 'Faltou troco' : null]);
    DB::table('cash_registers')->where('id', $caixa->id)->update($quando);

    $marca = DB::table('brands')->insertGetId(['business_id' => $empresa, 'name' => 'Marca Teste', 'created_by' => $t->pessoa->id] + $quando);
    $p = EstoqueFixture::singleProduct($empresa);
    DB::table('products')->where('id', $p->productId)->update(['name' => 'Peça Teste', 'brand_id' => $marca]);
    $venda = function (float $total, int $qtd) use ($t, $empresa, $loja, $p): int {
        $id = (int) DB::table('transactions')->insertGetId(['business_id' => $empresa, 'location_id' => $loja, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
            'transaction_date' => '2026-12-30 15:00:00', 'final_total' => $total, 'total_before_tax' => $total, 'invoice_no' => 'FCH-'.uniqid(), 'created_by' => $t->pessoa->id,
            'is_direct_sale' => 0, 'essentials_duration' => 0, 'created_at' => '2026-12-30 15:00:00', 'updated_at' => '2026-12-30 15:00:00']);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'], 'quantity' => $qtd,
            'quantity_returned' => 0, 'unit_price' => $total / $qtd, 'unit_price_inc_tax' => $total / $qtd, 'unit_price_before_discount' => $total / $qtd, 'item_tax' => 0,
            'children_type' => '', 'created_at' => '2026-12-30 15:00:00', 'updated_at' => '2026-12-30 15:00:00']);

        return $id;
    };
    $v1 = $venda(95, 2); // 55 em dinheiro e 40 no cartão
    $v2 = $venda(200, 5); // 30 em dinheiro; 170 a prazo
    $m = fn (string $tipo, string $forma, float $valor, ?int $de = null) => DB::table('cash_register_transactions')->insert(['cash_register_id' => $caixa->id,
        'amount' => $valor, 'pay_method' => $forma, 'type' => in_array($tipo, ['refund', 'expense'], true) ? 'debit' : 'credit', 'transaction_type' => $tipo, 'transaction_id' => $de] + $quando);
    $m('initial', 'cash', 100);
    $m('sell', 'cash', 60, $v1);
    $m('sell', 'cash', -5, $v1);
    $m('sell', 'card', 40, $v1);
    $m('sell', 'cash', 30, $v2);
    $m('sell', 'cash', 50); // vale-presente: entra na gaveta e não é venda
    $m('refund', 'cash', 10, $v1);
    $m('expense', 'cash', 20, $v2);

    return $caixa->fresh();
}

function fchProps($t, string $url): array
{
    return $t->flushHeaders()->get($url)->assertOk()->viewData('page')['props'];
}

it('UC-FCH-01 · o endereço abre a página inteira, com valores e datas em português, e a janela da clássica segue igual', function () {
    $caixa = fchTurno($this, status: 'close');
    foreach (["/cash-register/{$caixa->id}" => 'Relatorios/FechamentoCaixa/Index'] as $url => $page) {
        $this->flushHeaders()->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component($page, false)
            ->where('caixa.aberto_em', '30/12/2026 14:05')->where('caixa.fechado_em', '30/12/2026 22:10')->where('caixa.aberto', false)
            ->where('caixa.observacao', 'Faltou troco')->where('caixa.cedulas', [['valor' => 50, 'quantidade' => 4, 'total' => 200]])->where('fechar_url', null)->where('contagem', null));
        $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($url)->assertOk()->assertViewIs('cash_register.register_details');
    }
    // O caixa aberto da pessoa, pelo "Imprimir Z" e pelo botão de fechar.
    $aberto = fchTurno($this);
    $props = fchProps($this, '/cash-register/register-details');
    expect($props['caixa']['id'])->toBe($aberto->id)->and($props['caixa']['aberto'])->toBeTrue()->and($props['caixa']['conferencia']['informado'])->toBeNull()
        ->and($props['fechar_url'])->toBe("/cash-register/close-register/{$aberto->id}");
});

it('UC-FCH-02 · valor: os números são os da janela da clássica e os da conta à mão', function () {
    $caixa = fchTurno($this, status: 'close');
    $url = "/cash-register/{$caixa->id}";
    $nova = fchProps($this, $url)['caixa'];
    $r = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($url)->assertOk();
    [$d, $v] = [$r->viewData('register_details'), $r->viewData('details')];

    $n = fn ($x) => round((float) $x, 2);
    $formas = collect($nova['formas'])->keyBy('chave');
    // Dentro da forma, o vale fica em linha própria: somados, dão o número da clássica.
    expect($n($formas['cash']['vendas'] + 50))->toBe($n($d->total_cash))->toBe(135.0)
        ->and($n($formas['card']['vendas']))->toBe($n($d->total_card))->toBe(40.0)
        ->and($n($formas['cash']['despesas']))->toBe($n($d->total_cash_expense))->toBe(20.0)
        ->and($n($formas['cash']['devolucoes']))->toBe($n($d->total_cash_refund))->toBe(10.0);
    expect(collect($nova['totais'])->map($n)->all())->toBe([
        'troco_inicial' => $n($d->cash_in_hand), 'vendas' => $n($d->total_sale), 'sem_venda' => $n($d->total_sem_venda), 'do_financeiro' => 0.0, 'devolucoes' => $n($d->total_refund),
        'despesas' => $n($d->total_expense), 'movimentos' => $n($d->total_movimento_caixa), 'vendido' => $n($v['transaction_details']->total_sales),
        // A clássica soma o devolvido (10) no a prazo.
        'a_prazo' => $n($v['transaction_details']->total_sales - $d->total_sale - $d->total_refund), 'dinheiro_vendas' => $n($d->total_cash),
        'dinheiro_devolucoes' => $n($d->total_cash_refund), 'dinheiro_despesas' => $n($d->total_cash_expense),
    ]);
    // À mão: recebido 55 + 40 + 30 = 125 (115 sem o devolvido) de 295 vendidos, 170 a prazo; esperado 100 + 135 − 10 − 20 = 205; informou 200.
    expect([$n($nova['totais']['vendas']), $n($nova['totais']['vendido']), $n($nova['totais']['a_prazo'])])->toBe([115.0, 295.0, 170.0])
        ->and([$n($nova['conferencia']['esperado']), $n($nova['conferencia']['informado']), $n($nova['conferencia']['diferenca'])])->toBe([205.0, 200.0, -5.0])
        // Segundo caminho: a soma das formas, menos a devolução, é o recebido das vendas.
        ->and($n($nova['soma_das_formas']['vendas'] - $nova['soma_das_formas']['devolucoes']))->toBe(115.0);
    expect(array_map(fn (array $p) => [$p['quantidade'], $n($p['total'])], $nova['produtos']))
        ->toEqual($v['product_details']->map(fn ($p) => [(float) $p->total_quantity, $n($p->total_amount)])->all())
        ->and(array_sum(array_column($nova['produtos'], 'total')))->toEqual(295)
        ->and(array_map(fn (array $m) => [$m['nome'], $n($m['total'])], $nova['marcas']))->toEqual($v['product_details_by_brand']->map(fn ($m) => [$m->brand_name, $n($m->total_amount)])->all())
        ->and($n($nova['rodape']['total']))->toBe(295.0);
});

it('UC-FCH-03 · o esperado é o mesmo do campo que a clássica preenche para gravar', function () {
    $caixa = fchTurno($this);
    $url = "/cash-register/close-register/{$caixa->id}";
    $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($url)->assertOk()->assertViewIs('cash_register.close_register_modal')->assertSee('value="205,00"', false);
    $props = fchProps($this, $url);
    expect((float) $props['caixa']['conferencia']['esperado'])->toBe(205.0)->and($props['contagem'])->toMatchArray(['user_id' => $this->pessoa->id, 'cash_register_id' => $caixa->id, 'formas' => []]);
});

it('UC-FCH-04 · contar por cédula fecha o caixa uma vez só e volta mostrando o fechamento', function () {
    $caixa = fchTurno($this);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['cash_denominations' => '0.5, 50,abc,100,50'])]);
    CenarioDeLojas::entrar($this, $this->pessoa);
    $tela = "/cash-register/close-register/{$caixa->id}";
    expect(fchProps($this, $tela)['contagem']['cedulas'])->toBe(['100', '50', '0.5']);

    $corpo = ['user_id' => $this->pessoa->id, 'cash_register_id' => $caixa->id, 'closing_amount' => '205,50', 'total_card_slips' => 1, 'total_cheques' => 0,
        'closing_note' => 'Sobrou moeda', 'denominations' => ['100' => 2, '0.5' => 11]];
    $this->flushHeaders()->from($tela)->post('/cash-register/close-register', $corpo)->assertRedirect($tela)->assertSessionHas('status.success', 1);
    $this->flushHeaders()->get($tela)->assertRedirect("/cash-register/{$caixa->id}");
    $c = fchProps($this, "/cash-register/{$caixa->id}")['caixa'];
    expect([$c['aberto'], (float) $c['conferencia']['informado'], (float) $c['conferencia']['diferenca'], $c['observacao']])->toBe([false, 205.5, 0.5, 'Sobrou moeda'])
        ->and(array_column($c['cedulas'], 'total', 'quantidade'))->toEqual([2 => 200, 11 => 5.5]);

    // A aba de ontem: o caixa contado já fechou e há outro aberto. Reenviar não toca em nenhum dos dois.
    $novo = CashRegister::create(['business_id' => $this->biz, 'location_id' => $this->loja, 'user_id' => $this->pessoa->id, 'status' => 'open']);
    $antes = $caixa->fresh()->getAttributes();
    $this->flushHeaders()->from($tela)->post('/cash-register/close-register', ['closing_amount' => '1,00'] + $corpo)->assertSessionHas('status.success', 0);
    expect($novo->fresh()->status)->toBe('open')->and($caixa->fresh()->getAttributes())->toBe($antes);
    // Sem o número do caixa (a janela da clássica), continua fechando o que a pessoa tem aberto.
    $this->flushHeaders()->from($tela)->post('/cash-register/close-register', ['closing_amount' => '1,00', 'user_id' => $this->pessoa->id, 'total_card_slips' => 0, 'total_cheques' => 0]);
    expect($novo->fresh()->status)->toBe('close');
});

it('UC-FCH-05 · mesma permissão da clássica, e caixa de outra empresa não abre', function () {
    $caixa = fchTurno($this);
    $vizinha = fchTurno($this, (int) $this->seededSupportClientTenant()->id, EstoqueFixture::locationId((int) $this->seededSupportClientTenant()->id));
    foreach (["/cash-register/{$vizinha->id}", "/cash-register/close-register/{$vizinha->id}", '/cash-register/99999999'] as $url) {
        $this->flushHeaders()->get($url)->assertNotFound();
    }
    $soVe = $this->usuarioComPermissoes(['view_cash_register', 'access_all_locations'], $this->empresa);
    CenarioDeLojas::entrar($this, $soVe);
    expect(fchProps($this, "/cash-register/{$caixa->id}")['fechar_url'])->toBeNull();
    $this->flushHeaders()->get("/cash-register/close-register/{$caixa->id}")->assertForbidden();
    CenarioDeLojas::entrar($this, $this->usuarioComPermissoes(['register_report.view', 'access_all_locations'], $this->empresa));
    $this->flushHeaders()->get("/cash-register/{$caixa->id}")->assertForbidden();
    $this->flushHeaders()->get('/cash-register/register-details')->assertForbidden();
});

it('UC-FCH-05 · com o limite por loja ligado, o caixa de outra loja não abre nem fecha', function () {
    $outra = fchTurno($this, null, EstoqueFixture::locationId($this->biz, '-FCH-B-'.uniqid()));
    $minha = fchTurno($this);
    $daLoja = CenarioDeLojas::daLoja($this->usuarioComPermissoes(['view_cash_register', 'close_cash_register'], $this->empresa), [$this->loja]);
    app(\App\Services\Acesso\RegrasDaEmpresa::class)->salvar($this->biz, ['conferir_loja' => true]);
    CenarioDeLojas::entrar($this, $daLoja);
    expect(fchProps($this, "/cash-register/{$minha->id}")['caixa']['id'])->toBe($minha->id);
    foreach (["/cash-register/{$outra->id}", "/cash-register/close-register/{$outra->id}"] as $url) {
        expect($this->flushHeaders()->get($url)->status())->toBeIn([403, 404], $url);
    }
    $this->flushHeaders()->post('/cash-register/close-register', ['cash_register_id' => $outra->id, 'user_id' => $this->pessoa->id, 'closing_amount' => '1,00']);
    expect($outra->fresh()->status)->toBe('open');
});

it('UC-FCH-10 · o histórico guarda quem fechou o caixa, também quando é o de outra pessoa', function () {
    $caixa = fchTurno($this);
    $gerente = $this->usuarioComPermissoes(['view_cash_register', 'close_cash_register', 'access_all_locations'], $this->empresa);
    CenarioDeLojas::entrar($this, $gerente);
    $this->flushHeaders()->post('/cash-register/close-register', ['cash_register_id' => $caixa->id, 'user_id' => $this->pessoa->id, 'closing_amount' => '205,00',
        'total_card_slips' => 0, 'total_cheques' => 0])->assertSessionHas('status.success', 1);

    $marca = DB::table('activity_log')->where('subject_type', CashRegister::class)->where('subject_id', $caixa->id)->where('description', 'updated')->latest('id')->first();
    expect($marca)->not->toBeNull()->and((int) $marca->causer_id)->toBe((int) $gerente->id)
        ->and(json_decode((string) $marca->properties, true)['attributes']['status'])->toBe('close')->and($caixa->fresh()->status)->toBe('close');
});

it('UC-FCH-11 · quem só fecha o próprio caixa continua fechando o dele; o de outra pessoa é de quem vê os caixas', function () {
    $caixa = fchTurno($this);
    $so = $this->usuarioComPermissoes(['close_cash_register', 'access_all_locations'], $this->empresa);
    CenarioDeLojas::entrar($this, $so);
    $corpo = ['closing_amount' => '205,00', 'total_card_slips' => 0, 'total_cheques' => 0];
    $this->flushHeaders()->post('/cash-register/close-register', $corpo + ['cash_register_id' => $caixa->id, 'user_id' => $this->pessoa->id])->assertForbidden();
    expect($caixa->fresh()->status)->toBe('open');

    $dele = CashRegister::create(['business_id' => $this->biz, 'location_id' => $this->loja, 'user_id' => $so->id, 'status' => 'open']);
    $this->flushHeaders()->post('/cash-register/close-register', $corpo + ['user_id' => $so->id])->assertSessionHas('status.success', 1);
    expect($dele->fresh()->status)->toBe('close');
});

it('UC-FCH-06 · sem caixa aberto, a página diz isso em vez de dar erro', function () {
    foreach (['/cash-register/register-details', '/cash-register/close-register'] as $url) {
        expect(fchProps($this, $url))->toMatchArray(['caixa' => null, 'contagem' => null, 'fechar_url' => null]);
    }
    // Caixa aberto e ainda sem nenhum movimento: tudo zero, sem erro.
    $vazio = CashRegister::create(['business_id' => $this->biz, 'location_id' => $this->loja, 'user_id' => $this->pessoa->id, 'status' => 'open']);
    $c = fchProps($this, "/cash-register/{$vazio->id}")['caixa'];
    expect([(float) $c['conferencia']['esperado'], (float) $c['totais']['vendido'], $c['produtos']])->toBe([0.0, 0.0, []]);
});

it('UC-FCH-07 · o esperado e as formas são os da tela Caixa do dia', function () {
    $this->pessoa = $this->usuarioComPermissoes(['view_cash_register', 'close_cash_register', 'direct_sell.view', 'access_all_locations'], $this->empresa);
    CenarioDeLojas::entrar($this, $this->pessoa);
    $caixa = fchTurno($this);
    // Uma conta recebida em dinheiro no Financeiro, e parte dela desfeita: fora das vendas e fora do vale (UC-SCAIXA-26).
    $linha = fn (array $d) => DB::table('cash_register_transactions')->insertGetId($d + ['cash_register_id' => $caixa->id, 'pay_method' => 'cash', 'created_at' => now(), 'updated_at' => now()]);
    $recebida = $linha(['amount' => 80, 'type' => 'credit', 'transaction_type' => 'sell', 'fin_baixa_id' => 900001]);
    $linha(['amount' => 30, 'type' => 'debit', 'transaction_type' => 'refund', 'desfaz_linha_id' => $recebida]);
    $dia = $this->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Data' => 'turno', 'X-Inertia-Partial-Component' => 'Sells/Caixa/Index',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->get('/vendas/caixa')->assertOk()->json('props.turno');
    $c = fchProps($this, "/cash-register/{$caixa->id}")['caixa'];
    expect((float) $c['conferencia']['esperado'])->toBe((float) $dia['esperadoDinheiro'])->and((float) $c['totais']['vendas'])->toBe((float) $dia['totalVendas'])
        ->and([(float) $c['totais']['sem_venda'], (float) $c['totais']['do_financeiro']])->toBe([(float) $dia['semVenda'], (float) $dia['doFinanceiro']])->toBe([50.0, 50.0])
        ->and(collect($c['formas'])->map(fn (array $f) => [$f['chave'], (float) $f['vendas'], (float) $f['despesas'], (float) $f['devolucoes']])->values()->all())
        ->toBe(collect($dia['porForma'])->map(fn (array $f) => [$f['key'], (float) $f['vendas'], (float) $f['despesas'], (float) $f['devolucoes']])->values()->all());
});
