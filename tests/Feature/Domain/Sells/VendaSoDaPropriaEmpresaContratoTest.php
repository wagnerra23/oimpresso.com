<?php

// @covers-us US-SELL-080

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * UC-SPRE-07 (resources/js/Pages/Sells/Create.casos.md) — gravar venda só com cadastro da própria
 * empresa. Middleware `VendaSoDaPropriaEmpresa` em POST /pos e PUT /pos/{id}.
 *
 * Medido em 2026-12-21 no E2E: logada na 99, uma venda com o cliente e o produto da 98 era gravada.
 *
 * Tenants 98 (dono) × 99 (intrusa), ADR 0358. Nunca biz=4.
 * Não roda local (proibicoes.md). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function vpeEntrar(object $t, int $bizId): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'VPE', 'username' => 'vpe_'.uniqid(), 'password' => bcrypt('ci'),
        'business_id' => $bizId, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach (['sell.create', 'sell.update', 'direct_sell.access', 'direct_sell.update', 'access_all_locations', 'sell.payments'] as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $business = \App\Business::findOrFail($bizId);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    $t->actingAs($user);
    session([
        'user.business_id' => $bizId, 'user.id' => $user->id, 'business' => $business,
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);

    return $user;
}

function vpeContato(int $bizId): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $bizId, 'type' => 'customer', 'name' => 'VPE '.uniqid(), 'contact_id' => 'VPE-'.uniqid(),
        'balance' => '0.0000', 'is_default' => 0, 'created_by' => EstoqueFixture::userId($bizId),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Cadastro completo de uma empresa: cliente, local, produto com estoque 20. */
function vpeCadastro(int $bizId): array
{
    $produto = EstoqueFixture::singleProduct($bizId);
    $local = EstoqueFixture::locationId($bizId);
    EstoqueFixture::setStock($produto, 0, $local, 20.0);

    return [
        'biz' => $bizId, 'local' => $local, 'cliente' => vpeContato($bizId), 'obj' => $produto,
        'produto' => $produto->productId, 'variacao' => (int) $produto->variations[0]['variation_id'],
    ];
}

function vpePedido(array $c, array $extra = []): array
{
    return array_replace_recursive([
        'location_id' => $c['local'], 'contact_id' => $c['cliente'], 'transaction_date' => now()->format('d/m/Y H:i'),
        'status' => 'draft', 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days',
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null, 'tax_rate_id' => null, 'vehicle_id' => null,
        'products' => [[
            'product_id' => $c['produto'], 'variation_id' => $c['variacao'], 'name' => 'x', 'quantity' => 1,
            'unit_price' => 80, 'unit_price_inc_tax' => 80, 'item_tax' => 0, 'tax_id' => null,
            'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'enable_stock' => 1, 'product_type' => 'single',
        ]],
        'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'sale_note' => '', 'additional_notes' => '', 'staff_note' => '', 'is_recurring' => 0, 'shipping_charges' => 0,
        'is_direct_sale' => 1, 'is_save_and_print' => 0, 'final_total' => 80,
    ], $extra);
}

/** Vendas de todas as empresas e o saldo do produto da 98: o que uma recusa não pode mudar. */
function vpeRetrato(array $alheio): array
{
    return [
        DB::table('transactions')->whereIn('business_id', [98, 99])->count(),
        EstoqueFixture::currentStock($alheio['obj'], 0, $alheio['local']),
    ];
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    expect($this->outroBizId)->not->toBe($this->bizId);
    $this->da98 = vpeCadastro($this->bizId);
    $this->da99 = vpeCadastro($this->outroBizId);
});

it('UC-SPRE-07 [T0] a 99 com um id da 98 é recusada (422), sem dizer de quem é, e nada muda', function (string $caso) {
    $alheio = $this->da98;
    $extra = match ($caso) {
        'cliente' => ['contact_id' => $alheio['cliente']],
        'local' => ['location_id' => $alheio['local']],
        'produto' => ['products' => [['product_id' => $alheio['produto']]]],
        'variação' => ['products' => [['variation_id' => $alheio['variacao']]]],
        'componente do kit' => ['products' => [['product_type' => 'combo', 'combo' => [['product_id' => $alheio['produto'], 'variation_id' => $alheio['variacao'], 'quantity' => 1]]]]],
        'modificador' => ['products' => [['modifier' => [$alheio['variacao']], 'modifier_set_id' => [$alheio['produto']], 'modifier_price' => [0]]]],
        'comissionado' => ['commission_agent' => EstoqueFixture::userId($this->bizId)],
        'tabela de preço' => ['price_group' => (int) DB::table('selling_price_groups')->insertGetId([
            'name' => 'VPE', 'business_id' => $this->bizId, 'created_at' => now(), 'updated_at' => now(),
        ])],
        'imposto' => ['tax_rate_id' => (int) DB::table('tax_rates')->insertGetId([
            'name' => 'VPE', 'amount' => 10, 'business_id' => $this->bizId, 'created_by' => EstoqueFixture::userId($this->bizId), 'created_at' => now(), 'updated_at' => now(),
        ])],
    };
    vpeEntrar($this, $this->outroBizId);
    $antes = vpeRetrato($alheio);

    $r = $this->postJson('/pos', vpePedido($this->da99, $extra));

    $r->assertStatus(422);
    expect((string) $r->json('msg'))->not->toContain('empresa')
        ->and(vpeRetrato($alheio))->toBe($antes);
})->with(['cliente', 'local', 'produto', 'variação', 'componente do kit', 'modificador', 'comissionado', 'tabela de preço', 'imposto']);

it('UC-SPRE-07 [T0] na tela a recusa volta com o motivo; sem empresa na sessão também recusa', function () {
    vpeEntrar($this, $this->outroBizId);
    $antes = vpeRetrato($this->da98);
    $pedido = vpePedido($this->da99, ['contact_id' => $this->da98['cliente']]);

    $this->withHeaders(['X-Inertia' => 'true'])->from('/sells/create')->post('/pos', $pedido)
        ->assertRedirect('/sells/create')->assertSessionHasErrors('venda');
    expect(vpeRetrato($this->da98))->toBe($antes);

    // Direto no middleware: o grupo web remontaria a sessão antes dele.
    $semEmpresa = \Illuminate\Http\Request::create('/pos', 'POST', $pedido, [], [], ['HTTP_ACCEPT' => 'application/json']);
    $semEmpresa->setLaravelSession(new \Illuminate\Session\Store('vpe', new \Illuminate\Session\ArraySessionHandler(1)));
    $resposta = (new \App\Http\Middleware\VendaSoDaPropriaEmpresa)->handle($semEmpresa, fn () => throw new RuntimeException('passou sem empresa'));
    expect($resposta->getStatusCode())->toBe(422);
});

it('UC-SPRE-07 a 98 grava com os próprios ids: rascunho, orçamento e venda a prazo', function (string $status) {
    vpeEntrar($this, $this->bizId);
    // A venda final confere o lastro de compra; o rascunho e o orçamento não.
    if ($status === 'final') {
        DB::table('business')->where('id', $this->bizId)->update(['pos_settings' => json_encode(['allow_overselling' => 1])]);
    }

    $this->post('/pos', vpePedido($this->da98, ['status' => $status]))->assertSessionHasNoErrors();

    $venda = DB::table('transactions')->where('contact_id', $this->da98['cliente'])->first();
    expect($venda)->not->toBeNull()
        ->and((int) $venda->business_id)->toBe($this->bizId)
        ->and((float) $venda->final_total)->toBe(80.0);
})->with(['draft', 'quotation', 'final']);

it('UC-SPRE-07 editar venda antiga de cliente e produto apagados não é recusado', function () {
    vpeEntrar($this, $this->bizId);
    $this->post('/pos', vpePedido($this->da98))->assertSessionHasNoErrors();
    $venda = DB::table('transactions')->where('contact_id', $this->da98['cliente'])->first();
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->value('id');
    DB::table('contacts')->where('id', $this->da98['cliente'])->update(['deleted_at' => now()]);
    DB::table('variations')->where('id', $this->da98['variacao'])->update(['deleted_at' => now()]);

    // A barreira deixa passar (o que a venda faz depois é do controller).
    $pedido = vpePedido($this->da98, ['tax_rate_id' => 999999999, 'products' => [['transaction_sell_lines_id' => $linha]]]);
    $request = \Illuminate\Http\Request::create("/pos/{$venda->id}", 'PUT', $pedido);
    $request->setLaravelSession(app('session')->driver());
    $passou = (new \App\Http\Middleware\VendaSoDaPropriaEmpresa)->handle($request, fn () => response('seguiu'));
    expect($passou->getContent())->toBe('seguiu');
});

it('UC-SPRE-07 [T0] editar venda da própria empresa trocando o cliente por um da 98 é recusado', function () {
    vpeEntrar($this, $this->outroBizId);
    $this->post('/pos', vpePedido($this->da99))->assertSessionHasNoErrors();
    $venda = DB::table('transactions')->where('contact_id', $this->da99['cliente'])->first();

    $this->putJson("/pos/{$venda->id}", vpePedido($this->da99, ['contact_id' => $this->da98['cliente']]))->assertStatus(422);
    expect((int) DB::table('transactions')->where('id', $venda->id)->value('contact_id'))->toBe($this->da99['cliente']);
});
