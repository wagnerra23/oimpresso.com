<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\EstoqueFixture;

/**
 * Contrato (ADR 0093): as telas do núcleo só respondem com registro da empresa da sessão.
 * Cada caso negado tem o par permitido, para o 404 não passar por outro motivo.
 */
uses(DatabaseTransactions::class);

const ESCOPO_CASA = 98;
const ESCOPO_OUTRA = 2;

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do banco MySQL da lane.');
    }

    $user = User::where('business_id', ESCOPO_CASA)->firstOrFail();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['product.view', 'sell.payments', 'purchase.update'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $user->givePermissionTo(['product.view', 'sell.payments', 'purchase.update']);
    $this->actingAs($user);
    session([
        'user.business_id' => ESCOPO_CASA, 'user.id' => $user->id,
        'business.id' => ESCOPO_CASA, 'business.date_format' => 'd/m/Y', 'business.time_format' => 24, 'business.enabled_modules' => [],
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
});

/** Uma venda de 3 paga, com saldo gravado de 50. */
function escopoCenario(int $biz): array
{
    $produto = EstoqueFixture::singleProduct($biz);
    $local = EstoqueFixture::locationId($biz);
    EstoqueFixture::setStock($produto, 0, $local, 50.0);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $local, 3.0);
    DB::table('transactions')->where('id', $venda['transaction_id'])->update([
        'invoice_no' => "NUMERO-DA-{$biz}",
        'contact_id' => DB::table('contacts')->where('business_id', $biz)->value('id'),
    ]);
    DB::table('transaction_payments')->insert([
        'business_id' => $biz, 'transaction_id' => $venda['transaction_id'], 'amount' => 60, 'method' => 'cash',
        'paid_on' => now(), 'created_by' => 1, 'payment_ref_no' => "REF-DA-{$biz}", 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$produto, $local, $venda['transaction_id']];
}

$xhr = ['X-Requested-With' => 'XMLHttpRequest'];

it('histórico de estoque respeita a empresa da sessão', function () use ($xhr) {
    [$alheio, $localAlheio] = escopoCenario(ESCOPO_OUTRA);

    $r = $this->withHeaders($xhr)->get("/products/stock-history/{$alheio->variationId()}?location_id={$localAlheio}");

    expect(EstoqueFixture::currentStock($alheio, 0, $localAlheio))->toBe(50.0);
    expect($r->getContent())->not->toContain('NUMERO-DA-2');
    $r->assertStatus(404);
});

it('histórico de estoque respeita o local da empresa', function () use ($xhr) {
    [$daCasa] = escopoCenario(ESCOPO_CASA);
    $localAlheio = EstoqueFixture::locationId(ESCOPO_OUTRA);

    $this->withHeaders($xhr)->get("/products/stock-history/{$daCasa->variationId()}?location_id={$localAlheio}")->assertStatus(404);
});

it('histórico de estoque da própria empresa continua abrindo', function () use ($xhr) {
    [$daCasa, $local] = escopoCenario(ESCOPO_CASA);

    $this->withHeaders($xhr)->get("/products/stock-history/{$daCasa->variationId()}?location_id={$local}")
        ->assertStatus(200)->assertSee('NUMERO-DA-98');
});

it('movimentos do histórico respeitam a empresa da sessão', function () {
    [$daCasa] = escopoCenario(ESCOPO_CASA);
    [$alheio, $localAlheio] = escopoCenario(ESCOPO_OUTRA);
    $manifest = public_path('build-inertia/manifest.json');

    $r = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Inertia-Partial-Component' => 'Produto/StockHistory',
        'X-Inertia-Partial-Data' => 'movements',
    ])->get("/products/stock-history/{$daCasa->productId}?variation_id={$alheio->variationId()}&location_id={$localAlheio}");

    $r->assertStatus(200);
    expect($r->json('props.movements'))->toBe([]);
});

it('pagamentos da venda respeitam a empresa da sessão', function () use ($xhr) {
    [, , $vendaAlheia] = escopoCenario(ESCOPO_OUTRA);

    $r = $this->withHeaders($xhr)->get("/payments/{$vendaAlheia}");

    expect($r->getContent())->not->toContain('NUMERO-DA-2')->not->toContain('REF-DA-2');
    $r->assertStatus(404);
});

it('pagamentos da venda da própria empresa continuam abrindo', function () use ($xhr) {
    [, , $venda] = escopoCenario(ESCOPO_CASA);

    $this->withHeaders($xhr)->get("/payments/{$venda}")->assertStatus(200)->assertSee('REF-DA-98');
});

it('edição da devolução de compra respeita a empresa da sessão', function () {
    $devolucao = function (int $biz): int {
        $p = EstoqueFixture::singleProduct($biz);
        $id = DB::table('transactions')->insertGetId([
            'business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'purchase_return', 'status' => 'final',
            'payment_status' => 'due', 'contact_id' => DB::table('contacts')->where('business_id', $biz)->value('id'), 'ref_no' => "DEV-{$biz}",
            'transaction_date' => now(), 'total_before_tax' => 20, 'final_total' => 20, 'created_by' => EstoqueFixture::userId($biz),
            'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('purchase_lines')->insert([
            'transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 0, 'quantity_returned' => 1,
            'purchase_price' => 20, 'purchase_price_inc_tax' => 20, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) $id;
    };

    $this->get('/purchase-return/edit/'.$devolucao(ESCOPO_CASA))->assertStatus(200)->assertSee('DEV-98');
    $this->get('/purchase-return/edit/'.$devolucao(ESCOPO_OUTRA))->assertStatus(404);
});

it('pausa e liberação do atendente respeitam a empresa da sessão', function () {
    $pausa = fn (int $id) => DB::table('users')->where('id', $id)->value('paused_at');
    $daCasa = EstoqueFixture::userId(ESCOPO_CASA);
    $alheio = EstoqueFixture::userId(ESCOPO_OUTRA);

    $this->get("/pause-resume-service-staff-timer/{$alheio}")->assertStatus(404);
    expect($pausa($alheio))->toBeNull();
    DB::table('users')->where('id', $alheio)->update(['paused_at' => now()]);
    $this->get("/mark-as-available/{$alheio}")->assertStatus(404);
    expect($pausa($alheio))->not->toBeNull();

    $this->get("/pause-resume-service-staff-timer/{$daCasa}")->assertStatus(200);
    expect($pausa($daCasa))->not->toBeNull();
    $this->get("/mark-as-available/{$daCasa}")->assertStatus(200);
    expect($pausa($daCasa))->toBeNull();
});

it('pagar a dívida do contato respeita a empresa da sessão', function () use ($xhr) {
    $contato = fn (int $biz) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => "CONTATO-DA-{$biz}", 'mobile' => '', 'contact_id' => "ESC-{$biz}",
        'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->withHeaders($xhr)->get('/payments/pay-contact-due/'.$contato(ESCOPO_CASA).'?type=sell')->assertStatus(200)->assertSee('CONTATO-DA-98');
    $this->withHeaders($xhr)->get('/payments/pay-contact-due/'.$contato(ESCOPO_OUTRA).'?type=sell')->assertStatus(404);
});
