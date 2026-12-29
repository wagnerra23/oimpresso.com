<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\SuprimentosFixture as S;

/**
 * US-ESTOQUE-007: o que faltava em pedido, transferência, ordem de fabricação e listas, e as regras que mudam um
 * costume, desligadas por empresa.
 *
 * Contrato: memory/requisitos/Estoque/SPEC.md §US-ESTOQUE-007 e §US-ESTOQUE-009, casos UC-EST-41 a UC-EST-48 e
 * UC-EST-59 a UC-EST-62. Cada regra é provada
 * ligada e desligada; desligada, tudo segue como antes.
 *
 * @covers-us US-ESTOQUE-007
 * @covers-us US-ESTOQUE-009
 */
uses(DatabaseTransactions::class);

const REGRAS_COMPRA = ['purchase.view', 'purchase.create', 'purchase.update', 'purchase.delete', 'purchase_order.create', 'purchase_order.view_all', 'purchase_order.delete'];
const REGRAS_ORDEM = ['manufacturing.access_production', 'manufacturing.access_recipe', 'superadmin'];
const REGRAS_AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
});

function regraLigar(string $regra, bool|int|null $valor = true): void
{
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, $regra, $valor);
}

/** Pedido gravado direto, uma linha por item [produto, quantidade]: [id do pedido, ids das linhas]. */
function regraPedido(int $local, int $fornecedor, array $itens): array
{
    $pedido = (int) DB::table('transactions')->insertGetId([
        'business_id' => S::BIZ, 'location_id' => $local, 'type' => 'purchase_order', 'status' => 'ordered', 'contact_id' => $fornecedor,
        'transaction_date' => now(), 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => EstoqueFixture::userId(S::BIZ),
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$pedido, array_map(fn (array $i) => (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $pedido, 'product_id' => $i[0]->productId, 'variation_id' => $i[0]->variationId(), 'quantity' => $i[1],
        'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0,
    ]), $itens)];
}

function regraSituacao(int $id): ?string
{
    return DB::table('transactions')->where('id', $id)->value('status');
}

/** Receita de $qtd do insumo por unidade do acabado; devolve o id do ingrediente. */
function regraReceita(EstoqueProduto $acabado, EstoqueProduto $insumo, float $qtd): int
{
    $receita = DB::table('mfg_recipes')->insertGetId([
        'product_id' => $acabado->productId, 'variation_id' => $acabado->variationId(), 'ingredients_cost' => 0, 'final_price' => 0,
        'total_quantity' => 1, 'waste_percent' => 0, 'extra_cost' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('mfg_recipe_ingredients')->insertGetId([
        'mfg_recipe_id' => $receita, 'variation_id' => $insumo->variationId(), 'quantity' => $qtd, 'waste_percent' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function regraCustoDoCadastro(EstoqueProduto $p, float $custo): void
{
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => $custo, 'dpp_inc_tax' => $custo]);
}

/** Lança a ordem finalizada pela rota e devolve o id dela (nulo se recusada). */
function regraOrdem(object $test, int $local, EstoqueProduto $acabado, int $ingrediente, string $qtd, string $consumo, array $extra = []): ?int
{
    $antes = (int) DB::table('transactions')->max('id');
    $test->post('/manufacturing/production', array_merge([
        'transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $local, 'final_total' => '1', 'variation_id' => $acabado->variationId(),
        'quantity' => $qtd, 'finalize' => 1, 'ingredients' => [$ingrediente => ['quantity' => $consumo]],
    ], $extra));
    $id = DB::table('transactions')->where('type', 'production_purchase')->where('location_id', $local)->where('id', '>', $antes)->value('id');

    return $id === null ? null : (int) $id;
}

/** Edita e finaliza a ordem gravada; na edição, o consumo vem pelo id da linha, como a tela manda. */
function regraFinalizar(object $test, int $ordem, int $local, EstoqueProduto $acabado, string $qtd, string $consumo): void
{
    $linha = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
        ->where('t.mfg_parent_production_purchase_id', $ordem)->value('l.id');
    $test->put("/manufacturing/production/{$ordem}", [
        'transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $local, 'final_total' => '1', 'variation_id' => $acabado->variationId(),
        'quantity' => $qtd, 'finalize' => 1, 'ingredients' => [$linha => ['quantity' => $consumo]],
    ]);
}

function regraCustoDoPronto(int $ordem): float
{
    return round((float) DB::table('purchase_lines')->where('transaction_id', $ordem)->value('purchase_price_inc_tax'), 4);
}

// ─── UC-EST-41 · situação do pedido e limite do recebimento ─────────────────

it('UC-EST-41 · receber 7 de um pedido de 5 conclui o pedido', function () {
    S::entrar($this, REGRAS_COMPRA);
    $local = S::local();
    $fornecedor = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    [$pedido, [$linha]] = regraPedido($local, $fornecedor, [[$p, 5]]);

    S::comprar($this, $local, $fornecedor, [S::item($p, '7', '10', ['purchase_order_line_id' => $linha])], '70', ['purchase_order_ids' => [$pedido]]);

    expect(regraSituacao($pedido))->toBe('completed')->and(S::saldo($p, $local))->toBe(7.0);
});

it('UC-EST-41 · receber a mais numa linha não conclui o pedido que tem outra linha faltando', function () {
    S::entrar($this, REGRAS_COMPRA);
    $local = S::local();
    $fornecedor = S::fornecedor();
    $a = EstoqueFixture::singleProduct(S::BIZ);
    $b = EstoqueFixture::singleProduct(S::BIZ);
    [$pedido, [$linhaA]] = regraPedido($local, $fornecedor, [[$a, 5], [$b, 2]]);

    S::comprar($this, $local, $fornecedor, [S::item($a, '7', '10', ['purchase_order_line_id' => $linhaA])], '70', ['purchase_order_ids' => [$pedido]]);

    expect(regraSituacao($pedido))->toBe('partial');
});

it('UC-EST-41 · com a regra ligada, a compra não passa do pedido mais a tolerância', function () {
    regraLigar('receber_ate_o_pedido', 10);
    S::entrar($this, REGRAS_COMPRA);
    $local = S::local();
    $fornecedor = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    [$pedido, [$linha]] = regraPedido($local, $fornecedor, [[$p, 10]]);
    $receber = fn (string $qtd, string $total) => $this->post('/purchases', S::compra(
        $local, $fornecedor, [S::item($p, $qtd, '10', ['purchase_order_line_id' => $linha])], $total, ['purchase_order_ids' => [$pedido]]
    ));

    $receber('12', '120');
    expect(S::saldo($p, $local))->toBe(0.0);
    $receber('6', '60');
    $receber('6', '60.0'); // 12 no total: passa dos 11
    expect(S::saldo($p, $local))->toBe(6.0);
    $receber('5', '50'); // 11 no total: dentro da tolerância de 10%
    expect(S::saldo($p, $local))->toBe(11.0)->and(regraSituacao($pedido))->toBe('completed');
});

// ─── UC-EST-42 · a ordem diz qual insumo falta ──────────────────────────────

it('UC-EST-42 · sem insumo suficiente a ordem não grava e diz qual falta', function () {
    S::entrar($this, REGRAS_ORDEM);
    $local = S::local();
    $acabado = EstoqueFixture::singleProduct(S::BIZ);
    $insumo = S::produtoComSaldo($local, 5);

    expect(regraOrdem($this, $local, $acabado, regraReceita($acabado, $insumo, 2), '3', '6'))->toBeNull()
        ->and([S::saldo($acabado, $local), S::saldo($insumo, $local)])->toBe([0.0, 5.0])
        ->and(session('status')['msg'])->toContain(DB::table('products')->where('id', $insumo->productId)->value('name'));
});

// ─── UC-EST-43 · concluir pela situação cobre a venda sem lote do destino ───

it('UC-EST-43 · concluir a transferência pela situação só cobre o que o destino vendeu sem lote na empresa que ligou a regra', function (bool $ligada) {
    regraLigar('transferencia_cobre_venda_sem_lote', $ligada);
    S::entrar($this, REGRAS_COMPRA);
    $a = S::local();
    $b = S::local();
    $p = S::produtoComSaldo($a, 10);
    $venda = EstoqueFixture::saleWithLine($p, 0, $b, 2);
    DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $venda['sell_line_id'], 'purchase_line_id' => 0, 'quantity' => 2]);
    EstoqueFixture::setStock($p, 0, $b, -2);

    $this->post('/stock-transfers', S::transferencia($a, $b, $p, '4', 'pending'));
    $id = DB::table('transactions')->where('type', 'sell_transfer')->where('location_id', $a)->value('id');
    $this->post('/stock-transfers/update-status/'.$id, ['status' => 'completed'], REGRAS_AJAX);

    $lote = DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $venda['sell_line_id'])->value('purchase_line_id');
    expect([S::saldo($p, $a), S::saldo($p, $b)])->toBe([6.0, 2.0])
        ->and((int) $lote)->toBe($ligada ? (int) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.type', 'purchase_transfer')->where('t.transfer_parent_id', $id)->value('l.id') : 0);
})->with(['desligada' => [false], 'ligada' => [true]]);

// ─── UC-EST-44 · excluir compra paga e pedido já recebido ───────────────────

it('UC-EST-44 · compra com pagamento só não exclui na empresa que ligou a regra', function (bool $ligada) {
    regraLigar('compra_paga_nao_exclui', $ligada);
    S::entrar($this, REGRAS_COMPRA);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $compra = S::comprar($this, $local, S::fornecedor(), [S::item($p, '5')], '50');
    DB::table('transaction_payments')->insert([
        'transaction_id' => $compra->id, 'business_id' => S::BIZ, 'amount' => 50, 'method' => 'cash', 'paid_on' => now(),
        'created_by' => EstoqueFixture::userId(S::BIZ), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->delete('/purchases/'.$compra->id, [], REGRAS_AJAX);

    expect(DB::table('transactions')->where('id', $compra->id)->exists())->toBe($ligada)
        ->and(S::saldo($p, $local))->toBe($ligada ? 5.0 : 0.0);
})->with(['ligada' => [true], 'desligada, como nasce' => [false]]);

it('UC-EST-44 · pedido que já recebeu só não exclui na empresa que ligou a regra', function (bool $ligada) {
    regraLigar('pedido_recebido_nao_exclui', $ligada);
    S::entrar($this, REGRAS_COMPRA);
    $local = S::local();
    $fornecedor = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    [$pedido, [$linha]] = regraPedido($local, $fornecedor, [[$p, 5]]);
    S::comprar($this, $local, $fornecedor, [S::item($p, '2', '10', ['purchase_order_line_id' => $linha])], '20', ['purchase_order_ids' => [$pedido]]);

    $this->delete('/purchase-order/'.$pedido, [], REGRAS_AJAX);

    expect(DB::table('transactions')->where('id', $pedido)->exists())->toBe($ligada);
})->with(['ligada' => [true], 'desligada, como nasce' => [false]]);

// ─── UC-EST-45 · reabrir a ordem finalizada ─────────────────────────────────

it('UC-EST-45 · reabrir a ordem tira o produto, devolve o insumo ao saldo e ao lote, e ela pode ser finalizada de novo', function () {
    regraLigar('reabrir_ordem_finalizada');
    S::entrar($this, REGRAS_ORDEM);
    $local = S::local();
    $acabado = EstoqueFixture::singleProduct(S::BIZ);
    $insumo = S::produtoComSaldo($local, 20);
    $ingrediente = regraReceita($acabado, $insumo, 2);
    $ordem = regraOrdem($this, $local, $acabado, $ingrediente, '3', '6');
    $usado = fn (): float => (float) DB::table('purchase_lines')->where('variation_id', $insumo->variationId())->sum('mfg_quantity_used');
    expect([S::saldo($acabado, $local), S::saldo($insumo, $local), $usado()])->toBe([3.0, 14.0, 6.0]);

    $this->post("/manufacturing/production/{$ordem}/reabrir", [], REGRAS_AJAX)->assertJson(['success' => true]);
    expect([S::saldo($acabado, $local), S::saldo($insumo, $local), $usado()])->toBe([0.0, 20.0, 0.0])
        ->and(regraSituacao($ordem))->toBe('pending');

    // Repetir não mexe de novo.
    $this->post("/manufacturing/production/{$ordem}/reabrir", [], REGRAS_AJAX);
    expect(S::saldo($insumo, $local))->toBe(20.0);

    regraFinalizar($this, $ordem, $local, $acabado, '4', '8');
    expect([S::saldo($acabado, $local), S::saldo($insumo, $local), $usado()])->toBe([4.0, 12.0, 8.0], json_encode(session('status')));
});

it('UC-EST-45 · ordem com produto já vendido não reabre, e sem a regra a rota não existe', function () {
    S::entrar($this, REGRAS_ORDEM);
    $local = S::local();
    $acabado = EstoqueFixture::singleProduct(S::BIZ);
    $insumo = S::produtoComSaldo($local, 20);
    $ordem = regraOrdem($this, $local, $acabado, regraReceita($acabado, $insumo, 2), '3', '6');

    $this->post("/manufacturing/production/{$ordem}/reabrir", [], REGRAS_AJAX)->assertNotFound();

    regraLigar('reabrir_ordem_finalizada');
    DB::table('purchase_lines')->where('transaction_id', $ordem)->update(['quantity_sold' => 1]);
    $this->post("/manufacturing/production/{$ordem}/reabrir", [], REGRAS_AJAX)->assertJson(['success' => false]);
    expect([S::saldo($acabado, $local), S::saldo($insumo, $local)])->toBe([3.0, 14.0]);
});

// ─── UC-EST-48 · mudar o consumo na hora de finalizar ───────────────────────

it('UC-EST-48 · rascunho com consumo de 6 finalizado com 8 baixa 8 do saldo e 8 do lote', function () {
    S::entrar($this, REGRAS_ORDEM);
    $local = S::local();
    $acabado = EstoqueFixture::singleProduct(S::BIZ);
    $insumo = S::produtoComSaldo($local, 20);
    $ordem = regraOrdem($this, $local, $acabado, regraReceita($acabado, $insumo, 2), '3', '6', ['finalize' => 0]);
    expect(S::saldo($insumo, $local))->toBe(20.0);

    regraFinalizar($this, $ordem, $local, $acabado, '4', '8');

    expect([S::saldo($acabado, $local), S::saldo($insumo, $local)])->toBe([4.0, 12.0])
        ->and((float) DB::table('purchase_lines')->where('variation_id', $insumo->variationId())->sum('mfg_quantity_used'))->toBe(8.0);
});

// ─── UC-EST-46 · custo do pronto pelo lote consumido ────────────────────────

it('UC-EST-46 · com a regra, o custo do pronto é o dos lotes consumidos; sem ela, o do cadastro', function (bool $ligada, float $esperado) {
    regraLigar('custo_pelo_lote_consumido', $ligada);
    S::entrar($this, REGRAS_ORDEM);
    $local = S::local();
    $acabado = EstoqueFixture::singleProduct(S::BIZ);
    $insumo = EstoqueFixture::singleProduct(S::BIZ);
    S::lote($insumo, $local, 4, 10, [], 3); // sai primeiro
    S::lote($insumo, $local, 10, 16, [], 1);
    EstoqueFixture::setStock($insumo, 0, $local, 14);
    regraCustoDoCadastro($insumo, 30);

    // 10 unidades (2 perdidas) com 8 de insumo e custo extra fixo de 40.
    $ordem = regraOrdem($this, $local, $acabado, regraReceita($acabado, $insumo, 1), '10', '8',
        ['mfg_wasted_units' => '2', 'production_cost' => '40', 'mfg_production_cost_type' => 'fixed']);

    // Pelo lote: (4 x 10 + 4 x 16 + 40) / 8 boas = 18. Pelo cadastro: (8 x 30 + 40) / 8 = 35.
    expect(regraCustoDoPronto($ordem))->toBe($esperado)
        ->and(round((float) DB::table('transactions')->where('id', $ordem)->value('final_total'), 4))->toBe($esperado * 8)
        ->and([S::saldo($acabado, $local), S::saldo($insumo, $local)])->toBe([8.0, 6.0]);
})->with(['ligada' => [true, 18.0], 'desligada, como nasce' => [false, 35.0]]);

it('UC-EST-46 · o custo do semiacabado sobe para o produto que o consome, e a prévia não grava nada', function () {
    S::entrar($this, REGRAS_ORDEM);
    $local = S::local();
    $insumo = S::produtoComSaldo($local, 20, 10);
    $meio = EstoqueFixture::singleProduct(S::BIZ);
    $final = EstoqueFixture::singleProduct(S::BIZ);
    regraCustoDoCadastro($insumo, 25);
    $rMeio = regraReceita($meio, $insumo, 2);
    $rFinal = regraReceita($final, $meio, 1);

    $antiga = regraOrdem($this, $local, $meio, $rMeio, '1', '2');
    Artisan::call('fabricacao:previa-custo-pelo-lote', ['empresa' => S::BIZ, '--ordens' => 1]);
    expect(Artisan::output())->toContain('50,0000')->toContain('20,0000')->toContain('-60,0%')
        ->and(regraCustoDoPronto($antiga))->toBe(50.0);
    DB::table('purchase_lines')->where('transaction_id', $antiga)->update(['quantity_sold' => 1]);

    regraLigar('custo_pelo_lote_consumido');
    regraOrdem($this, $local, $meio, $rMeio, '3', '6');
    expect(regraCustoDoPronto((int) regraOrdem($this, $local, $final, $rFinal, '3', '3')))->toBe(20.0);
});

// ─── UC-EST-47 · filtro fora do formato e comando das regras ────────────────

it('UC-EST-47 · filtro de lista fora do formato é ignorado', function (string $url) {
    S::entrar($this, REGRAS_COMPRA);

    $this->get($url)->assertOk();
})->with([
    '/purchases?location_id[]=1', '/purchases?start_date=abc&end_date=xyz', '/purchases?status[]=x', '/purchase-order?status[]=1',
    '/stock-transfers?location_id[]=x', '/stock-transfers?start_date=2026-13-40&end_date=2026-01-01', '/stock-adjustments?location_id[]=x',
]);

it('UC-EST-47 · o comando liga, mostra e desliga uma regra de uma empresa só', function () {
    $regras = app(RegrasDeSuprimentos::class);
    Artisan::call('suprimentos:regras', ['empresa' => S::BIZ, '--ligar' => 'receber_ate_o_pedido', '--valor' => 5]);
    expect($regras->valor(S::BIZ, 'receber_ate_o_pedido'))->toBe(5)
        ->and($regras->ligada(S::VIZINHA, 'receber_ate_o_pedido'))->toBeFalse();
    Artisan::call('suprimentos:regras', ['empresa' => S::BIZ, '--desligar' => 'receber_ate_o_pedido']);
    expect($regras->todas(S::BIZ))->not->toHaveKey('receber_ate_o_pedido')
        ->and(Artisan::call('suprimentos:regras', ['empresa' => S::BIZ, '--ligar' => 'nao_existe']))->toBe(1);
});

/** Compra de lotes com validade [dias até vencer|null => dias atrás da compra]; devolve os ids na ordem. */
function regraLotes(EstoqueProduto $p, int $local, array $lotes): array
{
    return array_map(fn (array $l) => S::lote($p, $local, 5, 10, ['exp_date' => $l[0] === null ? null : now()->addDays($l[0])->toDateString()], $l[1]), $lotes);
}

it('UC-EST-59 · com a regra, a baixa usa primeiro o lote que vence antes; sem validade por último; desligada, o mais antigo', function () {
    S::entrar($this, ['purchase.view', 'purchase.create']);
    $local = S::local();
    $usados = function (array $ids): array {
        return array_map(fn ($id) => (float) DB::table('purchase_lines')->where('id', $id)->value('quantity_adjusted'), $ids);
    };
    foreach ([[false, [5.0, 2.0, 0.0]], [true, [0.0, 2.0, 5.0]]] as [$ligada, $esperado]) {
        regraLigar('vence_primeiro_sai_primeiro', $ligada ?: null);
        $p = EstoqueFixture::singleProduct(S::BIZ);
        // Comprados nesta ordem: sem validade, vence em 60 dias, vence em 10 dias.
        $ids = regraLotes($p, $local, [[null, 30], [60, 20], [10, 5]]);
        EstoqueFixture::setStock($p, 0, $local, 15);
        $this->post('/stock-adjustments', S::ajuste($local, $p, '7'));
        expect($usados($ids))->toBe($esperado)->and(S::saldo($p, $local))->toBe(8.0);
    }
});

it('UC-EST-60 · com a empresa parando a venda do vencido, a baixa da venda pula o lote vencido', function (int|string $diasAntes, int $venceEm) {
    S::entrar($this, ['purchase.view'], null, ['enable_product_expiry' => 1, 'on_product_expiry' => 'stop_selling', 'stop_selling_before' => $diasAntes]);
    request()->setLaravelSession(app('session.store'));
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    [$vencido, $bom] = regraLotes($p, $local, [[$venceEm, 30], [30, 5]]);
    $venda = DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'transaction_date' => now(), 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $linha = DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $venda, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 4,
        'unit_price' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    app(\App\Utils\TransactionUtil::class)->mapPurchaseSell(['id' => S::BIZ, 'accounting_method' => 'fifo', 'location_id' => $local, 'pos_settings' => []],
        \App\TransactionSellLine::whereKey($linha)->get(), 'purchase');
    expect((float) DB::table('purchase_lines')->where('id', $vencido)->value('quantity_sold'))->toBe(0.0)
        ->and((float) DB::table('purchase_lines')->where('id', $bom)->value('quantity_sold'))->toBe(4.0);
})->with([
    'vencido há 3 dias' => [0, -3],
    'vence em 3 dias, parando 5 antes' => [5, 3],
    'o mesmo, com o prazo em texto na sessão (UC-EMP-30)' => ['5', 3],
]);

it('UC-EST-61 · em período fechado nada de compra ou ajuste é lançado, mudado nem excluído; fora dele, segue normal', function () {
    S::entrar($this, REGRAS_COMPRA);
    $local = S::local();
    $forn = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $antiga = now()->subDays(20)->format('Y-m-d H:i');
    $feita = S::comprar($this, $local, $forn, [S::item($p, '5')], '50', ['transaction_date' => $antiga]);
    regraLigar('periodo_fechado_ate', (int) now()->subDays(10)->format('Ymd'));

    $corpo = S::compra($local, $forn, [S::item($p, '5')], '50', ['transaction_date' => $antiga]);
    $this->post('/purchases', $corpo)->assertSessionHasErrors('transaction_date');
    // Trazer a compra antiga para hoje também é mexer no período fechado.
    $this->put("/purchases/{$feita->id}", S::compra($local, $forn, [S::item($p, '9')], '90'))->assertSessionHasErrors('transaction_date');
    $this->delete("/purchases/{$feita->id}", [], REGRAS_AJAX)->assertJson(['success' => false]);
    $this->post('/stock-adjustments', S::ajuste($local, $p, '1', ['transaction_date' => $antiga]))->assertSessionHasErrors('transaction_date');
    expect(S::compraGravada($corpo['ref_no']))->toBeNull()->and(S::saldo($p, $local))->toBe(5.0);

    S::comprar($this, $local, $forn, [S::item($p, '2')], '20');
    expect(S::saldo($p, $local))->toBe(7.0);
});

it('UC-EST-62 · encerrar o pedido tira o que falta de "a chegar", guarda o motivo, e reabrir devolve', function () {
    S::entrar($this, [...REGRAS_COMPRA, 'purchase_order.update']);
    $local = S::local();
    $forn = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    [$pedido, [$linha]] = regraPedido($local, $forn, [[$p, 10]]);
    $this->post("/purchase-order/{$pedido}/encerrar", ['motivo' => 'x'])->assertNotFound();
    regraLigar('encerrar_pedido');
    $receber = fn (string $q) => S::comprar($this, $local, $forn, [S::item($p, $q, '10', ['purchase_order_line_id' => $linha])], (string) ((int) $q * 10), ['purchase_order_ids' => [$pedido]]);
    $receber('4');
    $aChegar = fn () => array_sum(array_map(fn ($x) => array_sum(array_column($x['linhas'], 'a_receber')), app(\App\Services\Purchase\PedidosAbertosDoFornecedor::class)->listar(S::BIZ, $forn)));
    expect(regraSituacao($pedido))->toBe('partial')->and((float) $aChegar())->toBe(6.0);

    $this->post("/purchase-order/{$pedido}/encerrar", [])->assertSessionHasErrors('motivo');
    $this->post("/purchase-order/{$pedido}/encerrar", ['motivo' => 'Fornecedor sem estoque']);
    expect(regraSituacao($pedido))->toBe('completed')->and((float) $aChegar())->toBe(0.0)
        ->and((string) DB::table('activity_log')->where('subject_id', $pedido)->where('description', 'po_encerrado')->value('properties'))->toContain('Fornecedor sem estoque');
    // Recalcular a situação (uma compra dele editada) não reabre sozinho.
    app(\App\Utils\TransactionUtil::class)->updatePurchaseOrderStatus([$pedido]);
    expect(regraSituacao($pedido))->toBe('completed');

    $this->post("/purchase-order/{$pedido}/reabrir");
    expect(regraSituacao($pedido))->toBe('partial')->and((float) $aChegar())->toBe(6.0);
    DB::table('transactions')->where('id', $pedido)->update(['business_id' => S::VIZINHA]);
    $this->post("/purchase-order/{$pedido}/encerrar", ['motivo' => 'x'])->assertNotFound();
});
