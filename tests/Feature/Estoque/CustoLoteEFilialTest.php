<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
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
    // Sem a regra, recebe como sempre recebeu.
    expect((float) $this->getJson($linha)->assertOk()->json('custo'))->toBe(12.5);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'custo_so_para_quem_ve', true);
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

it('UC-EST-77 · mês fechado não muda por nenhuma porta: devolução avulsa, venda, reabrir ordem, sobra, despesa e estoque inicial', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'purchase.delete', 'sell.create', 'sell.update', 'direct_sell.access', 'sell.delete', 'product.opening_stock', 'manufacturing.access_production', 'superadmin', 'view_purchase_price']);
    $local = S::local();
    $f = S::fornecedor();
    $p = S::produtoComSaldo($local, 20);
    $antiga = now()->subDays(20);
    $documento = fn (string $tipo, string $situacao, $quando, array $mais = []): Transaction => Transaction::create($mais + ['business_id' => S::BIZ, 'location_id' => $local, 'type' => $tipo, 'status' => $situacao, 'payment_status' => 'due',
        'transaction_date' => $quando, 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => EstoqueFixture::userId(S::BIZ)]);
    [$venda, $orcamento, $ordem] = [$documento('sell', 'final', $antiga), $documento('sell', 'draft', $antiga), $documento('production_purchase', 'received', $antiga, ['mfg_is_final' => 1])];
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'periodo_fechado_ate', (int) now()->subDays(10)->format('Ymd'));
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'reabrir_ordem_finalizada', true);

    // Pelas telas, com o motivo.
    $devolucao = ['location_id' => $local, 'contact_id' => $f, 'transaction_date' => $antiga->format('d/m/Y H:i'), 'final_total' => '20', 'tax_amount' => '0', 'tax_id' => null,
        'products' => [['product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => '2', 'unit_price' => '10']]];
    $this->post('/purchase-return/save', $devolucao)->assertSessionHasErrors('transaction_date');
    $this->postJson("/manufacturing/production/{$ordem->id}/reabrir")->assertJson(['success' => false])->assertJsonFragment(['msg' => 'O período até '.now()->subDays(10)->format('d/m/Y').' está fechado. Use uma data depois dele.']);
    $this->delete("/pos/{$venda->id}", [], ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['success' => false]);
    $this->putJson("/pos/{$venda->id}", [])->assertJson(['success' => false]);

    // Pelo documento, que é por onde a API, a importação e o estoque inicial passam.
    foreach (['purchase_return' => 'final', 'sell' => 'final', 'opening_stock' => 'received', 'sell_return' => 'final'] as $tipo => $situacao) {
        expect(fn () => $documento($tipo, $situacao, $antiga))->toThrow(DomainException::class, 'está fechado');
    }
    expect(fn () => $venda->fresh()->update(['final_total' => 9]))->toThrow(DomainException::class)
        ->and(fn () => $venda->fresh()->update(['transaction_date' => now()]))->toThrow(DomainException::class)
        ->and(fn () => $orcamento->fresh()->update(['status' => 'final']))->toThrow(DomainException::class)
        ->and(fn () => app(App\Services\Suprimentos\DespesaNoCusto::class)->lancar(S::BIZ, $documento('purchase', 'pending', $antiga)->forceFill(['status' => 'received'])->saveQuietly() ? (int) DB::table('transactions')->max('id') : 0, 'Frete', 10, 'valor', 1))->toThrow(DomainException::class, 'está fechado');

    // Recebimento, observação e orçamento antigo não mexem no estoque; o mês aberto segue normal.
    $venda->fresh()->update(['payment_status' => 'paid', 'additional_notes' => 'pago']);
    $orcamento->fresh()->update(['final_total' => 12]);
    $documento('sell', 'final', now());
    expect($venda->fresh()->payment_status)->toBe('paid')->and((float) $orcamento->fresh()->final_total)->toBe(12.0)->and(S::saldo($p, $local))->toBe(20.0);
    $this->post('/purchase-return/save', ['transaction_date' => now()->format('d/m/Y H:i')] + $devolucao)->assertSessionHasNoErrors();
    expect(S::saldo($p, $local))->toBe(18.0);
});

it('UC-EST-78 · o que está com terceiro ou sem conferência segue no saldo, mas não sai; a perda por ajuste sai', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price', 'superadmin']);
    [$local, $outra] = [S::local(), S::local()];
    $f = S::fornecedor();
    $p = S::produtoComSaldo($local, 10);
    Painel::ligar('material_com_terceiro');
    $mandar = fn (float $q) => Painel::gravar($this, 'deposito/com-terceiros', ['com' => $f, 'produto' => $p->variationId(), 'local' => $local, 'quantidade' => $q, 'motivo' => 'Conserto', 'saiu' => now()->toDateString(), 'volta_ate' => now()->addDay()->toDateString()]);
    $mandar(4)->assertOk();
    $mandar(7)->assertStatus(422); // só 6 livres
    $transferir = fn (string $q) => $this->post('/stock-transfers', S::transferencia($local, $outra, $p, $q));
    $transferir('7');
    expect(S::saldo($p, $local))->toBe(10.0);
    $transferir('6');
    expect([S::saldo($p, $local), S::saldo($p, $outra)])->toBe([4.0, 6.0]);
    $id = array_key_first(Painel::linhas($this, 'deposito/com-terceiros'));
    Painel::agir($this, 'deposito/com-terceiros', $id, 'voltou', ['quantidade' => 5])->assertStatus(422);
    Painel::agir($this, 'deposito/com-terceiros', $id, 'voltou', ['quantidade' => 3])->assertOk();
    $transferir('3');
    expect(S::saldo($p, $local))->toBe(1.0)->and(Painel::linhas($this, 'deposito/com-terceiros')[$id])->toMatchArray(['resta' => 1, 'voltou' => 3]);

    // Compra de antes da data não trava; a de hoje espera a conferência.
    $novo = EstoqueFixture::singleProduct(S::BIZ);
    $regras = app(RegrasDeSuprimentos::class);
    $regras->definir(S::BIZ, 'conferencia_no_recebimento', true);
    $regras->definir(S::BIZ, 'bloquear_ate_conferir', (int) now()->format('Ymd'));
    S::comprar($this, $local, $f, [S::item($novo, '5')], '50', ['transaction_date' => now()->subDays(2)->format('Y-m-d H:i')]);
    $hoje = S::comprar($this, $local, $f, [S::item($novo, '5')], '50');
    $this->post('/stock-transfers', S::transferencia($local, $outra, $novo, '6'));
    expect(S::saldo($novo, $local))->toBe(10.0);
    $this->post('/stock-transfers', S::transferencia($local, $outra, $novo, '5'));
    $this->post('/stock-adjustments', S::ajuste($local, $novo, '1'));
    expect(S::saldo($novo, $local))->toBe(4.0);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $hoje->id)->value('id');
    app(Modules\Compras\Services\InspecaoDoRecebimento::class)->registrar(S::BIZ, (int) $hoje->id, (int) auth()->id(), [$linha => ['aprovada' => 5, 'reprovada' => 0]]);
    $this->post('/stock-transfers', S::transferencia($local, $outra, $novo, '4'));
    expect(S::saldo($novo, $local))->toBe(0.0);
});

it('UC-EST-79 · prazo por fornecedor se grava na tela e a reposição conta com ele; custo médio liga por empresa', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price', 'superadmin']);
    Painel::ligar('prazo_do_fornecedor', 'custo_medio_movel');
    $local = S::local();
    $f = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $prazo = ['fornecedor' => $f, 'produto' => $p->variationId(), 'dias' => 9];
    Painel::gravar($this, 'planejamento/prazos', ['dias' => 1.5] + $prazo)->assertStatus(422);
    Painel::gravar($this, 'planejamento/prazos', $prazo)->assertOk();
    Painel::gravar($this, 'planejamento/prazos', $prazo)->assertStatus(422);
    expect((int) DB::table('compras_prazo_fornecedor')->where('business_id', S::BIZ)->where('product_id', $p->productId)->where('contact_id', $f)->value('dias'))->toBe(9);
    $id = array_key_first(Painel::linhas($this, 'planejamento/prazos'));
    Painel::agir($this, 'planejamento/prazos', $id, 'mudar', ['dias' => 12])->assertOk();
    expect(Painel::linhas($this, 'planejamento/prazos')[$id])->toMatchArray(['dias' => 12, 'situacao' => ['Sem pedido medido', 'neutral']]);

    S::comprar($this, $local, $f, [S::item($p, '10', '10')], '100');
    S::comprar($this, $local, $f, [S::item($p, '10', '20')], '200');
    expect(Painel::linhas($this, 'custos/medio')[$p->variationId()])->toMatchArray(['medio' => 15, 'antes' => 10, 'saldo' => 20, 'valor' => 300, 'mudou' => 'Compra']);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'custo_medio_movel', null);
    S::comprar($this, $local, $f, [S::item($p, '10', '90')], '900');
    expect((float) DB::table('compras_custo_medio')->where('variation_id', $p->variationId())->value('custo_medio'))->toBe(15.0);
});

it('UC-PURCRE-25 · o câmbio só é pedido na empresa que compra em outra moeda e ligou a regra', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'view_purchase_price']);
    $cambio = function (): mixed {
        $valor = 'tela não abriu';
        $this->get('/purchases/create')->assertInertia(function (Inertia\Testing\AssertableInertia $i) use (&$valor) {
            $valor = $i->toArray()['props']['cambio'];
        });

        return $valor;
    };
    DB::table('business')->where('id', S::BIZ)->update(['purchase_in_diff_currency' => 1, 'purchase_currency_id' => DB::table('currencies')->value('id'), 'p_exchange_rate' => 5.5]);
    expect($cambio())->toBeNull();
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'cambio_na_compra', true);
    expect($cambio())->toBe(5.5);
    DB::table('business')->where('id', S::BIZ)->update(['purchase_in_diff_currency' => 0]);
    expect($cambio())->toBeNull();
});

it('UC-EST-83 · na empresa que esconde o custo, a lista, o detalhe e a impressão da transferência e do ajuste não mandam o valor a quem não vê', function () {
    $permissoes = ['purchase.view', 'purchase.create', 'stock_adjustment.create'];
    S::entrar($this, [...$permissoes, 'view_purchase_price']);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10, 13.57);
    $saida = clfTransferir($this, $local, S::local(), $p, '3', '13.57', 'completed', 40.71);
    $corpo = S::ajuste($local, $p, '1');
    $corpo['products'][0]['unit_price'] = '13.57';
    $this->post('/stock-adjustments', $corpo)->assertRedirect();
    $ajuste = Transaction::where('business_id', S::BIZ)->where('type', 'stock_adjustment')->latest('id')->firstOrFail();
    // Tudo o que as cinco portas mandam ao navegador, junto.
    $recebido = function () use ($saida, $ajuste): string {
        $lista = fn (string $uri, int $id): string => (string) json_encode(collect($this->get($uri)->assertOk()->viewData('page')['props']['rows'])->firstWhere('id', $id));

        return implode('|', [$lista('/stock-transfers', $saida->id), $lista('/stock-adjustments', $ajuste->id), $this->get("/stock-transfers/{$saida->id}")->assertOk()->getContent(),
            $this->get("/stock-adjustments/{$ajuste->id}")->assertOk()->getContent(), $this->getJson("/stock-transfers/print/{$saida->id}")->assertJson(['success' => 1])->json('receipt.html_content')]);
    };
    $custo = '/40[.,]71|13[.,]57/';
    S::entrar($this, $permissoes);
    expect($recebido())->toMatch($custo); // sem a regra, como sempre foi
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'custo_so_para_quem_ve', true);
    expect($recebido())->not->toMatch($custo)->toContain($saida->ref_no);
    S::entrar($this, [...$permissoes, 'view_purchase_price']);
    expect($this->getJson("/stock-transfers/print/{$saida->id}")->json('receipt.html_content'))->toMatch('/40[.,]71/');
});

it('UC-EST-83 · a edição antiga da transferência também não leva o custo no código da página, e salvar por ela grava o certo', function () {
    $permissoes = ['purchase.view', 'purchase.create', 'purchase.update'];
    S::entrar($this, [...$permissoes, 'view_purchase_price']);
    [$origem, $destino] = [S::local(), S::local()];
    $p = S::produtoComSaldo($origem, 10, 13.57);
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => 13.57, 'dpp_inc_tax' => 13.57]);
    $saida = clfTransferir($this, $origem, $destino, $p, '3', '13.57', 'pending', 40.71);
    $recebido = fn (): string => $this->get("/stock-transfers/{$saida->id}/edit?classico=1")->assertOk()->getContent()
        .$this->post('/stock-adjustments/get_product_row', ['row_index' => 0, 'variation_id' => $p->variationId(), 'location_id' => $origem, 'type' => 'stock_transfer'], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'custo_so_para_quem_ve', true);
    expect($recebido())->toMatch('/40[.,]71/')->toMatch('/13[.,]57/');
    S::entrar($this, $permissoes);
    expect($recebido())->not->toMatch('/40[.,]71|13[.,]57/')->toContain($saida->ref_no);

    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $saida->id)->value('id');
    $corpo = S::transferencia($origem, $destino, $p, '4', 'pending');
    $corpo['products'][0] = ['transaction_sell_lines_id' => $linha, 'unit_price' => '0'] + $corpo['products'][0];
    $this->put("/stock-transfers/{$saida->id}", ['final_total' => '0'] + $corpo)->assertRedirect();
    expect((float) $saida->fresh()->final_total)->toEqualWithDelta(54.28, 0.001);
});

it('UC-EST-85 · o imposto do lote viaja com a mercadoria: transferir não muda o valor do estoque nas consultas', function () {
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'transferencia_pelo_custo_do_lote', true);
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price']);
    [$origem, $destino] = [S::local(), S::local()];
    $p = EstoqueFixture::singleProduct(S::BIZ);
    foreach ([[10, 1, 5], [20, 2, 2]] as [$custo, $imposto, $dias]) {
        S::lote($p, $origem, 10, $custo, ['item_tax' => $imposto, 'purchase_price_inc_tax' => $custo + $imposto], $dias);
    }
    EstoqueFixture::setStock($p, 0, $origem, 20);
    $valor = fn (): float => round((float) app(\App\Services\Estoque\ConsultasDeEstoque::class)->naData(S::BIZ, null, now()->toDateString())->where('variation_id', $p->variationId())->sum('valor'), 2);
    expect($valor())->toBe(330.0);
    clfTransferir($this, $origem, $destino, $p, '12', '20', 'completed', 240);
    // Saem 10 de 11,00 e 2 de 22,00.
    expect($valor())->toEqualWithDelta(330.0, 0.01)->and(clfValor($p))->toEqualWithDelta(330.0, 0.01);
});

it('UC-EST-86 · a conferência que devolve ao fornecedor refaz o custo médio, e religar a regra recomeça do que há no estoque', function () {
    $regras = app(\App\Services\Suprimentos\AntesDeLigarRegra::class);
    $regras->mudar(S::BIZ, 'custo_medio_movel', true, null);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'conferencia_no_recebimento', true);
    $quem = S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price']);
    $local = S::local();
    $f = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $medio = fn (): float => (float) DB::table('compras_custo_medio')->where('business_id', S::BIZ)->where('variation_id', $p->variationId())->value('custo_medio');
    S::comprar($this, $local, $f, [S::item($p, '10', '10')], '100');
    $compra = S::comprar($this, $local, $f, [S::item($p, '10', '20')], '200');
    expect($medio())->toBe(15.0);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    app(\Modules\Compras\Services\InspecaoDoRecebimento::class)->registrar(S::BIZ, (int) $compra->id, (int) $quem->id, [$linha => ['aprovada' => '5', 'reprovada' => '5', 'motivo' => 'amassado']]);
    // Restam 10 de 10,00 e 5 de 20,00: 200,00 em 15 peças.
    expect(S::saldo($p, $local))->toBe(15.0)->and($medio())->toEqualWithDelta(13.3333, 0.0001);

    // Desligada, a compra de 15 a 40,00 passa sem contar. Religada, vale o que há: 800,00 em 30 peças.
    $regras->mudar(S::BIZ, 'custo_medio_movel', false, null);
    S::comprar($this, $local, $f, [S::item($p, '15', '40')], '600');
    expect($medio())->toEqualWithDelta(13.3333, 0.0001);
    $regras->mudar(S::BIZ, 'custo_medio_movel', true, null);
    expect($medio())->toEqualWithDelta(26.6667, 0.0001);
    S::comprar($this, $local, $f, [S::item($p, '10', '10')], '100');
    expect($medio())->toEqualWithDelta(22.5, 0.0001);
});

it('UC-EST-87 · câmbio zero ou negativo não grava compra', function (string $cambio) {
    S::entrar($this, ['purchase.view', 'purchase.create', 'view_purchase_price']);
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $local = S::local();
    $antes = DB::table('transactions')->where('business_id', S::BIZ)->count();
    $this->postJson('/purchases', S::compra($local, S::fornecedor(), [S::item($p, '2', '10')], '20', ['exchange_rate' => $cambio]))->assertUnprocessable()->assertJsonValidationErrors('exchange_rate');
    expect(DB::table('transactions')->where('business_id', S::BIZ)->count())->toBe($antes)->and(S::saldo($p, $local))->toBe(0.0);
})->with(['0', '-1']);

it('UC-EST-88 · o custo que a transferência, o ajuste e a devolução sugerem é o da última compra recebida, não o de um pedido nem de uma compra que não chegou', function (string $tipo, string $situacao) {
    $permissoes = ['purchase.view', 'purchase.create', 'stock_adjustment.create'];
    S::entrar($this, [...$permissoes, 'view_purchase_price']);
    [$origem, $destino] = [S::local(), S::local()];
    $p = S::produtoComSaldo($origem, 10, 269.5);
    $espera = S::lote($p, $origem, 5, 10);
    DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', $espera)->value('transaction_id'))->update(['type' => $tipo, 'status' => $situacao]);
    $linha = "/stock-transfers/produto-linha?variation_id={$p->variationId()}&location_id={$origem}";
    $antiga = fn (string $uri): string => $this->post($uri, ['row_index' => 0, 'variation_id' => $p->variationId(), 'location_id' => $origem, 'type' => 'stock_transfer'], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
    expect((float) $this->getJson($linha)->assertOk()->json('custo'))->toBe(269.5)
        ->and($antiga('/stock-adjustments/get_product_row'))->toMatch('/269[.,]50/')
        ->and($antiga('/purchase-return/get_product_row'))->toMatch('/269[.,]50/');

    // Quem não vê o custo grava o mesmo valor, preenchido pelo servidor.
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'custo_so_para_quem_ve', true);
    S::entrar($this, $permissoes);
    $saida = clfTransferir($this, $origem, $destino, $p, '2', '0');
    $ajuste = S::ajuste($origem, $p, '1');
    $ajuste['products'][0]['unit_price'] = '0';
    $this->post('/stock-adjustments', $ajuste)->assertRedirect();
    expect((float) $saida->final_total)->toBe(539.0)
        ->and((float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.transfer_parent_id', $saida->id)->value('l.purchase_price'))->toBe(269.5)
        ->and((float) Transaction::where('business_id', S::BIZ)->where('type', 'stock_adjustment')->latest('id')->value('final_total'))->toBe(269.5);
})->with(['compra pendente' => ['purchase', 'pending'], 'compra pedida' => ['purchase', 'ordered'], 'pedido de compra' => ['purchase_order', 'ordered'], 'requisição' => ['purchase_requisition', 'ordered'], 'transferência a caminho' => ['purchase_transfer', 'in_transit']]);

it('UC-EST-88 · sem nenhuma compra recebida, vale o custo do cadastro, não o da compra que não chegou', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'view_purchase_price']);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    EstoqueFixture::setStock($p, 0, $local, 3);
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => 42, 'dpp_inc_tax' => 42]);
    $custo = fn (): float => (float) $this->getJson("/stock-transfers/produto-linha?variation_id={$p->variationId()}&location_id={$local}")->assertOk()->json('custo');
    expect($custo())->toBe(42.0);
    DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', S::lote($p, $local, 5, 10))->value('transaction_id'))->update(['status' => 'pending']);
    expect($custo())->toBe(42.0);
});

it('UC-EST-89 · compra que não chegou não troca o custo do cadastro, que vai para a ordem e a perda; ao ser recebida, troca', function (string $porta) {
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price'], null, ['enable_editing_product_from_purchase' => 1]);
    $local = S::local();
    $fornecedor = S::fornecedor();
    $p = S::produtoComSaldo($local, 10, 269.5);
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => 269.5, 'dpp_inc_tax' => 269.5, 'default_sell_price' => 400, 'sell_price_inc_tax' => 400, 'profit_percent' => 48.42]);
    $cadastro = fn (): array => array_map(fn ($v) => round((float) $v, 2), (array) DB::table('variations')->where('id', $p->variationId())->first(['default_purchase_price', 'dpp_inc_tax', 'sell_price_inc_tax']));

    $compra = S::comprar($this, $local, $fornecedor, [S::item($p, '5', '10', ['default_sell_price' => '450'])], '50', ['status' => 'pending']);
    // O preço de venda digitado vale já; o custo espera a mercadoria.
    expect($cadastro())->toBe(['default_purchase_price' => 269.5, 'dpp_inc_tax' => 269.5, 'sell_price_inc_tax' => 450.0]);

    if ($porta === 'situação') {
        $this->postJson('/purchases/update-status', ['purchase_id' => $compra->id, 'status' => 'received'])->assertOk()->assertJson(['success' => 1]);
    } else {
        $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
        $this->put("/purchases/{$compra->id}", S::compra($local, $fornecedor, [S::item($p, '5', '10', ['purchase_line_id' => $linha])], '50', ['ref_no' => $compra->ref_no]));
    }
    expect(DB::table('transactions')->where('id', $compra->id)->value('status'))->toBe('received')
        ->and($cadastro())->toBe(['default_purchase_price' => 10.0, 'dpp_inc_tax' => 10.0, 'sell_price_inc_tax' => 450.0]);
})->with(['situação', 'editar']);

it('UC-EST-89 · sem "Editar produto direto na compra", receber não mexe no cadastro', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price'], null, ['enable_editing_product_from_purchase' => 0]);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10, 269.5);
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => 269.5, 'dpp_inc_tax' => 269.5]);
    $compra = S::comprar($this, $local, S::fornecedor(), [S::item($p, '5', '10')], '50', ['status' => 'pending']);
    $this->postJson('/purchases/update-status', ['purchase_id' => $compra->id, 'status' => 'received'])->assertOk()->assertJson(['success' => 1]);
    expect(round((float) DB::table('variations')->where('id', $p->variationId())->value('dpp_inc_tax'), 2))->toBe(269.5);
});
