<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * Baseline F2 (MWART, ADR 0104) de /purchase-return/add/{id} → POST /purchase-return:
 * a devolução de compra feita a partir de uma compra, como a Blade grava HOJE.
 *
 * Trava `PurchaseReturnController::store` antes de o formulário virar React, para a F3
 * provar que não mudou estoque nem valor. Sem mudança de código de produção.
 *
 * ESTOQUE E VALOR (regra mestre, proibicoes.md). Cada número é provado por DOIS caminhos:
 * a conta à mão sobre o fixture e o que ficou gravado no banco.
 *   Fixture: compra de 10 un a 12,50 (com imposto) no local, saldo inicial 50.
 *   1ª gravação, devolve 3 (o formulário manda 1,25 de imposto, mas a compra não tem imposto):
 *     linha quantity_returned 0 → 3 · saldo 50 → 47
 *     devolução total_before_tax 37,50 (3 × 12,50) · final_total 37,50 (o servidor ignora o 1,25)
 *   2ª gravação, devolve 5 sem imposto (a devolução da compra é UMA só; ela é reescrita):
 *     linha 3 → 5 · saldo 47 → 45 (baixa só a diferença) · final_total 62,50
 *
 * Onda 0 do roteiro "Devolução V3.2 em produção" (2026-12-02) consertou os dois achados que
 * este baseline preservava, e acrescentou duas travas que eram só do navegador:
 *   - o imposto é recalculado no servidor (alíquota do imposto da compra × soma devolvida); o
 *     `tax_amount` do request é ignorado;
 *   - `add/{id}` de compra de outro negócio devolve 404 (`findOrFail`), não erro 500;
 *   - cada linha vai até comprado − vendido − ajustado, conferido no servidor;
 *   - só compra recebida (`status = received`) pode ser devolvida.
 *
 * Tenant do usuário = 98 (ADR 0358); outro negócio = 99. NUNCA biz=4.
 * Prefixo `dcStore` nas funções (o escopo global do Pest é compartilhado).
 *
 * @covers-uc UC-DEVC-08
 *
 * @see app/Http/Controllers/PurchaseReturnController.php::add
 * @see app/Http/Controllers/PurchaseReturnController.php::store
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('transactions') || ! Schema::hasTable('purchase_lines') || ! Schema::hasTable('variation_location_details')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->local = EstoqueFixture::locationId($this->business->id, '-DCST');
    $this->user = $this->usuarioComPermissoes(['purchase.update', 'purchase.view', 'access_all_locations'], $this->business);
    $this->actingAs($this->user);
    session([
        'user.id' => $this->user->id, 'user.business_id' => $this->business->id,
        'business' => [
            'id' => $this->business->id, 'quantity_precision' => 2, 'date_format' => 'd/m/Y', 'time_format' => 24,
            'ref_no_prefixes' => ['purchase_return' => 'DCB'],
        ],
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);

    $this->produto = EstoqueFixture::singleProduct($this->business->id);
    EstoqueFixture::setStock($this->produto, 0, $this->local, 50);
    [$this->compra, $this->linha] = dcStoreCompra($this->business->id, $this->local, $this->user->id, $this->produto);
});

/** Compra recebida, com fornecedor, e 1 linha de 10 un a 12,50. @return array{0:int,1:int} */
function dcStoreCompra(int $businessId, int $localId, int $userId, $produto): array
{
    $fornecedor = DB::table('contacts')->insertGetId([
        'business_id' => $businessId, 'type' => 'supplier', 'name' => 'Fornecedor DCST', 'mobile' => '',
        'contact_id' => 'DCST-'.uniqid(), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $compra = DB::table('transactions')->insertGetId([
        'business_id' => $businessId, 'location_id' => $localId, 'created_by' => $userId, 'contact_id' => $fornecedor,
        'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due',
        'ref_no' => 'CP-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => 125,
        'final_total' => 125, 'tax_amount' => 0, 'discount_amount' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compra, 'product_id' => $produto->productId,
        'variation_id' => $produto->variations[0]['variation_id'], 'quantity' => 10,
        'pp_without_discount' => '12.5000', 'purchase_price' => '12.5000', 'purchase_price_inc_tax' => '12.5000',
        'item_tax' => 0, 'quantity_returned' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$compra, $linha];
}

function dcStoreDevolucao(int $compraId)
{
    return DB::table('transactions')->where('type', 'purchase_return')->where('return_parent_id', $compraId)->get();
}

test('baseline: o formulário add abre com a compra e as linhas do negócio', function () {
    $r = $this->get('/purchase-return/add/'.$this->compra);

    $r->assertOk();
    $r->assertViewIs('purchase_return.add');
    expect($r->viewData('purchase')->id)->toBe($this->compra);
    expect($r->viewData('purchase')->purchase_lines->pluck('id')->all())->toBe([$this->linha]);
});

test('baseline estoque+valor: devolver 3 baixa o saldo e grava a devolução — por dois caminhos', function () {
    // O formulário manda 1,25 de imposto, mas a compra não tem imposto: o servidor ignora o valor.
    $this->post('/purchase-return', ['transaction_id' => $this->compra, 'returns' => [$this->linha => '3'], 'tax_amount' => '1.25'])
        ->assertRedirect('purchase-return');

    // Caminho 1: à mão. 3 × 12,50 = 37,50; sem imposto na compra, total 37,50; saldo 50 − 3 = 47.
    expect(round(3 * 12.50, 2))->toBe(37.5);

    // Caminho 2: o banco.
    expect((float) DB::table('purchase_lines')->where('id', $this->linha)->value('quantity_returned'))->toBe(3.0);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->local))->toBe(47.0);
    $dev = dcStoreDevolucao($this->compra);
    expect($dev)->toHaveCount(1);
    expect(round((float) $dev[0]->total_before_tax, 2))->toBe(37.5);
    expect(round((float) $dev[0]->tax_amount, 2))->toBe(0.0);
    expect(round((float) $dev[0]->final_total, 2))->toBe(37.5);
    expect((int) $dev[0]->business_id)->toBe($this->business->id);
    expect((int) $dev[0]->location_id)->toBe($this->local);
    expect((string) $dev[0]->ref_no)->toStartWith('DCB');
});

test('baseline estoque+valor: gravar de novo reescreve a mesma devolução e baixa só a diferença', function () {
    $this->post('/purchase-return', ['transaction_id' => $this->compra, 'returns' => [$this->linha => '3'], 'tax_amount' => '1.25']);
    $this->post('/purchase-return', ['transaction_id' => $this->compra, 'returns' => [$this->linha => '5'], 'tax_amount' => '0']);

    // À mão: 5 × 12,50 = 62,50; saldo 47 − (5 − 3) = 45.
    expect(round(5 * 12.50, 2))->toBe(62.5);

    expect((float) DB::table('purchase_lines')->where('id', $this->linha)->value('quantity_returned'))->toBe(5.0);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->local))->toBe(45.0);
    $dev = dcStoreDevolucao($this->compra);
    expect($dev)->toHaveCount(1);
    expect(round((float) $dev[0]->final_total, 2))->toBe(62.5);
});

test('baseline Tier 0: gravar devolução de compra de outro negócio não escreve nada', function () {
    $outro = $this->seededSupportClientTenant();
    $outroLocal = EstoqueFixture::locationId($outro->id, '-DCST');
    $produtoAlheio = EstoqueFixture::singleProduct($outro->id);
    EstoqueFixture::setStock($produtoAlheio, 0, $outroLocal, 50);
    [$compraAlheia, $linhaAlheia] = dcStoreCompra($outro->id, $outroLocal, $this->user->id, $produtoAlheio);

    // Controle positivo: a do próprio negócio grava.
    $this->post('/purchase-return', ['transaction_id' => $this->compra, 'returns' => [$this->linha => '1'], 'tax_amount' => '0']);
    expect(dcStoreDevolucao($this->compra))->toHaveCount(1);

    // Prova pelas ESCRITAS da requisição, não pelo banco depois dela: o `findOrFail` lança antes
    // do `DB::beginTransaction()` e o `DB::rollBack()` do catch desfaz a transação do PRÓPRIO
    // teste (DatabaseTransactions) — o fixture inteiro some e qualquer leitura posterior volta
    // vazia, passando por vácuo. Em produção não há transação externa e esse rollBack é no-op.
    $escritas = [];
    DB::listen(function ($q) use (&$escritas) {
        if (preg_match('/^\s*(insert|update|delete)/i', $q->sql)) {
            $escritas[] = $q->sql;
        }
    });

    $r = $this->post('/purchase-return', ['transaction_id' => $compraAlheia, 'returns' => [$linhaAlheia => '4'], 'tax_amount' => '0']);

    $r->assertRedirect('purchase-return');
    expect(session('status.success'))->toBe(0);
    $tocadas = collect($escritas)->filter(fn ($sql) => preg_match('/`?(purchase_lines|variation_location_details|transactions|reference_counts)`?/i', $sql));
    expect($tocadas->all())->toBe([]);
});

test('baseline Tier 0: o formulário add de compra de outro negócio não mostra a compra', function () {
    $outro = $this->seededSupportClientTenant();
    $outroLocal = EstoqueFixture::locationId($outro->id, '-DCST');
    [$compraAlheia] = dcStoreCompra($outro->id, $outroLocal, $this->user->id, EstoqueFixture::singleProduct($outro->id));
    $refAlheia = DB::table('transactions')->where('id', $compraAlheia)->value('ref_no');

    $r = $this->get('/purchase-return/add/'.$compraAlheia);

    // Onda 0: `findOrFail` com `where business_id` → 404. A compra alheia nem é carregada.
    expect($r->status())->toBe(404);
    expect($refAlheia)->not->toBeEmpty();
});

test('UC-DEVC-08 [V0] o imposto sai da alíquota da compra, não do request — por dois caminhos', function () {
    $imposto = DB::table('tax_rates')->insertGetId([
        'business_id' => $this->business->id, 'name' => 'IPI 10 DCST', 'amount' => 10,
        'is_tax_group' => 0, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->compra)->update(['tax_id' => $imposto]);

    // O formulário manda 99,00 de imposto; o servidor usa 10% de 37,50.
    $this->post('/purchase-return', ['transaction_id' => $this->compra, 'returns' => [$this->linha => '3'], 'tax_amount' => '99'])
        ->assertRedirect('purchase-return');

    // Caminho 1: à mão. 3 × 12,50 = 37,50; 10% = 3,75; total 41,25.
    expect(round(37.5 * 10 / 100, 2))->toBe(3.75)
        ->and(round(37.5 + 3.75, 2))->toBe(41.25);

    // Caminho 2: o banco.
    $dev = dcStoreDevolucao($this->compra);
    expect(round((float) $dev[0]->tax_amount, 2))->toBe(3.75);
    expect(round((float) $dev[0]->final_total, 2))->toBe(41.25);
});

test('UC-DEVC-08 [E0] devolver mais do que a compra ainda tem em estoque é recusado e nada é gravado', function () {
    // A compra tem 10; 2 já foram vendidos → cabem 8.
    DB::table('purchase_lines')->where('id', $this->linha)->update(['quantity_sold' => 2]);

    $r = $this->post('/purchase-return', ['transaction_id' => $this->compra, 'returns' => [$this->linha => '9'], 'tax_amount' => '0']);

    $r->assertRedirect('purchase-return');
    expect(session('status.success'))->toBe(0);
    expect((float) DB::table('purchase_lines')->where('id', $this->linha)->value('quantity_returned'))->toBe(0.0);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->local))->toBe(50.0);
    expect(dcStoreDevolucao($this->compra))->toHaveCount(0);

    // Controle: 8 cabe.
    $this->post('/purchase-return', ['transaction_id' => $this->compra, 'returns' => [$this->linha => '8'], 'tax_amount' => '0']);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->local))->toBe(42.0);
});

test('UC-DEVC-08 [E0] compra ainda não recebida não pode ser devolvida', function () {
    DB::table('transactions')->where('id', $this->compra)->update(['status' => 'ordered']);

    $this->get('/purchase-return/add/'.$this->compra)->assertRedirect();
    $r = $this->post('/purchase-return', ['transaction_id' => $this->compra, 'returns' => [$this->linha => '3'], 'tax_amount' => '0']);

    $r->assertRedirect('purchase-return');
    expect(session('status.success'))->toBe(0);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->local))->toBe(50.0);
    expect(dcStoreDevolucao($this->compra))->toHaveCount(0);
});

test('baseline: sem purchase.update, add e store devolvem 403', function () {
    $semPermissao = $this->usuarioComPermissoes(['purchase.view'], $this->business);
    $this->actingAs($semPermissao);

    $this->get('/purchase-return/add/'.$this->compra)->assertForbidden();
    $this->post('/purchase-return', ['transaction_id' => $this->compra, 'returns' => [$this->linha => '2'], 'tax_amount' => '0'])
        ->assertForbidden();
    expect(dcStoreDevolucao($this->compra))->toHaveCount(0);
});
