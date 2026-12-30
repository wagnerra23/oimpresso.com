<?php

declare(strict_types=1);

use App\Http\Middleware\PrecoDeCompraSoParaQuemVe;
use App\Services\Suprimentos\AntesDeLigarRegra;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

uses(DatabaseTransactions::class);

/**
 * US-ESTOQUE-014: na empresa que esconde o custo (`custo_so_para_quem_ve`), quem não vê o preço de compra não o recebe nas
 * compras, no produto nem no relatório de ajustes, e não consegue gravar custo zerado nem errado.
 *
 * @covers-us US-ESTOQUE-014
 */
const CE_COMPRA = ['purchase.view', 'purchase.create', 'purchase.update', 'purchase.delete'];
const CE_AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

function ceEsconder(): void
{
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'custo_so_para_quem_ve', true);
}

/** Compra de 3 peças a 13,57, com o total 40,71. */
function ceCompra(object $test, $p, int $local, string $situacao = 'pending'): object
{
    S::entrar($test, [...CE_COMPRA, 'view_purchase_price']);

    return S::comprar($test, $local, S::fornecedor(), [S::item($p, '3', '13.57')], '40.71', ['status' => $situacao]);
}

function cePreco($p): array
{
    return array_map(fn ($v) => round((float) $v, 4), (array) DB::table('variations')->where('id', $p->variationId())
        ->first(['default_purchase_price', 'dpp_inc_tax', 'profit_percent', 'default_sell_price', 'sell_price_inc_tax']));
}

function ceProduto(array $preco = []): object
{
    $p = EstoqueFixture::singleProduct(S::BIZ);
    DB::table('variations')->where('id', $p->variationId())->update($preco + ['default_purchase_price' => 13.57, 'dpp_inc_tax' => 13.57, 'profit_percent' => 100, 'default_sell_price' => 27.14, 'sell_price_inc_tax' => 27.14]);

    return $p;
}

function ceEditar($p, array $campos): array
{
    $produto = DB::table('products')->where('id', $p->productId)->first();

    return $campos + ['name' => $produto->name, 'sku' => $produto->sku, 'unit_id' => $produto->unit_id, 'brand_id' => '', 'category_id' => '', 'tax' => '', 'tax_type' => 'exclusive',
        'barcode_type' => 'C128', 'enable_stock' => 1, 'weight' => '', 'product_description' => ''];
}

it('UC-EST-91 · a lista e o detalhe da compra não mandam o valor a quem não vê o custo', function () {
    $p = ceProduto();
    $compra = ceCompra($this, $p, S::local());
    DB::table('transactions')->where('id', $compra->id)->update(['document' => 'nota-do-fornecedor.pdf']);
    $lista = fn (): array => collect($this->get('/purchases')->assertOk()->viewData('page')['props']['rows'])->firstWhere('id', (int) $compra->id);
    $detalhe = fn (): array => $this->get("/purchases/{$compra->id}")->assertOk()->viewData('page')['props'];
    $antiga = fn (): string => $this->get('/purchases?classico=1&draw=1&start=0&length=500', CE_AJAX)->assertOk()->getContent();
    $tudo = fn (): string => json_encode([$lista(), $detalhe()]).$antiga();
    $valor = '/40[.,]71|13[.,]57|nota-do-fornecedor/';

    // Com a regra desligada, a tela segue a permissão dela.
    S::entrar($this, CE_COMPRA);
    expect($tudo())->toMatch($valor);

    ceEsconder();
    expect($tudo())->not->toMatch($valor)->toContain($compra->ref_no)
        ->and($lista()['final_total'])->toBeNull()
        ->and($detalhe()['purchase']['purchase_lines'][0]['quantity'])->toEqual(3)
        ->and($detalhe()['permissions'])->toMatchArray(['update' => false, 'print' => false, 'devolver' => false, 'receber' => true]);

    // Quem paga vê o total, não o custo do item.
    S::entrar($this, [...CE_COMPRA, 'purchase.payments']);
    expect($lista()['final_total'])->toBe(40.71)->and($detalhe()['purchase']['final_total'])->toBe(40.71)
        ->and($detalhe()['purchase']['purchase_lines'][0]['purchase_price'])->toBeNull();

    S::entrar($this, [...CE_COMPRA, 'view_purchase_price']);
    expect($tudo())->toMatch('/40[.,]71/')->toMatch('/13[.,]57/')->and($detalhe()['permissions'])->toMatchArray(['update' => true, 'print' => true, 'receber' => false]);
});

it('UC-EST-91 · quem não vê o custo não lança nem edita compra às cegas, mas recebe a mercadoria', function () {
    $p = ceProduto();
    $local = S::local();
    $compra = ceCompra($this, $p, $local);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    ceEsconder();
    S::entrar($this, [...CE_COMPRA, 'product.opening_stock']);
    $fornecedor = S::fornecedor();
    $antes = DB::table('transactions')->where('business_id', S::BIZ)->count();
    $itens = [S::item($p, '3', '0', ['purchase_line_id' => $linha])];

    $this->post('/purchases', S::compra($local, $fornecedor, [S::item($p, '1', '0')], '0'))->assertRedirect('/purchases');
    $this->put("/purchases/{$compra->id}", S::compra($local, $fornecedor, $itens, '0', ['ref_no' => $compra->ref_no]))->assertRedirect('/purchases');
    foreach (['/purchases/create', "/purchases/{$compra->id}/edit", '/purchase-order', '/purchase-order/create', '/purchase-return/create', "/purchase-return/add/{$compra->id}", '/opening-stock/add/'.$p->productId] as $tela) {
        $this->get($tela)->assertRedirect('/purchases')->assertSessionHas('status.msg', PrecoDeCompraSoParaQuemVe::AVISO);
    }
    foreach (["/purchases/print/{$compra->id}", '/purchases/grade-matrix?product_id='.$p->productId, '/opening-stock/dados/'.$p->productId] as $dado) {
        $this->get($dado, CE_AJAX)->assertForbidden()->assertJson(['success' => false, 'msg' => PrecoDeCompraSoParaQuemVe::AVISO]);
    }
    expect(DB::table('transactions')->where('business_id', S::BIZ)->count())->toBe($antes)
        ->and((float) DB::table('purchase_lines')->where('id', $linha)->value('purchase_price'))->toBe(13.57);

    $this->postJson('/purchases/update-status', ['purchase_id' => $compra->id, 'status' => 'received'])->assertOk()->assertJson(['success' => 1]);
    expect(S::saldo($p, $local))->toBe(3.0)->and((float) DB::table('purchase_lines')->where('id', $linha)->value('purchase_price'))->toBe(13.57);

    // Quem vê continua lançando.
    S::entrar($this, [...CE_COMPRA, 'view_purchase_price']);
    $this->get('/purchases/create')->assertOk();
    S::comprar($this, $local, $fornecedor, [S::item($p, '1', '15')], '15');
});

it('UC-EST-91 · toda porta de preço de compra existe e está coberta', function () {
    $rotas = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->unique();
    foreach (array_keys(PrecoDeCompraSoParaQuemVe::PORTAS) as $padrao) {
        expect($rotas->contains(fn (string $uri) => preg_match($padrao, $uri) === 1))->toBeTrue("nenhuma rota casa com {$padrao}");
    }
    // Endereço novo de compra ou pedido nasce coberto, ou entra aqui com o motivo.
    $livres = ['purchases', 'purchases/{purchase}', 'purchases/{id}', 'purchases/update-status', 'purchases/get_products', 'purchases/get_suppliers', 'purchases/check_ref_number',
        'purchase-order/{id}/encerrar', 'purchase-order/{id}/reabrir'];
    $abertas = $rotas->filter(fn (string $uri) => preg_match('#^(purchases|purchase-order|purchase-return)(/|$)#', $uri) === 1)
        ->reject(fn (string $uri) => collect(PrecoDeCompraSoParaQuemVe::PORTAS)->keys()->contains(fn (string $padrao) => preg_match($padrao, $uri) === 1));
    expect($abertas->diff($livres)->values()->all())->toBe([]);
});

it('UC-EST-92 · o Editar produto não traz o custo nem a % de lucro, e salvar por ele mantém o custo', function () {
    $p = ceProduto();
    ceEsconder();
    S::entrar($this, ['product.view', 'product.update']);
    foreach (["/products/{$p->productId}/edit", "/products/{$p->productId}/edit?classico=1"] as $tela) {
        $produto = $this->get($tela)->assertOk()->viewData('page')['props']['product'];
        expect($produto['precoSimples'])->toMatchArray(['compra' => null, 'margem' => null, 'venda' => 27.14]);
    }

    // Só o nome: nenhum preço muda.
    $antes = cePreco($p);
    $this->put("/products/{$p->productId}", ceEditar($p, ['name' => 'Outro nome']))->assertRedirect();
    expect(DB::table('products')->where('id', $p->productId)->value('name'))->toBe('Outro nome')->and(cePreco($p))->toBe($antes);

    // Muda a venda e tenta zerar o custo: o custo fica e a % de lucro é refeita com ele.
    $this->put("/products/{$p->productId}", ceEditar($p, ['single_variation_id' => $p->variationId(), 'single_dpp' => '0', 'single_dpp_inc_tax' => '0', 'profit_percent' => '0', 'single_dsp' => '20,355', 'single_dsp_inc_tax' => '20,355']))->assertRedirect();
    expect(cePreco($p))->toBe(['default_purchase_price' => 13.57, 'dpp_inc_tax' => 13.57, 'profit_percent' => 50.0, 'default_sell_price' => 20.355, 'sell_price_inc_tax' => 20.355]);

    // O formulário antigo regrava o custo de tudo: é recusado inteiro.
    $this->put("/products/{$p->productId}", ceEditar($p, ['name' => 'Pela tela antiga', 'product_variation_edit' => [['name' => 'x']]]))->assertRedirect();
    expect(DB::table('products')->where('id', $p->productId)->value('name'))->toBe('Outro nome');
    $this->get('/products/create?d='.$p->productId)->assertRedirect();
    $this->post('/products/product_form_part', ['action' => 'edit', 'type' => 'single', 'product_id' => $p->productId], CE_AJAX)->assertForbidden();

    S::entrar($this, ['product.view', 'product.update', 'view_purchase_price']);
    $this->put("/products/{$p->productId}", ceEditar($p, ['single_variation_id' => $p->variationId(), 'single_dpp' => '10', 'single_dpp_inc_tax' => '10', 'profit_percent' => '100', 'single_dsp' => '20', 'single_dsp_inc_tax' => '20']))->assertRedirect();
    expect(cePreco($p)['default_purchase_price'])->toBe(10.0);
});

it('UC-EST-92 · trocar o imposto refaz o custo com imposto, sem mexer no custo', function () {
    $p = ceProduto();
    $imposto = (int) DB::table('tax_rates')->insertGetId(['business_id' => S::BIZ, 'name' => 'Imposto fictício', 'amount' => 10, 'is_tax_group' => 0, 'created_by' => EstoqueFixture::userId(S::BIZ), 'created_at' => now(), 'updated_at' => now()]);
    ceEsconder();
    S::entrar($this, ['product.view', 'product.update']);
    $this->put("/products/{$p->productId}", ceEditar($p, ['tax' => $imposto, 'single_variation_id' => $p->variationId(), 'single_dsp' => '27,14', 'single_dsp_inc_tax' => '29,85']))->assertRedirect();
    expect(cePreco($p))->toBe(['default_purchase_price' => 13.57, 'dpp_inc_tax' => 14.927, 'profit_percent' => 100.0, 'default_sell_price' => 27.14, 'sell_price_inc_tax' => 29.85]);
});

it('UC-EST-92 · a grade do produto variável e a edição em massa seguem a mesma regra', function () {
    $g = EstoqueFixture::variableProduct(S::BIZ, 2);
    foreach ([0, 1] as $n) {
        DB::table('variations')->where('id', $g->variationId($n))->update(['default_purchase_price' => 13.57, 'dpp_inc_tax' => 13.57, 'profit_percent' => 100, 'default_sell_price' => 27.14, 'sell_price_inc_tax' => 27.14]);
    }
    ceEsconder();
    S::entrar($this, ['product.view', 'product.update']);
    $linhas = $this->get("/products/{$g->productId}/edit")->assertOk()->viewData('page')['props']['product']['gradeVariavel']['linhas'];
    expect($linhas)->toHaveCount(2)->and($linhas[0])->toMatchArray(['compra' => null, 'margem' => null, 'venda' => 27.14]);
    $this->put("/products/{$g->productId}", ceEditar($g, ['variacoes_editadas' => [$g->variationId(0) => ['dpp' => '0', 'dpp_inc_tax' => '0', 'profit_percent' => '0', 'dsp' => '20,355', 'dsp_inc_tax' => '20,355']]]))->assertRedirect();
    $gravado = fn (int $n) => (array) DB::table('variations')->where('id', $g->variationId($n))->selectRaw('default_purchase_price + 0 as custo, profit_percent + 0 as margem, default_sell_price + 0 as venda')->first();
    expect(array_map('floatval', $gravado(0)))->toBe(['custo' => 13.57, 'margem' => 50.0, 'venda' => 20.355])->and(array_map('floatval', $gravado(1)))->toBe(['custo' => 13.57, 'margem' => 100.0, 'venda' => 27.14]);

    $lote = $this->post('/products/bulk-edit?classico=1', ['selected_products' => (string) $g->productId])->assertOk()->viewData('page')['props']['products'][0]['variations'];
    expect($lote[0])->toMatchArray(['defaultPurchasePrice' => null, 'purchasePriceIncTax' => null, 'profitPercent' => null, 'sellPriceExcTax' => 20.355]);
    expect((string) $this->getJson("/products/get-product-to-edit/{$g->productId}")->assertOk()->getContent())->not->toContain('13.57');
    $this->post('/products/bulk-update', ['so_mexidos' => 1, 'products' => [$g->productId => ['variations' => [$g->variationId(1) => ['default_purchase_price' => '0', 'default_sell_price' => '40,71']]]]])->assertRedirect();
    expect(array_map('floatval', $gravado(1)))->toBe(['custo' => 13.57, 'margem' => 200.0, 'venda' => 40.71]);
});

it('UC-EST-93 · o relatório de ajustes conta as peças e não o valor para quem não vê o custo', function () {
    $permissoes = ['stock_report.view', 'purchase.view', 'purchase.create', 'stock_adjustment.create'];
    S::entrar($this, $permissoes);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10, 13.57);
    $ajuste = S::ajuste($local, $p, '3', ['final_total' => '40.71']);
    $ajuste['products'][0]['unit_price'] = '13.57';
    $this->post('/stock-adjustments', $ajuste)->assertRedirect();
    $totais = fn (): array => $this->get("/reports/stock-adjustment-report?location_id={$local}", CE_AJAX)->assertOk()->json();
    expect((float) $totais()['total_amount'])->toBe(40.71)->and($totais())->not->toHaveKey('sem_custo');

    ceEsconder();
    $r = $totais();
    expect($r['sem_custo'])->toBeTrue()->and([$r['total_amount'], $r['total_recovered'], $r['total_normal'], $r['total_abnormal'], $r['por_motivo'][0]['total']])->toBe([null, null, null, null, null])
        ->and($r['por_motivo'][0]['pecas'])->toEqual(3)->and($r['por_motivo'][0]['ajustes'])->toBe(1);
    S::entrar($this, [...$permissoes, 'view_purchase_price']);
    expect((float) $totais()['total_amount'])->toBe(40.71);
});

it('UC-EST-91 · a regra não liga enquanto alguém lança compra ou estoque inicial sem ver o preço', function (string $tipo) {
    $quem = S::entrar($this, CE_COMPRA);
    $quem->forceFill(['first_name' => 'Compradora', 'last_name' => 'Fictícia', 'status' => 'active'])->save();
    $regra = app(AntesDeLigarRegra::class);
    expect($regra->motivos(S::BIZ)['custo_so_para_quem_ve'] ?? '')->not->toContain('Compradora Fictícia');
    DB::table('transactions')->insert(['business_id' => S::BIZ, 'location_id' => S::local(), 'type' => $tipo, 'status' => 'received', 'opening_stock_product_id' => $tipo === 'opening_stock' ? EstoqueFixture::singleProduct(S::BIZ)->productId : null,
        'transaction_date' => now(), 'created_by' => $quem->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    expect($regra->motivos(S::BIZ)['custo_so_para_quem_ve'] ?? '')->toContain('Compradora Fictícia');
    expect(fn () => $regra->mudar(S::BIZ, 'custo_so_para_quem_ve', true, null))->toThrow(DomainException::class);
})->with(['purchase', 'purchase_order', 'purchase_return', 'opening_stock']);
