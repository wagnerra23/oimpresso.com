<?php

declare(strict_types=1);

use App\Business;
use App\Services\Estoque\PortaDoMovimento;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\SuprimentosFixture as S;

/**
 * US-ESTOQUE-006: o que o formulário manda é conferido no servidor antes de mexer no saldo, na compra, no
 * pedido, na requisição, no ajuste, na transferência e na ordem de fabricação.
 *
 * Contrato: memory/requisitos/Estoque/SPEC.md §US-ESTOQUE-006, casos UC-EST-29 a UC-EST-39
 * (resources/js/Pages/Estoque/Movimentacao.casos.md). Todos passam pelas rotas que as telas usam, com as
 * empresas fictícias 98 e 99 (ADR 0358). Os casos que recusam têm o controle positivo ao lado: o mesmo
 * corpo, só que certo, grava.
 *
 * @covers-us US-ESTOQUE-006
 */
uses(DatabaseTransactions::class);

const PORTA_COMPRA = ['purchase.view', 'purchase.create', 'purchase.update', 'purchase.delete'];
const PORTA_PEDIDO = ['purchase_order.create', 'purchase_order.update', 'purchase_requisition.create'];
const PORTA_AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
});

function portaLinhaDaCompra(int $compraId): int
{
    return (int) DB::table('purchase_lines')->where('transaction_id', $compraId)->value('id');
}

function portaConta(string $tipo, int $local): int
{
    return DB::table('transactions')->where('type', $tipo)->where('location_id', $local)->count();
}

/** Corpo do POST /purchase-order. */
function portaPedido(int $local, int $fornecedor, array $itens, string $total): array
{
    return S::compra($local, $fornecedor, $itens, $total, [
        'transaction_date' => now()->format('d/m/Y H:i'),
        'delivery_date' => now()->addDays(5)->format('d/m/Y H:i'),
    ]);
}

/** Pedido gravado direto (fora do código testado): devolve o id do pedido e o da linha. */
function portaPedidoGravado(int $local, int $fornecedor, EstoqueProduto $p, float $qtd): array
{
    $pedido = (int) DB::table('transactions')->insertGetId([
        'business_id' => S::BIZ, 'location_id' => $local, 'type' => 'purchase_order', 'status' => 'ordered',
        'contact_id' => $fornecedor, 'transaction_date' => now(), 'total_before_tax' => $qtd * 10, 'final_total' => $qtd * 10,
        'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $pedido, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $qtd,
        'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0,
    ]);

    return [$pedido, $linha];
}

/** Produto acabado com receita de 2 do insumo por unidade: [acabado, insumo, id do insumo na receita]. */
function portaReceita(int $local, float $saldoDoInsumo): array
{
    $acabado = EstoqueFixture::singleProduct(S::BIZ);
    $insumo = S::produtoComSaldo($local, $saldoDoInsumo);
    DB::table('variations')->where('id', $insumo->variationId())->update(['default_purchase_price' => 10, 'dpp_inc_tax' => 10]);
    $receita = DB::table('mfg_recipes')->insertGetId([
        'product_id' => $acabado->productId, 'variation_id' => $acabado->variationId(), 'ingredients_cost' => 20,
        'final_price' => 20, 'total_quantity' => 1, 'waste_percent' => 0, 'extra_cost' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $ingrediente = (int) DB::table('mfg_recipe_ingredients')->insertGetId([
        'mfg_recipe_id' => $receita, 'variation_id' => $insumo->variationId(), 'quantity' => 2, 'waste_percent' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$acabado, $insumo, $ingrediente];
}

// ─── UC-EST-29 · a tela de compra só alcança compra ─────────────────────────

it('UC-EST-29 · excluir pela tela de compra com o número de uma venda não apaga a venda', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10);
    $venda = EstoqueFixture::saleWithLine($p, 0, $local, 2);

    $this->delete('/purchases/'.$venda['transaction_id'], [], PORTA_AJAX)->assertNotFound();

    expect(DB::table('transactions')->where('id', $venda['transaction_id'])->exists())->toBeTrue();
});

it('UC-EST-29 · editar pela tela de compra com o número de uma venda não muda a venda', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10);
    $venda = EstoqueFixture::saleWithLine($p, 0, $local, 2);
    $antes = (array) DB::table('transactions')->where('id', $venda['transaction_id'])->first();

    $corpo = S::compra($local, S::fornecedor(), [S::item($p, '1')], '10', ['_method' => 'PUT']);
    $this->post('/purchases/'.$venda['transaction_id'], $corpo)->assertNotFound();

    expect((array) DB::table('transactions')->where('id', $venda['transaction_id'])->first())->toBe($antes);
});

it('UC-EST-29 · controle: excluir a própria compra apaga a compra e tira o saldo', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $compra = S::comprar($this, $local, S::fornecedor(), [S::item($p, '5')], '50');

    $this->delete('/purchases/'.$compra->id, [], PORTA_AJAX)->assertOk();

    expect(DB::table('transactions')->where('id', $compra->id)->exists())->toBeFalse()
        ->and(S::saldo($p, $local))->toBe(0.0);
});

// ─── UC-EST-30 · filial, fornecedor e produto são da empresa ────────────────

it('UC-EST-30 · compra em filial, com fornecedor ou produto de outra empresa não grava nem mexe em saldo', function (string $troca) {
    S::entrar($this, PORTA_COMPRA);
    $local = $troca === 'filial' ? S::local(S::VIZINHA) : S::local();
    $p = EstoqueFixture::singleProduct($troca === 'produto' ? S::VIZINHA : S::BIZ);
    $corpo = S::compra($local, S::fornecedor($troca === 'fornecedor' ? S::VIZINHA : S::BIZ), [S::item($p, '3')], '30');

    $this->post('/purchases', $corpo);

    expect(S::compraGravada($corpo['ref_no']))->toBeNull()
        ->and(S::saldo($p, $local))->toBe(0.0);
})->with(['filial', 'fornecedor', 'produto']);

it('UC-EST-30 · pedido em filial, com fornecedor ou produto de outra empresa não grava', function (string $troca) {
    S::entrar($this, PORTA_PEDIDO);
    $p = EstoqueFixture::singleProduct($troca === 'produto' ? S::VIZINHA : S::BIZ);
    $corpo = portaPedido(
        S::local($troca === 'filial' ? S::VIZINHA : S::BIZ),
        S::fornecedor($troca === 'fornecedor' ? S::VIZINHA : S::BIZ),
        [S::item($p, '3')],
        '30'
    );

    $this->post('/purchase-order', $corpo);

    expect(S::compraGravada($corpo['ref_no']))->toBeNull();
})->with(['filial', 'fornecedor', 'produto']);

it('UC-EST-30 · controle: o pedido certo grava e não mexe no saldo', function () {
    S::entrar($this, PORTA_PEDIDO);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $corpo = portaPedido($local, S::fornecedor(), [S::item($p, '3')], '30');

    $this->post('/purchase-order', $corpo);

    expect(S::compraGravada($corpo['ref_no']))->not->toBeNull(json_encode(session('status')))
        ->and(S::saldo($p, $local))->toBe(0.0);
});

it('UC-EST-30 · editar a compra com fornecedor de outra empresa mantém o fornecedor gravado', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $fornecedor = S::fornecedor();
    $compra = S::comprar($this, $local, $fornecedor, [S::item($p, '5')], '50');
    $item = S::item($p, '6', '10', ['purchase_line_id' => portaLinhaDaCompra((int) $compra->id)]);

    $this->post('/purchases/'.$compra->id, S::compra($local, S::fornecedor(S::VIZINHA), [$item], '60', ['_method' => 'PUT']));

    expect((int) DB::table('transactions')->where('id', $compra->id)->value('contact_id'))->toBe($fornecedor)
        ->and(S::saldo($p, $local))->toBe(5.0);
});

it('UC-EST-30 · ajuste com filial ou produto de outra empresa não mexe em nenhum saldo', function (string $troca) {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $localVizinho = S::local(S::VIZINHA);
    $meu = S::produtoComSaldo($local, 10);
    $vizinho = S::produtoComSaldo($localVizinho, 10, 10, S::VIZINHA);

    $this->post('/stock-adjustments', match ($troca) {
        'filial' => S::ajuste($localVizinho, $meu, '3'),
        'produto' => S::ajuste($local, $vizinho, '3'),
        'os dois' => S::ajuste($localVizinho, $vizinho, '3'),
    });

    expect([S::saldo($meu, $local), S::saldo($meu, $localVizinho), S::saldo($vizinho, $local), S::saldo($vizinho, $localVizinho)])
        ->toBe([10.0, 0.0, 0.0, 10.0]);
})->with(['filial', 'produto', 'os dois']);

it('UC-EST-30 · transferência de ou para filial de outra empresa não mexe em nenhum saldo', function (string $lado) {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $vizinho = S::local(S::VIZINHA);
    $p = S::produtoComSaldo($local, 10);

    $this->post('/stock-transfers', $lado === 'destino' ? S::transferencia($local, $vizinho, $p, '3') : S::transferencia($vizinho, $local, $p, '3'));

    expect([S::saldo($p, $local), S::saldo($p, $vizinho)])->toBe([10.0, 0.0]);
})->with(['origem', 'destino']);

// ─── UC-EST-31 · a quantidade entra e volta exata ───────────────────────────

it('UC-EST-31 · compra de 2,125 entra 2,125 no saldo, igual ao lote', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);

    $compra = S::comprar($this, $local, S::fornecedor(), [S::item($p, '2,125')], '21,25');

    expect((float) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('quantity'))->toBe(2.125)
        ->and(S::saldo($p, $local))->toBe(2.125);
});

it('UC-EST-31 · compra pendente de 2,125 marcada como recebida entra 2,125, e repetir não soma de novo', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $compra = S::comprar($this, $local, S::fornecedor(), [S::item($p, '2,125')], '21,25', ['status' => 'pending']);
    expect(S::saldo($p, $local))->toBe(0.0);

    $this->post('/purchases/update-status', ['purchase_id' => $compra->id, 'status' => 'received'], PORTA_AJAX);
    $this->post('/purchases/update-status', ['purchase_id' => $compra->id, 'status' => 'received'], PORTA_AJAX);

    expect(S::saldo($p, $local))->toBe(2.125);
});

it('UC-EST-31 · excluir um ajuste de 2,125 devolve exatamente o que ele tirou', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10);

    $this->post('/stock-adjustments', S::ajuste($local, $p, '2,125'));
    expect(S::saldo($p, $local))->toBe(7.875);

    $ajuste = DB::table('transactions')->where('type', 'stock_adjustment')->where('location_id', $local)->value('id');
    $this->delete('/stock-adjustments/'.$ajuste, [], PORTA_AJAX);

    expect(S::saldo($p, $local))->toBe(10.0);
});

// ─── UC-EST-32 · quantidade maior que zero e custo não negativo ─────────────

it('UC-EST-32 · compra com quantidade negativa, zero ou custo negativo não grava', function (string $qtd, string $custo) {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10);
    $corpo = S::compra($local, S::fornecedor(), [S::item($p, $qtd, $custo)], (string) ((int) $qtd * (int) $custo));

    $this->post('/purchases', $corpo);

    expect(S::compraGravada($corpo['ref_no']))->toBeNull()
        ->and(S::saldo($p, $local))->toBe(10.0);
})->with([['-3', '10'], ['0', '10'], ['1', '-5']]);

it('UC-EST-32 · pedido e requisição com quantidade negativa ou zero não gravam', function (string $qtd) {
    S::entrar($this, PORTA_PEDIDO);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);

    $this->post('/purchase-order', portaPedido($local, S::fornecedor(), [S::item($p, $qtd)], '30'));
    $this->post('/purchase-requisition', ['location_id' => $local, 'purchases' => [
        ['product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $qtd],
    ]]);

    expect([portaConta('purchase_order', $local), portaConta('purchase_requisition', $local)])->toBe([0, 0]);
})->with(['-3', '0']);

it('UC-EST-32 · ajuste e transferência com quantidade negativa ou zero não mexem no saldo', function (string $qtd) {
    S::entrar($this, PORTA_COMPRA);
    $origem = S::local();
    $destino = S::local();
    $p = S::produtoComSaldo($origem, 10);

    $this->post('/stock-adjustments', S::ajuste($origem, $p, $qtd));
    $this->post('/stock-transfers', S::transferencia($origem, $destino, $p, $qtd));

    expect([S::saldo($p, $origem), S::saldo($p, $destino)])->toBe([10.0, 0.0])
        ->and([portaConta('stock_adjustment', $origem), portaConta('sell_transfer', $origem)])->toBe([0, 0]);
})->with(['-3', '0']);

// ─── UC-EST-33 · o segundo clique não grava de novo ─────────────────────────

it('UC-EST-33 · clique duplo em compra, ajuste e transferência grava uma vez só', function (string $tela) {
    S::entrar($this, PORTA_COMPRA);
    $a = S::local();
    $b = S::local();
    $p = S::produtoComSaldo($a, 10);
    [$rota, $corpo, $tipo, $saldo] = match ($tela) {
        // Sem número de referência: cada envio geraria o seu, e nada no banco impediria a repetição.
        'compra' => ['/purchases', S::compra($a, S::fornecedor(), [S::item($p, '3')], '30', ['ref_no' => '']), 'purchase', 13.0],
        'ajuste' => ['/stock-adjustments', S::ajuste($a, $p, '3'), 'stock_adjustment', 7.0],
        'transferência' => ['/stock-transfers', S::transferencia($a, $b, $p, '3'), 'sell_transfer', 7.0],
    };
    $antes = portaConta($tipo, $a);

    $this->post($rota, $corpo);
    $this->post($rota, $corpo);

    expect(portaConta($tipo, $a) - $antes)->toBe(1)
        ->and(S::saldo($p, $a))->toBe($saldo);
})->with(['compra', 'ajuste', 'transferência']);

it('UC-EST-33 · clique duplo na ordem de fabricação produz e consome uma vez só', function () {
    S::entrar($this, ['manufacturing.access_production', 'manufacturing.access_recipe', 'superadmin']);
    $local = S::local();
    [$acabado, $insumo, $ingrediente] = portaReceita($local, 20);
    $ordem = [
        'transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $local, 'final_total' => '60',
        'variation_id' => $acabado->variationId(), 'quantity' => '3', 'finalize' => 1,
        'ingredients' => [$ingrediente => ['quantity' => '6']],
    ];

    $this->post('/manufacturing/production', $ordem);
    $this->post('/manufacturing/production', $ordem);

    expect([S::saldo($acabado, $local), S::saldo($insumo, $local)])->toBe([3.0, 14.0]);
});

it('UC-EST-33 · controle: o envio recusado pode ser refeito na hora, e um envio diferente passa', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10);

    $this->post('/stock-adjustments', S::ajuste($local, $p, '13')); // mais que o saldo: recusado
    EstoqueFixture::setStock($p, 0, $local, 20);
    S::lote($p, $local, 10);
    $this->post('/stock-adjustments', S::ajuste($local, $p, '13'));
    expect(S::saldo($p, $local))->toBe(7.0);

    $this->post('/stock-adjustments', S::ajuste($local, $p, '2'));
    expect(S::saldo($p, $local))->toBe(5.0);
});

// ─── UC-EST-34 e 35 · a devolução ao fornecedor segura o que já saiu ────────

it('UC-EST-34 · compra de 5 com 4 devolvidos não pode ser reduzida para 2', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $fornecedor = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $compra = S::comprar($this, $local, $fornecedor, [S::item($p, '5')], '50');
    $linha = portaLinhaDaCompra((int) $compra->id);
    $this->post('/purchase-return', ['transaction_id' => $compra->id, 'returns' => [$linha => '4']]);
    expect(S::saldo($p, $local))->toBe(1.0);

    $editar = fn (string $qtd, string $total) => $this->post('/purchases/'.$compra->id, S::compra(
        $local, $fornecedor, [S::item($p, $qtd, '10', ['purchase_line_id' => $linha])], $total, ['_method' => 'PUT']
    ));
    $editar('2', '20');
    expect(S::saldo($p, $local))->toBe(1.0)
        ->and((float) DB::table('purchase_lines')->where('id', $linha)->value('quantity'))->toBe(5.0);

    // Controle: até o devolvido pode.
    $editar('4', '40');
    expect(S::saldo($p, $local))->toBe(0.0);
});

it('UC-EST-35 · o insumo já usado na fabricação não pode ser devolvido ao fornecedor', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $compra = S::comprar($this, $local, S::fornecedor(), [S::item($p, '5')], '50');
    $linha = portaLinhaDaCompra((int) $compra->id);
    DB::table('purchase_lines')->where('id', $linha)->update(['mfg_quantity_used' => 4]);
    EstoqueFixture::setStock($p, 0, $local, 1);

    $this->post('/purchase-return', ['transaction_id' => $compra->id, 'returns' => [$linha => '5']]);
    expect(S::saldo($p, $local))->toBe(1.0);

    // Controle: o que sobrou do lote pode.
    $this->post('/purchase-return', ['transaction_id' => $compra->id, 'returns' => [$linha => '1']]);
    expect(S::saldo($p, $local))->toBe(0.0);
});

// ─── UC-EST-36 · excluir a compra reabre o pedido ───────────────────────────

it('UC-EST-36 · excluir a compra feita de um pedido faz o pedido voltar a esperar a mercadoria', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $fornecedor = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    [$pedido, $linha] = portaPedidoGravado($local, $fornecedor, $p, 5);
    $compra = S::comprar($this, $local, $fornecedor, [S::item($p, '5', '10', ['purchase_order_line_id' => $linha])], '50', ['purchase_order_ids' => [$pedido]]);
    expect(DB::table('transactions')->where('id', $pedido)->value('status'))->toBe('completed');

    $this->delete('/purchases/'.$compra->id, [], PORTA_AJAX);

    expect(S::saldo($p, $local))->toBe(0.0)
        ->and((float) DB::table('purchase_lines')->where('id', $linha)->value('po_quantity_purchased'))->toBe(0.0)
        ->and(DB::table('transactions')->where('id', $pedido)->value('status'))->toBe('ordered');
});

// ─── UC-EST-37 · o total fecha com os itens ─────────────────────────────────

it('UC-EST-37 · compra e pedido de 3 x 10 com total 1 são recusados', function () {
    S::entrar($this, array_merge(PORTA_COMPRA, PORTA_PEDIDO));
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $compra = S::compra($local, S::fornecedor(), [S::item($p, '3')], '1');
    $pedido = portaPedido($local, S::fornecedor(), [S::item($p, '3')], '1');

    $this->post('/purchases', $compra);
    $this->post('/purchase-order', $pedido);

    expect(S::compraGravada($compra['ref_no']))->toBeNull()
        ->and(S::compraGravada($pedido['ref_no']))->toBeNull()
        ->and(S::saldo($p, $local))->toBe(0.0);
});

it('UC-EST-37 · o valor do ajuste é a soma dos itens, não o que veio da tela', function () {
    S::entrar($this, PORTA_COMPRA);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10);

    $this->post('/stock-adjustments', S::ajuste($local, $p, '3', ['final_total' => '9999']));

    expect((float) DB::table('transactions')->where('type', 'stock_adjustment')->where('location_id', $local)->value('final_total'))->toBe(30.0);
});

it('UC-EST-37 · desconto, imposto, frete e despesa entram na conta; diferença só de arredondamento passa', function (array $corpo, bool $passa) {
    $item = ['quantity' => '3', 'purchase_price_inc_tax' => '10'];
    $dados = $corpo + ['purchases' => [$item], 'discount_type' => 'fixed', 'discount_amount' => '0', 'tax_amount' => '0', 'shipping_charges' => '0'];

    $conferir = fn () => app(PortaDoMovimento::class)->totalDaCompra($dados);

    $passa ? expect($conferir())->not->toThrow(Exception::class) : expect($conferir)->toThrow(Illuminate\Validation\ValidationException::class);
})->with([
    'soma exata' => [['final_total' => '30'], true],
    'desconto de 10%, imposto 2 e frete 5' => [['discount_type' => 'percentage', 'discount_amount' => '10', 'tax_amount' => '2', 'shipping_charges' => '5', 'final_total' => '34'], true],
    'um centavo de arredondamento' => [['final_total' => '30,01'], true],
    'um real a menos' => [['final_total' => '29'], false],
]);

// ─── UC-EST-38 · a filial é uma das que o usuário pode usar ─────────────────

it('UC-EST-38 · com a chave da empresa ligada, quem só usa a filial A não compra, não ajusta e não transfere saindo da B', function (bool $ligada) {
    $empresa = Business::findOrFail(S::BIZ);
    $empresa->common_settings = ['regras_da_loja' => ['conferir_loja_ao_gravar' => $ligada]] + (array) $empresa->common_settings;
    $empresa->save();
    $a = S::local();
    $b = S::local();
    S::entrar($this, PORTA_COMPRA, [$a]);
    $p = S::produtoComSaldo($b, 10);
    $compra = S::compra($b, S::fornecedor(), [S::item($p, '5')], '50');

    $this->post('/purchases', $compra);
    $this->post('/stock-adjustments', S::ajuste($b, $p, '3'));
    $this->post('/stock-transfers', S::transferencia($b, $a, $p, '2'));

    // Desligada (como nasce) grava como antes: 10 + 5 - 3 - 2 na B, 2 na A.
    expect(S::compraGravada($compra['ref_no']) !== null)->toBe(! $ligada)
        ->and([S::saldo($p, $a), S::saldo($p, $b)])->toBe($ligada ? [0.0, 10.0] : [2.0, 10.0]);
    expect(portaConta('stock_adjustment', $b))->toBe($ligada ? 0 : 1);
})->with(['ligada' => [true], 'desligada, como nasce' => [false]]);

it('UC-EST-38 · controle: na filial dele, o mesmo usuário compra', function () {
    $a = S::local();
    S::entrar($this, PORTA_COMPRA, [$a]);
    $p = EstoqueFixture::singleProduct(S::BIZ);

    S::comprar($this, $a, S::fornecedor(), [S::item($p, '3')], '30');

    expect(S::saldo($p, $a))->toBe(3.0);
});

// ─── UC-EST-39 · situação e itens que a tela não oferece ────────────────────

it('UC-EST-39 · situação que não existe não grava compra nem transferência, e não muda a compra gravada', function () {
    S::entrar($this, PORTA_COMPRA);
    $a = S::local();
    $p = S::produtoComSaldo($a, 10);
    $compra = S::compra($a, S::fornecedor(), [S::item($p, '3')], '30', ['status' => 'xyz']);
    $boa = S::comprar($this, $a, S::fornecedor(), [S::item($p, '5')], '50');

    $this->post('/purchases', $compra);
    $this->post('/stock-transfers', S::transferencia($a, S::local(), $p, '3', 'xyz'));
    $this->post('/purchases/update-status', ['purchase_id' => $boa->id, 'status' => 'xyz'], PORTA_AJAX);

    expect(S::compraGravada($compra['ref_no']))->toBeNull()
        ->and(portaConta('sell_transfer', $a))->toBe(0)
        ->and(DB::table('transactions')->where('id', $boa->id)->value('status'))->toBe('received')
        ->and(S::saldo($p, $a))->toBe(15.0);
});

it('UC-EST-39 · ajuste e requisição sem item, e transferência para a própria filial, não gravam', function () {
    S::entrar($this, array_merge(PORTA_COMPRA, PORTA_PEDIDO));
    $a = S::local();
    $p = S::produtoComSaldo($a, 10);

    $this->post('/stock-adjustments', S::ajuste($a, $p, '3', ['products' => []]));
    expect(session('status')['success'] ?? 0)->toBe(0);
    $this->post('/purchase-requisition', ['location_id' => $a, 'purchases' => []]);
    $this->post('/stock-transfers', S::transferencia($a, $a, $p, '3'));

    expect([portaConta('stock_adjustment', $a), portaConta('purchase_requisition', $a), portaConta('sell_transfer', $a)])->toBe([0, 0, 0]);
});
