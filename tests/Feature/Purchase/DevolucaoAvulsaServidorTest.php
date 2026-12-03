<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * Onda 0 do roteiro "Devolução V3.2 em produção" (2026-12-02) · devolução de compra AVULSA
 * (`POST /purchase-return/save`, `CombinedPurchaseReturnController@save`).
 *
 * Tier 0 (ADR 0093): local, fornecedor, imposto e produto que chegam no formulário têm que ser
 * da empresa da sessão. Antes, um id de outra empresa passava e `decreaseProductQuantity`
 * baixava o estoque dela.
 *
 * VALOR (regra mestre): imposto e total são recalculados no servidor, com a mesma conta do JS
 * da tela (`purchase_return.js::update_table_total`): soma das linhas × alíquota ÷ 100. O
 * `final_total` e o `tax_amount` do request são ignorados. Cada número por DOIS caminhos.
 *
 * Tenant do usuário = 98 (ADR 0358); outro negócio = 99. NUNCA biz=4. Prefixo `dav` nas funções.
 *
 * @covers-uc UC-DEVC-07
 *
 * @see app/Http/Controllers/CombinedPurchaseReturnController.php::save
 * @see app/Services/Purchase/DevolucaoCompraServidor.php
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('transactions') || ! Schema::hasTable('purchase_lines') || ! Schema::hasTable('variation_location_details')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->local = EstoqueFixture::locationId($this->business->id, '-DAV');
    $this->user = $this->usuarioComPermissoes(['purchase.update', 'purchase.view', 'access_all_locations'], $this->business);
    $this->actingAs($this->user);
    session([
        'user.id' => $this->user->id, 'user.business_id' => $this->business->id,
        'business' => [
            'id' => $this->business->id, 'quantity_precision' => 2, 'date_format' => 'd/m/Y', 'time_format' => 24,
            'ref_no_prefixes' => ['purchase_return' => 'DAV'],
        ],
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);

    $this->produto = EstoqueFixture::singleProduct($this->business->id);
    EstoqueFixture::setStock($this->produto, 0, $this->local, 50);
    $this->fornecedor = davFornecedor($this->business->id, $this->user->id);
});

function davFornecedor(int $businessId, int $userId): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $businessId, 'type' => 'supplier', 'name' => 'Fornecedor DAV', 'mobile' => '',
        'contact_id' => 'DAV-'.uniqid(), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function davPayload(int $localId, int $fornecedorId, $produto, string $qtd = '2', ?int $impostoId = null): array
{
    return [
        'location_id' => $localId,
        'contact_id' => $fornecedorId,
        'transaction_date' => now()->format('d/m/Y H:i'),
        // O formulário manda total e imposto; o servidor ignora os dois.
        'final_total' => '999', 'tax_amount' => '99', 'tax_id' => $impostoId,
        'products' => [[
            'product_id' => $produto->productId,
            'variation_id' => $produto->variations[0]['variation_id'],
            'quantity' => $qtd, 'unit_price' => '10',
        ]],
    ];
}

function davDevolucoes(int $businessId)
{
    return DB::table('transactions')->where('business_id', $businessId)->where('type', 'purchase_return')->get();
}

test('UC-DEVC-07 [V0] a devolução avulsa grava total e imposto calculados no servidor — por dois caminhos', function () {
    $imposto = DB::table('tax_rates')->insertGetId([
        'business_id' => $this->business->id, 'name' => 'Imposto 10 DAV', 'amount' => 10,
        'is_tax_group' => 0, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->post('/purchase-return/save', davPayload($this->local, $this->fornecedor, $this->produto, '2', $imposto))
        ->assertRedirect('purchase-return');

    // Caminho 1: à mão. 2 × 10,00 = 20,00; 10% = 2,00; total 22,00; saldo 50 − 2 = 48.
    expect(round(2 * 10.0, 2))->toBe(20.0)
        ->and(round(20.0 * 10 / 100, 2))->toBe(2.0);

    // Caminho 2: o banco.
    $dev = davDevolucoes($this->business->id);
    expect($dev)->toHaveCount(1);
    expect(round((float) $dev[0]->total_before_tax, 2))->toBe(20.0);
    expect(round((float) $dev[0]->tax_amount, 2))->toBe(2.0);
    expect(round((float) $dev[0]->final_total, 2))->toBe(22.0);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->local))->toBe(48.0);
});

test('UC-DEVC-07 [T0] local de outra empresa é recusado e nada é gravado', function () {
    $outro = $this->seededSupportClientTenant();
    $localAlheio = EstoqueFixture::locationId($outro->id, '-DAV');

    $r = $this->post('/purchase-return/save', davPayload($localAlheio, $this->fornecedor, $this->produto));

    $r->assertRedirect('purchase-return');
    expect(session('status.success'))->toBe(0);
    expect(davDevolucoes($this->business->id))->toHaveCount(0);
    expect(davDevolucoes($outro->id))->toHaveCount(0);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->local))->toBe(50.0);
});

test('UC-DEVC-07 [T0] produto de outra empresa é recusado e o estoque dela não muda', function () {
    $outro = $this->seededSupportClientTenant();
    $localAlheio = EstoqueFixture::locationId($outro->id, '-DAV');
    $produtoAlheio = EstoqueFixture::singleProduct($outro->id);
    EstoqueFixture::setStock($produtoAlheio, 0, $localAlheio, 30);
    // O produto alheio também ganha saldo no local DESTA empresa: é ali que a baixa cairia.
    EstoqueFixture::setStock($produtoAlheio, 0, $this->local, 30);

    $r = $this->post('/purchase-return/save', davPayload($this->local, $this->fornecedor, $produtoAlheio));

    $r->assertRedirect('purchase-return');
    expect(session('status.success'))->toBe(0);
    expect(davDevolucoes($this->business->id))->toHaveCount(0);
    expect(EstoqueFixture::currentStock($produtoAlheio, 0, $localAlheio))->toBe(30.0);
    expect(EstoqueFixture::currentStock($produtoAlheio, 0, $this->local))->toBe(30.0);
});

test('UC-DEVC-07 [T0] fornecedor e imposto de outra empresa são recusados', function () {
    $outro = $this->seededSupportClientTenant();
    $fornecedorAlheio = davFornecedor($outro->id, $this->user->id);
    $impostoAlheio = DB::table('tax_rates')->insertGetId([
        'business_id' => $outro->id, 'name' => 'Imposto alheio DAV', 'amount' => 5,
        'is_tax_group' => 0, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->post('/purchase-return/save', davPayload($this->local, $fornecedorAlheio, $this->produto));
    expect(session('status.success'))->toBe(0);

    $this->post('/purchase-return/save', davPayload($this->local, $this->fornecedor, $this->produto, '2', $impostoAlheio));
    expect(session('status.success'))->toBe(0);

    expect(davDevolucoes($this->business->id))->toHaveCount(0);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->local))->toBe(50.0);
});

test('UC-DEVC-07 [E0] quantidade zero ou negativa é recusada (devolução negativa inflaria o estoque)', function () {
    $this->post('/purchase-return/save', davPayload($this->local, $this->fornecedor, $this->produto, '-5'));
    expect(session('status.success'))->toBe(0);

    $this->post('/purchase-return/save', davPayload($this->local, $this->fornecedor, $this->produto, '0'));
    expect(session('status.success'))->toBe(0);

    expect(davDevolucoes($this->business->id))->toHaveCount(0);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->local))->toBe(50.0);
});
