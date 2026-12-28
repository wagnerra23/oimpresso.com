<?php

declare(strict_types=1);
// @covers-us US-MKT-007

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Marketplaces\Entities\Anuncio;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\Marketplaces\Jobs\VirarVendaJob;
use Modules\Marketplaces\Services\PedidoParaVenda;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato do pedido pago do Mercado Livre que vira venda (US-MKT-007 · ADR 0439).
 *
 * ⚠️ Eixo VALOR e ESTOQUE (regra mestre). Dupla prova de cada número:
 *  - valor: (a) `final_total` e a linha gravados na venda e (b) o total escrito à mão no
 *    teste (3 × 12,35 = 37,05), que não sai do mesmo laço do serviço;
 *  - estoque: (a) saldo lido de `variation_location_details` e (b) conta à mão (10 − 3 = 7).
 * Vermelho aqui é achado, não teste a "consertar": a correção volta a [W].
 *
 * Decisões [W] 2026-10-26: baixa quando o ML confirma pago; local escolhido na conta.
 * Tenant 98 contra o 99 (ADR 0358). SKIP em SQLite.
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('mkt_account_credentials', 'location_id')) {
        $this->markTestSkipped('Precisa do schema MySQL com mkt_* e estoque (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->user98 = EstoqueFixture::userId($this->b98);
    $this->loc98 = EstoqueFixture::locationId($this->b98, '-ML');
    $this->ml = Marketplace::query()->where('slug', Marketplace::MERCADO_LIVRE)->firstOrFail();

    if (! DB::table('contacts')->where('business_id', $this->b98)->where('is_default', 1)->exists()) {
        DB::table('contacts')->insert([
            'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Consumidor Final', 'contact_id' => 'CF-ML',
            'mobile' => '', 'is_default' => 1, 'created_by' => $this->user98, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // Produto com 10 no local e lastro de compra (sem ele o mapPurchaseSell aborta).
    $this->produto = EstoqueFixture::singleProduct($this->b98);
    EstoqueFixture::setStock($this->produto, 0, $this->loc98, 10.0);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->b98, 'type' => 'purchase', 'status' => 'received', 'location_id' => $this->loc98,
        'payment_status' => 'paid', 'transaction_date' => now()->subDay(), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $this->user98, 'essentials_duration' => 0, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $this->produto->productId,
        'variation_id' => $this->produto->variations[0]['variation_id'], 'quantity' => 10, 'quantity_sold' => 0,
        'quantity_adjusted' => 0, 'quantity_returned' => 0, 'purchase_price' => 8, 'purchase_price_inc_tax' => 8,
        'item_tax' => 0, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);
    $this->sku = (string) DB::table('variations')->where('id', $this->produto->variations[0]['variation_id'])->value('sub_sku');

    // SUPERADMIN: fixture da conta conectada da 98 com o local escolhido.
    $this->conta = ContaVendedor::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'marketplace_id' => $this->ml->id, 'seller_id_external' => '7001',
        'location_id' => $this->loc98, 'access_token' => 't', 'refresh_token' => 'r',
    ]);

    $this->pedido = function (array $extra = [], ?string $sku = null) {
        // SUPERADMIN: fixture do pedido já gravado pela US-MKT-006.
        return PedidoMarketplace::withoutGlobalScopes()->create($extra + [
            'business_id' => $this->b98, 'account_id' => $this->conta->id, 'marketplace_id' => $this->ml->id,
            'order_id_external' => 'ML-'.uniqid(), 'status_external' => 'paid', 'total_amount' => 99.80,
            'date_created_external' => now(),
            'raw_payload' => ['order_items' => [['item' => ['id' => 'MLB-SEM-VINCULO', 'seller_sku' => $sku ?? $this->sku], 'quantity' => 2, 'unit_price' => 49.9]]],
        ]);
    };
    $this->saldo = fn () => EstoqueFixture::currentStock($this->produto, 0, $this->loc98);
});

it('US-MKT-007 · pedido pago vira venda final com o total do ML e baixa o estoque (dupla prova)', function () {
    // Prova independente, escrita à mão: 3 × 12,35 = 37,05 (não sai do laço do serviço).
    $pedido = ($this->pedido)(['total_amount' => 37.05, 'raw_payload' => ['order_items' => [
        ['item' => ['id' => 'MLB-SEM-VINCULO', 'seller_sku' => $this->sku], 'quantity' => 3, 'unit_price' => 12.35],
    ]]]);

    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK);

    // SUPERADMIN: releitura direta do pedido e da venda gravados.
    $txId = (int) PedidoMarketplace::withoutGlobalScopes()->find($pedido->id)->transaction_id;
    $venda = DB::table('transactions')->where('id', $txId)->first();
    $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $txId)->get();

    expect((int) $venda->business_id)->toBe($this->b98)
        ->and($venda->type)->toBe('sell')
        ->and($venda->status)->toBe('final')
        ->and((int) $venda->location_id)->toBe($this->loc98)
        ->and(round((float) $venda->final_total, 2))->toBe(37.05)
        ->and($linhas)->toHaveCount(1)
        ->and(round((float) $linhas[0]->quantity, 4))->toBe(3.0)
        ->and(round((float) $linhas[0]->unit_price_inc_tax, 2))->toBe(12.35)
        ->and($venda->payment_status)->toBe('due');

    // Estoque, à mão: 10 − 3 = 7.
    expect(($this->saldo)())->toBe(7.0);
});

it('US-MKT-007 · frete do ML fica no pedido e não muda o total da venda', function () {
    // À mão: frete pago pelo comprador 15,90; venda segue 2 × 49,90 = 99,80.
    $pedido = ($this->pedido)(['raw_payload' => [
        'order_items' => [['item' => ['id' => 'MLB-SEM-VINCULO', 'seller_sku' => $this->sku], 'quantity' => 2, 'unit_price' => 49.9]],
        'payments' => [['shipping_cost' => 15.9]],
    ]]);

    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK);

    // SUPERADMIN: releitura direta do pedido gravado.
    $gravado = PedidoMarketplace::withoutGlobalScopes()->find($pedido->id);
    expect(round((float) $gravado->shipping_cost, 2))->toBe(15.9)
        ->and(round((float) DB::table('transactions')->where('id', $gravado->transaction_id)->value('final_total'), 2))->toBe(99.8);
});

it('US-MKT-007 · a taxa do ML (sale_fee) não é gravada: total_fee continua vazio', function () {
    // Pendente: não se sabe se `sale_fee` vem por unidade ou por linha (decisão [W] 2026-12-28).
    $pedido = ($this->pedido)(['raw_payload' => [
        'order_items' => [['item' => ['id' => 'MLB-SEM-VINCULO', 'seller_sku' => $this->sku], 'quantity' => 2, 'unit_price' => 49.9, 'sale_fee' => 4.2]],
        'payments' => [['shipping_cost' => 15.9]],
    ]]);

    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK);

    $gravado = DB::table('mkt_orders')->where('id', $pedido->id)->first();
    // O frete gravado prova que o trecho dos custos rodou; só a taxa ficou de fora.
    expect(round((float) $gravado->shipping_cost, 2))->toBe(15.9)
        ->and($gravado->total_fee)->toBeNull();
});

it('US-MKT-007 · cupom fora do preço unitário recusa o pedido dizendo o motivo, sem venda nem baixa', function () {
    // Linhas 2 × 49,90 = 99,80; o ML informa 89,80 e cupom de 10,00.
    $pedido = ($this->pedido)(['total_amount' => 89.80, 'raw_payload' => [
        'order_items' => [['item' => ['id' => 'MLB-SEM-VINCULO', 'seller_sku' => $this->sku], 'quantity' => 2, 'unit_price' => 49.9]],
        'coupon' => ['amount' => 10],
    ]]);

    expect(app(PedidoParaVenda::class)->converter($pedido))->toContain('cupom ou desconto de 10')
        // SUPERADMIN: confere que o pedido segue sem venda.
        ->and(PedidoMarketplace::withoutGlobalScopes()->find($pedido->id)->transaction_id)->toBeNull()
        ->and(($this->saldo)())->toBe(10.0);
});

it('US-MKT-007 · a mesma notificação de novo não cria segunda venda nem baixa de novo', function () {
    $pedido = ($this->pedido)();
    app(PedidoParaVenda::class)->converter($pedido);

    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe('pedido já virou venda')
        ->and(DB::table('transactions')->where('business_id', $this->b98)->where('source', 'mercado_livre')->where('staff_note', 'Pedido Mercado Livre '.$pedido->order_id_external)->count())->toBe(1)
        ->and(($this->saldo)())->toBe(8.0);
});

it('US-MKT-007 · total que não bate, pedido não pago ou conta sem local não criam venda nem mexem no estoque', function () {
    $semBater = ($this->pedido)(['total_amount' => 120.00]);
    $naoPago = ($this->pedido)(['status_external' => 'payment_required']);

    expect(app(PedidoParaVenda::class)->converter($semBater))->toStartWith('total das linhas (99.8) não bate')
        ->and(app(PedidoParaVenda::class)->converter($naoPago))->toBe('pedido ainda não está pago no Mercado Livre');

    $this->conta->forceFill(['location_id' => null])->save();
    $semLocal = ($this->pedido)();
    expect(app(PedidoParaVenda::class)->converter($semLocal))->toBe('conta sem local de venda escolhido');

    // SUPERADMIN: confere que nenhum dos três ganhou venda.
    expect(PedidoMarketplace::withoutGlobalScopes()->whereIn('id', [$semBater->id, $naoPago->id, $semLocal->id])->whereNotNull('transaction_id')->count())->toBe(0)
        ->and(($this->saldo)())->toBe(10.0);
});

it('US-MKT-007 · SKU de produto de outra empresa não é usado (98 nunca vende produto da 99)', function () {
    $produto99 = EstoqueFixture::singleProduct($this->b99);
    $sku99 = (string) DB::table('variations')->where('id', $produto99->variations[0]['variation_id'])->value('sub_sku');
    $pedido = ($this->pedido)([], $sku99);

    expect(app(PedidoParaVenda::class)->converter($pedido))->toStartWith('item MLB-SEM-VINCULO sem anúncio vinculado')
        ->and(($this->saldo)())->toBe(10.0);
});

it('US-MKT-007 · falha definitiva fica gravada no pedido com o motivo, e some quando a venda sai', function () {
    $pedido = ($this->pedido)(['total_amount' => 120.00]);
    // SUPERADMIN: releitura direta das colunas de falha.
    $relido = fn () => DB::table('mkt_orders')->where('business_id', $this->b98)->where('id', $pedido->id)->first();

    app()->call([new VirarVendaJob($this->b98, (int) $pedido->id), 'handle']);

    expect($relido()->falha_etapa)->toBe('venda')
        ->and($relido()->falha_motivo)->toStartWith('total das linhas (99.8) não bate')
        ->and($relido()->falha_em)->not->toBeNull()
        ->and($relido()->transaction_id)->toBeNull();

    // O ML corrige o total e manda de novo: a venda sai e a falha da etapa some.
    DB::table('mkt_orders')->where('id', $pedido->id)->update(['total_amount' => 99.80]);
    app()->call([new VirarVendaJob($this->b98, (int) $pedido->id), 'handle']);

    expect($relido()->transaction_id)->not->toBeNull()
        ->and($relido()->falha_etapa)->toBeNull()
        ->and($relido()->falha_motivo)->toBeNull();
});

it('US-MKT-007 · pedido esperando pagamento não é falha, e job de outra empresa não grava nada', function () {
    $naoPago = ($this->pedido)(['status_external' => 'payment_required']);
    $semBater = ($this->pedido)(['total_amount' => 120.00]);

    app()->call([new VirarVendaJob($this->b98, (int) $naoPago->id), 'handle']);
    app()->call([new VirarVendaJob($this->b99, (int) $semBater->id), 'handle']);

    expect(DB::table('mkt_orders')->whereIn('id', [$naoPago->id, $semBater->id])->whereNotNull('falha_motivo')->count())->toBe(0);
});

it('US-MKT-007 · exceção inesperada vai para failed() e grava só o nome dela, sem a mensagem', function () {
    $pedido = ($this->pedido)();

    (new VirarVendaJob($this->b98, (int) $pedido->id))->failed(new RuntimeException('cpf 12345678909 vazou'));

    $linha = DB::table('mkt_orders')->where('id', $pedido->id)->first();
    expect($linha->falha_etapa)->toBe('venda')
        ->and($linha->falha_motivo)->toBe('falha inesperada ao criar a venda: RuntimeException')
        ->and($linha->falha_motivo)->not->toContain('12345678909');
});

it('US-MKT-007 · anúncio sem variação num produto com duas variações recusa o pedido e não baixa nenhuma', function () {
    $variavel = EstoqueFixture::variableProduct($this->b98, 2);
    EstoqueFixture::setStock($variavel, 0, $this->loc98, 5.0);
    EstoqueFixture::setStock($variavel, 1, $this->loc98, 5.0);
    // SUPERADMIN: fixture do anúncio ligado só ao produto (sem variation_id).
    Anuncio::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'account_id' => $this->conta->id, 'marketplace_id' => $this->ml->id,
        'product_id' => $variavel->productId, 'variation_id' => null, 'item_id_external' => 'MLB-VARIAVEL',
    ]);
    $pedido = ($this->pedido)(['raw_payload' => ['order_items' => [['item' => ['id' => 'MLB-VARIAVEL', 'seller_sku' => ''], 'quantity' => 2, 'unit_price' => 49.9]]]]);

    expect(app(PedidoParaVenda::class)->converter($pedido))->toStartWith('anúncio MLB-VARIAVEL está ligado a um produto com mais de uma variação')
        // SUPERADMIN: confere que o pedido segue sem venda.
        ->and(PedidoMarketplace::withoutGlobalScopes()->find($pedido->id)->transaction_id)->toBeNull()
        ->and(EstoqueFixture::currentStock($variavel, 0, $this->loc98))->toBe(5.0)
        ->and(EstoqueFixture::currentStock($variavel, 1, $this->loc98))->toBe(5.0);
});

it('US-MKT-007 · anúncio sem variação num produto de variação única vira venda e baixa essa variação', function () {
    // SUPERADMIN: fixture do anúncio ligado só ao produto de variação única.
    Anuncio::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'account_id' => $this->conta->id, 'marketplace_id' => $this->ml->id,
        'product_id' => $this->produto->productId, 'variation_id' => null, 'item_id_external' => 'MLB-UNICA',
    ]);
    $pedido = ($this->pedido)(['raw_payload' => ['order_items' => [['item' => ['id' => 'MLB-UNICA', 'seller_sku' => ''], 'quantity' => 2, 'unit_price' => 49.9]]]]);

    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK)
        ->and(($this->saldo)())->toBe(8.0);
});

it('US-MKT-007 · SKU em dois cadastros da empresa recusa o pedido e não baixa nenhum', function () {
    $outro = EstoqueFixture::singleProduct($this->b98);
    EstoqueFixture::setStock($outro, 0, $this->loc98, 7.0);
    DB::table('variations')->where('id', $outro->variations[0]['variation_id'])->update(['sub_sku' => $this->sku]);
    $pedido = ($this->pedido)();

    expect(app(PedidoParaVenda::class)->converter($pedido))->toStartWith("SKU {$this->sku} está em mais de um cadastro")
        ->and(($this->saldo)())->toBe(10.0)
        ->and(EstoqueFixture::currentStock($outro, 0, $this->loc98))->toBe(7.0);
});

it('US-MKT-007 · a data da venda é a do pedido no ML convertida para o fuso da empresa', function () {
    DB::table('business')->where('id', $this->b98)->update(['time_zone' => 'America/Sao_Paulo']);
    // 10:00 em −04:00 = 14:00 UTC = 11:00 em São Paulo (−03:00, sem horário de verão desde 2019).
    $pedido = ($this->pedido)(['raw_payload' => [
        'date_created' => '2026-10-26T10:00:00.000-04:00',
        'order_items' => [['item' => ['id' => 'MLB-SEM-VINCULO', 'seller_sku' => $this->sku], 'quantity' => 2, 'unit_price' => 49.9]],
    ]]);

    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK);
    // SUPERADMIN: releitura da venda gravada.
    $txId = (int) PedidoMarketplace::withoutGlobalScopes()->find($pedido->id)->transaction_id;

    expect((string) DB::table('transactions')->where('id', $txId)->value('transaction_date'))->toBe('2026-10-26 11:00:00');
});
