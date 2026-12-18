<?php

declare(strict_types=1);
// Cobre UC-PEDR-01, UC-PEDR-02, UC-PEDR-03, UC-PEDR-04, UC-PEDR-05 (Restaurante/Pedidos/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * /modules/orders só em Inertia desde 2026-12-17 (ADR 0503: a Blade saiu).
 * O markAsServed está travado em PedidosBaselineTest. Tenant de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    // As telas moram no Modules/Restaurante, atrás do pacote (ADR 0503).
    \Tests\Support\RestaurantePacote::ligar();

    if (! Schema::hasTable('res_tables') || ! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->local = EstoqueFixture::locationId($this->business->id, '-PED-'.uniqid());
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
});

function pedidosContratoEntrar($teste, \App\User $user): void
{
    $teste->actingAs($user);
    session(['user.business_id' => $teste->business->id, 'user.id' => $user->id, 'business.id' => $teste->business->id,
        // A Blade restaurant.* (layouts.restaurant:39) lê session('currency'); sem ela, 500.
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
}

/** Usuário cujo (único) papel é de atendente — `RestaurantUtil::is_service_staff` olha o primeiro papel. */
function pedidosContratoAtendente($teste): \App\User
{
    $user = $teste->usuarioComPermissoes(['access_all_locations'], $teste->business);
    DB::table('roles')->where('id', $user->roles->first()->id)->update(['is_service_staff' => 1]);

    return \App\User::findOrFail($user->id);
}

/** Venda final com o atendente no pedido e em cada linha; devolve o id da venda. */
function pedidosContratoPedido(int $businessId, int $local, int $atendente, array $situacoes): int
{
    $id = (int) DB::table('transactions')->insertGetId([
        'business_id' => $businessId, 'location_id' => $local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'res_waiter_id' => $atendente, 'transaction_date' => now(), 'final_total' => 10, 'total_before_tax' => 10,
        'created_by' => $atendente, 'essentials_duration' => 0, 'invoice_no' => 'PED-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach ($situacoes as $situacao) {
        // Um produto por linha: uk_tsl_dup_prevent proíbe venda+produto+variação repetidos.
        $produto = EstoqueFixture::singleProduct($businessId);
        DB::table('transaction_sell_lines')->insert([
            'transaction_id' => $id, 'product_id' => $produto->productId, 'variation_id' => $produto->variationId(),
            'quantity' => 1, 'unit_price' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0,
            'res_service_staff_id' => $atendente, 'res_line_order_status' => $situacao, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $id;
}

/** A visita Inertia inteira, com as props deferidas pedidas como o browser pede. */
function pedidosContratoVisita($teste, string $url, ?string $parcial = null): \Illuminate\Testing\TestResponse
{
    $teste->flushHeaders();
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $teste->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest'];
    if ($parcial) {
        $headers += ['X-Inertia-Partial-Component' => 'Restaurante/Pedidos/Index', 'X-Inertia-Partial-Data' => $parcial];
    }
    $r = $teste->withHeaders($headers)->get($url);
    $r->assertOk();

    return $r;
}

test('UC-PEDR-01 GET /modules/orders renderiza Inertia, sem flag', function () {
    pedidosContratoEntrar($this, pedidosContratoAtendente($this));

    expect(pedidosContratoVisita($this, '/modules/orders')->json('component'))->toBe('Restaurante/Pedidos/Index');
});

test('UC-PEDR-02 a Blade saiu: ?classico=1 também abre a tela React', function () {
    pedidosContratoEntrar($this, pedidosContratoAtendente($this));

    expect(pedidosContratoVisita($this, '/modules/orders?classico=1')->json('component'))->toBe('Restaurante/Pedidos/Index');
});

test('UC-PEDR-03 Tier 0 — o atendente vê só os pedidos e itens dele, do negócio da sessão', function () {
    $eu = pedidosContratoAtendente($this);
    $colega = pedidosContratoAtendente($this);
    $meu = pedidosContratoPedido($this->business->id, $this->local, $eu->id, [null, 'cooked']);
    $doColega = pedidosContratoPedido($this->business->id, $this->local, $colega->id, [null]);
    $outro = $this->seededSupportClientTenant();
    $alheio = pedidosContratoPedido($outro->id, EstoqueFixture::locationId($outro->id, '-PED-'.uniqid()), $eu->id, [null]);
    pedidosContratoEntrar($this, $eu);

    expect(pedidosContratoVisita($this, '/modules/orders')->json('props.e_atendente'))->toBeTrue();
    $r = pedidosContratoVisita($this, '/modules/orders', 'itens,pedidos');
    $pedidos = collect($r->json('props.pedidos'))->keyBy('id');
    $itens = collect($r->json('props.itens'));

    expect($pedidos->keys()->all())->toContain($meu)->not->toContain($doColega)->not->toContain($alheio);
    expect($pedidos[$meu]['situacao'])->toBe('partial_cooked');
    expect($itens->pluck('pedido_id')->unique()->values()->all())->toBe([$meu]);
    expect($itens->pluck('situacao')->sort()->values()->all())->toBe(['cooked', 'received']);
});

test('UC-PEDR-04 quem não é atendente escolhe o atendente; sem escolha, nenhum pedido', function () {
    $atendente = pedidosContratoAtendente($this);
    $pedido = pedidosContratoPedido($this->business->id, $this->local, $atendente->id, [null]);
    pedidosContratoEntrar($this, $this->usuarioComPermissoes(['access_all_locations'], $this->business));

    $sem = pedidosContratoVisita($this, '/modules/orders');
    expect($sem->json('props.e_atendente'))->toBeFalse();
    expect($sem->json('props.atendente_escolhido'))->toBeNull();
    expect(collect($sem->json('props.atendentes'))->pluck('id')->all())->toContain($atendente->id);
    expect(pedidosContratoVisita($this, '/modules/orders', 'pedidos')->json('props.pedidos'))->toBe([]);

    $com = pedidosContratoVisita($this, '/modules/orders?service_staff='.$atendente->id, 'pedidos');
    expect(collect($com->json('props.pedidos'))->pluck('id')->all())->toContain($pedido);
});

test('UC-PEDR-05 Tier 0 — imprimir item devolve o comprovante do meu item e recusa o de outro negócio', function () {
    $eu = pedidosContratoAtendente($this);
    $meu = pedidosContratoPedido($this->business->id, $this->local, $eu->id, [null]);
    $outro = $this->seededSupportClientTenant();
    $alheio = pedidosContratoPedido($outro->id, EstoqueFixture::locationId($outro->id, '-PED-'.uniqid()), $eu->id, [null]);
    $minhaLinha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $meu)->value('id');
    $linhaAlheia = (int) DB::table('transaction_sell_lines')->where('transaction_id', $alheio)->value('id');
    $nota = DB::table('transactions')->where('id', $meu)->value('invoice_no');
    pedidosContratoEntrar($this, $eu);

    $this->getJson('/modules/print-line-order?line_id='.$minhaLinha)
        ->assertOk()->assertJson(['success' => 1])
        ->assertJsonPath('html_content', fn ($html) => str_contains((string) $html, (string) $nota));
    $this->getJson('/modules/print-line-order?line_id='.$linhaAlheia)->assertOk()->assertJson(['success' => 0]);
});
