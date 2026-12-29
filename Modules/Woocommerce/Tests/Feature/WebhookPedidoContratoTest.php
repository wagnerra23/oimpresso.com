<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Woocommerce\Jobs\EnviarEstoqueWooJob;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato do webhook público de pedidos da loja WooCommerce (POST /webhook/order-created/{id} e irmãos).
 *
 * Lote 0 da auditoria do módulo (2026-12-22). Cada caso entra pela rota HTTP de verdade, com o corpo
 * assinado como a loja assina (base64 do HMAC-SHA256 do corpo cru), e confere o que ficou gravado.
 *
 * Tenant de teste 98 contra o cliente fictício 99 (ADR 0358). Tudo dentro de DatabaseTransactions.
 * O pacote `woocommerce_module` é decidido por `$GLOBALS['woo_pacote']` (ModuleUtil falso, como no
 * EstoqueVoltaParaWooContratoTest), para o caso "sem pacote" não depender do seed do Superadmin.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('transactions', 'woocommerce_order_id')) {
        $this->markTestSkipped('Precisa do schema MySQL do UltimatePOS com as colunas do WooCommerce (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->loc98 = (int) DB::table('business_locations')->where('business_id', $this->b98)->value('id');
    if ($this->loc98 === 0) {
        $this->markTestSkipped('Tenant 98 sem local de venda no seed.');
    }

    // Baixa de estoque de produto ligado à loja agenda o envio para a Woo (US-WOO-007): aqui não sai nada.
    Queue::fake();

    $GLOBALS['woo_pacote'] = [$this->b98, $this->b99];
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === 'woocommerce_module' && in_array((int) $biz, $GLOBALS['woo_pacote'], true));
    app()->instance(ModuleUtil::class, $mu);

    $this->segredo98 = 'wh98-'.bin2hex(random_bytes(12));
    $this->segredo99 = 'wh99-'.bin2hex(random_bytes(12));
    wooWhConfigurar($this->b98, $this->loc98, $this->segredo98);
    wooWhConfigurar($this->b99, null, $this->segredo99);
});

/** Liga a API (local de venda) e grava o mesmo segredo nos 4 eventos. */
function wooWhConfigurar(int $biz, ?int $loc, ?string $segredo): void
{
    DB::table('business')->where('id', $biz)->update([
        'quantity_precision' => 2,
        'woocommerce_api_settings' => json_encode(['location_id' => $loc, 'woocommerce_app_url' => 'https://loja-'.$biz.'.example']),
        'woocommerce_wh_oc_secret' => $segredo,
        'woocommerce_wh_ou_secret' => $segredo,
        'woocommerce_wh_od_secret' => $segredo,
        'woocommerce_wh_or_secret' => $segredo,
    ]);
}

/** Pedido no formato da API wc/v2, sem cliente cadastrado (comprador convidado). */
function wooWhPedido(int $id, array $linhas = [], string $status = 'pending', string $total = '0.00'): array
{
    $endereco = ['first_name' => 'Comprador', 'last_name' => 'Teste', 'company' => '', 'address_1' => 'Rua Teste 1',
        'address_2' => '', 'city' => 'Cidade', 'state' => 'SC', 'postcode' => '88000000', 'country' => 'BR'];

    return [
        'id' => $id, 'number' => 'WOO-'.$id, 'status' => $status, 'customer_id' => 0,
        'total' => $total, 'discount_total' => '0.00', 'shipping_total' => '0.00',
        'date_created' => '2026-12-22 10:00:00', 'date_paid' => '2026-12-22 10:00:00',
        'payment_method_title' => 'Teste', 'shipping_lines' => [], 'line_items' => $linhas,
        'billing' => $endereco + ['email' => 'pedido-'.$id.'@example.test', 'phone' => ''],
        'shipping' => $endereco,
    ];
}

function wooWhAssinar(string $corpo, string $segredo): string
{
    return base64_encode(hash_hmac('sha256', $corpo, $segredo, true));
}

function wooWhPost($teste, string $evento, $biz, array $pedido, ?string $assinatura): \Illuminate\Testing\TestResponse
{
    $corpo = json_encode($pedido);
    $servidor = ['CONTENT_TYPE' => 'application/json'];
    if ($assinatura !== null) {
        $servidor['HTTP_X_WC_WEBHOOK_SIGNATURE'] = $assinatura;
    }

    return $teste->call('POST', '/webhook/'.$evento.'/'.$biz, [], [], [], $servidor, $corpo);
}

/** O que um pedido pode ter gravado: vendas com o id da loja, contato do comprador e log de sync. */
function wooWhRastro(int $pedidoId, array $empresas): array
{
    return [
        'vendas' => DB::table('transactions')->where('woocommerce_order_id', $pedidoId)->count(),
        'contatos' => DB::table('contacts')->where('email', 'pedido-'.$pedidoId.'@example.test')->count(),
        'logs' => DB::table('woocommerce_sync_logs')->whereIn('business_id', $empresas)->count(),
    ];
}

/**
 * Produto simples ligado à loja, com $qtd no local de venda e a compra de estoque inicial que o
 * mapeamento compra×venda (FIFO) consome quando o pedido vira venda final.
 */
function wooWhProduto(int $biz, int $loc, float $qtd, int $wooId): array
{
    $user = (int) DB::table('users')->where('business_id', $biz)->value('id');
    $unit = (int) DB::table('units')->insertGetId([
        'business_id' => $biz, 'actual_name' => 'Unidade', 'short_name' => 'un', 'allow_decimal' => 1,
        'created_by' => $user, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $prod = (int) DB::table('products')->insertGetId([
        'name' => 'Produto Woo '.uniqid(), 'business_id' => $biz, 'unit_id' => $unit, 'type' => 'single',
        'tax_type' => 'inclusive', 'sku' => 'SKU-'.uniqid(), 'barcode_type' => 'C128', 'enable_stock' => 1,
        'woocommerce_product_id' => $wooId, 'woocommerce_disable_sync' => 0,
        'created_by' => $user, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $pv = (int) DB::table('product_variations')->insertGetId([
        'name' => 'DUMMY', 'product_id' => $prod, 'is_dummy' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $var = (int) DB::table('variations')->insertGetId([
        'name' => 'DUMMY', 'product_id' => $prod, 'sub_sku' => 'SKU-'.uniqid(), 'product_variation_id' => $pv,
        'default_purchase_price' => 1, 'dpp_inc_tax' => 1, 'profit_percent' => 0, 'default_sell_price' => 1,
        'sell_price_inc_tax' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('variation_location_details')->insert([
        'product_id' => $prod, 'product_variation_id' => $pv, 'variation_id' => $var, 'location_id' => $loc,
        'qty_available' => $qtd, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'location_id' => $loc, 'type' => 'opening_stock', 'status' => 'received',
        'transaction_date' => now()->subDay(), 'created_by' => $user, 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $prod, 'variation_id' => $var, 'quantity' => $qtd,
        'purchase_price' => 1, 'purchase_price_inc_tax' => 1, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return ['produto' => $prod, 'variacao' => $var, 'woo' => $wooId];
}

/** Linha de pedido da loja para um produto criado por wooWhProduto. */
function wooWhLinha(array $p, int $qtd, string $total): array
{
    return ['id' => random_int(1, 999999), 'product_id' => $p['woo'], 'variation_id' => 0, 'quantity' => $qtd,
        'total' => $total, 'total_tax' => '0.00', 'taxes' => [], 'name' => 'Item', 'sku' => 'SKU'];
}

function wooWhEstoque(array $p, int $loc): float
{
    return (float) DB::table('variation_location_details')
        ->where('variation_id', $p['variacao'])->where('location_id', $loc)->value('qty_available');
}

function wooWhNovoId(): int
{
    return random_int(800000000, 899999999);
}

test('assinatura válida com o segredo da própria empresa cria a venda', function () {
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id);
    $logsAntes = DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->count();

    wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98));

    $vendas = DB::table('transactions')->where('woocommerce_order_id', $id)->get();
    expect($vendas)->toHaveCount(1);
    expect((int) $vendas[0]->business_id)->toBe($this->b98);
    expect(DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->count())->toBe($logsAntes + 1);
});

test('assinatura inválida não grava nada', function () {
    $id = wooWhNovoId();
    $antes = wooWhRastro($id, [$this->b98, $this->b99]);

    wooWhPost($this, 'order-created', $this->b98, wooWhPedido($id), wooWhAssinar('outro corpo', $this->segredo98));
    wooWhPost($this, 'order-created', $this->b98, wooWhPedido($id), null);

    expect(wooWhRastro($id, [$this->b98, $this->b99]))->toBe($antes);
});

test('segredo vazio recusa até a assinatura calculada com a chave vazia', function (?string $vazio) {
    wooWhConfigurar($this->b98, $this->loc98, $vazio);
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id);
    $antes = wooWhRastro($id, [$this->b98, $this->b99]);

    foreach (['order-created', 'order-restored'] as $evento) {
        wooWhPost($this, $evento, $this->b98, $pedido, wooWhAssinar(json_encode($pedido), ''));
    }

    expect(wooWhRastro($id, [$this->b98, $this->b99]))->toBe($antes);
})->with(['nulo' => [null], 'texto vazio' => ['']]);

test('empresa sem o pacote woocommerce_module não grava nada, mesmo com assinatura válida', function () {
    $GLOBALS['woo_pacote'] = [$this->b99];
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id);
    $antes = wooWhRastro($id, [$this->b98, $this->b99]);

    wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98));

    expect(wooWhRastro($id, [$this->b98, $this->b99]))->toBe($antes);
});

test('a empresa 98 recusa o pedido assinado com o segredo da 99', function () {
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id);
    $antes = wooWhRastro($id, [$this->b98, $this->b99]);

    foreach (['order-created', 'order-updated', 'order-deleted', 'order-restored'] as $evento) {
        wooWhPost($this, $evento, $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo99));
    }

    expect(wooWhRastro($id, [$this->b98, $this->b99]))->toBe($antes);
});

test('empresa inexistente, sem pacote e assinatura errada recebem a mesma resposta', function () {
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id);
    $inexistente = (int) DB::table('business')->max('id') + 1000;

    $semEmpresa = wooWhPost($this, 'order-created', $inexistente, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98));
    $assinaturaErrada = wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo99));
    $GLOBALS['woo_pacote'] = [];
    $semPacote = wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98));

    foreach ([$assinaturaErrada, $semPacote] as $r) {
        expect($r->status())->toBe($semEmpresa->status());
        expect($r->getContent())->toBe($semEmpresa->getContent());
    }
    expect(DB::table('transactions')->where('woocommerce_order_id', $id)->count())->toBe(0);
});

test('pedido excluído na loja devolve ao estoque todas as linhas da venda', function () {
    $a = wooWhProduto($this->b98, $this->loc98, 10, random_int(100000, 199999));
    $b = wooWhProduto($this->b98, $this->loc98, 20, random_int(200000, 299999));
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id, [wooWhLinha($a, 3, '30.00'), wooWhLinha($b, 5, '50.00')], 'completed', '80.00');

    wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98));

    // A venda nasceu final e baixou as duas linhas: sem isto, "voltou ao estoque" seria vácuo.
    $venda = DB::table('transactions')->where('woocommerce_order_id', $id)->first();
    expect($venda->status)->toBe('final');
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->count())->toBe(2);
    expect(wooWhEstoque($a, $this->loc98))->toBe(7.0);
    expect(wooWhEstoque($b, $this->loc98))->toBe(15.0);

    wooWhPost($this, 'order-deleted', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98));

    expect(DB::table('transactions')->where('id', $venda->id)->value('status'))->toBe('draft');
    // Caminho 1: a linha de estoque do local, lida do banco. Conta à mão: 10 - 3 + 3 e 20 - 5 + 5.
    expect(wooWhEstoque($a, $this->loc98))->toBe(10.0);
    expect(wooWhEstoque($b, $this->loc98))->toBe(20.0);
    // Caminho 2: a quantidade que o módulo mandaria para a loja (EnviarEstoqueWooJob), por outra consulta.
    expect(EnviarEstoqueWooJob::quantidadeParaWoo($this->b98, $a['produto']))->toBe('10.00');
    expect(EnviarEstoqueWooJob::quantidadeParaWoo($this->b98, $b['produto']))->toBe('20.00');
});

test('pedido excluído que nunca virou venda é ignorado sem erro', function () {
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id);
    $antes = wooWhRastro($id, [$this->b98, $this->b99]);
    Log::spy();

    $r = wooWhPost($this, 'order-deleted', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98));

    $r->assertOk();
    Log::shouldNotHaveReceived('emergency');
    expect(wooWhRastro($id, [$this->b98, $this->b99]))->toBe($antes);
});

test('o mesmo pedido entregue de novo, e cruzado com o sync, termina com uma venda e uma baixa', function () {
    $a = wooWhProduto($this->b98, $this->loc98, 10, random_int(300000, 399999));
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id, [wooWhLinha($a, 3, '30.00')], 'completed', '30.00');
    $assinatura = wooWhAssinar(json_encode($pedido), $this->segredo98);

    // Reentrega do webhook (a loja reenvia depois de timeout) e o cron syncOrders cruzando.
    wooWhPost($this, 'order-created', $this->b98, $pedido, $assinatura);
    wooWhPost($this, 'order-created', $this->b98, $pedido, $assinatura);
    $empresa = \App\Business::findOrFail($this->b98);
    $resultado = app(\Modules\Woocommerce\Utils\WoocommerceUtil::class)->createNewSaleFromOrder(
        $this->b98, $empresa->owner_id, json_decode(json_encode($pedido)),
        ['id' => $this->b98, 'accounting_method' => $empresa->accounting_method, 'location_id' => $this->loc98, 'business' => $empresa],
    );

    expect($resultado)->toBeTrue();
    $vendas = DB::table('transactions')->where('woocommerce_order_id', $id)->pluck('id');
    expect($vendas)->toHaveCount(1);
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $vendas[0])->sum('quantity'))->toEqual(3);
    // Caminho 1: estoque do local lido do banco. Conta à mão: 10 - 3 (uma baixa, não duas).
    expect(wooWhEstoque($a, $this->loc98))->toBe(7.0);
    // Caminho 2: o mapeamento compra×venda (FIFO) consumiu 3 da compra inicial, não 6.
    expect((float) DB::table('purchase_lines')->where('variation_id', $a['variacao'])->value('quantity_sold'))->toBe(3.0);
    expect(EnviarEstoqueWooJob::quantidadeParaWoo($this->b98, $a['produto']))->toBe('7.00');
});

/** Corpo cru (pode nem ser JSON), assinado com o segredo do evento. */
function wooWhPostCru($teste, string $evento, $biz, string $corpo, string $segredo): \Illuminate\Testing\TestResponse
{
    $servidor = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WC_WEBHOOK_SIGNATURE' => wooWhAssinar($corpo, $segredo)];

    return $teste->call('POST', '/webhook/'.$evento.'/'.$biz, [], [], [], $servidor, $corpo);
}

/** id e status de toda venda da empresa: o que o aviso de exclusão não pode mudar. */
function wooWhStatusDaEmpresa(int $biz): array
{
    return DB::table('transactions')->where('business_id', $biz)->orderBy('id')->pluck('status', 'id')->all();
}

test('aviso de exclusão sem id do pedido não mexe em venda comum da empresa', function (string $corpo) {
    // Venda comum (balcão), final, sem pedido da loja: woocommerce_order_id nulo. Baixou 2 de 10.
    $p = wooWhProduto($this->b98, $this->loc98, 8, random_int(300000, 399999));
    $user = (int) DB::table('users')->where('business_id', $this->b98)->value('id');
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->b98, 'location_id' => $this->loc98, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'paid', 'transaction_date' => now(), 'created_by' => $user, 'final_total' => 0,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $venda, 'product_id' => $p['produto'], 'variation_id' => $p['variacao'], 'quantity' => 2,
        'unit_price' => 0, 'unit_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $antes = wooWhStatusDaEmpresa($this->b98);
    $logs = DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->count();
    expect($antes[$venda])->toBe('final');

    $r = wooWhPostCru($this, 'order-deleted', $this->b98, $corpo, $this->segredo98);

    $r->assertOk();
    // Nenhuma venda da empresa mudou de status (sem id, a consulta virava whereNull e pegava a primeira).
    expect(wooWhStatusDaEmpresa($this->b98))->toBe($antes);
    expect(wooWhEstoque($p, $this->loc98))->toBe(8.0);
    expect(DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->count())->toBe($logs);
})->with([
    'sem o campo id' => ['{"number":"1"}'],
    'id nulo' => ['{"id":null}'],
    'id zero' => ['{"id":0}'],
    'corpo que não é JSON' => ['isto nao e json'],
]);

test('pedido criado sem id não grava venda nem log e não confunde com venda comum', function (string $corpo) {
    // Venda comum (balcão), final, com woocommerce_order_id nulo: a busca de "já existe" não pode achá-la.
    $user = (int) DB::table('users')->where('business_id', $this->b98)->value('id');
    DB::table('transactions')->insert([
        'business_id' => $this->b98, 'location_id' => $this->loc98, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'paid', 'transaction_date' => now(), 'created_by' => $user, 'final_total' => 0,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $antes = wooWhStatusDaEmpresa($this->b98);
    $logs = DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->count();

    $r = wooWhPostCru($this, 'order-created', $this->b98, $corpo, $this->segredo98);

    $r->assertOk();
    expect(wooWhStatusDaEmpresa($this->b98))->toBe($antes);
    expect(DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->count())->toBe($logs);
})->with([
    'id nulo' => ['{"id":null,"number":"9"}'],
    'sem o campo id' => ['{"number":"9"}'],
]);

/**
 * Retrato de toda venda da empresa: status, total, situação do pagamento e quantidade somada das
 * linhas. É o que um pedido sem id não pode mudar em venda nenhuma.
 */
function wooWhRetratoDaEmpresa(int $biz): array
{
    $linhas = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
        ->where('t.business_id', $biz)->groupBy('l.transaction_id')
        ->selectRaw('l.transaction_id, SUM(l.quantity) as qtd, COUNT(*) as n')->get()->keyBy('transaction_id');

    return DB::table('transactions')->where('business_id', $biz)->orderBy('id')
        ->get(['id', 'status', 'final_total', 'payment_status'])
        ->mapWithKeys(fn ($t) => [$t->id => [$t->status, (string) $t->final_total, $t->payment_status,
            (string) ($linhas[$t->id]->qtd ?? '0'), (int) ($linhas[$t->id]->n ?? 0)]])
        ->all();
}

test('pedido alterado ou restaurado sem id, com corpo completo, não reescreve venda comum nem mexe no estoque', function (string $evento, string $forma, string $situacao) {
    // Venda comum (balcão), final, sem pedido da loja: woocommerce_order_id nulo. Baixou 2 de 10.
    $p = wooWhProduto($this->b98, $this->loc98, 8, random_int(400000, 499999));
    $user = (int) DB::table('users')->where('business_id', $this->b98)->value('id');
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->b98, 'location_id' => $this->loc98, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'paid', 'transaction_date' => now(), 'created_by' => $user, 'final_total' => 0,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $venda, 'product_id' => $p['produto'], 'variation_id' => $p['variacao'], 'quantity' => 2,
        'unit_price' => 0, 'unit_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // O código antigo consultava where('woocommerce_order_id', null): achava uma venda comum.
    // Sem um alvo assim o caso não provaria nada.
    expect(DB::table('transactions')->where('business_id', $this->b98)->whereNull('woocommerce_order_id')->exists())->toBeTrue();

    // Corpo completo, com linha válida de produto ligado à loja: só o id falta.
    // Pendente é o caso que gravava: sem pagamento, o código antigo ia até o fim e transformava a
    // primeira transação sem pedido da loja (medido no CT 100: o estoque inicial) em venda rascunho.
    $pedido = wooWhPedido(1, [wooWhLinha($p, 3, '30.00')], $situacao === 'pago' ? 'completed' : 'pending', '30.00');
    if ($situacao === 'pendente') {
        $pedido['date_paid'] = null;
    }
    if ($forma === 'sem o campo id') {
        unset($pedido['id']);
    } else {
        $pedido['id'] = $forma === 'id nulo' ? null : 0;
    }
    $corpo = json_encode($pedido);

    $antes = wooWhRetratoDaEmpresa($this->b98);
    $logs = DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->count();
    Log::spy();

    $r = wooWhPostCru($this, $evento, $this->b98, $corpo, $this->segredo98);

    $r->assertOk();
    // A loja recebe o mesmo de antes: 200 sem corpo.
    expect($r->getContent())->toBe('');
    // Caminho 1: nenhuma venda da empresa mudou (status, total, pagamento, linhas).
    expect(wooWhRetratoDaEmpresa($this->b98))->toBe($antes);
    // Caminho 2: o estoque do produto, por outra consulta. Conta à mão: segue 8.
    expect(wooWhEstoque($p, $this->loc98))->toBe(8.0);
    expect(EnviarEstoqueWooJob::quantidadeParaWoo($this->b98, $p['produto']))->toBe('8.00');
    expect(DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->count())->toBe($logs);
    Log::shouldNotHaveReceived('emergency');
})->with(['order-updated', 'order-restored'])->with(['id nulo', 'id zero', 'sem o campo id'])->with(['pago', 'pendente']);

test('o log do webhook guarda só metadado: nenhum dado do comprador do corpo', function (string $evento) {
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id);
    // Marcas que só existem no corpo: nome, rua, e-mail e IP do comprador.
    $pedido['billing']['first_name'] = 'NomeMarcaLog';
    $pedido['billing']['address_1'] = 'Rua MarcaLog 77';
    $pedido['shipping']['address_1'] = 'Rua MarcaLog 77';
    $pedido['customer_ip_address'] = '203.0.113.77';
    $corpo = json_encode($pedido);

    $gravados = [];
    \Illuminate\Support\Facades\Event::listen(\Illuminate\Log\Events\MessageLogged::class, function ($e) use (&$gravados) {
        $gravados[] = $e->message.' '.json_encode($e->context);
    });

    wooWhPostCru($this, $evento, $this->b98, $corpo, $this->segredo98);

    $tudo = implode("\n", $gravados);
    // O webhook logou (sem isto "não vazou" seria vácuo), com o tamanho do corpo.
    expect($tudo)->toContain('[woocommerce.webhook.');
    expect($tudo)->toContain('"payload_size":'.strlen($corpo));
    foreach (['NomeMarcaLog', 'MarcaLog 77', '203.0.113.77', 'pedido-'.$id.'@example.test'] as $marca) {
        expect(str_contains($tudo, $marca))->toBeFalse("o log trouxe {$marca}");
    }
})->with(['order-created', 'order-updated', 'order-deleted', 'order-restored']);

/*
 * Lote 2.2 da auditoria (decisão [W] 2026-12-28: opção b). O WooCommerce não reenvia o webhook que
 * recebeu erro e o desliga depois de 5 falhas seguidas. Então o webhook que falha responde 200 e
 * guarda o pedido em `woocommerce_skipped_orders`, que o próximo sync processa mesmo antes do corte.
 */

/** Util de verdade (com as dependências), com a loja falsa no sync e o que mais o teste trocar. */
function wooWhUtilParcial(array $pedidosDaLoja = []): \Mockery\MockInterface
{
    $loja = new class($pedidosDaLoja)
    {
        public function __construct(private array $pedidos) {}

        public function get(string $endpoint, array $params = []): array
        {
            return ($params['page'] ?? 1) === 1 ? $this->pedidos : [];
        }
    };
    $util = Mockery::mock(\Modules\Woocommerce\Utils\WoocommerceUtil::class, [
        app(\App\Utils\TransactionUtil::class), app(\App\Utils\ProductUtil::class),
    ])->makePartial();
    $util->shouldReceive('woo_client')->andReturn($loja);

    return $util;
}

/** Pedido como o sync lê da API: objeto, modificado antes do corte que o webhook seguinte grava. */
function wooWhPedidoDaLoja(array $pedido): object
{
    return json_decode(json_encode($pedido + ['date_modified' => now()->subHour()->format('Y-m-d H:i:s')]));
}

function wooWhListaDoSync(int $biz): array
{
    $lista = DB::table('business')->where('id', $biz)->value('woocommerce_skipped_orders');

    return array_values(array_map('intval', (array) json_decode((string) $lista, true)));
}

test('processamento que falha no webhook responde 200 e guarda o pedido para o sync', function (string $evento) {
    $id = wooWhNovoId();
    $pedido = wooWhPedido($id, [], 'completed', '0.00');
    if ($evento === 'order-updated') {
        // Atualizado só processa venda que já existe.
        $empresa = \App\Business::findOrFail($this->b98);
        app(\Modules\Woocommerce\Utils\WoocommerceUtil::class)->createNewSaleFromOrder($this->b98, $empresa->owner_id,
            json_decode(json_encode($pedido)), ['id' => $this->b98, 'accounting_method' => $empresa->accounting_method,
                'location_id' => $this->loc98, 'business' => $empresa]);
    }
    $lista99 = wooWhListaDoSync($this->b99);
    $util = wooWhUtilParcial();
    $util->shouldReceive('createNewSaleFromOrder')->andThrow(new \RuntimeException('falha simulada'));
    $util->shouldReceive('updateSaleFromOrder')->andThrow(new \RuntimeException('falha simulada'));
    app()->instance(\Modules\Woocommerce\Utils\WoocommerceUtil::class, $util);

    $r = wooWhPost($this, $evento, $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98));

    // A loja recebe o mesmo de antes (200 sem corpo): não conta falha nem desliga o webhook.
    $r->assertOk();
    expect($r->getContent())->toBe('');
    expect(wooWhListaDoSync($this->b98))->toContain($id);
    // A outra empresa não ganha nada na lista dela.
    expect(wooWhListaDoSync($this->b99))->toBe($lista99);
})->with(['order-created', 'order-updated', 'order-restored']);

test('falha sem id do pedido não guarda nada para o sync', function () {
    $pedido = wooWhPedido(1);
    $pedido['id'] = null;
    $antes = wooWhListaDoSync($this->b98);

    $r = wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98));

    $r->assertOk();
    expect(wooWhListaDoSync($this->b98))->toBe($antes);
});

test('pedido que falhou no webhook é importado pelo sync seguinte uma vez só, mesmo atrás do corte', function () {
    $a = wooWhProduto($this->b98, $this->loc98, 10, random_int(400000, 499999));
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_skipped_orders' => null]);
    // Corte do sync só deste teste: sem log anterior (nem `reset`, que anula o corte e faria o sync
    // importar tudo, provando nada).
    DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->where('sync_type', 'orders')->delete();
    $falhou = wooWhPedido(wooWhNovoId(), [wooWhLinha($a, 3, '30.00')], 'completed', '30.00');
    $depois = wooWhPedido(wooWhNovoId(), [], 'completed', '0.00');

    // 1) O webhook do primeiro pedido falha. Um util só para os dois webhooks: a rota guarda a
    // instância do controller entre as requisições do teste, então trocar o util no meio não pega.
    $util = wooWhUtilParcial();
    $util->shouldReceive('createNewSaleFromOrder')->withArgs(fn ($b, $u, $o) => (int) $o->id === $falhou['id'])
        ->andThrow(new \RuntimeException('falha simulada'));
    $util->shouldReceive('createNewSaleFromOrder')->withArgs(fn ($b, $u, $o) => (int) $o->id !== $falhou['id'])->passthru();
    app()->instance(\Modules\Woocommerce\Utils\WoocommerceUtil::class, $util);
    wooWhPost($this, 'order-created', $this->b98, $falhou, wooWhAssinar(json_encode($falhou), $this->segredo98))->assertOk();

    // 2) O webhook seguinte dá certo e o log dele move o corte do sync para depois do primeiro.
    wooWhPost($this, 'order-created', $this->b98, $depois, wooWhAssinar(json_encode($depois), $this->segredo98))->assertOk();
    expect(DB::table('transactions')->where('woocommerce_order_id', $falhou['id'])->count())->toBe(0);
    expect(wooWhEstoque($a, $this->loc98))->toBe(10.0);

    // 3) O sync lê os dois pedidos da loja, ambos modificados antes do corte.
    $loja = [wooWhPedidoDaLoja($falhou), wooWhPedidoDaLoja($depois)];
    $corte = app(\Modules\Woocommerce\Utils\WoocommerceUtil::class)->getLastSync($this->b98, 'orders', false);
    expect($corte)->not->toBeNull();
    expect(strtotime($loja[0]->date_modified))->toBeLessThan(strtotime((string) $corte));
    wooWhUtilParcial($loja)->syncOrders($this->b98, $dono);
    wooWhUtilParcial($loja)->syncOrders($this->b98, $dono);

    $vendas = DB::table('transactions')->where('woocommerce_order_id', $falhou['id'])->pluck('id');
    expect($vendas)->toHaveCount(1);
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $vendas[0])->sum('quantity'))->toEqual(3);
    // Caminho 1: estoque do local. Conta à mão: 10 - 3, uma baixa só nos dois syncs.
    expect(wooWhEstoque($a, $this->loc98))->toBe(7.0);
    // Caminho 2: o FIFO consumiu 3 da compra inicial, e o número que iria para a loja.
    expect((float) DB::table('purchase_lines')->where('variation_id', $a['variacao'])->value('quantity_sold'))->toBe(3.0);
    expect(EnviarEstoqueWooJob::quantidadeParaWoo($this->b98, $a['produto']))->toBe('7.00');
    expect(wooWhListaDoSync($this->b98))->toBe([]);
    expect(DB::table('transactions')->where('woocommerce_order_id', $depois['id'])->count())->toBe(1);
});

test('pedido da lista que já virou venda sai da lista quando o sync o atualiza', function () {
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $pedido = wooWhPedido(wooWhNovoId(), [], 'completed', '0.00');
    wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98))->assertOk();
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_skipped_orders' => json_encode([$pedido['id']])]);

    wooWhUtilParcial([wooWhPedidoDaLoja($pedido)])->syncOrders($this->b98, $dono);

    expect(DB::table('transactions')->where('woocommerce_order_id', $pedido['id'])->count())->toBe(1);
    expect(wooWhListaDoSync($this->b98))->toBe([]);
});

test('pedido da lista que falha de novo não trava o sync e segue na lista', function () {
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $ruim = wooWhPedido(wooWhNovoId(), [], 'completed', '0.00');
    $bom = wooWhPedido(wooWhNovoId(), [], 'completed', '0.00');
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_skipped_orders' => json_encode([$ruim['id'], $bom['id']])]);
    $util = wooWhUtilParcial([wooWhPedidoDaLoja($ruim), wooWhPedidoDaLoja($bom)]);
    $util->shouldReceive('createNewSaleFromOrder')->withArgs(fn ($b, $u, $o) => (int) $o->id === $ruim['id'])
        ->andThrow(new \RuntimeException('falha simulada'));
    $util->shouldReceive('createNewSaleFromOrder')->withArgs(fn ($b, $u, $o) => (int) $o->id !== $ruim['id'])->passthru();

    $util->syncOrders($this->b98, $dono);

    expect(DB::table('transactions')->where('woocommerce_order_id', $ruim['id'])->count())->toBe(0);
    expect(DB::table('transactions')->where('woocommerce_order_id', $bom['id'])->count())->toBe(1);
    expect(wooWhListaDoSync($this->b98))->toBe([$ruim['id']]);
});

/** Estoque e venda de um pedido, pelos dois caminhos: local de venda e FIFO da compra inicial. */
function wooWhSaldo(array $p, int $loc, int $pedidoId): array
{
    $vendas = DB::table('transactions')->where('woocommerce_order_id', $pedidoId)->get(['id', 'status']);

    return [
        'vendas' => $vendas->count(),
        'status' => $vendas->pluck('status')->all(),
        'estoque' => wooWhEstoque($p, $loc),
        'fifo' => (float) DB::table('purchase_lines')->where('variation_id', $p['variacao'])->value('quantity_sold'),
    ];
}

test('pedido da lista que chega também pelo webhook, antes ou depois do sync, baixa o estoque uma vez', function (string $ordem) {
    $a = wooWhProduto($this->b98, $this->loc98, 10, random_int(500000, 599999));
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $pedido = wooWhPedido(wooWhNovoId(), [wooWhLinha($a, 3, '30.00')], 'completed', '30.00');
    // O webhook falhou antes: o pedido está na lista.
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_skipped_orders' => json_encode([$pedido['id']])]);
    $webhook = fn () => wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98))->assertOk();
    $sync = fn () => wooWhUtilParcial([wooWhPedidoDaLoja($pedido)])->syncOrders($this->b98, $dono);

    $ordem === 'webhook primeiro' ? [$webhook(), $sync()] : [$sync(), $webhook()];

    // Conta à mão: 10 - 3, uma baixa só.
    expect(wooWhSaldo($a, $this->loc98, $pedido['id']))->toBe(['vendas' => 1, 'status' => ['final'], 'estoque' => 7.0, 'fifo' => 3.0]);
    expect(EnviarEstoqueWooJob::quantidadeParaWoo($this->b98, $a['produto']))->toBe('7.00');
    expect(wooWhListaDoSync($this->b98))->toBe([]);
})->with(['webhook primeiro', 'sync primeiro']);

test('pedido da lista que falha de novo não grava venda nem baixa estoque', function () {
    $a = wooWhProduto($this->b98, $this->loc98, 10, random_int(600000, 699999));
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $pedido = wooWhPedido(wooWhNovoId(), [wooWhLinha($a, 3, '30.00')], 'completed', '30.00');
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_skipped_orders' => json_encode([$pedido['id']])]);
    $util = wooWhUtilParcial([wooWhPedidoDaLoja($pedido)]);
    // Falha depois de a venda e a baixa já terem sido gravadas (o `paid` é salvo depois de baixar o
    // estoque): a transação do pedido tem de desfazer as duas.
    $falhas = 0;
    \Illuminate\Support\Facades\Event::listen('eloquent.updated: App\Transaction', function ($t) use ($pedido, &$falhas) {
        if ((int) $t->woocommerce_order_id === $pedido['id'] && $t->payment_status === 'paid') {
            $falhas++;
            throw new \RuntimeException('falha simulada depois de gravar');
        }
    });

    $util->syncOrders($this->b98, $dono);
    $util->syncOrders($this->b98, $dono);

    // A falha aconteceu de fato nos dois syncs (senão "nada gravado" não provaria nada).
    expect($falhas)->toBe(2);
    expect(wooWhSaldo($a, $this->loc98, $pedido['id']))->toBe(['vendas' => 0, 'status' => [], 'estoque' => 10.0, 'fifo' => 0.0]);
    expect(wooWhListaDoSync($this->b98))->toBe([$pedido['id']]);
});

test('pedido da lista mudado na loja antes do sync entra como a loja está agora', function (string $status, int $qtd, array $esperado) {
    $a = wooWhProduto($this->b98, $this->loc98, 10, random_int(700000, 799999));
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $id = wooWhNovoId();
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_skipped_orders' => json_encode([$id])]);
    // O webhook falhou com o pedido completo de 3; na loja ele mudou antes de o sync rodar.
    $agora = wooWhPedido($id, [wooWhLinha($a, $qtd, '10.00')], $status, '10.00');

    wooWhUtilParcial([wooWhPedidoDaLoja($agora)])->syncOrders($this->b98, $dono);

    expect(wooWhSaldo($a, $this->loc98, $id))->toBe($esperado);
    expect(wooWhListaDoSync($this->b98))->toBe([]);
})->with([
    // Cancelado vira rascunho (regra de status de hoje): nenhuma baixa.
    'cancelado' => ['cancelled', 3, ['vendas' => 1, 'status' => ['draft'], 'estoque' => 10.0, 'fifo' => 0.0]],
    // Quantidade mudou de 3 para 2: baixa o que a loja tem agora. Conta à mão: 10 - 2.
    'quantidade alterada' => ['completed', 2, ['vendas' => 1, 'status' => ['final'], 'estoque' => 8.0, 'fifo' => 2.0]],
]);

test('pedido da lista que já virou venda sai da lista sem nova baixa', function () {
    $a = wooWhProduto($this->b98, $this->loc98, 10, random_int(900000, 999999));
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $pedido = wooWhPedido(wooWhNovoId(), [wooWhLinha($a, 3, '30.00')], 'completed', '30.00');
    wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98))->assertOk();
    expect(wooWhSaldo($a, $this->loc98, $pedido['id']))->toBe(['vendas' => 1, 'status' => ['final'], 'estoque' => 7.0, 'fifo' => 3.0]);
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_skipped_orders' => json_encode([$pedido['id']])]);

    wooWhUtilParcial([wooWhPedidoDaLoja($pedido)])->syncOrders($this->b98, $dono);

    expect(wooWhSaldo($a, $this->loc98, $pedido['id']))->toBe(['vendas' => 1, 'status' => ['final'], 'estoque' => 7.0, 'fifo' => 3.0]);
    expect(EnviarEstoqueWooJob::quantidadeParaWoo($this->b98, $a['produto']))->toBe('7.00');
    expect(wooWhListaDoSync($this->b98))->toBe([]);
});

/** Faz a gravação da venda deste pedido falhar já dentro da transação de updateSaleFromOrder. */
function wooWhFalharAoGravar(int $pedidoId, int &$falhas): void
{
    \Illuminate\Support\Facades\Event::listen('eloquent.updated: App\Transaction', function ($t) use ($pedidoId, &$falhas) {
        if ((int) $t->woocommerce_order_id === $pedidoId) {
            $falhas++;
            throw new \Error('falha simulada no meio da atualização');
        }
    });
}

test('atualização que falha no meio desfaz tudo, guarda o pedido e não deixa transação aberta', function (string $caminho) {
    $a = wooWhProduto($this->b98, $this->loc98, 10, random_int(1000000, 1099999));
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $pedido = wooWhPedido(wooWhNovoId(), [wooWhLinha($a, 3, '30.00')], 'completed', '30.00');
    $bom = wooWhPedido(wooWhNovoId(), [], 'completed', '0.00');
    wooWhPost($this, 'order-created', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98))->assertOk();
    // Na loja o pedido passou de 3 para 2: a atualização tem o que gravar.
    $pedido['line_items'][0]['quantity'] = 2;
    $pedido['line_items'][0]['total'] = '20.00';
    $pedido['total'] = '20.00';
    DB::table('business')->where('id', $this->b98)
        ->update(['woocommerce_skipped_orders' => $caminho === 'sync' ? json_encode([$pedido['id']]) : null]);
    $falhas = 0;
    wooWhFalharAoGravar($pedido['id'], $falhas);
    $nivel = DB::transactionLevel();

    if ($caminho === 'webhook') {
        wooWhPost($this, 'order-updated', $this->b98, $pedido, wooWhAssinar(json_encode($pedido), $this->segredo98))->assertOk();
    } else {
        wooWhUtilParcial([wooWhPedidoDaLoja($pedido), wooWhPedidoDaLoja($bom + ['date_modified' => now()->addHour()->format('Y-m-d H:i:s')])])
            ->syncOrders($this->b98, $dono);
        expect(DB::table('transactions')->where('woocommerce_order_id', $bom['id'])->count())->toBe(1);
    }

    expect($falhas)->toBe(1);
    // Transação esquecida aberta: em produção nada depois dela seria gravado, nem a lista abaixo.
    expect(DB::transactionLevel())->toBe($nivel);
    expect(wooWhListaDoSync($this->b98))->toBe([$pedido['id']]);
    // A venda e o estoque ficam como antes da tentativa: 10 - 3.
    expect(wooWhSaldo($a, $this->loc98, $pedido['id']))->toBe(['vendas' => 1, 'status' => ['final'], 'estoque' => 7.0, 'fifo' => 3.0]);
})->with(['webhook', 'sync']);

test('pedido guardado enquanto o sync roda não some quando o sync recupera outro', function () {
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $pedido = wooWhPedido(wooWhNovoId(), [], 'completed', '0.00');
    $chegouNoMeio = wooWhNovoId();
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_skipped_orders' => json_encode([$pedido['id']])]);
    // Enquanto o sync grava o primeiro, um webhook falha e guarda outro pedido na lista.
    $guardou = 0;
    \Illuminate\Support\Facades\Event::listen('eloquent.updated: App\Transaction', function ($t) use ($pedido, $chegouNoMeio, &$guardou) {
        if ((int) $t->woocommerce_order_id === $pedido['id'] && $guardou++ === 0) {
            DB::table('business')->where('id', $t->business_id)
                ->update(['woocommerce_skipped_orders' => json_encode([$pedido['id'], $chegouNoMeio])]);
        }
    });

    wooWhUtilParcial([wooWhPedidoDaLoja($pedido)])->syncOrders($this->b98, $dono);

    expect($guardou)->toBeGreaterThan(0);
    expect(DB::table('transactions')->where('woocommerce_order_id', $pedido['id'])->count())->toBe(1);
    expect(wooWhListaDoSync($this->b98))->toBe([$chegouNoMeio]);
});
