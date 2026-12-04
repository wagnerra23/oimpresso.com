<?php

declare(strict_types=1);

use App\Events\StockAdjustmentCreatedOrModified;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\EstoqueFixture;

/**
 * Tier 0 (ADR 0093) — ajuste de estoque: excluir e "descartar vencidos" só na empresa da sessão.
 *
 * StockAdjustmentController@destroy e @removeExpiredStock procuravam o registro só pelo id. Um usuário
 * da empresa 98 com purchase.delete excluía o ajuste da 99 (devolvendo o estoque dela) e baixava o
 * estoque de uma compra da 99 criando ajuste. Tenants 98 × 99 (ADR 0358), nunca biz=4.
 * Cada caso tem âncora positiva: o mesmo pedido sobre registro da própria empresa NÃO dá 404,
 * para o 404 provar a trava e não uma rota ausente.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane Estoque · MySQL.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outro = (int) $this->seededSupportClientTenant()->id;
    $this->locBiz = EstoqueFixture::locationId($this->biz, '-T0EST');
    $this->locOutro = EstoqueFixture::locationId($this->outro, '-T0EST');
    Event::fake([StockAdjustmentCreatedOrModified::class]);
});

function t0EstLogin(object $test, int $bizId, array $permissoes): void
{
    // user_type/allow_login explícitos: sem eles o CheckUserLogin aborta 403 antes do controller.
    $user = User::factory()->create(['business_id' => $bizId, 'user_type' => 'user', 'allow_login' => 1]);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $test->actingAs($user);
    session([
        'user.business_id' => $bizId, 'user.id' => $user->id, 'business.id' => $bizId,
        'business.accounting_method' => 'fifo',
    ]);
}

/** Ajuste sem linhas (excluir não mexe em saldo). */
function t0EstAjuste(int $bizId, int $locationId): int
{
    return (int) DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'type' => 'stock_adjustment', 'status' => 'final', 'location_id' => $locationId,
        'ref_no' => 'T0EST-' . strtoupper(bin2hex(random_bytes(4))), 'payment_status' => 'paid',
        'transaction_date' => now(), 'final_total' => 0, 'adjustment_type' => 'normal',
        'created_by' => EstoqueFixture::userId($bizId), 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Compra recebida com 1 linha de 5 un. sem venda/ajuste; saldo do local = 5. Devolve [purchase_line_id, produto]. */
function t0EstCompra(int $bizId, int $locationId): array
{
    $p = EstoqueFixture::singleProduct($bizId);
    EstoqueFixture::setStock($p, 0, $locationId, 5.0);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'type' => 'purchase', 'status' => 'received', 'location_id' => $locationId,
        'ref_no' => 'T0EST-' . strtoupper(bin2hex(random_bytes(4))), 'payment_status' => 'paid',
        'transaction_date' => now()->subDays(40), 'final_total' => 50, 'total_before_tax' => 50,
        'created_by' => EstoqueFixture::userId($bizId), 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variationId(),
        'quantity' => 5, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0,
        'exp_date' => now()->subDay()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$linha, $p];
}

it('UC-T0-EST-01 [T0] excluir ajuste de estoque de outra empresa responde 404 e o ajuste fica intacto', function () {
    $meu = t0EstAjuste($this->biz, $this->locBiz);
    $alheio = t0EstAjuste($this->outro, $this->locOutro);
    t0EstLogin($this, $this->biz, ['purchase.delete', 'access_all_locations']);

    $r = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->deleteJson("/stock-adjustments/{$alheio}");

    $this->assertSame(404, $r->status(), 'Ajuste da empresa 99 tem de ser invisível para a 98 (ADR 0093) — status: ' . $r->status() . ' corpo: ' . $r->getContent());
    $this->assertTrue(DB::table('transactions')->where('id', $alheio)->exists(), 'O ajuste da empresa 99 foi apagado por um usuário da 98.');

    // Âncora positiva: o mesmo pedido sobre o ajuste da própria empresa chega ao controller e exclui.
    $r = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->deleteJson("/stock-adjustments/{$meu}");
    $this->assertSame(1, (int) $r->json('success'), 'O ajuste da própria empresa devia ser excluído — corpo: ' . $r->getContent());
    $this->assertFalse(DB::table('transactions')->where('id', $meu)->exists(), 'O ajuste da própria empresa continuou no banco.');
});

it('UC-T0-EST-02 [T0] descartar estoque vencido de compra de outra empresa responde 404 e não mexe no estoque dela', function () {
    [$linhaAlheia, $produtoAlheio] = t0EstCompra($this->outro, $this->locOutro);
    [$linhaMinha] = t0EstCompra($this->biz, $this->locBiz);
    t0EstLogin($this, $this->biz, ['purchase.delete', 'access_all_locations']);

    $r = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->getJson("/stock-adjustments/remove-expired-stock/{$linhaAlheia}");

    $this->assertSame(404, $r->status(), 'Linha de compra da empresa 99 tem de ser invisível para a 98 (ADR 0093) — status: ' . $r->status() . ' corpo: ' . $r->getContent());
    $this->assertSame(5.0, EstoqueFixture::currentStock($produtoAlheio, 0, $this->locOutro), 'O saldo da empresa 99 mudou por pedido de um usuário da 98.');
    $this->assertEquals(0, (float) DB::table('purchase_lines')->where('id', $linhaAlheia)->value('quantity_adjusted'), 'A linha de compra da empresa 99 ganhou quantidade ajustada.');
    $this->assertFalse(
        DB::table('stock_adjustment_lines')->where('removed_purchase_line', $linhaAlheia)->exists(),
        'Nasceu ajuste sobre a compra da empresa 99.'
    );

    // Âncora positiva: a linha da própria empresa passa da trava (não é 404).
    $r = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->getJson("/stock-adjustments/remove-expired-stock/{$linhaMinha}");
    $this->assertSame(200, $r->status(), 'A linha de compra da própria empresa devia chegar ao descarte — corpo: ' . $r->getContent());
    $this->assertNotNull($r->json('success'), 'Resposta sem a chave success: o pedido não chegou ao corpo do descarte.');
});

/** Transferência (saída) sem linhas, com a entrada do destino ligada a ela. */
function t0EstTransferencia(int $bizId, int $locationId): int
{
    $base = [
        'business_id' => $bizId, 'status' => 'final', 'location_id' => $locationId, 'payment_status' => 'paid',
        'transaction_date' => now(), 'final_total' => 0, 'created_by' => EstoqueFixture::userId($bizId),
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ];
    $saida = (int) DB::table('transactions')->insertGetId($base + [
        'type' => 'sell_transfer', 'ref_no' => 'T0EST-' . strtoupper(bin2hex(random_bytes(4))),
    ]);
    DB::table('transactions')->insert($base + [
        'type' => 'purchase_transfer', 'transfer_parent_id' => $saida,
        'ref_no' => 'T0EST-' . strtoupper(bin2hex(random_bytes(4))),
    ]);

    return $saida;
}

it('UC-T0-EST-05 [T0] excluir transferência de estoque de outra empresa responde 404 e a transferência fica intacta', function () {
    $minha = t0EstTransferencia($this->biz, $this->locBiz);
    $alheia = t0EstTransferencia($this->outro, $this->locOutro);
    t0EstLogin($this, $this->biz, ['purchase.delete', 'access_all_locations']);

    $r = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->deleteJson("/stock-transfers/{$alheia}");

    $this->assertSame(404, $r->status(), 'Transferência da empresa 99 tem de ser invisível para a 98 (ADR 0093) — status: ' . $r->status() . ' corpo: ' . $r->getContent());
    $this->assertTrue(DB::table('transactions')->where('id', $alheia)->exists(), 'A transferência da empresa 99 foi apagada por um usuário da 98.');

    // Âncora positiva: o mesmo pedido sobre a transferência da própria empresa passa da trava (não é 404).
    $r = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->deleteJson("/stock-transfers/{$minha}");
    $this->assertSame(200, $r->status(), 'A transferência da própria empresa devia chegar ao corpo do destroy — corpo: ' . $r->getContent());
    $this->assertNotNull($r->json('success'), 'Resposta sem a chave success: o pedido não chegou ao corpo do destroy.');
});
