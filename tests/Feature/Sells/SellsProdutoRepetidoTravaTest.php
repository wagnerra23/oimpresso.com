<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * A venda com o mesmo produto em duas medidas (decisão [W] 2026-12-15, "1A").
 *
 * Em gráfica é comum vender a mesma lona em dois tamanhos na mesma venda. A Venda V3 abre uma linha
 * para cada medida (`linhaParaSomar`, config-business-dominio.ts) e posta em `/pos`. Até a decisão,
 * a trava única `uk_tsl_dup_prevent` (venda + produto + variação) recusava a venda inteira, com
 * mensagem genérica. A migration 2026_12_18_110000 trocou essa trava por `uk_tsl_legacy_item`, que
 * barra só o mesmo item do Delphi importado duas vezes na mesma venda.
 *
 * O controle (dois produtos diferentes, mesmas medidas e mesmos números) prova que o payload é bom:
 * o que muda entre os dois primeiros testes é só o produto ser o mesmo.
 *
 * Proposta e decisão: memory/decisions/proposals/2026-12-14-mesmo-produto-repetido-na-venda-decisao-w.md.
 *
 * Conta à mão: 2 peças de 1,20 × 0,80 = 1,92 m² · 1 peça de 3,00 × 1,00 = 3,00 m² · 4,92 m² × 10 = 49,20.
 * Estoque 10: no controle sobram 8,08 e 7,00; com o mesmo produto sobra 10 − 4,92 = 5,08.
 *
 * Tenant 98 (ADR 0358). Nunca biz=4. MySQL-only: lane `Pest (Sells · MySQL)`.
 */
uses(DatabaseTransactions::class);

/** Produto com 10 em estoque e lastro de compra (sem lastro o store recusa por outro motivo). */
function vprProduto(object $test): object
{
    $produto = EstoqueFixture::singleProduct($test->bizId);
    EstoqueFixture::setStock($produto, 0, $test->locationId, 10);
    $ontem = now()->subDay();
    $compraId = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'type' => 'purchase', 'status' => 'received',
        'location_id' => $test->locationId, 'payment_status' => 'paid',
        'transaction_date' => $ontem, 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $test->user->id, 'essentials_duration' => 0,
        'created_at' => $ontem, 'updated_at' => $ontem,
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compraId, 'product_id' => $produto->productId,
        'variation_id' => $produto->variations[0]['variation_id'], 'quantity' => 10,
        'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0,
        'created_at' => $ontem, 'updated_at' => $ontem,
    ]);

    return $produto;
}

/** O payload da V3 (a mesma fixture do UC-V380), com uma medida por linha. */
function vprPayload(object $test, object $linha1, object $linha2, string $status): array
{
    $p = json_decode(file_get_contents(base_path('tests/fixtures/sells-v3/venda-simples.json')), true)['payload'];
    foreach ([[$linha1, 1.92], [$linha2, 3]] as $i => [$produto, $area]) {
        $p['products'][$i] = array_merge($p['products'][$i], [
            'product_id' => $produto->productId,
            'variation_id' => (int) $produto->variations[0]['variation_id'],
            'quantity' => $area, 'unit_price' => 10, 'unit_price_inc_tax' => 10,
            'discount' => 0, 'line_discount_amount' => 0,
        ]);
    }
    $p['payment'][0]['amount'] = $status === 'final' ? 49.2 : 0;

    return array_merge($p, [
        'location_id' => $test->locationId, 'contact_id' => $test->contactId,
        'transaction_date' => now()->format('d/m/Y H:i'), 'status' => $status,
        'discount_amount' => 0, 'shipping_charges' => 0, 'final_total' => 49.2,
        'producao_linhas' => [
            ['pecas' => 2, 'altura' => 1.2, 'largura' => 0.8, 'area' => 1.92],
            ['pecas' => 1, 'altura' => 3, 'largura' => 1, 'area' => 3],
        ],
    ]);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }

    $this->bizId = EstoqueFixture::businessId();
    expect($this->bizId)->toBe(98);
    $this->locationId = EstoqueFixture::locationId($this->bizId);
    $this->contactId = (int) DB::table('contacts')->where('business_id', $this->bizId)->orderBy('id')->value('id');
    $this->user = User::where('business_id', $this->bizId)->orderBy('id')->firstOrFail();

    $this->actingAs($this->user);
    $business = \App\Business::findOrFail($this->bizId);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    $moeda = DB::table('currencies')->where('id', $business->currency_id)->first();
    session([
        'user.business_id' => $this->bizId, 'user.id' => $this->user->id, 'business' => $business,
        'currency' => [
            'id' => (int) ($moeda->id ?? 1), 'code' => (string) ($moeda->code ?? 'BRL'),
            'symbol' => (string) ($moeda->symbol ?? ''),
            'thousand_separator' => (string) ($moeda->thousand_separator ?? '.'),
            'decimal_separator' => (string) ($moeda->decimal_separator ?? ','),
        ],
    ]);

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('sell.create', 'web');
    $this->user->givePermissionTo('sell.create');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    // O store engole a exceção e mostra uma mensagem genérica; o motivo real só aparece no log.
    $this->logs = new ArrayObject();
    Event::listen(MessageLogged::class, fn (MessageLogged $m) => $this->logs->append($m->level.': '.$m->message));
});

it('controle · dois produtos diferentes com medidas diferentes: a venda grava as duas linhas e as medidas', function (string $status) {
    $a = vprProduto($this);
    $b = vprProduto($this);

    $this->post('/pos', vprPayload($this, $a, $b, $status));

    $vendaId = DB::table('transaction_sell_lines')->where('product_id', $a->productId)->value('transaction_id');
    \PHPUnit\Framework\Assert::assertNotNull($vendaId, 'a venda de controle não gravou: '.implode(' | ', (array) $this->logs));
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $vendaId)->count())->toBe(2);
    expect((float) DB::table('transactions')->where('id', $vendaId)->value('final_total'))->toBe(49.2);
    expect(DB::table('sell_line_producao')->where('business_id', $this->bizId)->where('transaction_id', $vendaId)
        ->orderBy('transaction_sell_line_id')->pluck('area')->map(fn ($v) => (float) $v)->all())->toBe([1.92, 3.0]);
    if ($status === 'final') {
        expect(round((float) EstoqueFixture::currentStock($a, 0, $this->locationId), 4))->toBe(8.08);
        expect(round((float) EstoqueFixture::currentStock($b, 0, $this->locationId), 4))->toBe(7.0);
    }
})->with(['venda' => 'final', 'orçamento' => 'quotation']);

it('o MESMO produto em duas medidas: a venda grava as duas linhas, as medidas e baixa a soma', function (string $status) {
    $lona = vprProduto($this);

    $this->post('/pos', vprPayload($this, $lona, $lona, $status));

    $vendaId = DB::table('transaction_sell_lines')->where('product_id', $lona->productId)->value('transaction_id');
    \PHPUnit\Framework\Assert::assertNotNull($vendaId, 'a venda com o produto repetido não gravou: '.implode(' | ', (array) $this->logs));
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $vendaId)->where('product_id', $lona->productId)
        ->orderBy('id')->pluck('quantity')->map(fn ($v) => (float) $v)->all())->toBe([1.92, 3.0]);
    expect((float) DB::table('transactions')->where('id', $vendaId)->value('final_total'))->toBe(49.2);
    expect(DB::table('sell_line_producao')->where('business_id', $this->bizId)->where('transaction_id', $vendaId)
        ->orderBy('transaction_sell_line_id')->pluck('area')->map(fn ($v) => (float) $v)->all())->toBe([1.92, 3.0]);
    if ($status === 'final') {
        expect(round((float) EstoqueFixture::currentStock($lona, 0, $this->locationId), 4))->toBe(5.08);
    } else {
        expect((float) EstoqueFixture::currentStock($lona, 0, $this->locationId))->toBe(10.0);
    }
})->with(['venda' => 'final', 'orçamento' => 'quotation']);

it('a trava nova barra o mesmo item do Delphi gravado duas vezes na mesma venda, e só ele', function () {
    $lona = vprProduto($this);
    $ids = EstoqueFixture::saleWithLine($lona, 0, $this->locationId, 1);
    $linha = fn (?string $legado) => [
        'transaction_id' => $ids['transaction_id'], 'product_id' => $lona->productId,
        'variation_id' => $lona->variations[0]['variation_id'], 'quantity' => 1, 'quantity_returned' => 0,
        'unit_price' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0, 'legacy_codigo' => $legado,
        'created_at' => now(), 'updated_at' => now(),
    ];

    // Linhas sem código de origem (criadas no oimpresso) repetem à vontade.
    DB::table('transaction_sell_lines')->insert($linha(null));
    // Itens diferentes do Delphi, mesmo produto: gravam.
    DB::table('transaction_sell_lines')->insert($linha('VP-1'));
    DB::table('transaction_sell_lines')->insert($linha('VP-2'));
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $ids['transaction_id'])->count())->toBe(4);

    // O mesmo item do Delphi de novo: recusado pela trava nova.
    expect(fn () => DB::table('transaction_sell_lines')->insert($linha('VP-1')))
        ->toThrow(\Illuminate\Database\QueryException::class, 'uk_tsl_legacy_item');
});
