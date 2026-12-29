<?php

declare(strict_types=1);
// @covers-us US-MKT-007
// Cobre UC-PEDIDO-06, UC-PEDIDO-07 e UC-PEDIDO-09 (resources/js/Pages/Marketplaces/Pedidos.casos.md).

use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\Transaction;
use App\Utils\ProductUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Marketplaces\Entities\Anuncio;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\Marketplaces\Entities\WebhookRecebido;
use Modules\Marketplaces\Jobs\ProcessarNotificacaoMercadoLivreJob;
use Modules\Marketplaces\Jobs\VirarVendaJob;
use Modules\Marketplaces\Services\CancelarVendaDoPedido;
use Modules\Marketplaces\Services\PedidoParaVenda;
use Modules\NfeBrasil\Jobs\CancelarNfeJob;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\ProdutoFiscalContext;
use Modules\NfeBrasil\Services\Tributacao\TributoCalculado;
use Tests\Support\CenarioDeLojas;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;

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
    $this->envioNoMl = [['status' => 'pending']];
    $this->nivelNaConsulta = null;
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

/**
 * Kit = 2 A + 1 B no local da conta, com A = 6 e B = 5 (saldo e lote de compra). "Controlar estoque" ligado no kit,
 * que é o padrão do cadastro.
 *
 * @return array{kit: EstoqueProduto, a: EstoqueProduto, b: EstoqueProduto, loteA: int, loteB: int, sku: string, composicao: list<array<string, int>>}
 */
function mktKit(int $biz, int $local): array
{
    $a = EstoqueFixture::singleProduct($biz);
    $b = EstoqueFixture::singleProduct($biz);
    $loteA = CenarioDeLojas::abastecer($a, 0, $local, 6);
    $loteB = CenarioDeLojas::abastecer($b, 0, $local, 5);
    $kit = EstoqueFixture::singleProduct($biz);
    $composicao = [
        ['variation_id' => $a->variationId(), 'quantity' => 2, 'unit_id' => $a->unitId],
        ['variation_id' => $b->variationId(), 'quantity' => 1, 'unit_id' => $b->unitId],
    ];
    DB::table('products')->where('id', $kit->productId)->update(['type' => 'combo']);
    DB::table('variations')->where('id', $kit->variationId())->update(['combo_variations' => json_encode($composicao)]);

    return ['kit' => $kit, 'a' => $a, 'b' => $b, 'loteA' => $loteA, 'loteB' => $loteB, 'composicao' => $composicao,
        'sku' => (string) DB::table('variations')->where('id', $kit->variationId())->value('sub_sku')];
}

/** Saldos [A, B, kit] no local. @return list<float> */
function mktSaldosDoKit(array $k, int $local): array
{
    return array_map(fn (string $p) => EstoqueFixture::currentStock($k[$p], 0, $local), ['a', 'b', 'kit']);
}

/** Notificação do ML dizendo que o pedido está cancelado, pelo job de produção (HTTP falso). */
function mktCancelarNoMl(object $t, PedidoMarketplace $pedido, array $extra = []): void
{
    $t->conta->forceFill(['access_token_expires_at' => now()->addHours(3)])->save();
    $numero = $pedido->order_id_external;
    Http::fake([
        'api.mercadolibre.com/orders/'.$numero => Http::response($extra + [
            'id' => (int) $numero, 'status' => 'cancelled', 'total_amount' => (float) $pedido->total_amount, 'seller' => ['id' => 7001],
        ] + (array) $pedido->raw_payload),
        // Lido na hora da chamada: o teste troca `$t->envioNoMl` entre um aviso e outro.
        'api.mercadolibre.com/shipments/*' => function () use ($t) {
            $t->nivelNaConsulta = DB::transactionLevel();

            return Http::response(...$t->envioNoMl);
        },
    ]);
    // SUPERADMIN: fixture da notificação recebida na 98.
    $log = WebhookRecebido::withoutGlobalScopes()->create([
        'business_id' => $t->b98, 'marketplace_id' => $t->ml->id, 'topic' => 'orders_v2', 'resource_external' => '/orders/'.$numero,
        'signature_valid' => false, 'processing_status' => WebhookRecebido::PENDENTE, 'received_at' => now(),
    ]);
    app()->call([new ProcessarNotificacaoMercadoLivreJob($t->b98, (int) $t->conta->id, (int) $log->id), 'handle']);
}

/** Pedido de 3 × 12,35 = 37,05 já convertido em venda (saldo 10 → 7). @return array{0: PedidoMarketplace, 1: int} */
function mktPedidoVendido(object $t): array
{
    $pedido = ($t->pedido)(['order_id_external' => (string) random_int(3_000_000, 900_000_000), 'total_amount' => 37.05, 'raw_payload' => ['order_items' => [
        ['item' => ['id' => 'MLB-SEM-VINCULO', 'seller_sku' => $t->sku], 'quantity' => 3, 'unit_price' => 12.35],
    ]]]);
    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK)
        ->and(($t->saldo)())->toBe(7.0);

    return [$pedido, (int) DB::table('mkt_orders')->where('id', $pedido->id)->value('transaction_id')];
}

/** Etapa atual da venda no processo. */
function mktEtapa(int $tx): ?string
{
    return DB::table('transactions as t')->join('sale_process_stages as s', 's.id', '=', 't.current_stage_id')->where('t.id', $tx)->value('s.key');
}

it('UC-PEDIDO-06 · pedido de kit grava as linhas dos componentes e baixa cada um, uma vez só (dupla prova)', function () {
    $k = mktKit($this->b98, $this->loc98);
    $util = app(ProductUtil::class);
    expect((int) $util->calculateComboQuantity($this->loc98, $k['composicao']))->toBe(3); // min(6 ÷ 2, 5 ÷ 1)
    $pedido = ($this->pedido)([], $k['sku']); // 2 kits × 49,90 = 99,80

    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK);

    // Caminho 1, à mão: A 6 − 2×2 = 2; B 5 − 2×1 = 3; o kit não tem saldo próprio.
    expect(mktSaldosDoKit($k, $this->loc98))->toBe([2.0, 3.0, 0.0]);
    // Caminho 2, a conta de kits do núcleo: min(2 ÷ 2, 3 ÷ 1) = 1, que é 3 − 2 vendidos.
    expect((int) $util->calculateComboQuantity($this->loc98, $k['composicao']))->toBe(1);

    $tx = (int) DB::table('mkt_orders')->where('id', $pedido->id)->value('transaction_id');
    $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $tx)->orderBy('id')->get();
    $pai = $linhas->firstWhere('product_id', $k['kit']->productId);
    $filhas = $linhas->where('parent_sell_line_id', $pai->id);
    expect($linhas)->toHaveCount(3)
        ->and($filhas->pluck('children_type')->unique()->all())->toBe(['combo'])
        ->and($filhas->mapWithKeys(fn ($l) => [(int) $l->product_id => (float) $l->quantity])->all())->toBe([$k['a']->productId => 4.0, $k['b']->productId => 2.0])
        ->and(round((float) DB::table('transactions')->where('id', $tx)->value('final_total'), 2))->toBe(99.8);
    // Casado com a compra pelos componentes, como na venda do balcão.
    expect((float) DB::table('purchase_lines')->where('id', $k['loteA'])->value('quantity_sold'))->toBe(4.0)
        ->and((float) DB::table('purchase_lines')->where('id', $k['loteB'])->value('quantity_sold'))->toBe(2.0)
        ->and(DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $pai->id)->count())->toBe(0);

    // O mesmo aviso de novo não baixa de novo.
    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe('pedido já virou venda')
        ->and(mktSaldosDoKit($k, $this->loc98))->toBe([2.0, 3.0, 0.0]);
});

/** Os dados da NF-e que o EmitirNfeDoPedidoJob mandaria à SEFAZ (mesmo método, sem certificado nem envio). */
function mktDadosDaNota(int $biz, int $tx): array
{
    // SUPERADMIN: fixture da configuração fiscal da empresa do teste.
    NfeBusinessConfig::withoutGlobalScopes()->updateOrCreate(['business_id' => $biz], ['regime' => 'simples', 'tributacao_default' => ['ncm_default' => '49111090', 'cfop' => '5102']]);
    $motor = new class extends MotorTributarioService
    {
        public function __construct()
        {
        }

        public function calcular(ProdutoFiscalContext $produto, int $businessId, string $ufOrigem, string $ufDestino): TributoCalculado
        {
            return new TributoCalculado(cfop: '5102', csosn: '102', cst: null, aliquota_icms: 0.0, aliquota_pis: 0.0, aliquota_cofins: 0.0, aliquota_ipi: 0.0,
                valor_icms: 0.0, valor_pis: 0.0, valor_cofins: 0.0, valor_ipi: 0.0, nivel_usado: 2, regra_id: null);
        }
    };
    $nfe = new NfeService(Mockery::mock(CertificadoService::class), null, $motor);

    return (new ReflectionMethod($nfe, 'dadosDaTransaction'))->invoke($nfe, Transaction::query()->where('business_id', $biz)->findOrFail($tx), '55');
}

it('UC-PEDIDO-06 · a NF-e do pedido de kit sai só com o kit, pelo total do pedido e sem desconto', function () {
    $k = mktKit($this->b98, $this->loc98);
    $pedido = ($this->pedido)([], $k['sku']); // 2 kits × 49,90 = 99,80
    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK);
    $tx = (int) DB::table('mkt_orders')->where('id', $pedido->id)->value('transaction_id');

    $nota = mktDadosDaNota($this->b98, $tx);

    expect($nota['dets'])->toHaveCount(1)
        ->and($nota['dets'][0]['cprod'])->toBe($k['sku'])
        ->and((float) $nota['dets'][0]['vprod'])->toBe(99.8)
        ->and((float) $nota['total']['v_prod'])->toBe(99.8)
        ->and((float) $nota['total']['v_desc'])->toBe(0.0)
        ->and((float) $nota['total']['v_nf'])->toBe(99.8);

    // Os componentes guardam a parte deles no preço do kit: é dela que o lucro bruto do kit é calculado.
    $partes = DB::table('transaction_sell_lines')->where('transaction_id', $tx)->where('children_type', 'combo')->get();
    expect(round((float) $partes->sum(fn ($l) => $l->quantity * $l->unit_price_inc_tax), 2))->toBeGreaterThan(0.0);

    // A regra do kit vale para toda venda (R-NFE-051): a mesma venda no balcão também sai só com o kit.
    $balcao = Transaction::query()->where('business_id', $this->b98)->findOrFail($tx)->forceFill(['source' => null]);
    expect(app(NfeService::class)->linhasDaNota($balcao))->toHaveCount(1);

    // A devolução casa o único item da nota com a linha do kit; com as linhas dos componentes ela seria recusada.
    $devolucao = app(\Modules\NfeBrasil\Services\DevolucaoService::class);
    $daNota = (new ReflectionMethod($devolucao, 'linhasDaNota'))->invoke($devolucao, $this->b98, $tx);
    $xml = "<NFe><infNFe><det nItem=\"1\"><prod><cProd>{$k['sku']}</cProd><qCom>2.0000</qCom></prod></det></infNFe></NFe>";
    $kitNaVenda = (int) DB::table('transaction_sell_lines')->where('transaction_id', $tx)->whereNull('parent_sell_line_id')->value('id');
    expect((new ReflectionMethod($devolucao, 'itemDeCadaLinha'))->invoke($devolucao, $xml, $daNota))->toBe([$kitNaVenda => 1]);
});

it('UC-PEDIDO-06 · kit sem composição, com outro kit dentro ou com componente de outra empresa fica pendente com o motivo', function () {
    $k = mktKit($this->b98, $this->loc98);
    $dentro = mktKit($this->b98, $this->loc98);
    $alheio = EstoqueFixture::singleProduct($this->b99);
    $casos = [
        [[], 'está sem composição'],
        [[...$k['composicao'], ['variation_id' => $dentro['kit']->variationId(), 'quantity' => 1, 'unit_id' => null]], 'tem outro kit na composição'],
        [[...$k['composicao'], ['variation_id' => $alheio->variationId(), 'quantity' => 1, 'unit_id' => null]], 'não existe mais'],
    ];
    foreach ($casos as [$composicao, $motivo]) {
        DB::table('variations')->where('id', $k['kit']->variationId())->update(['combo_variations' => json_encode($composicao)]);
        $pedido = ($this->pedido)([], $k['sku']);

        app()->call([new VirarVendaJob($this->b98, (int) $pedido->id), 'handle']);

        $gravado = DB::table('mkt_orders')->where('id', $pedido->id)->first();
        expect($gravado->transaction_id)->toBeNull()
            ->and($gravado->falha_etapa)->toBe('venda')
            ->and($gravado->falha_motivo)->toContain($k['sku'])->toContain($motivo)
            ->and(mktSaldosDoKit($k, $this->loc98))->toBe([6.0, 5.0, 0.0]);
    }
});

it('UC-PEDIDO-07 · pedido cancelado no ML desfaz a venda não enviada e devolve o estoque uma vez só', function () {
    Queue::fake();
    [$pedido, $tx] = mktPedidoVendido($this);
    $lote = fn () => (float) DB::table('purchase_lines')->where('product_id', $this->produto->productId)->value('quantity_sold');
    expect($lote())->toBe(3.0);

    foreach ([1, 2] as $vez) {
        mktCancelarNoMl($this, $pedido);

        // À mão: 7 + 3 = 10, na primeira e na segunda vez. 2ª prova: o lote de compra volta a 0 vendidas.
        expect(($this->saldo)())->toBe(10.0, "aviso {$vez}")
            ->and($lote())->toBe(0.0)
            ->and(DB::table('transactions')->where('id', $tx)->value('status'))->toBe('cancelled')
            ->and(mktEtapa($tx))->toBe('cancelado');
    }

    $gravado = DB::table('mkt_orders')->where('id', $pedido->id)->first();
    expect($gravado->status_external)->toBe('cancelled')
        ->and((int) $gravado->transaction_id)->toBe($tx) // a venda não some, fica cancelada e ligada
        ->and($gravado->falha_motivo)->toBeNull();
    // Uma transição só, feita pelo sistema (sem usuário), e ninguém ganhou o papel dele.
    $transicoes = DB::table('sale_stage_history')->where('transaction_id', $tx)->whereNotNull('action_id')->get();
    expect($transicoes)->toHaveCount(1)
        ->and($transicoes[0]->user_id)->toBeNull()
        ->and(DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')->where('r.name', 'marketplaces.system#'.$this->b98)->count())->toBe(0);
});

it('UC-PEDIDO-07 · cancelar o pedido de kit devolve os componentes', function () {
    Queue::fake();
    $k = mktKit($this->b98, $this->loc98);
    $pedido = ($this->pedido)(['order_id_external' => (string) random_int(3_000_000, 900_000_000)], $k['sku']);
    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK)
        ->and(mktSaldosDoKit($k, $this->loc98))->toBe([2.0, 3.0, 0.0]);

    mktCancelarNoMl($this, $pedido);
    mktCancelarNoMl($this, $pedido);

    // À mão: A 2 + 4 = 6; B 3 + 2 = 5; o kit segue sem saldo.
    expect(mktSaldosDoKit($k, $this->loc98))->toBe([6.0, 5.0, 0.0])
        ->and((float) DB::table('purchase_lines')->where('id', $k['loteA'])->value('quantity_sold'))->toBe(0.0)
        ->and((float) DB::table('purchase_lines')->where('id', $k['loteB'])->value('quantity_sold'))->toBe(0.0);
});

it('UC-PEDIDO-07 · venda enviada ou com nota autorizada não é desfeita: fica a pendência com o motivo', function (string $caso, string $motivo) {
    Queue::fake();
    config(['marketplaces.nfe.automatica' => false]);
    [$pedido, $tx] = mktPedidoVendido($this);
    $extra = [];
    if ($caso === 'enviada aqui') {
        app(ExecuteStageActionService::class)->execute(Transaction::query()->where('business_id', $this->b98)->findOrFail($tx), 'marcar_enviado',
            $this->usuarioComPermissoes(['marketplaces.access'], $this->seededTenant()));
    } elseif ($caso === 'enviada no ML') {
        $extra = ['shipping' => ['id' => 1, 'status' => 'shipped']];
    } else {
        DB::table('nfe_emissoes')->insert([
            'business_id' => $this->b98, 'transaction_id' => $tx, 'modelo' => '55', 'serie' => '978', 'numero' => random_int(1, 99_000_000),
            'chave_44' => str_repeat('4', 44), 'status' => 'autorizada', 'valor_total' => 37.05, 'emitido_em' => now()->subMinutes(10),
            'metadata' => json_encode(['nProt' => '100000000000000']), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $etapa = mktEtapa($tx);

    mktCancelarNoMl($this, $pedido, $extra);

    $gravado = DB::table('mkt_orders')->where('id', $pedido->id)->first();
    expect($gravado->falha_etapa)->toBe('cancelamento')
        ->and($gravado->falha_motivo)->toContain($motivo)
        ->and($gravado->falha_em)->not->toBeNull()
        ->and(DB::table('transactions')->where('id', $tx)->value('status'))->toBe('final')
        ->and(mktEtapa($tx))->toBe($etapa)
        ->and(($this->saldo)())->toBe(7.0);
    Queue::assertNotPushed(CancelarNfeJob::class);
})->with([
    'enviada aqui' => ['enviada aqui', 'já foi enviada'],
    'enviada no ML' => ['enviada no ML', 'já foi enviada'],
    'nota autorizada' => ['nota autorizada', 'nota fiscal autorizada'],
]);

it('UC-PEDIDO-07 · pedido só com o id do envio: consulta o envio e só desfaz se a mercadoria não saiu', function (array $envio, ?string $motivo) {
    Queue::fake();
    [$pedido, $tx] = mktPedidoVendido($this);
    $this->envioNoMl = [$envio];
    $fora = DB::transactionLevel();

    foreach ([1, 2] as $vez) {
        mktCancelarNoMl($this, $pedido, ['shipping' => ['id' => 4400]]);
        // Cada aviso zera o registro do Http::fake. Consulta com o token da conta; desfeita a venda, o repetido não consulta.
        $vez === 1 || $motivo !== null
            ? Http::assertSent(fn ($r) => str_ends_with($r->url(), '/shipments/4400') && $r->hasHeader('Authorization', 'Bearer t'))
            : Http::assertNotSent(fn ($r) => str_contains($r->url(), '/shipments/'));

        // À mão: não saiu, 7 + 3 = 10; saiu ou não se sabe, continua 7. O aviso repetido não muda nada.
        expect(($this->saldo)())->toBe($motivo === null ? 10.0 : 7.0, "aviso {$vez}")
            ->and(DB::table('transactions')->where('id', $tx)->value('status'))->toBe($motivo === null ? 'cancelled' : 'final');
    }

    $gravado = DB::table('mkt_orders')->where('id', $pedido->id)->first();
    $motivo === null
        ? expect($gravado->falha_motivo)->toBeNull()
        : expect($gravado->falha_etapa)->toBe('cancelamento')->and($gravado->falha_motivo)->toContain($motivo);
    // Consultou sem a trava do pedido aberta.
    expect($this->nivelNaConsulta)->toBe($fora);
})->with([
    'pendente' => [['status' => 'pending'], null],
    'etiqueta impressa' => [['status' => 'ready_to_ship', 'substatus' => 'printed'], null],
    'envio cancelado' => [['status' => 'cancelled'], null],
    'despachado' => [['status' => 'shipped'], 'já foi enviada'],
    'ready_to_ship sem detalhe' => [['status' => 'ready_to_ship'], 'ready_to_ship'],
    'coletado, ainda ready_to_ship' => [['status' => 'ready_to_ship', 'substatus' => 'picked_up'], 'já foi enviada'],
    'situação desconhecida' => [['status' => 'situacao_nova'], 'situacao_nova'],
    'substatus desconhecido' => [['status' => 'ready_to_ship', 'substatus' => 'algo_novo'], 'algo_novo'],
]);

it('UC-PEDIDO-07 · pedido que já vem com ready_to_ship sem detalhe não vale como "não saiu": consulta o envio e, na dúvida, não devolve', function (array $noPedido, array $consulta, ?string $motivo) {
    Queue::fake();
    [$pedido, $tx] = mktPedidoVendido($this);
    $this->envioNoMl = [$consulta];

    foreach ([1, 2] as $vez) {
        mktCancelarNoMl($this, $pedido, ['shipping' => $noPedido]);
        isset($noPedido['id']) && ($vez === 1 || $motivo !== null)
            ? Http::assertSent(fn ($r) => str_ends_with($r->url(), '/shipments/4400'))
            : Http::assertNotSent(fn ($r) => str_contains($r->url(), '/shipments/'));

        // À mão: não saiu, 7 + 3 = 10, uma vez só; saiu ou não se sabe, continua 7.
        expect(($this->saldo)())->toBe($motivo === null ? 10.0 : 7.0, "aviso {$vez}")
            ->and(DB::table('transactions')->where('id', $tx)->value('status'))->toBe($motivo === null ? 'cancelled' : 'final');
    }

    $gravado = DB::table('mkt_orders')->where('id', $pedido->id)->first();
    $motivo === null
        ? expect($gravado->falha_motivo)->toBeNull()
        : expect($gravado->falha_etapa)->toBe('cancelamento')->and($gravado->falha_motivo)->toContain($motivo);
})->with([
    'a consulta diz coletado' => [['id' => 4400, 'status' => 'ready_to_ship'], ['status' => 'ready_to_ship', 'substatus' => 'picked_up'], 'já foi enviada'],
    'a consulta diz etiqueta impressa' => [['id' => 4400, 'status' => 'ready_to_ship'], ['status' => 'ready_to_ship', 'substatus' => 'printed'], null],
    'a consulta também não detalha' => [['id' => 4400, 'status' => 'ready_to_ship'], ['status' => 'ready_to_ship'], 'ready_to_ship'],
    'sem id para consultar' => [['status' => 'ready_to_ship'], [], 'ready_to_ship'],
]);

it('UC-PEDIDO-07 · consulta do envio fora do ar não cancela, guarda o motivo e o job falha para repetir; depois desfaz uma vez', function () {
    Queue::fake();
    [$pedido, $tx] = mktPedidoVendido($this);
    $avisar = fn () => mktCancelarNoMl($this, $pedido, ['shipping' => ['id' => 4400]]);

    // Fora do ar, e depois uma resposta sem status: nenhuma das duas vale como "não enviado".
    foreach ([[['receiver_address' => 'Rua do Comprador'], 503], [['id' => 4400], 200]] as $resposta) {
        $this->envioNoMl = $resposta;
        expect($avisar)->toThrow(RuntimeException::class);
        expect(DB::table('mkt_orders')->where('id', $pedido->id)->value('falha_motivo'))->toContain('não deu para consultar')
            ->and(DB::table('transactions')->where('id', $tx)->value('status'))->toBe('final')
            ->and(($this->saldo)())->toBe(7.0);
    }
    // SUPERADMIN: leitura do registro de avisos da 98.
    expect(WebhookRecebido::withoutGlobalScopes()->where('business_id', $this->b98)->where('error_message', 'like', '%Rua do Comprador%')->exists())->toBeFalse();

    $this->envioNoMl = [['status' => 'pending'], 200];
    $avisar();
    $avisar();
    expect(($this->saldo)())->toBe(10.0)
        ->and(DB::table('transactions')->where('id', $tx)->value('status'))->toBe('cancelled')
        ->and(DB::table('mkt_orders')->where('id', $pedido->id)->value('falha_motivo'))->toBeNull();
});

it('UC-PEDIDO-07 · com dinheiro recebido a venda espera; resolvido o recebimento, o aviso seguinte desfaz e a pendência some', function () {
    Queue::fake();
    [$pedido, $tx] = mktPedidoVendido($this);
    DB::table('transaction_payments')->insert([
        'business_id' => $this->b98, 'transaction_id' => $tx, 'amount' => '37.0500', 'is_return' => 0, 'method' => 'cash',
        'paid_on' => now(), 'created_by' => $this->user98, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $m) use (&$logs): void {
        $logs[] = $m->message.' '.json_encode($m->context, JSON_UNESCAPED_UNICODE);
    });
    mktCancelarNoMl($this, $pedido);
    $daFalha = array_values(array_filter($logs, fn (string $l): bool => str_contains($l, 'falha definitiva no pedido')));
    expect($daFalha)->toHaveCount(1)
        ->and($daFalha[0])->toContain('"etapa":"cancelamento"')
        ->and(implode("\n", $logs))->not->toContain('37,05'); // o valor fica no pedido, nunca no log
    expect(DB::table('mkt_orders')->where('id', $pedido->id)->value('falha_motivo'))->toContain('37,05 recebidos')
        ->and(DB::table('transactions')->where('id', $tx)->value('status'))->toBe('final')
        ->and(($this->saldo)())->toBe(7.0);

    DB::table('transaction_payments')->where('transaction_id', $tx)->delete();
    mktCancelarNoMl($this, $pedido);
    expect(DB::table('mkt_orders')->where('id', $pedido->id)->value('falha_motivo'))->toBeNull()
        ->and(DB::table('transactions')->where('id', $tx)->value('status'))->toBe('cancelled')
        ->and(($this->saldo)())->toBe(10.0);
});

it('UC-PEDIDO-07 · pedido cancelado antes de virar venda não vira venda, e a pendência antiga some', function () {
    Queue::fake();
    $pedido = ($this->pedido)(['order_id_external' => (string) random_int(3_000_000, 900_000_000), 'total_amount' => 120.00]);
    app()->call([new VirarVendaJob($this->b98, (int) $pedido->id), 'handle']);
    expect(DB::table('mkt_orders')->where('id', $pedido->id)->value('falha_etapa'))->toBe('venda');

    mktCancelarNoMl($this, $pedido, ['total_amount' => 99.80]);
    // O VirarVendaJob que estava na fila desde o "pago" roda depois do cancelamento.
    app()->call([new VirarVendaJob($this->b98, (int) $pedido->id), 'handle']);

    $gravado = DB::table('mkt_orders')->where('id', $pedido->id)->first();
    expect($gravado->status_external)->toBe('cancelled')
        ->and($gravado->transaction_id)->toBeNull()
        ->and($gravado->falha_motivo)->toBeNull()
        ->and(($this->saldo)())->toBe(10.0);
});

it('UC-PEDIDO-07 · [T0] a empresa 99 não cancela a venda do pedido da 98', function () {
    Queue::fake();
    [$pedido, $tx] = mktPedidoVendido($this);
    DB::table('mkt_orders')->where('id', $pedido->id)->update(['status_external' => 'cancelled']);

    app(CancelarVendaDoPedido::class)->cancelar($this->b99, (int) $pedido->id);
    expect(DB::table('transactions')->where('id', $tx)->value('status'))->toBe('final')
        ->and(DB::table('mkt_orders')->where('id', $pedido->id)->value('falha_motivo'))->toBeNull()
        ->and(($this->saldo)())->toBe(7.0);

    // Controle: a própria 98 cancela.
    app(CancelarVendaDoPedido::class)->cancelar($this->b98, (int) $pedido->id);
    expect(DB::table('transactions')->where('id', $tx)->value('status'))->toBe('cancelled')
        ->and(($this->saldo)())->toBe(10.0);
});

/** Produto com P e M (5 de cada, com lote) e o anúncio MLB-GRADE ligado só ao P. */
function mktGradeLigadaAoP(object $t): EstoqueProduto
{
    $grade = EstoqueFixture::variableProduct($t->b98, 2);
    CenarioDeLojas::abastecer($grade, 0, $t->loc98, 5);
    CenarioDeLojas::abastecer($grade, 1, $t->loc98, 5);
    // SUPERADMIN: fixture do anúncio ligado a um tamanho só.
    Anuncio::withoutGlobalScopes()->create([
        'business_id' => $t->b98, 'account_id' => $t->conta->id, 'marketplace_id' => $t->ml->id,
        'product_id' => $grade->productId, 'variation_id' => $grade->variations[0]['variation_id'], 'item_id_external' => 'MLB-GRADE',
    ]);

    return $grade;
}

/** Pedido pago de 2 × 49,90 = 99,80 do anúncio MLB-GRADE. */
function mktPedidoDaGrade(object $t, ?string $sku, ?int $variacaoNoMl): PedidoMarketplace
{
    return ($t->pedido)(['order_id_external' => (string) random_int(3_000_000, 900_000_000), 'raw_payload' => ['order_items' => [
        ['item' => ['id' => 'MLB-GRADE', 'variation_id' => $variacaoNoMl, 'seller_sku' => $sku], 'quantity' => 2, 'unit_price' => 49.9],
    ]]]);
}

/** Saldos [P, M] no local. @return list<float> */
function mktSaldosDaGrade(EstoqueProduto $grade, int $local): array
{
    return [EstoqueFixture::currentStock($grade, 0, $local), EstoqueFixture::currentStock($grade, 1, $local)];
}

it('UC-PEDIDO-09 · anúncio ligado ao P que vende o M baixa o M, e o cancelamento devolve o M uma vez só', function () {
    Queue::fake();
    $grade = mktGradeLigadaAoP($this);
    $skuM = (string) DB::table('variations')->where('id', $grade->variations[1]['variation_id'])->value('sub_sku');
    $pedido = mktPedidoDaGrade($this, $skuM, 12);
    $vendidasDoLoteM = fn () => (float) DB::table('purchase_lines')->where('variation_id', $grade->variations[1]['variation_id'])->value('quantity_sold');

    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK);
    // À mão: P fica em 5; M 5 − 2 = 3. 2ª prova: a linha da venda e o lote de compra são do M.
    $tx = (int) DB::table('mkt_orders')->where('id', $pedido->id)->value('transaction_id');
    expect(mktSaldosDaGrade($grade, $this->loc98))->toBe([5.0, 3.0])
        ->and(DB::table('transaction_sell_lines')->where('transaction_id', $tx)->pluck('variation_id')->map(fn ($v) => (int) $v)->all())->toBe([$grade->variations[1]['variation_id']])
        ->and($vendidasDoLoteM())->toBe(2.0);

    // O mesmo aviso de pago de novo não baixa de novo.
    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe('pedido já virou venda')
        ->and(mktSaldosDaGrade($grade, $this->loc98))->toBe([5.0, 3.0]);

    foreach ([1, 2] as $vez) {
        mktCancelarNoMl($this, $pedido);
        expect(mktSaldosDaGrade($grade, $this->loc98))->toBe([5.0, 5.0], "aviso {$vez}")
            ->and($vendidasDoLoteM())->toBe(0.0);
    }
});

it('UC-PEDIDO-09 · variação vendida que não dá para reconhecer recusa o pedido, com o motivo, sem baixar nenhuma', function (string $caso) {
    $grade = mktGradeLigadaAoP($this);
    $sku = match ($caso) {
        'sem SKU' => '',
        'SKU fora do cadastro' => 'SKU-QUE-NAO-EXISTE',
        // [T0] o SKU existe, mas é de um produto da 99.
        default => (string) DB::table('variations')->where('id', EstoqueFixture::singleProduct($this->b99)->variationId())->value('sub_sku'),
    };
    $pedido = mktPedidoDaGrade($this, $sku, 12);

    foreach ([1, 2] as $vez) {
        app()->call([new VirarVendaJob($this->b98, (int) $pedido->id), 'handle']);

        $gravado = DB::table('mkt_orders')->where('id', $pedido->id)->first();
        expect($gravado->transaction_id)->toBeNull("aviso {$vez}")
            ->and($gravado->falha_etapa)->toBe('venda')
            ->and($gravado->falha_motivo)->toContain('MLB-GRADE')->toContain('não dá para reconhecer')
            ->and(mktSaldosDaGrade($grade, $this->loc98))->toBe([5.0, 5.0]);
    }
})->with(['sem SKU', 'SKU fora do cadastro', 'SKU da empresa 99']);

it('UC-PEDIDO-09 · anúncio sem variações no Mercado Livre segue valendo a ligação, mesmo com SKU diferente do cadastro', function () {
    $grade = mktGradeLigadaAoP($this);

    expect(app(PedidoParaVenda::class)->converter(mktPedidoDaGrade($this, 'SKU-DO-ANUNCIO', null)))->toBe(PedidoParaVenda::OK)
        // À mão: P 5 − 2 = 3; M fica em 5.
        ->and(mktSaldosDaGrade($grade, $this->loc98))->toBe([3.0, 5.0]);
});
