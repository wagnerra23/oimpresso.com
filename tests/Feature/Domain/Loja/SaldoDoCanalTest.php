<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\SaldoDoCanal;
use App\Services\Loja\SeparacaoDaLoja;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Marketplaces\Entities\Anuncio;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Jobs\EnviarSaldoMercadoLivreJob;
use Modules\Marketplaces\Services\MercadoLivre\SaldoNoAnuncio;
use Modules\Marketplaces\Services\PedidoParaVenda;
use Modules\Woocommerce\Jobs\EnviarEstoqueWooJob;
use Modules\Woocommerce\Utils\WoocommerceUtil;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Quanto do estoque vai para o site e para o marketplace (chaves `estoque_de_seguranca` e `saldo_no_mercado_livre`).
 *
 * CONTA À MÃO: local do canal com 5 P e 1 M; outra loja com 4 P. Guardar 2.
 *   P: 5 − 2 = 3; com 1 reservada, 5 − 1 − 2 = 2; somando as lojas, 9 − 1 − 2 = 6.   M: 1 − 2 → 0 (nunca negativo)
 * Woo e Mercado Livre são falsos: nada sai daqui.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    config(['inertia.ssr.enabled' => false]); // o desenho no servidor usa HTTP e aqui nada pode sair
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->canal = EstoqueFixture::locationId($this->biz, '-CAN-'.uniqid());
    $this->loja = EstoqueFixture::locationId($this->biz, '-CAN-L-'.uniqid());
    $this->grade = EstoqueFixture::variableProduct($this->biz, 2);
    [$this->p, $this->m] = array_column($this->grade->variations, 'variation_id');
    Lojas::abastecer($this->grade, 0, $this->canal, 5);
    Lojas::abastecer($this->grade, 1, $this->canal, 1);
    Lojas::abastecer($this->grade, 0, $this->loja, 4);
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);
    $this->dona = $this->usuarioComPermissoes(['business_settings.access', 'sell.create', 'access_all_locations'], $this->empresa);
    $this->ligar = fn (string $regra, bool $sim = true) => app(RegrasDaLoja::class)->definir($this->biz, $regra, $sim);
    $this->guardar = function (string $canal, int $q, bool $todas = false) {
        Lojas::entrar($this, $this->dona);

        return $this->postJson("/loja/canais/{$canal}", ['guardar' => $q, 'todas_as_lojas' => $todas]);
    };
    $this->sku = fn (int $v): string => (string) DB::table('variations')->where('id', $v)->value('sub_sku');
    $this->ml = function (array $quantidades = []): Anuncio {
        $mk = Marketplace::query()->where('slug', Marketplace::MERCADO_LIVRE)->firstOrFail();
        $this->conta = ContaVendedor::withoutGlobalScopes()->create(['business_id' => $this->biz, 'marketplace_id' => $mk->id, 'seller_id_external' => '7001', 'location_id' => $this->canal,
            'access_token' => 'ficticio', 'refresh_token' => 'ficticio', 'access_token_expires_at' => now()->addHours(5), 'status' => 'active']);
        ($this->ligar)('saldo_no_mercado_livre');
        Lojas::entrar($this, $this->dona);
        $id = $this->postJson('/loja/canais/anuncios', ['conta' => $this->conta->id, 'item' => 'mlb-1234567890', 'product_id' => $this->grade->productId])->assertOk()->json('id');

        return Anuncio::withoutGlobalScopes()->findOrFail($id);
    };
    /** O anúncio como o Mercado Livre devolve: P e M com SKU, e uma terceira variação que não é daqui. */
    $this->item = fn (array $mais = []): array => $mais + ['id' => 'MLB1234567890', 'seller_id' => 7001, 'shipping' => ['logistic_type' => 'drop_off'], 'variations' => [
        ['id' => 11, 'attributes' => [['id' => 'SELLER_SKU', 'value_name' => ($this->sku)($this->p)]]],
        ['id' => 12, 'attributes' => [['id' => 'SELLER_SKU', 'value_name' => ($this->sku)($this->m)]]],
        ['id' => 13, 'attributes' => []],
    ]];
    $this->rodar = fn () => app()->call([new EnviarSaldoMercadoLivreJob($this->biz, $this->grade->productId), 'handle']);
});

it('UC-VLOJ-435 · o canal vê o saldo menos as guardadas e as reservadas; a reserva do próprio pedido do site não desconta', function () {
    $canal = app(SaldoDoCanal::class);
    $vai = fn (int $v, float $saldo): float => $canal->paraEnviar($this->biz, 'woocommerce', $this->canal, $v, $saldo);
    expect([$vai($this->p, 5), $vai($this->m, 1)])->toBe([5.0, 1.0]); // desligada: saldo cheio
    ($this->guardar)('woocommerce', 2)->assertNotFound();

    ($this->ligar)('estoque_de_seguranca');
    ($this->guardar)('woocommerce', 2)->assertOk();
    expect([$vai($this->p, 5), $vai($this->m, 1)])->toBe([3.0, 0.0]);

    ($this->ligar)('peca_de_outra_loja');
    $cliente = Lojas::contato($this->biz, (int) $this->dona->id, 'customer');
    $id = app(SeparacaoDaLoja::class)->reservar($this->biz, $this->canal, $this->loja, $cliente, $this->p, 1, now()->addDay(), 'retirada', null, (int) $this->dona->id);
    expect($vai($this->p, 5))->toBe(2.0);
    DB::table('loja_separacoes')->where('id', $id)->update(['origem' => 'site']);
    expect($vai($this->p, 5))->toBe(3.0);
    DB::table('loja_separacoes')->where('id', $id)->update(['origem' => 'reserva']);

    // Somar as lojas só quando o local do canal pode vender sem a peça na hora.
    ($this->guardar)('woocommerce', 2, true)->assertStatus(422);
    $pos = (array) json_decode((string) DB::table('business')->where('id', $this->biz)->value('pos_settings'), true);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['allow_overselling' => 1] + $pos)]);
    ($this->guardar)('woocommerce', 2, true)->assertOk();
    expect($vai($this->p, 5))->toBe(6.0);
});

it('UC-VLOJ-436 · a loja virtual recebe cada tamanho com a conta nova, num lote só', function () {
    $pedidos = [];
    $util = Mockery::mock(WoocommerceUtil::class)->makePartial();
    $cliente = new class($pedidos)
    {
        public function __construct(private array &$pedidos) {}

        public function put(string $e, array $d): array
        {
            $this->pedidos[] = ['put', $e, $d];

            return [];
        }

        public function post(string $e, array $d): array
        {
            $this->pedidos[] = ['post', $e, $d];

            return [];
        }
    };
    $util->shouldReceive('woo_client')->andReturn($cliente);
    app()->instance(WoocommerceUtil::class, $util);
    DB::table('business')->where('id', $this->biz)->update(['quantity_precision' => 2, 'woocommerce_api_settings' => json_encode(['location_id' => $this->canal, 'woocommerce_app_url' => 'https://loja.example'])]);
    DB::table('products')->where('id', $this->grade->productId)->update(['woocommerce_product_id' => 900, 'woocommerce_disable_sync' => 0]);
    DB::table('variations')->where('id', $this->p)->update(['woocommerce_variation_id' => 901]);
    DB::table('variations')->where('id', $this->m)->update(['woocommerce_variation_id' => 902]);
    $rodar = fn () => app()->call([new EnviarEstoqueWooJob($this->biz, $this->grade->productId), 'handle']);

    $rodar();
    expect($pedidos)->toBe([]); // desligada: produto com grade segue só pelo botão, como antes
    ($this->ligar)('estoque_de_seguranca');
    ($this->guardar)('woocommerce', 2)->assertOk();
    Queue::assertPushed(EnviarEstoqueWooJob::class, fn ($j) => $j->productId === $this->grade->productId); // o limite novo já vai
    $rodar();
    expect($pedidos)->toBe([['post', 'products/900/variations/batch', ['update' => [
        ['id' => 901, 'manage_stock' => true, 'stock_quantity' => '3.00'], ['id' => 902, 'manage_stock' => true, 'stock_quantity' => '0.00']]]]]);
});

it('UC-VLOJ-437 · o saldo que muda agenda o envio, e o anúncio recebe cada tamanho sem perder as outras variações', function () {
    ($this->ligar)('estoque_de_seguranca');
    ($this->guardar)('mercado_livre', 2)->assertOk();
    $anuncio = ($this->ml)();
    app(\App\Utils\ProductUtil::class)->decreaseProductQuantity($this->grade->productId, $this->p, $this->canal, 1);
    Queue::assertPushed(EnviarSaldoMercadoLivreJob::class, fn ($j) => [$j->businessId, $j->productId] === [$this->biz, $this->grade->productId]);

    Http::preventStrayRequests();
    Http::fake(['*/items/MLB1234567890*' => Http::sequence()->push(($this->item)())->push(['id' => 'MLB1234567890'])]);
    ($this->rodar)();
    // 4 P − 2 = 2; 1 M − 2 → 0; a variação 13 vai só com o id, para o Mercado Livre não a apagar.
    Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r->data() === ['variations' => [['id' => 11, 'available_quantity' => 2], ['id' => 12, 'available_quantity' => 0], ['id' => 13]]]);
    expect([$anuncio->refresh()->stock_marketplace, $anuncio->sync_error])->toBe([2, null])->and($anuncio->last_sync_at)->not->toBeNull();
    $this->get('/loja/canais')->assertInertia(fn ($p) => $p->component('Loja/Canais/Index')->where('anuncios.0.tamanhos', [['sku' => ($this->sku)($this->p), 'vai' => 2], ['sku' => ($this->sku)($this->m), 'vai' => 0]]));
});

it('UC-VLOJ-438 · não mexe em anúncio do Full, de outro vendedor ou sem SKU; e o motivo aparece na tela', function (array $item, string $motivo) {
    $anuncio = ($this->ml)();
    Http::preventStrayRequests();
    Http::fake(['*/items/*' => Http::response(($this->item)($item))]);
    ($this->rodar)();
    Http::assertNotSent(fn ($r) => $r->method() === 'PUT');
    expect($anuncio->refresh()->sync_error)->toContain($motivo)->and($anuncio->stock_marketplace)->toBeNull();
})->with([
    'Full' => [['shipping' => ['logistic_type' => 'fulfillment']], 'Full'],
    'outro vendedor' => [['seller_id' => 9], 'não é da conta'],
    'sem SKU' => [['variations' => [['id' => 11, 'attributes' => []]]], 'SKU'],
]);

it('UC-VLOJ-438 · acesso recusado desconecta a conta sem repetir; fora do ar, tenta de novo; o pedido com tamanho entra pelo SKU', function () {
    $anuncio = ($this->ml)();
    Http::preventStrayRequests();
    Http::fake(['*/items/*' => Http::sequence()->push([], 503)->push([], 401)]);
    expect(fn () => ($this->rodar)())->toThrow(RuntimeException::class);
    ($this->rodar)();
    expect($this->conta->refresh()->status)->toBe('token_expired')->and($anuncio->refresh()->sync_error)->toContain('conecte de novo');

    // O anúncio ligado ao produto com grade não pode travar a entrada do pedido: o SKU diz o tamanho.
    $linhas = app(PedidoParaVenda::class)->linhas($this->biz, (int) $anuncio->marketplace_id, ['order_items' => [['item' => ['id' => 'MLB1234567890', 'seller_sku' => ($this->sku)($this->m)], 'quantity' => 1, 'unit_price' => 20]]]);
    expect($linhas['linhas'][0]['variation_id'])->toBe($this->m);
});

it('UC-VLOJ-439 · [T0] conta, produto e anúncio de outra empresa não entram; desligada, nada sai e a tela responde 404', function () {
    $anuncio = ($this->ml)();
    $corpo = ['conta' => $this->conta->id, 'item' => 'MLB9999999999', 'product_id' => $this->grade->productId];
    $this->postJson('/loja/canais/anuncios', ['item' => 'MLB1234567890'] + $corpo)->assertStatus(422); // já ligado
    $vizinha = $this->seededSupportClientTenant();
    foreach (['saldo_no_mercado_livre', 'estoque_de_seguranca'] as $r) {
        app(RegrasDaLoja::class)->definir((int) $vizinha->id, $r, true);
    }
    Lojas::entrar($this, $this->usuarioComPermissoes(['business_settings.access'], $vizinha));
    $this->postJson('/loja/canais/anuncios', $corpo)->assertStatus(422);
    $this->postJson("/loja/canais/anuncios/{$anuncio->id}/desligar")->assertNotFound();
    $this->get('/loja/canais')->assertInertia(fn ($p) => $p->where('anuncios', [])->where('contas', []));

    ($this->ligar)('saldo_no_mercado_livre', false);
    Http::preventStrayRequests();
    Http::fake();
    ($this->rodar)();
    Http::assertNothingSent();
    Lojas::entrar($this, $this->dona);
    $this->get('/loja/canais')->assertNotFound();
});

it('UC-VLOJ-547 · peça simples que nunca passou pelo local do canal também soma todas as lojas', function () {
    // CONTA À MÃO: canal sem linha de saldo; a outra loja tem 4. Guardar 1: 4 − 1 = 3. Desligada, 0 como antes.
    $peca = EstoqueFixture::singleProduct($this->biz);
    Lojas::abastecer($peca, 0, $this->loja, 4);
    DB::table('products')->where('id', $peca->productId)->update(['woocommerce_product_id' => 910, 'woocommerce_disable_sync' => 0]);
    $pos = (array) json_decode((string) DB::table('business')->where('id', $this->biz)->value('pos_settings'), true);
    DB::table('business')->where('id', $this->biz)->update(['quantity_precision' => 2, 'pos_settings' => json_encode(['allow_overselling' => 1] + $pos),
        'woocommerce_api_settings' => json_encode(['location_id' => $this->canal, 'woocommerce_app_url' => 'https://loja.example'])]);
    expect(DB::table('variation_location_details')->where('product_id', $peca->productId)->where('location_id', $this->canal)->exists())->toBeFalse()
        ->and(EnviarEstoqueWooJob::quantidadeParaWoo($this->biz, $peca->productId))->toBe('0.00');
    ($this->ligar)('estoque_de_seguranca');
    expect(EnviarEstoqueWooJob::quantidadeParaWoo($this->biz, $peca->productId))->toBe('0.00'); // só o local do canal
    ($this->guardar)('woocommerce', 1, true)->assertOk();
    expect(EnviarEstoqueWooJob::quantidadeParaWoo($this->biz, $peca->productId))->toBe('3.00');
});

it('UC-VLOJ-548 · com o saldo no Mercado Livre desligado, o pedido de anúncio com tamanhos é recusado como antes', function () {
    $anuncio = ($this->ml)();
    $pedido = ['order_items' => [['item' => ['id' => 'MLB1234567890', 'seller_sku' => ($this->sku)($this->m)], 'quantity' => 1, 'unit_price' => 20]]];
    $ler = fn () => app(PedidoParaVenda::class)->linhas($this->biz, (int) $anuncio->marketplace_id, $pedido);
    expect($ler()['linhas'][0]['variation_id'])->toBe($this->m);
    ($this->ligar)('saldo_no_mercado_livre', false);
    expect($ler())->toBe('anúncio MLB1234567890 está ligado a um produto com mais de uma variação: escolha a variação no anúncio');
});

it('UC-VLOJ-820 · o anúncio de kit recebe quantos kits o componente mais escasso permite, e a venda do componente o atualiza', function () {
    // CONTA À MÃO: kit = 2 P + 1 B; no canal, P = 5 e B = 4. min(piso(5 ÷ 2), 4) = 2.
    $b = EstoqueFixture::singleProduct($this->biz);
    Lojas::abastecer($b, 0, $this->canal, 4);
    $kit = EstoqueFixture::singleProduct($this->biz);
    $compor = fn (array $itens) => DB::table('variations')->where('id', $kit->variationId())->update(['combo_variations' => json_encode($itens)]);
    $itens = [['variation_id' => $this->p, 'quantity' => 2, 'unit_id' => null], ['variation_id' => $b->variationId(), 'quantity' => 1, 'unit_id' => null]];
    DB::table('products')->where('id', $kit->productId)->update(['type' => 'combo']);
    $compor($itens);
    ($this->ml)(); // conta conectada e chave ligada
    // SUPERADMIN: fixture do anúncio do kit.
    $anuncio = Anuncio::withoutGlobalScopes()->create(['business_id' => $this->biz, 'account_id' => $this->conta->id, 'marketplace_id' => $this->conta->marketplace_id,
        'product_id' => $kit->productId, 'variation_id' => null, 'item_id_external' => 'MLB7777777777', 'status' => 'active']);
    $vai = fn (): array => array_values(app(SaldoNoAnuncio::class)->quantidades($anuncio, $this->canal));
    $vender = fn () => app(\App\Utils\ProductUtil::class)->decreaseProductQuantity($this->grade->productId, $this->p, $this->canal, 1);
    $doKit = fn ($j) => [$j->businessId, $j->productId] === [$this->biz, $kit->productId];
    $rodar = fn () => app()->call([new EnviarSaldoMercadoLivreJob($this->biz, $kit->productId), 'handle']);
    expect($vai())->toBe([2])
        // 2ª prova: a conta de kits do núcleo, a que a venda do balcão usa.
        ->and((int) app(\App\Utils\ProductUtil::class)->calculateComboQuantity($this->canal, $itens))->toBe(2);

    // Chave desligada: vender o componente não agenda e nada sai.
    Http::preventStrayRequests();
    Http::fake(['*/items/MLB7777777777*' => Http::response(['id' => 'MLB7777777777', 'seller_id' => 7001, 'variations' => []])]);
    ($this->ligar)('saldo_no_mercado_livre', false);
    $vender(); // P = 4
    $rodar();
    Queue::assertNotPushed(EnviarSaldoMercadoLivreJob::class, $doKit);
    Http::assertNothingSent();

    ($this->ligar)('saldo_no_mercado_livre');
    $vender(); // P = 3 → piso(3 ÷ 2) = 1
    Queue::assertPushed(EnviarSaldoMercadoLivreJob::class, $doKit);
    $rodar();
    Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r->data() === ['available_quantity' => 1]);

    // Margem de 2 em cada componente: P 3 − 2 = 1 → 0 kits; B 4 − 2 = 2.
    ($this->ligar)('estoque_de_seguranca');
    ($this->guardar)('mercado_livre', 2)->assertOk();
    expect($vai())->toBe([0]);
    ($this->guardar)('mercado_livre', 0)->assertOk();
    expect($vai())->toBe([1]);

    // Kit que o pedido recusaria vai com zero: sem composição, ou com componente de outra empresa.
    $compor([]);
    expect($vai())->toBe([0]);
    $alheio = EstoqueFixture::singleProduct((int) $this->seededSupportClientTenant()->id);
    $compor([['variation_id' => $alheio->variationId(), 'quantity' => 1, 'unit_id' => null]]);
    expect($vai())->toBe([0]);
});
