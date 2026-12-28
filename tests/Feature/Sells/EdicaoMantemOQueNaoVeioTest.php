<?php

// Cobre UC-SEDIT-24, UC-SEDIT-25, UC-SEDIT-26, UC-SEDIT-42 e UC-VAPI-03 (resources/js/Pages/Sells/Edit.casos.md e Index.casos.md).

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\EstoqueFixture;
use Tests\Support\TokenPassport;

/**
 * Abrir e salvar a venda sem mexer não muda NENHUMA coluna da venda nem do item: a linha inteira do banco é comparada,
 * não uma lista de campos, para o próximo campo novo já nascer coberto. Empresa 98, vizinha 99 (ADR 0358).
 *
 * @covers-us US-ESTOQUE-016
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    Http::fake();
    Queue::fake();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    expect($this->biz)->toBe(98);
    $this->loc = EstoqueFixture::locationId($this->biz, '-EMV');
    $this->user = $this->usuarioComPermissoes(['sell.create', 'sell.update', 'sell.view', 'direct_sell.access', 'direct_sell.view',
        'direct_sell.update', 'access_all_locations'], $empresa);
    $this->contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente EMV',
        'mobile' => '48900000000', 'contact_id' => 'EMV-'.uniqid(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    emvSessao($this, $this->user);
});

function emvSessao(object $t, User $user): void
{
    $t->actingAs($user);
    $business = Business::findOrFail($t->biz);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    session(['user.business_id' => $t->biz, 'user.id' => $user->id, 'business' => $business,
        'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
}

/** Liga os módulos em que o servidor lê o campo direto do pedido (mesa, atendente, cozinha, tipo de serviço). */
function emvModulos(object $t, array $modulos): void
{
    DB::table('business')->where('id', $t->biz)->update(['enabled_modules' => json_encode($modulos)]);
    emvSessao($t, $t->user);
}

/** Venda de 3 × 20,00 mais o que a tela não mostra: 12,50 de despesa, 5,00 de embalagem e 0,01 de arredondamento. */
function emvVenda(object $t, array $colunas = [], array $doItem = []): array
{
    $p = EstoqueFixture::singleProduct($t->biz);
    EstoqueFixture::setStock($p, 0, $t->loc, 7);
    $base = ['business_id' => $t->biz, 'location_id' => $t->loc, 'created_by' => $t->user->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()];
    $compra = (int) DB::table('transactions')->insertGetId($base + ['type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid',
        'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0]);
    $lote = (int) DB::table('purchase_lines')->insertGetId(['transaction_id' => $compra, 'product_id' => $p->productId,
        'variation_id' => $p->variations[0]['variation_id'], 'quantity' => 10, 'quantity_sold' => 3, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $venda = (int) DB::table('transactions')->insertGetId(array_merge($base, [
        'contact_id' => $t->contato, 'type' => 'sell', 'status' => 'final', 'is_direct_sale' => 1, 'payment_status' => 'due',
        'invoice_no' => 'EMV-'.substr(uniqid(), -8), 'invoice_token' => 'emv'.uniqid(), 'transaction_date' => now()->startOfMinute(), 'discount_type' => 'fixed', 'discount_amount' => 0,
        'shipping_charges' => 0, 'total_before_tax' => 60, 'final_total' => 77.51,
        'additional_notes' => 'observação da nota', 'staff_note' => 'nota da equipe', 'custom_field_1' => 'campo um', 'custom_field_4' => 'campo quatro',
        'shipping_details' => 'moto', 'shipping_address' => 'Rua das Flores, 10', 'shipping_status' => 'packed',
        'delivered_to' => 'Portaria', 'delivery_person' => $t->user->id, 'shipping_custom_field_1' => 'placa', 'shipping_custom_field_5' => 'volume 2',
        'order_addresses' => json_encode(['shipping_address' => ['shipping_name' => 'EMV']]),
        'recur_interval' => 2, 'recur_interval_type' => 'months', 'recur_repetitions' => 6, 'subscription_repeat_on' => '15',
        'types_of_service_id' => 7, 'packing_charge' => 5, 'packing_charge_type' => 'fixed', 'service_custom_field_1' => 'serviço um',
        'service_custom_field_6' => 'serviço seis', 'round_off_amount' => 0.01, 'rp_redeemed' => 4, 'rp_redeemed_amount' => 0,
        'res_table_id' => 3, 'res_waiter_id' => $t->user->id, 'is_kitchen_order' => 1, 'prefer_payment_method' => 'pix_x', 'prefer_payment_account' => 9,
        'is_export' => 1, 'export_custom_fields_info' => json_encode(['export_custom_field_1' => 'fatura']), 'exchange_rate' => 1,
        'additional_expense_key_1' => 'Montagem', 'additional_expense_value_1' => 12.5, 'additional_expense_key_4' => 'Sem valor',
        'commission_agent' => $t->user->id, 'pay_term_number' => 30, 'pay_term_type' => 'days',
    ], $colunas));
    $item = (int) DB::table('transaction_sell_lines')->insertGetId(array_merge(['transaction_id' => $venda, 'product_id' => $p->productId,
        'variation_id' => $p->variations[0]['variation_id'], 'quantity' => 3, 'quantity_returned' => 0, 'unit_price_before_discount' => 20,
        'unit_price' => 20, 'unit_price_inc_tax' => 20, 'item_tax' => 0, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0,
        'sell_line_note' => 'gravar o nome', 'res_service_staff_id' => $t->user->id, 'secondary_unit_quantity' => 1.5,
        'created_at' => now(), 'updated_at' => now()], $doItem));
    DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $item, 'purchase_line_id' => $lote, 'quantity' => 3, 'qty_returned' => 0,
        'created_at' => now(), 'updated_at' => now()]);
    $garantia = (int) DB::table('warranties')->insertGetId(['name' => 'Garantia EMV', 'business_id' => $t->biz, 'duration' => 3, 'duration_type' => 'months',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('sell_line_warranties')->insert(['sell_line_id' => $item, 'warranty_id' => $garantia]);

    return ['id' => $venda, 'item' => $item, 'p' => $p];
}

/** A linha inteira da venda e do item, a garantia e o saldo. Só o carimbo de alteração fica de fora. */
function emvRetrato(object $t, array $v): array
{
    return [
        'venda' => collect((array) DB::table('transactions')->where('id', $v['id'])->first())->except('updated_at')->all(),
        'itens' => DB::table('transaction_sell_lines')->where('transaction_id', $v['id'])->orderBy('id')->get()->map(fn ($l) => collect((array) $l)->except('updated_at')->all())->all(),
        'garantia' => DB::table('sell_line_warranties')->where('sell_line_id', $v['item'])->pluck('warranty_id')->all(),
        'saldo' => EstoqueFixture::currentStock($v['p'], 0, $t->loc),
    ];
}

/** O que a tela Editar venda manda sem ninguém mexer (Sells/Edit.tsx e edicaoVenda.ts): só o que ela mostra. */
function emvDaTela(array $v, array $extra = [], array $noItem = []): array
{
    $t = DB::table('transactions')->where('id', $v['id'])->first();
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');

    return array_merge([
        'transaction_date' => (string) $t->transaction_date, 'contact_id' => $t->contact_id, 'location_id' => $t->location_id, 'status' => $t->status,
        'discount_type' => $t->discount_type, 'discount_amount' => $pt($t->discount_amount), 'tax_id' => null, 'tax_rate_id' => null,
        'shipping_details' => $t->shipping_details, 'shipping_address' => $t->shipping_address, 'shipping_charges' => $pt($t->shipping_charges),
        'shipping_status' => $t->shipping_status, 'additional_notes' => $t->additional_notes, 'invoice_scheme_id' => null,
        'pay_term_number' => $t->pay_term_number, 'pay_term_type' => $t->pay_term_type, 'customer_secondary_address' => '',
        'staff_note' => $t->staff_note, 'is_recurring' => (int) $t->is_recurring, 'commission_agent' => $t->commission_agent, 'calcular_total_no_servidor' => 1,
        'products' => [array_merge(['transaction_sell_lines_id' => $v['item'], 'product_id' => $v['p']->productId,
            'variation_id' => $v['p']->variations[0]['variation_id'], 'quantity' => $pt(3), 'unit_price' => $pt(20), 'unit_price_inc_tax' => $pt(20),
            'item_tax' => $pt(0), 'tax_id' => null, 'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed', 'imei_number' => ''], $noItem)],
    ], $extra);
}

function emvSalvou(): void
{
    expect((int) data_get(session('status'), 'success', 0))->toBe(1, 'não salvou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
}

it('UC-SEDIT-24 · salvar a venda sem mexer não muda nenhuma coluna da venda nem do item', function (array $modulos, array $venda, bool $porInertia) {
    emvModulos($this, $modulos);
    $v = emvVenda($this, $venda);
    $antes = emvRetrato($this, $v);
    expect($antes['venda']['delivered_to'])->toBe('Portaria')->and($antes['garantia'])->toHaveCount(1)->and($antes['saldo'])->toBe(7.0);

    $this->withHeaders($porInertia ? ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'] : [])
        ->put("/pos/{$v['id']}", emvDaTela($v))->assertSessionHasNoErrors();

    emvSalvou();
    expect(emvRetrato($this, $v))->toBe($antes);
})->with([
    'venda direta, módulos desligados' => [[], [], true],
    'mesa, atendente, cozinha e tipo de serviço ligados' => [['tables', 'service_staff', 'kitchen', 'types_of_service', 'modifiers'], [], true],
    'venda suspensa segue suspensa' => [[], ['is_suspend' => 1], true],
    'tela aberta antes do conserto (mesmo pedido, sem o cabeçalho)' => [[], [], false],
]);

it('UC-SEDIT-24 · o que veio vazio apaga, e o que veio preenchido grava: ausente não é vazio', function () {
    $v = emvVenda($this);

    $this->put("/pos/{$v['id']}", emvDaTela($v, ['delivered_to' => '', 'shipping_custom_field_1' => 'placa nova', 'staff_note' => ''],
        ['sell_line_note' => '', 'warranty_id' => '']))->assertSessionHasNoErrors();

    emvSalvou();
    $agora = emvRetrato($this, $v);
    expect([$agora['venda']['delivered_to'], $agora['venda']['shipping_custom_field_1'], $agora['venda']['staff_note'], $agora['venda']['delivery_person']])
        ->toBe([null, 'placa nova', null, $this->user->id]);
    expect($agora['itens'][0]['sell_line_note'])->toBe('')->and($agora['garantia'])->toBe([])
        ->and((float) $agora['itens'][0]['secondary_unit_quantity'])->toBe(1.5)->and((float) $agora['venda']['final_total'])->toBe(77.51);
});

it('UC-SEDIT-24 · mudar a quantidade soma só a diferença e a despesa extra continua no total', function () {
    $v = emvVenda($this);

    $this->put("/pos/{$v['id']}", emvDaTela($v, [], ['quantity' => '4,0000']))->assertSessionHasNoErrors();

    emvSalvou();
    $agora = emvRetrato($this, $v);
    // 77,51 + 1 × 20,00
    expect((float) $agora['venda']['final_total'])->toBe(97.51)->and((float) $agora['venda']['additional_expense_value_1'])->toBe(12.5)
        ->and($agora['saldo'])->toBe(6.0);
});

it('UC-SEDIT-24 · o formulário clássico segue igual: nele, caixa desmarcada não vem e quer dizer não', function () {
    $v = emvVenda($this);
    $pedido = array_merge(emvDaTela($v), ['final_total' => '60,00', 'sale_note' => 'do clássico']);
    unset($pedido['calcular_total_no_servidor']);

    $this->put("/pos/{$v['id']}", $pedido)->assertSessionHasNoErrors();

    emvSalvou();
    expect((int) DB::table('transactions')->where('id', $v['id'])->value('is_export'))->toBe(0);
});

it('UC-SEDIT-24 · venda de outra empresa não é salva por esta', function () {
    $outra = (int) $this->seededSupportClientTenant()->id;
    $v = emvVenda($this);
    DB::table('transactions')->where('id', $v['id'])->update(['business_id' => $outra]);
    $antes = emvRetrato($this, $v);

    $this->put("/pos/{$v['id']}", emvDaTela($v, ['staff_note' => 'invasão']));

    expect(emvRetrato($this, $v))->toBe($antes);
});

it('UC-SEDIT-25 · o orçamento salvo pela tela continua orçamento, e vira rascunho só quando a pessoa escolhe', function (string $sub, int $cotacao) {
    $v = emvVenda($this, ['status' => 'draft', 'sub_status' => $sub, 'is_quotation' => $cotacao, 'payment_status' => null]);
    $situacao = fn () => array_values((array) DB::table('transactions')->where('id', $v['id'])->first(['status', 'sub_status', 'is_quotation']));

    // A tela aberta antes do conserto devolve o `draft` que leu.
    $this->put("/pos/{$v['id']}", emvDaTela($v, ['status' => 'draft']))->assertSessionHasNoErrors();
    emvSalvou();
    expect($situacao())->toBe(['draft', $sub, $cotacao]);

    // A tela nova lê o nome certo e o devolve.
    $this->withHeaders(['X-Inertia' => 'true'])->put("/pos/{$v['id']}", emvDaTela($v, ['status' => $sub, 'status_lido' => $sub]))->assertSessionHasNoErrors();
    expect($situacao())->toBe(['draft', $sub, $cotacao]);

    // Escolheu "Rascunho" na tela nova.
    $this->put("/pos/{$v['id']}", emvDaTela($v, ['status' => 'draft', 'status_lido' => $sub]))->assertSessionHasNoErrors();
    expect($situacao())->toBe(['draft', null, 0]);
})->with(['orçamento' => ['quotation', 1], 'proforma' => ['proforma', 0]]);

it('UC-SEDIT-26 · a medida conta por empresa quem usa cada campo e quem foi editada, e não grava nada', function () {
    $v = emvVenda($this);
    $this->put("/pos/{$v['id']}", emvDaTela($v))->assertSessionHasNoErrors();
    $retrato = fn () => [DB::table('transactions')->count(), DB::table('activity_log')->count(), (string) DB::table('transactions')->max('updated_at')];
    $antes = $retrato();
    $mede = function (int $empresa): array {
        Artisan::call('sells:campos-da-edicao', ['--business' => [$empresa], '--json' => true]);

        return json_decode(Artisan::output(), true)['empresas'];
    };

    $r = collect($mede($this->biz))->firstWhere('empresa', $this->biz);
    expect($r['editadas_desde'])->toBeGreaterThanOrEqual(1)
        ->and($r['campos'])->toHaveKeys(['delivered_to', 'additional_expense_value_1', 'item_observacao', 'item_garantia'])
        ->and($r['campos'])->not->toHaveKey('exchange_rate');
    expect(json_encode($r))->not->toContain('Portaria')->and($retrato())->toBe($antes);
    expect(collect($mede(99))->pluck('empresa')->contains($this->biz))->toBeFalse();
    expect(Artisan::call('sells:campos-da-edicao', ['--desde' => 'ontem']))->toBe(2);
});

it('UC-VAPI-03 · pela API, alterar uma observação não apaga itens, campos nem muda o total', function (array $pedido) {
    $v = emvVenda($this, ['is_export' => 0, 'export_custom_fields_info' => null]);
    if (isset($pedido['products'])) {
        $pedido['products'][0]['sell_line_id'] = $v['item'];
    }
    $antes = emvRetrato($this, $v);
    $token = TokenPassport::emitir($this->user);
    session()->flush();

    TokenPassport::json($this, $token, 'PUT', "/connector/api/sell/{$v['id']}", ['staff_note' => 'pela API'] + $pedido)->assertOk()->assertJsonPath('id', $v['id']);

    $agora = emvRetrato($this, $v);
    expect($agora['venda']['staff_note'])->toBe('pela API');
    $antes['venda']['staff_note'] = 'pela API';
    expect($agora)->toBe($antes);
})->with(['sem falar dos itens' => [[]], 'com o item, sem mudar nada' => [['products' => [[]]]]]);

it('UC-VAPI-03 · pela API, item vendido em caixa não multiplica a quantidade que o pedido não trouxe', function () {
    $v = emvVenda($this);
    $caixa = (int) DB::table('units')->insertGetId(['business_id' => $this->biz, 'actual_name' => 'Trio EMV', 'short_name' => 'c3', 'allow_decimal' => 0,
        'base_unit_id' => $v['p']->unitId, 'base_unit_multiplier' => 3, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_sell_lines')->where('id', $v['item'])->update(['sub_unit_id' => $caixa]);
    $antes = emvRetrato($this, $v);
    $token = TokenPassport::emitir($this->user);
    session()->flush();

    TokenPassport::json($this, $token, 'PUT', "/connector/api/sell/{$v['id']}", ['products' => [['sell_line_id' => $v['item'], 'note' => 'duas cores']]])->assertOk();

    $agora = emvRetrato($this, $v);
    expect($agora['itens'][0]['sell_line_note'])->toBe('duas cores')->and((float) $agora['itens'][0]['quantity'])->toBe(3.0)
        ->and($agora['venda']['final_total'])->toBe($antes['venda']['final_total'])->and($agora['saldo'])->toBe($antes['saldo']);
});

it('UC-VAPI-04 · pela API, mudar a observação da despesa fixa não a faz parar de se repetir', function () {
    $user = $this->usuarioComPermissoes(['expense.edit', 'all_expense.access', 'access_all_locations']);
    $despesa = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->loc, 'type' => 'expense', 'status' => 'final',
        'payment_status' => 'due', 'transaction_date' => now()->startOfMinute(), 'total_before_tax' => 150, 'final_total' => 150, 'ref_no' => 'EMV-D',
        'is_recurring' => 1, 'recur_interval' => 1, 'recur_interval_type' => 'months', 'recur_repetitions' => 12, 'subscription_repeat_on' => '5',
        'created_by' => $user->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $linha = fn () => collect((array) DB::table('transactions')->where('id', $despesa)->first())->except(['updated_at', 'additional_notes'])->all();
    $antes = $linha();
    $token = TokenPassport::emitir($user);
    session()->flush();

    TokenPassport::json($this, $token, 'PUT', "/connector/api/expense/{$despesa}", ['additional_notes' => 'aluguel da loja'])->assertOk();
    expect($linha())->toBe($antes)->and(DB::table('transactions')->where('id', $despesa)->value('additional_notes'))->toBe('aluguel da loja');

    // Dizer que não se repete continua valendo.
    TokenPassport::json($this, $token, 'PUT', "/connector/api/expense/{$despesa}", ['is_recurring' => 0])->assertOk();
    expect((int) DB::table('transactions')->where('id', $despesa)->value('is_recurring'))->toBe(0);
});

it('UC-SEDIT-41 · abrir e salvar a venda não empurra a data: a tela nova e a antiga trazem a que foi gravada', function () {
    $v = emvVenda($this, ['transaction_date' => '2026-12-20 22:40:00']);
    $gravada = fn () => (string) DB::table('transactions')->where('id', $v['id'])->value('transaction_date');
    $m = public_path('build-inertia/manifest.json');
    $abrir = fn (): string => $this->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($m) ? md5_file($m) : '1',
        'X-Inertia-Partial-Component' => 'Sells/Edit', 'X-Inertia-Partial-Data' => 'form'])->get("/sells/{$v['id']}/edit")->assertOk()->json('props.form.transaction.transaction_date');
    // Três salvamentos com a data que a própria tela trouxe: antes somavam 9 horas, e a venda das 22h40 ia para o dia seguinte.
    foreach ([1, 2, 3] as $_) {
        expect($abrir())->toBe('20/12/2026 22:40');
        $this->flushHeaders()->put("/pos/{$v['id']}", emvDaTela($v, ['transaction_date' => $abrir()]))->assertSessionHasNoErrors();
        emvSalvou();
        expect($gravada())->toBe('2026-12-20 22:40:00');
    }
    $html = (string) $this->flushHeaders()->get("/sells/{$v['id']}/edit?classico=1")->assertOk()->getContent();
    expect(preg_match('/<input[^>]*name="transaction_date"[^>]*>/', $html, $campo))->toBe(1)->and($campo[0])->toContain('value="20/12/2026 22:40"');
});

it('UC-SEDIT-42 · salvar sem trocar a data mantém os segundos; trocar a data ou só metade do prazo grava o que veio', function () {
    $v = emvVenda($this, ['transaction_date' => '2026-12-20 09:41:27']);
    $gravada = fn (): array => array_values((array) DB::table('transactions')->where('id', $v['id'])->first(['transaction_date', 'pay_term_number', 'pay_term_type']));
    $salva = function (array $x, array $sem = []) use ($v): void {
        $this->put("/pos/{$v['id']}", array_diff_key(emvDaTela($v, $x), array_flip($sem)))->assertSessionHasNoErrors();
        emvSalvou();
    };

    $salva(['transaction_date' => '20/12/2026 09:41']); // é o que as telas mostram
    expect($gravada())->toBe(['2026-12-20 09:41:27', 30, 'days']);

    $salva(['transaction_date' => '20/12/2026 09:41', 'pay_term_number' => 15], ['pay_term_type']);
    expect($gravada())->toBe(['2026-12-20 09:41:27', 15, 'days']);

    $salva(['transaction_date' => '20/12/2026 09:42']);
    expect($gravada()[0])->toBe('2026-12-20 09:42:00');

    // A mesma regra serve à compra, ao pedido de compra, à transferência e ao pagamento.
    $util = app(App\Utils\Util::class);
    expect($util->comOsSegundos('2026-12-20 09:41:00', '2026-12-20 09:41:27'))->toBe('2026-12-20 09:41:27')
        ->and($util->comOsSegundos('2026-12-20 09:41:05', '2026-12-20 09:41:27'))->toBe('2026-12-20 09:41:05') // segundos escolhidos valem
        ->and($util->comOsSegundos('2026-12-21 09:41:00', '2026-12-20 09:41:27'))->toBe('2026-12-21 09:41:00')
        ->and($util->comOsSegundos('2026-12-20 09:41:00', null))->toBe('2026-12-20 09:41:00')
        ->and($util->comOsSegundos(null, '2026-12-20 09:41:27'))->toBeNull();
});

it('UC-SEDIT-40 · outra pessoa mudou a venda com a tela aberta: avisa, não grava, e grava quando a pessoa confirma', function () {
    $v = emvVenda($this);
    $m = public_path('build-inertia/manifest.json');
    $versao = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($m) ? md5_file($m) : '1'])->get("/sells/{$v['id']}/edit")->assertOk()->json('props.versao');
    expect($versao)->toBe(\App\Support\MesmaVersao::doLancamento((int) DB::table('transactions')->where('id', $v['id'])->value('business_id'), $v['id']))->not->toBe('');
    $this->flushHeaders();

    // Pagamento e etapa andam sozinhos: não são edição de ninguém.
    DB::table('transactions')->where('id', $v['id'])->update(['updated_at' => now()->addMinute(), 'delivered_to' => 'Vizinha']);
    $envia = fn (array $x) => $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])->put("/pos/{$v['id']}", emvDaTela($v, ['staff_note' => 'a minha', '_versao' => $versao] + $x));
    $envia([])->assertSessionHasErrors('_versao');
    expect(DB::table('transactions')->where('id', $v['id'])->value('staff_note'))->not->toBe('a minha');
    $envia(['_por_cima' => 1])->assertSessionHasNoErrors();
    emvSalvou();
    expect(DB::table('transactions')->where('id', $v['id'])->first(['staff_note', 'delivered_to']))->toEqual((object) ['staff_note' => 'a minha', 'delivered_to' => 'Vizinha']);

    // Item mudado também conta.
    $agora = \App\Support\MesmaVersao::doLancamento((int) DB::table('transactions')->where('id', $v['id'])->value('business_id'), $v['id']);
    DB::table('transaction_sell_lines')->where('id', $v['item'])->update(['quantity' => 9]);
    $envia(['_versao' => $agora])->assertSessionHasErrors('_versao');
    expect(\App\Support\MesmaVersao::doLancamento(999999, $v['id']))->toBe('');
});
