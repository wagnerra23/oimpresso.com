<?php

// @covers-us US-ESTOQUE-004
// Cobre UC-EST-20 a UC-EST-28 (resources/js/Pages/Estoque/Movimentacao.casos.md) e UC-PFIX-04 a
// UC-PFIX-06 (memory/requisitos/Produto/_telas/ajuste-estoque-relatorio.casos.md).

declare(strict_types=1);

use App\Business;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\BackfillOcorrenciasLegado;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Domain\Fsm\SideEffects\ConsumirEstoque;
use App\Domain\Fsm\SideEffects\ReservarEstoque;
use App\Exceptions\SellReturnExceedsSold;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Sells\ReservaConsumidaDaVenda;
use App\Transaction;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;

/**
 * Casos de uso de estoque levantados pela revisão de qualidade de 2026-12-24, um por regra.
 *
 * Cada caso monta o saldo e os lotes à mão (INSERT direto, fora do código sob teste), executa a tela
 * ou o serviço de verdade e confere os dois lados: o saldo do local (variation_location_details) e o
 * lote de compra (purchase_lines). O número esperado está na conta escrita em cada caso.
 *
 * Tenants fictícios 98 e 99 (ADR 0358). Nunca 1 nem 4.
 */
uses(DatabaseTransactions::class);

/**
 * Usuário novo da empresa, com as permissões pedidas e a sessão pt-BR que o SetSessionData montaria.
 * Sem `$locais` ele vê todos os locais; com `$locais`, só os listados (`location.<id>` de cada um).
 *
 * @param  array<int, int>|null  $locais
 */
function qaestEntrar(object $test, array $permissoes, ?array $locais = null): User
{
    $user = User::factory()->create(['business_id' => $test->biz]);
    $deLocal = $locais === null ? ['access_all_locations'] : array_map(fn (int $local) => 'location.' . $local, $locais);
    foreach (array_merge($permissoes, $deLocal) as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $empresa = Business::findOrFail($test->biz);
    $empresa->date_format = 'd/m/Y';
    $empresa->time_format = 24;
    $empresa->accounting_method = 'fifo';

    $test->actingAs($user)->withSession([
        'user' => ['id' => $user->id, 'business_id' => $test->biz],
        'business' => $empresa,
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
        'financial_year' => ['start' => '2026-01-01', 'end' => '2026-12-31'],
    ]);

    return $user;
}

function qaestContato(int $biz): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente QA Estoque', 'contact_status' => 'active',
        'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Lote de compra; devolve o id da linha de compra. */
function qaestLote(EstoqueProduto $p, int $loc, float $qtd, int $diasAtras = 1, float $vendida = 0, string $tipo = 'purchase', string $status = 'received'): int
{
    $data = now()->subDays($diasAtras);
    $compra = DB::table('transactions')->insertGetId([
        'business_id' => $p->businessId, 'location_id' => $loc, 'type' => $tipo, 'status' => $status,
        'payment_status' => 'paid', 'transaction_date' => $data, 'total_before_tax' => $qtd * 10, 'final_total' => $qtd * 10,
        'created_by' => EstoqueFixture::userId($p->businessId), 'essentials_duration' => 0, 'created_at' => $data, 'updated_at' => $data,
    ]);

    return (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variationId(),
        'quantity' => $qtd, 'quantity_sold' => $vendida, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => $data, 'updated_at' => $data,
    ]);
}

function qaestCasar(int $sellLine, int $lote, float $qtd): void
{
    DB::table('transaction_sell_lines_purchase_lines')->insert([
        'sell_line_id' => $sellLine, 'purchase_line_id' => $lote, 'quantity' => $qtd, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function qaestDoLote(int $lote, string $coluna = 'quantity_sold'): float
{
    return (float) DB::table('purchase_lines')->where('id', $lote)->value($coluna);
}

/** @return array{transaction_id:int,sell_line_id:int} */
function qaestVenda(EstoqueProduto $p, int $loc, float $qtd, float $preco = 20, string $status = 'final', array $linha = []): array
{
    $v = EstoqueFixture::saleWithLine($p, 0, $loc, $qtd, $preco);
    DB::table('transactions')->where('id', $v['transaction_id'])->update([
        'status' => $status, 'payment_status' => 'due', 'is_direct_sale' => 1, 'contact_id' => qaestContato($p->businessId),
        'invoice_no' => 'QAEST-' . uniqid(), 'transaction_date' => now()->startOfMinute(),
        'discount_type' => 'fixed', 'discount_amount' => 0,
    ]);
    DB::table('transaction_sell_lines')->where('id', $v['sell_line_id'])->update(array_merge([
        'unit_price_before_discount' => $preco, 'line_discount_amount' => 0, 'line_discount_type' => 'fixed',
    ], $linha));

    return $v;
}

/** Edita a venda pela tela (PUT /pos/{id}), com a linha única em `$qtd` unidades da tela. */
function qaestEditar(object $test, array $v, EstoqueProduto $p, string $qtd, string $preco, string $status = 'final', array $linha = []): void
{
    $t = DB::table('transactions')->where('id', $v['transaction_id'])->first();
    $test->put('/pos/' . $v['transaction_id'], [
        'transaction_date' => $t->transaction_date, 'contact_id' => $t->contact_id, 'location_id' => $t->location_id,
        'status' => $status, 'discount_type' => 'fixed', 'discount_amount' => '0,0000', 'tax_rate_id' => null,
        'shipping_charges' => '0,0000', 'calcular_total_no_servidor' => 1,
        'products' => [array_merge([
            'transaction_sell_lines_id' => $v['sell_line_id'], 'product_id' => $p->productId, 'variation_id' => $p->variationId(),
            'quantity' => $qtd, 'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'item_tax' => '0,0000', 'tax_id' => null,
            'line_discount_amount' => '0,0000', 'line_discount_type' => 'fixed', 'imei_number' => '',
        ], $linha)],
    ]);
    expect(session('status')['success'] ?? null)->toBe(1, 'a edição foi recusada: ' . json_encode(session('status')));
}

/**
 * Kit de 100,00 vendido por inteiro: 1 kit = 2 A + 1 B. A comprou 6, B comprou 5; depois da venda
 * sobram A 4 e B 4.
 */
function qaestKitVendido(object $test, int $kits = 1): object
{
    $a = EstoqueFixture::singleProduct($test->biz);
    $b = EstoqueFixture::singleProduct($test->biz);
    $kit = EstoqueFixture::singleProduct($test->biz);
    DB::table('products')->where('id', $kit->productId)->update(['type' => 'combo']);
    $loteA = qaestLote($a, $test->loc, 6, 1, 2 * $kits);
    $loteB = qaestLote($b, $test->loc, 5, 1, $kits);
    EstoqueFixture::setStock($a, 0, $test->loc, 6 - 2 * $kits);
    EstoqueFixture::setStock($b, 0, $test->loc, 5 - $kits);

    $v = qaestVenda($kit, $test->loc, $kits, 100);
    $peca = fn (EstoqueProduto $p, float $qtd, float $preco) => (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $v['transaction_id'], 'product_id' => $p->productId, 'variation_id' => $p->variationId(),
        'quantity' => $qtd, 'quantity_returned' => 0, 'unit_price_before_discount' => $preco, 'unit_price' => $preco,
        'unit_price_inc_tax' => $preco, 'item_tax' => 0, 'parent_sell_line_id' => $v['sell_line_id'],
        'children_type' => 'combo', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $linhaA = $peca($a, 2 * $kits, 40);
    $linhaB = $peca($b, $kits, 20);
    qaestCasar($linhaA, $loteA, 2 * $kits);
    qaestCasar($linhaB, $loteB, $kits);
    request()->setLaravelSession(app('session')->driver());

    return (object) ['a' => $a, 'b' => $b, 'loteA' => $loteA, 'loteB' => $loteB, 'venda' => $v['transaction_id'],
        'linhaKit' => $v['sell_line_id'], 'linhaA' => $linhaA, 'linhaB' => $linhaB];
}

/** @param array<int, float|int> $linhas sell_line_id => quantidade */
function qaestDevolver(object $test, int $venda, array $linhas): mixed
{
    return app(TransactionUtil::class)->addSellReturn([
        'transaction_id' => $venda, 'transaction_date' => now()->format('Y-m-d H:i:s'), 'discount_type' => 'fixed',
        'discount_amount' => 0, 'tax_id' => null, 'tax_amount' => 0,
        'products' => array_map(fn ($q, $id) => ['sell_line_id' => $id, 'quantity' => $q, 'unit_price_inc_tax' => 0], $linhas, array_keys($linhas)),
    ], $test->biz, EstoqueFixture::userId($test->biz), false);
}

/** @return array{0:float,1:float,2:float,3:float} saldo de A, saldo de B, vendido do lote A, vendido do lote B */
function qaestPecas(object $test, object $k): array
{
    return [EstoqueFixture::currentStock($k->a, 0, $test->loc), EstoqueFixture::currentStock($k->b, 0, $test->loc),
        qaestDoLote($k->loteA), qaestDoLote($k->loteB)];
}

/** Rascunho de 5 com a saída já feita pela etapa do processo (reservar e consumir): 10 − 5 = 5. */
function qaestRascunhoConsumido(object $test): object
{
    $p = EstoqueFixture::singleProduct($test->biz);
    EstoqueFixture::setStock($p, 0, $test->loc, 10);
    $lote = qaestLote($p, $test->loc, 10);
    $v = qaestVenda($p, $test->loc, 5, 20, 'draft');
    $tx = Transaction::findOrFail($v['transaction_id']);
    (new ReservarEstoque())->execute($tx, []);
    (new ConsumirEstoque())->execute($tx, []);
    expect(EstoqueFixture::currentStock($p, 0, $test->loc))->toBe(5.0);

    return (object) ['p' => $p, 'lote' => $lote, 'v' => $v];
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio): roda na lane MySQL.');
    }
    Http::fake();
    $this->biz = (int) $this->seededTenant()->id;
    $this->outro = (int) $this->seededSupportClientTenant()->id;
    $this->loc = EstoqueFixture::locationId($this->biz, '-QAEST-' . uniqid());
});

// ── Venda cancelada ─────────────────────────────────────────────────────────────────────────

it('UC-EST-28 · excluir uma venda já cancelada não devolve o estoque de novo', function () {
    qaestEntrar($this, ['sell.delete', 'direct_sell.delete']);
    $p = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($p, 0, $this->loc, 7); // 10 comprados − 3 vendidos
    $lote = qaestLote($p, $this->loc, 10, 1, 3);
    $v = qaestVenda($p, $this->loc, 3);
    qaestCasar($v['sell_line_id'], $lote, 3);

    app(CancelamentoDaVenda::class)->aplicar($this->biz, $v['transaction_id'], 'cliente desistiu');
    expect([EstoqueFixture::currentStock($p, 0, $this->loc), qaestDoLote($lote)])->toBe([10.0, 0.0]);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete('/sells/' . $v['transaction_id']);

    // Vale recusar a exclusão ou aceitar: o saldo e o lote ficam como o cancelamento deixou.
    expect([EstoqueFixture::currentStock($p, 0, $this->loc), qaestDoLote($lote)])->toBe([10.0, 0.0]);
});

// ── Histórico de movimentação ───────────────────────────────────────────────────────────────

it('UC-EST-26 · o histórico do produto não mostra movimento de outra empresa', function () {
    qaestEntrar($this, ['product.view']);
    $meu = EstoqueFixture::singleProduct($this->biz);
    $alheio = EstoqueFixture::singleProduct($this->outro);
    $locAlheio = EstoqueFixture::locationId($this->outro, '-QAEST-' . uniqid());
    $v = qaestVenda($alheio, $locAlheio, 2);
    $nota = (string) DB::table('transactions')->where('id', $v['transaction_id'])->value('invoice_no');

    $chamar = fn (int $variacao, int $local) => $this->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Produto/StockHistory', 'X-Inertia-Partial-Data' => 'movements',
    ])->get('/products/stock-history/' . $meu->productId . '?variation_id=' . $variacao . '&location_id=' . $local);

    $r = $chamar($alheio->variationId(), $locAlheio);
    expect($r->status())->toBeIn([200, 403, 404]);
    expect((string) $r->getContent())->not->toContain($nota);
    // Contraprova: a mesma chamada, com a variação e o local da empresa, traz a nota dela.
    $minha = qaestVenda($meu, $this->loc, 1);
    $r = $chamar($meu->variationId(), $this->loc);
    expect((string) $r->assertOk()->getContent())->toContain((string) DB::table('transactions')->where('id', $minha['transaction_id'])->value('invoice_no'));
});

it('UC-EST-26 · abrir o histórico não mexe no saldo de outra empresa', function () {
    qaestEntrar($this, ['product.view']);
    $alheio = EstoqueFixture::singleProduct($this->outro);
    $locAlheio = EstoqueFixture::locationId($this->outro, '-QAEST-' . uniqid());
    EstoqueFixture::setStock($alheio, 0, $locAlheio, 50);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get('/products/stock-history/' . $alheio->variationId() . '?location_id=' . $locAlheio);

    expect(EstoqueFixture::currentStock($alheio, 0, $locAlheio))->toBe(50.0);
});

it('UC-EST-26 · abrir o histórico não grava saldo, e ordem de produção pendente fica fora da conta', function () {
    qaestEntrar($this, ['product.view']);
    $p = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($p, 0, $this->loc, 10);
    qaestLote($p, $this->loc, 10, 3);
    qaestLote($p, $this->loc, 100, 1, 0, 'production_purchase', 'pending');

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get('/products/stock-history/' . $p->variationId() . '?location_id=' . $this->loc)->assertOk();
    expect(EstoqueFixture::currentStock($p, 0, $this->loc))->toBe(10.0);

    $historico = app(App\Utils\ProductUtil::class)->getVariationStockHistory($this->biz, $p->variationId(), $this->loc);
    expect(collect($historico)->sum(fn ($m) => (float) ($m['quantity_change'] ?? 0)))->toBe(10.0);
});

// ── Quantidade com três casas ───────────────────────────────────────────────────────────────

it('UC-EST-20 · o estoque inicial importado com três casas entra igual no lote e no saldo', function () {
    qaestEntrar($this, ['product.opening_stock']);
    $p = EstoqueFixture::singleProduct($this->biz);
    $sku = DB::table('variations')->where('id', $p->variationId())->value('sub_sku');
    $local = DB::table('business_locations')->where('id', $this->loc)->value('name');
    $csv = "sku,local,qtd,custo,lote,validade\n{$sku},{$local},1.125,12.5,L1,\n";

    $this->post('/import-opening-stock/store', ['products_csv' => UploadedFile::fake()->createWithContent('e.csv', $csv)]);

    expect((float) DB::table('purchase_lines')->where('product_id', $p->productId)->sum('quantity'))->toBe(1.125);
    expect(EstoqueFixture::currentStock($p, 0, $this->loc))->toBe(1.125);
});

it('UC-EST-20 · o produto importado com estoque de três casas entra igual no lote e no saldo', function (string $tipo) {
    qaestEntrar($this, ['product.create']);
    session(['business.default_profit_percent' => 25]);
    EstoqueFixture::unitId($this->biz);
    $sku = 'QAEST-' . strtoupper(uniqid());
    $c = array_fill(0, 37, '');
    [$c[0], $c[2], $c[5], $c[7], $c[12], $c[13]] = ['Produto ' . $sku, 'EST-UN', $sku, '1', 'exclusive', $tipo];
    if ($tipo === 'variable') {
        [$c[14], $c[15]] = ['Largura QA', 'Larga'];
    }
    [$c[17], $c[19], $c[21], $c[22]] = ['10', '50', '1.125', DB::table('business_locations')->where('id', $this->loc)->value('name')];
    $csv = implode(',', array_fill(0, 37, 'col')) . "\n" . implode(',', $c) . "\n";

    $this->post('/import-products/store', ['products_csv' => UploadedFile::fake()->createWithContent('p.csv', $csv)]);

    $produto = DB::table('products')->where('business_id', $this->biz)->where('sku', $sku)->first();
    expect($produto)->not->toBeNull(json_encode(session('status') ?? session('notification')));
    expect($produto->type)->toBe($tipo);
    expect((float) DB::table('purchase_lines')->where('product_id', $produto->id)->sum('quantity'))->toBe(1.125);
    expect((float) DB::table('variation_location_details')->where('product_id', $produto->id)->sum('qty_available'))->toBe(1.125);
})->with(['single', 'variable']);

it('UC-PFIX-04 · o ajuste do relatório grava o saldo recalculado no servidor, com três casas', function (string $daTela) {
    qaestEntrar($this, ['stock.adjust_mismatch', 'report.stock_details']);
    $p = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($p, 0, $this->loc, 20);
    qaestLote($p, $this->loc, 12.125);

    $this->get('/reports/adjust-product-stock?location_id=' . $this->loc . '&variation_id=' . $p->variationId() . '&stock=' . $daTela);

    expect(EstoqueFixture::currentStock($p, 0, $this->loc))->toBe(12.125);
})->with(['o número da tela' => '12.125', 'outro número na URL' => '999']);

// ── Conferência de estoque (a leitura do mesmo relatório) ───────────────────────────────────

it('UC-PFIX-05 · a conferência de estoque lê o local como número e soma só os movimentos dele', function (string $colado) {
    qaestEntrar($this, ['report.stock_details']);
    $p = EstoqueFixture::singleProduct($this->biz);
    $outroLocal = EstoqueFixture::locationId($this->biz, '-QAEST2-' . uniqid());
    // Local pedido: saldo gravado 20; a conta é compra 12,125 − venda 2 = 10,125.
    EstoqueFixture::setStock($p, 0, $this->loc, 20);
    qaestLote($p, $this->loc, 12.125);
    qaestVenda($p, $this->loc, 2);
    // Outro local da mesma empresa: saldo 7, compra 7 e venda 3. Nada disto entra na conta do local pedido.
    EstoqueFixture::setStock($p, 0, $outroLocal, 7);
    qaestLote($p, $outroLocal, 7);
    qaestVenda($p, $outroLocal, 3);

    $tela = $this->get('/reports/product-stock-details?variation_id=' . $p->variationId() . '&location_id=' . $this->loc . $colado)->assertOk();

    $linha = collect($tela->viewData('stock_details'))->firstWhere('variation_id', $p->variationId());
    expect((int) $tela->viewData('location')->id)->toBe($this->loc);
    expect([(float) $linha->total_purchased, (float) $linha->total_sold, (float) $linha->total_stock_calculated, (float) $linha->stock])
        ->toBe([12.125, 2.0, 10.125, 20.0]);
})->with(['o número do local' => '', 'o número com texto colado' => 'abc']);

it('UC-PFIX-05 · a conta da conferência lê o local como número também fora da tela', function () {
    $p = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($p, 0, $this->loc, 20);
    qaestLote($p, $this->loc, 12.125);
    $calculado = fn (int|string $local): float => (float) app(App\Utils\ProductUtil::class)
        ->getVariationStockMisMatch($this->biz, $p->variationId(), $local)->first()->total_stock_calculated;

    expect($calculado($this->loc))->toBe(12.125);
    expect($calculado($this->loc . 'abc'))->toBe(12.125);
});

it('UC-PFIX-05 · pedir a conferência do local de outra empresa não mostra nada dela', function () {
    qaestEntrar($this, ['report.stock_details']);
    $alheio = EstoqueFixture::singleProduct($this->outro);
    $locAlheio = EstoqueFixture::locationId($this->outro, '-QAEST-' . uniqid());
    // Na outra empresa o saldo gravado (50) e a compra (30) divergem: se vazasse, a linha apareceria.
    EstoqueFixture::setStock($alheio, 0, $locAlheio, 50);
    qaestLote($alheio, $locAlheio, 30);

    $tela = $this->get('/reports/product-stock-details?location_id=' . $locAlheio)->assertOk();

    expect($tela->viewData('location'))->toBeNull();
    expect(collect($tela->viewData('stock_details'))->all())->toBe([]);
});

// ── Kit na devolução ────────────────────────────────────────────────────────────────────────

it('UC-EST-21 · devolver o kit credita o preço do kit e devolve as peças ao estoque', function () {
    $k = qaestKitVendido($this);

    $devolucao = qaestDevolver($this, $k->venda, [$k->linhaKit => 1]);

    expect((float) $devolucao->final_total)->toBe(100.0);
    expect(qaestPecas($this, $k))->toBe([6.0, 5.0, 0.0, 0.0]);
});

it('UC-EST-21 · peça de kit não é devolvida nem creditada em separado', function () {
    $k = qaestKitVendido($this);

    expect(fn () => qaestDevolver($this, $k->venda, [$k->linhaKit => 1, $k->linhaA => 2, $k->linhaB => 1]))
        ->toThrow(SellReturnExceedsSold::class);

    expect(DB::table('transactions')->where('return_parent_id', $k->venda)->where('type', 'sell_return')->count())->toBe(0);
    expect(qaestPecas($this, $k))->toBe([4.0, 4.0, 2.0, 1.0]);
});

it('UC-EST-21 · devolver parte dos kits devolve as peças na proporção, e cancelar a devolução tira de volta', function () {
    $k = qaestKitVendido($this, 2); // A 6−4=2, B 5−2=3

    $devolucao = qaestDevolver($this, $k->venda, [$k->linhaKit => 1, $k->linhaA => 0, $k->linhaB => 0]);
    expect((float) $devolucao->final_total)->toBe(100.0);
    expect(qaestPecas($this, $k))->toBe([4.0, 4.0, 2.0, 1.0]);
    expect((float) DB::table('transaction_sell_lines')->where('id', $k->linhaA)->value('quantity_returned'))->toBe(2.0);
    // A conferência das devoluções não acusa a peça como divergente.
    $daVenda = fn () => collect(app(BackfillOcorrenciasLegado::class)->verificar($this->biz))->where('venda_id', $k->venda)->values()->all();
    expect($daVenda())->toBe([]);

    $ocorrencia = DevolucaoOcorrencia::where('business_id', $this->biz)->where('origem_transaction_id', $k->venda)->firstOrFail();
    app(OcorrenciaDevolucaoVenda::class)->cancelar($this->biz, (int) $ocorrencia->id, 'engano');
    expect(qaestPecas($this, $k))->toBe([2.0, 3.0, 4.0, 2.0]);
    expect($daVenda())->toBe([]);
});

// ── Unidade de venda (caixa) ────────────────────────────────────────────────────────────────

it('UC-EST-22 · finalizar o rascunho em caixas baixa as unidades da caixa', function () {
    qaestEntrar($this, ['sell.update', 'direct_sell.access', 'direct_sell.update']);
    $p = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($p, 0, $this->loc, 100);
    $lote = qaestLote($p, $this->loc, 100);
    $caixa = (int) DB::table('units')->insertGetId([
        'business_id' => $this->biz, 'actual_name' => 'Caixa QA', 'short_name' => 'CX-QA', 'allow_decimal' => 1,
        'base_unit_id' => $p->unitId, 'base_unit_multiplier' => 12, 'created_by' => EstoqueFixture::userId($this->biz),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $v = qaestVenda($p, $this->loc, 24, 5, 'draft', ['sub_unit_id' => $caixa]);

    qaestEditar($this, $v, $p, '2,0000', '60,0000', 'final', [
        'sub_unit_id' => $caixa, 'product_unit_id' => $p->unitId, 'base_unit_multiplier' => 12,
    ]);

    // 2 caixas de 12 = 24: linha 24, lote 24, saldo 100 − 24 = 76.
    expect([
        (float) DB::table('transaction_sell_lines')->where('id', $v['sell_line_id'])->value('quantity'),
        qaestDoLote($lote),
        EstoqueFixture::currentStock($p, 0, $this->loc),
    ])->toBe([24.0, 24.0, 76.0]);
});

// ── Ajuste com vários produtos ──────────────────────────────────────────────────────────────

it('UC-EST-23 · o ajuste de vários produtos liga cada linha uma vez ao seu lote, e excluir desfaz tudo', function () {
    qaestEntrar($this, ['purchase.create', 'purchase.delete']);
    $lotes = [];
    $itens = [];
    $produtos = [];
    foreach (range(1, 3) as $i) {
        $p = EstoqueFixture::singleProduct($this->biz);
        EstoqueFixture::setStock($p, 0, $this->loc, 10);
        $produtos[] = $p;
        $lotes[] = qaestLote($p, $this->loc, 10);
        $itens[] = ['product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => '3', 'unit_price' => '10', 'enable_stock' => 1];
    }

    $this->post('/stock-adjustments', [
        'location_id' => $this->loc, 'transaction_date' => now()->format('Y-m-d H:i'), 'adjustment_type' => 'normal',
        'total_amount_recovered' => '0', 'final_total' => 90, 'products' => $itens,
    ]);
    $ajuste = (int) DB::table('transactions')->where('business_id', $this->biz)->where('location_id', $this->loc)->where('type', 'stock_adjustment')->value('id');
    expect($ajuste)->toBeGreaterThan(0);

    $ligacoes = array_map(fn ($l) => DB::table('transaction_sell_lines_purchase_lines')->where('purchase_line_id', $l)->count(), $lotes);
    expect($ligacoes)->toBe([1, 1, 1]);
    expect(array_map(fn ($l) => qaestDoLote($l, 'quantity_adjusted'), $lotes))->toBe([3.0, 3.0, 3.0]);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete('/stock-adjustments/' . $ajuste);
    expect(array_map(fn ($l) => qaestDoLote($l, 'quantity_adjusted'), $lotes))->toBe([0.0, 0.0, 0.0]);
    expect(array_map(fn ($p) => EstoqueFixture::currentStock($p, 0, $this->loc), $produtos))->toBe([10.0, 10.0, 10.0]);
});

it('UC-EST-23 · o ajuste sem lote de origem fica ligado à linha do ajuste, não a uma venda', function () {
    $p = EstoqueFixture::singleProduct($this->biz);
    $ajuste = Transaction::forceCreate([
        'business_id' => $this->biz, 'location_id' => $this->loc, 'type' => 'stock_adjustment', 'status' => 'received',
        'payment_status' => 'paid', 'transaction_date' => now(), 'total_before_tax' => 20, 'final_total' => 20,
        'created_by' => EstoqueFixture::userId($this->biz), 'essentials_duration' => 0,
    ]);
    $linha = $ajuste->stock_adjustment_lines()->create([
        'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 2, 'unit_price' => 10,
    ]);

    app(TransactionUtil::class)->mapPurchaseSell([
        'id' => $this->biz, 'accounting_method' => 'fifo', 'location_id' => $this->loc, 'pos_settings' => ['allow_overselling' => 1],
    ], $ajuste->stock_adjustment_lines, 'stock_adjustment');

    $ligacao = DB::table('transaction_sell_lines_purchase_lines')->where('stock_adjustment_line_id', $linha->id)->get();
    expect($ligacao)->toHaveCount(1);
    expect([$ligacao[0]->sell_line_id, (int) $ligacao[0]->purchase_line_id, (float) $ligacao[0]->quantity])->toBe([null, 0, 2.0]);
});

// ── Transferência de vários lotes ───────────────────────────────────────────────────────────

it('UC-EST-27 · excluir a transferência que saiu de dois lotes devolve os dois', function () {
    qaestEntrar($this, ['purchase.create', 'purchase.delete']);
    $destino = EstoqueFixture::locationId($this->biz, '-QAEST-D-' . uniqid());
    $p = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($p, 0, $this->loc, 13);
    $antigo = qaestLote($p, $this->loc, 3, 5);
    $novo = qaestLote($p, $this->loc, 10, 2);

    $this->post('/stock-transfers', [
        'location_id' => $this->loc, 'transfer_location_id' => $destino, 'transaction_date' => now()->format('Y-m-d H:i'),
        'status' => 'completed', 'shipping_charges' => '0', 'final_total' => 50,
        'products' => [['product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => '5', 'unit_price' => '10', 'enable_stock' => 1]],
    ]);
    $saida = (int) DB::table('transactions')->where('business_id', $this->biz)->where('location_id', $this->loc)->where('type', 'sell_transfer')->value('id');
    expect([qaestDoLote($antigo), qaestDoLote($novo)])->toBe([3.0, 2.0]);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete('/stock-transfers/' . $saida);

    expect([qaestDoLote($antigo), qaestDoLote($novo)])->toBe([0.0, 0.0]);
    expect([EstoqueFixture::currentStock($p, 0, $this->loc), EstoqueFixture::currentStock($p, 0, $destino)])->toBe([13.0, 0.0]);
});

// ── Reduzir quantidade com dois lotes ───────────────────────────────────────────────────────

it('UC-EST-24 · reduzir a venda que saiu de dois lotes devolve só a diferença', function () {
    qaestEntrar($this, ['sell.update', 'direct_sell.access', 'direct_sell.update']);
    $p = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($p, 0, $this->loc, 8); // 13 comprados − 5 vendidos
    $antigo = qaestLote($p, $this->loc, 3, 5, 3);
    $novo = qaestLote($p, $this->loc, 10, 2, 2);
    $v = qaestVenda($p, $this->loc, 5);
    qaestCasar($v['sell_line_id'], $antigo, 3);
    qaestCasar($v['sell_line_id'], $novo, 2);

    qaestEditar($this, $v, $p, '1,0000', '20,0000');

    // Voltam 4: os 2 do lote novo e 2 do antigo. Fica 1 vendido, saldo 12.
    expect(EstoqueFixture::currentStock($p, 0, $this->loc))->toBe(12.0);
    expect([qaestDoLote($antigo), qaestDoLote($novo)])->toBe([1.0, 0.0]);
});

// ── Reserva já consumida ────────────────────────────────────────────────────────────────────

it('UC-EST-25 · converter em venda o rascunho cuja reserva já saiu não baixa o estoque de novo', function () {
    qaestEntrar($this, ['sell.create', 'direct_sell.access']);
    $r = qaestRascunhoConsumido($this);

    $this->get('/sells/convert-to-draft/' . $r->v['transaction_id'])->assertStatus(302);

    expect(DB::table('transactions')->where('id', $r->v['transaction_id'])->value('status'))->toBe('final');
    expect([EstoqueFixture::currentStock($r->p, 0, $this->loc), qaestDoLote($r->lote)])->toBe([5.0, 5.0]);
});

it('UC-EST-25 · finalizar pela edição o rascunho cuja reserva já saiu não baixa o estoque de novo', function () {
    qaestEntrar($this, ['sell.update', 'direct_sell.access', 'direct_sell.update']);
    $r = qaestRascunhoConsumido($this);

    qaestEditar($this, $r->v, $r->p, '5,0000', '20,0000');

    expect([EstoqueFixture::currentStock($r->p, 0, $this->loc), qaestDoLote($r->lote)])->toBe([5.0, 5.0]);
});

it('UC-EST-25 · a reserva consumida volta ao saldo uma única vez', function () {
    $r = qaestRascunhoConsumido($this);

    app(ReservaConsumidaDaVenda::class)->devolver($this->biz, $r->v['transaction_id']);
    app(ReservaConsumidaDaVenda::class)->devolver($this->biz, $r->v['transaction_id']);

    expect(EstoqueFixture::currentStock($r->p, 0, $this->loc))->toBe(10.0);
});

// ── Conferência de estoque: só os locais que o usuário pode ver ─────────────────────────────
// UC-PFIX-06 (memory/requisitos/Produto/_telas/ajuste-estoque-relatorio.casos.md).

/** O mesmo produto em cada local, com saldo gravado 20 e compra de 12,125: a conta do local dá 12,125. */
function qaestDivergente(object $test, int ...$locais): EstoqueProduto
{
    $p = EstoqueFixture::singleProduct($test->biz);
    foreach ($locais as $local) {
        EstoqueFixture::setStock($p, 0, $local, 20);
        qaestLote($p, $local, 12.125);
    }

    return $p;
}

/** Endereço da conferência (a leitura do relatório) para a variação e o local. */
function qaestConferencia(EstoqueProduto $p, int $local): string
{
    return '/reports/product-stock-details?variation_id=' . $p->variationId() . '&location_id=' . $local;
}

/** Endereço do ajuste (a gravação do relatório) para a variação e o local. */
function qaestAjuste(EstoqueProduto $p, int $local): string
{
    return '/reports/adjust-product-stock?variation_id=' . $p->variationId() . '&location_id=' . $local . '&stock=12.125';
}

/** @return array{0:float,1:float}|null a conta e o saldo gravado da linha da variação na tela; null quando não há linha */
function qaestLinhaDaConferencia(\Illuminate\Testing\TestResponse $tela, EstoqueProduto $p): ?array
{
    $linha = collect($tela->viewData('stock_details'))->firstWhere('variation_id', $p->variationId());

    return $linha === null ? null : [(float) $linha->total_stock_calculated, (float) $linha->stock];
}

it('UC-PFIX-06 · a conferência de estoque só abre local que o usuário pode ver', function () {
    $outro = EstoqueFixture::locationId($this->biz, '-QAEST-OUTRO-' . uniqid());
    $user = qaestEntrar($this, ['report.stock_details'], [$this->loc]);
    expect($user->permitted_locations())->toBe([$this->loc]);
    $p = qaestDivergente($this, $this->loc, $outro);

    // O local permitido abre com a linha dele: conta 12,125 e saldo gravado 20.
    $tela = $this->get(qaestConferencia($p, $this->loc))->assertOk();
    expect((int) $tela->viewData('location')->id)->toBe($this->loc);
    expect(qaestLinhaDaConferencia($tela, $p))->toBe([12.125, 20.0]);

    // O outro local da mesma empresa abre como local nenhum: sem local escolhido e sem linha.
    $tela = $this->get(qaestConferencia($p, $outro))->assertOk();
    expect($tela->viewData('location'))->toBeNull('a conferência abriu um local que o usuário não pode ver');
    expect(collect($tela->viewData('stock_details'))->all())->toBe([]);
});

it('UC-PFIX-06 · o ajuste do relatório só grava em local que o usuário pode ver', function () {
    $outro = EstoqueFixture::locationId($this->biz, '-QAEST-OUTRO-' . uniqid());
    $user = qaestEntrar($this, ['stock.adjust_mismatch', 'report.stock_details'], [$this->loc]);
    expect($user->permitted_locations())->toBe([$this->loc]);
    $p = qaestDivergente($this, $this->loc, $outro);

    // No outro local da mesma empresa o pedido é recusado e o saldo fica como estava: 20.
    $resposta = $this->get(qaestAjuste($p, $outro));
    expect(EstoqueFixture::currentStock($p, 0, $outro))->toBe(20.0, 'o ajuste gravou num local que o usuário não pode ver');
    $resposta->assertForbidden();

    // No local permitido o mesmo pedido grava a conta: 20 vira 12,125.
    $this->get(qaestAjuste($p, $this->loc))->assertRedirect();
    expect(EstoqueFixture::currentStock($p, 0, $this->loc))->toBe(12.125);
});

it('UC-PFIX-06 · quem vê todos os locais segue conferindo e ajustando qualquer local da empresa', function () {
    $outro = EstoqueFixture::locationId($this->biz, '-QAEST-OUTRO-' . uniqid());
    qaestEntrar($this, ['stock.adjust_mismatch', 'report.stock_details']);
    $p = qaestDivergente($this, $outro);

    $tela = $this->get(qaestConferencia($p, $outro))->assertOk();
    expect((int) $tela->viewData('location')->id)->toBe($outro);
    expect(qaestLinhaDaConferencia($tela, $p))->toBe([12.125, 20.0]);

    $this->get(qaestAjuste($p, $outro))->assertRedirect();
    expect(EstoqueFixture::currentStock($p, 0, $outro))->toBe(12.125);
});
