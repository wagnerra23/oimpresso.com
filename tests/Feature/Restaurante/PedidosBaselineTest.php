<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * Thread restaurante/playbook/05, F2 — o que Pedidos (/modules/orders) grava. Trava markAsServed (só o negócio da
 * sessão). A leitura da tela está em PedidosContratoTest desde que a Blade saiu (2026-12-17, ADR 0503). Tenant 98 × 99 (ADR 0358).
 *
 * markLineOrderAsServed NÃO é travado aqui de propósito: ele não filtra negócio (RUNBOOK-pedidos §10, Tier 0 aberto) e
 * baseline não congela furo de isolamento — o conserto vem em PR próprio, com teste que reprove hoje.
 *
 * @see memory/requisitos/Restaurante/RUNBOOK-pedidos.md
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
});

function pedidosBaselineEntrar($teste, \App\User $user): void
{
    $teste->actingAs($user);
    session(['user.business_id' => $teste->business->id, 'user.id' => $user->id, 'business.id' => $teste->business->id,
        // A Blade restaurant.* (layouts.restaurant:39) lê session('currency'); sem ela, 500.
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
}

/** Usuário cujo (único) papel é de atendente — `RestaurantUtil::is_service_staff` olha o primeiro papel. */
function pedidosBaselineAtendente($teste): \App\User
{
    $user = $teste->usuarioComPermissoes(['access_all_locations'], $teste->business);
    DB::table('roles')->where('id', $user->roles->first()->id)->update(['is_service_staff' => 1]);

    return \App\User::findOrFail($user->id);
}

/** Venda final com o atendente no pedido e em cada linha; devolve [id da venda, ids das linhas]. */
function pedidosBaselinePedido(int $businessId, int $local, int $atendente, array $situacoes): array
{
    $id = (int) DB::table('transactions')->insertGetId([
        'business_id' => $businessId, 'location_id' => $local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'res_waiter_id' => $atendente, 'transaction_date' => now(), 'final_total' => 10, 'total_before_tax' => 10,
        'created_by' => $atendente, 'essentials_duration' => 0, 'invoice_no' => 'PED-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $linhas = [];
    foreach ($situacoes as $situacao) {
        // Um produto por linha: uk_tsl_dup_prevent proíbe venda+produto+variação repetidos.
        $produto = EstoqueFixture::singleProduct($businessId);
        $linhas[] = (int) DB::table('transaction_sell_lines')->insertGetId([
            'transaction_id' => $id, 'product_id' => $produto->productId, 'variation_id' => $produto->variationId(),
            'quantity' => 1, 'unit_price' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0,
            'res_service_staff_id' => $atendente, 'res_line_order_status' => $situacao, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return [$id, $linhas];
}

// "O atendente vê só os dele" e "quem não é atendente escolhe" travavam a Blade. Ela saiu em 2026-12-17 (ADR 0503) e os
// mesmos casos estão em PedidosContratoTest (UC-PEDR-03 e UC-PEDR-04), lidos da tela React.

test('marcar o pedido como servido não toca pedido de outro negócio', function () {
    $eu = pedidosBaselineAtendente($this);
    [$meu] = pedidosBaselinePedido($this->business->id, $this->local, $eu->id, [null, 'cooked']);
    $outro = $this->seededSupportClientTenant();
    [$alheio] = pedidosBaselinePedido($outro->id, EstoqueFixture::locationId($outro->id, '-PED-'.uniqid()), $eu->id, [null]);
    pedidosBaselineEntrar($this, $eu);

    $this->getJson('/modules/orders/mark-as-served/'.$meu)->assertOk()->assertJson(['success' => 1]);
    $this->getJson('/modules/orders/mark-as-served/'.$alheio)->assertOk();

    expect(DB::table('transaction_sell_lines')->where('transaction_id', $meu)->pluck('res_line_order_status')->unique()->all())->toBe(['served']);
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $alheio)->value('res_line_order_status'))->toBeNull();
});
