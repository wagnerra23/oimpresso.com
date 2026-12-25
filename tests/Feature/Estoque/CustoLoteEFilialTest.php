<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

uses(DatabaseTransactions::class);

/**
 * US-ESTOQUE-014: o custo e o lote que o sistema leva de um documento para o outro, e quem pode mexer em qual filial.
 *
 * @covers-us US-ESTOQUE-014
 */
function clfDoisLotes(int $local): Tests\Support\EstoqueProduto
{
    $p = EstoqueFixture::singleProduct(S::BIZ);
    S::lote($p, $local, 10, 10, diasAtras: 5);
    S::lote($p, $local, 10, 20, diasAtras: 2);
    EstoqueFixture::setStock($p, 0, $local, 20);

    return $p;
}

function clfTransferir(object $test, int $de, int $para, $p, string $qtd, string $preco = '20', string $situacao = 'completed', float $total = 0): Transaction
{
    $corpo = S::transferencia($de, $para, $p, $qtd, $situacao);
    $corpo['products'][0]['unit_price'] = $preco;
    $corpo['final_total'] = $total;
    $test->post('/stock-transfers', $corpo)->assertRedirect();

    return Transaction::where('business_id', S::BIZ)->where('type', 'sell_transfer')->latest('id')->firstOrFail();
}

function clfValor($p): float
{
    return round((float) DB::table('purchase_lines')->where('variation_id', $p->variationId())->selectRaw('SUM((quantity - quantity_sold - quantity_adjusted - quantity_returned - mfg_quantity_used) * purchase_price_inc_tax) as v')->value('v'), 4);
}

it('UC-EST-72 · transferir não cria nem some valor: o destino recebe o custo dos lotes que saíram', function (string $caminho) {
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'transferencia_pelo_custo_do_lote', true);
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price']);
    [$origem, $destino] = [S::local(), S::local()];
    $p = clfDoisLotes($origem);
    // 12 unidades com o custo do cadastro, 20,00: saem 10 de 10,00 e 2 de 20,00, ou seja 140,00.
    $saida = clfTransferir($this, $origem, $destino, $p, '12', '20', $caminho, 240);
    if ($caminho !== 'completed') {
        $this->postJson("/stock-transfers/update-status/{$saida->id}", ['status' => 'completed'])->assertOk()->assertJson(['success' => 1]);
    }
    $chegou = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.transfer_parent_id', $saida->id)->first(['l.*', 't.final_total']);
    expect(round((float) $chegou->purchase_price_inc_tax, 4))->toBe(11.6667)
        ->and(clfValor($p))->toEqualWithDelta(300.0, 0.001)
        ->and((float) $chegou->final_total)->toEqualWithDelta(140.0, 0.001)
        ->and((float) $saida->fresh()->final_total)->toEqualWithDelta(140.0, 0.001);
})->with(['já concluída' => 'completed', 'concluída depois' => 'pending']);

it('UC-EST-72 · sem a regra, a transferência segue com o custo informado', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'view_purchase_price']);
    [$origem, $destino] = [S::local(), S::local()];
    $p = clfDoisLotes($origem);
    clfTransferir($this, $origem, $destino, $p, '10');
    expect(clfValor($p))->toBe(400.0);
});

it('UC-EST-73 · quem não vê preço de compra não recebe o custo, e o servidor grava o certo', function () {
    $permissoes = ['purchase.view', 'purchase.create', 'stock_adjustment.create'];
    S::entrar($this, $permissoes);
    [$origem, $destino] = [S::local(), S::local()];
    $p = S::produtoComSaldo($origem, 10, 12.5);
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => 12.5, 'dpp_inc_tax' => 12.5]);
    $linha = "/stock-transfers/produto-linha?variation_id={$p->variationId()}&location_id={$origem}";
    expect((float) $this->getJson($linha)->assertOk()->json('custo'))->toBe(0.0);

    $saida = clfTransferir($this, $origem, $destino, $p, '4', '0');
    expect((float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.transfer_parent_id', $saida->id)->value('l.purchase_price'))->toBe(12.5)
        ->and((float) $saida->final_total)->toBe(50.0);
    $ajuste = S::ajuste($origem, $p, '2');
    $ajuste['products'][0]['unit_price'] = '0';
    $this->post('/stock-adjustments', $ajuste)->assertRedirect();
    expect((float) Transaction::where('business_id', S::BIZ)->where('type', 'stock_adjustment')->latest('id')->value('final_total'))->toBe(25.0);

    S::entrar($this, [...$permissoes, 'view_purchase_price']);
    expect((float) $this->getJson($linha)->json('custo'))->toBe(12.5);
});

it('UC-EST-74 · com a conferência de filial ligada, ninguém exclui ajuste nem ordem de outra filial', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.delete']);
    [$minha, $alheia] = [S::local(), S::local()];
    $p = S::produtoComSaldo($alheia, 10);
    $this->post('/stock-adjustments', S::ajuste($alheia, $p, '1'))->assertRedirect();
    $ajuste = (int) Transaction::where('business_id', S::BIZ)->where('type', 'stock_adjustment')->latest('id')->value('id');
    $ordem = (int) DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $alheia, 'type' => 'production_purchase', 'status' => 'pending', 'mfg_is_final' => 0,
        'transaction_date' => now(), 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);

    $user = S::entrar($this, ['purchase.view', 'purchase.delete', 'manufacturing.access_production'], [$minha]);
    $this->mock(App\Utils\ModuleUtil::class)->shouldIgnoreMissing()->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    $regra = app(App\Services\Loja\RegrasDaLoja::class);
    $regra->definir(S::BIZ, 'conferir_loja_ao_gravar', true);
    $this->delete("/stock-adjustments/{$ajuste}", [], $ajax)->assertJson(['success' => 0]);
    $this->delete("/manufacturing/production/{$ordem}", [], $ajax)->assertJson(['success' => false]);
    expect(S::saldo($p, $alheia))->toBe(9.0)->and(DB::table('transactions')->whereIn('id', [$ajuste, $ordem])->count())->toBe(2);

    $regra->definir(S::BIZ, 'conferir_loja_ao_gravar', false);
    $this->delete("/manufacturing/production/{$ordem}", [], $ajax)->assertJson(['success' => true]);
});

it('UC-EST-75 · lote vencido não entra na fabricação de quem ligou a regra, nem na empresa que vende sem estoque', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'view_purchase_price']);
    $local = S::local();
    clfTransferir($this, $local, S::local(), S::produtoComSaldo($local, 1), '1'); // deixa a sessão no pedido
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $vencido = S::lote($p, $local, 10, 10, ['exp_date' => now()->subDay()->toDateString()], 9);
    $bom = S::lote($p, $local, 3, 10, ['exp_date' => now()->toDateString()], 1);
    EstoqueFixture::setStock($p, 0, $local, 13);
    $casar = function (float $qtd, bool $vendeSemEstoque = false) use ($p, $local): int {
        $ordem = DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $local, 'type' => 'production_sell', 'status' => 'final', 'transaction_date' => now(), 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $linha = App\TransactionSellLine::forceCreate(['transaction_id' => $ordem, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $qtd, 'unit_price' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0]);
        app(App\Utils\TransactionUtil::class)->mapPurchaseSell(['id' => S::BIZ, 'accounting_method' => 'fifo', 'location_id' => $local, 'pos_settings' => ['allow_overselling' => $vendeSemEstoque ? 1 : 0]], [$linha], 'production_purchase');

        return (int) DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $linha->id)->value('purchase_line_id');
    };
    expect($casar(1))->toBe($vencido);

    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'vencido_nao_entra_na_fabricacao', true);
    expect($casar(3))->toBe($bom)
        ->and(fn () => $casar(1))->toThrow(App\Exceptions\PurchaseSellMismatch::class, 'Lote vencido não é usado na fabricação')
        ->and(fn () => $casar(1, true))->toThrow(App\Exceptions\PurchaseSellMismatch::class);
});

it('UC-EST-76 · pelas telas: corrigir o preço da compra e devolver ao fornecedor refazem o custo médio', function () {
    config(['compras.custo_medio_movel' => true]);
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price', 'edit_purchase_price']);
    $local = S::local();
    $f = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $medio = fn () => (float) DB::table('compras_custo_medio')->where('business_id', S::BIZ)->where('variation_id', $p->variationId())->value('custo_medio');
    S::comprar($this, $local, $f, [S::item($p, '10', '10')], '100');
    $compra = S::comprar($this, $local, $f, [S::item($p, '10', '20')], '200');
    expect($medio())->toBe(15.0);

    // O preço certo era 30,00. O desconto de 100 deixa o total como estava: nem assim a correção passa em branco.
    $linha = DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    $corpo = S::compra($local, $f, [S::item($p, '10', '30', ['purchase_line_id' => $linha])], '200', ['ref_no' => $compra->ref_no, 'total_before_tax' => '300', 'discount_type' => 'fixed', 'discount_amount' => '100']);
    $this->put("/purchases/{$compra->id}", $corpo)->assertRedirect();
    expect((float) DB::table('purchase_lines')->where('id', $linha)->value('purchase_price_inc_tax'))->toBe(30.0)->and($medio())->toBe(20.0);

    $this->post('/purchase-return', ['transaction_id' => $compra->id, 'returns' => [$linha => '10'], 'ref_no' => '', 'tax_id' => '', 'tax_amount' => '0', 'tax_percent' => '0'])->assertRedirect();
    expect(S::saldo($p, $local))->toBe(10.0)->and($medio())->toBe(10.0);
});
