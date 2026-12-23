<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Woocommerce\Utils\WoocommerceUtil;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Isolamento multi-tenant Tier 0 ([ADR 0093]) no módulo Woocommerce, provado pelo CÓDIGO do módulo.
 *
 * Tenant de teste 98 contra o cliente fictício 99 ([ADR 0358]). Nenhuma empresa real é tocada:
 * toda escrita fica dentro da transação do teste (DatabaseTransactions) e é desfeita no fim.
 *
 * O que cada caso prova, e por qual caminho:
 *   - `WoocommerceUtil::getLastSync` — o corte do sync de pedidos de uma empresa não enxerga o log
 *     da outra (o corte decide quais pedidos são importados).
 *   - `WoocommerceUtil::get_api_settings` — a chave da API da loja de uma empresa não volta na outra.
 *   - `WoocommerceWebhookController` — um pedido assinado com o segredo da 98 e entregue na URL da 99
 *     não cria venda nem log em nenhuma das duas.
 *
 * As consultas do teste só CONFEREM o resultado; quem filtra é o código do módulo.
 *
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasTable('woocommerce_sync_logs')
        || ! Schema::hasColumn('business', 'woocommerce_wh_oc_secret')) {
        $this->markTestSkipped('Precisa do schema MySQL do UltimatePOS com as colunas do WooCommerce (ADR 0358).');
    }

    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    expect($this->b98)->not->toBe($this->b99);

    $this->util = app(WoocommerceUtil::class);
});

test('o corte do sync de pedidos de uma empresa não enxerga o log da outra', function () {
    $criador = (int) DB::table('users')->where('business_id', $this->b98)->value('id');
    // Data no futuro: nenhum log real das duas empresas passa dela, então é ela que o corte da 98 tem de devolver.
    $marca = now()->addYears(5)->startOfSecond();
    DB::table('woocommerce_sync_logs')->insert([
        'business_id' => $this->b98, 'sync_type' => 'orders', 'operation_type' => 'created',
        'data' => json_encode(['ISO-'.uniqid()]), 'details' => null,
        'created_by' => $criador, 'created_at' => $marca, 'updated_at' => $marca,
    ]);

    $corte98 = $this->util->getLastSync($this->b98, 'orders', false);
    $corte99 = $this->util->getLastSync($this->b99, 'orders', false);

    expect($corte98)->toBe($marca->format('Y-m-d H:i:s'));
    expect($corte99)->not->toBe($marca->format('Y-m-d H:i:s'));
});

test('a chave da API da loja de uma empresa não volta para a outra', function () {
    $chave98 = 'ck_98_'.uniqid();
    $chave99 = 'ck_99_'.uniqid();
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_api_settings' => json_encode([
        'woocommerce_app_url' => 'https://loja-98.example', 'woocommerce_consumer_key' => $chave98,
    ])]);
    DB::table('business')->where('id', $this->b99)->update(['woocommerce_api_settings' => json_encode([
        'woocommerce_app_url' => 'https://loja-99.example', 'woocommerce_consumer_key' => $chave99,
    ])]);

    $de98 = $this->util->get_api_settings($this->b98);
    $de99 = $this->util->get_api_settings($this->b99);

    expect($de98->woocommerce_consumer_key)->toBe($chave98);
    expect($de99->woocommerce_consumer_key)->toBe($chave99);
    expect($de99->woocommerce_app_url)->toBe('https://loja-99.example');
});

test('pedido assinado com o segredo da 98 e entregue na URL da 99 não grava nada', function () {
    $segredo98 = 'wh-98-'.bin2hex(random_bytes(8));
    $segredo99 = 'wh-99-'.bin2hex(random_bytes(8));
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_wh_oc_secret' => $segredo98]);
    DB::table('business')->where('id', $this->b99)->update(['woocommerce_wh_oc_secret' => $segredo99]);

    $pedidoId = random_int(900000000, 999999999);
    $corpo = json_encode([
        'id' => $pedidoId, 'number' => (string) $pedidoId, 'status' => 'completed', 'total' => '10.00',
        'line_items' => [], 'billing' => ['first_name' => 'Teste', 'email' => 'iso@example.test'],
    ]);
    $assinatura98 = base64_encode(hash_hmac('sha256', $corpo, $segredo98, true));

    $vendasAntes = DB::table('transactions')->whereIn('business_id', [$this->b98, $this->b99])->count();
    $logsAntes = DB::table('woocommerce_sync_logs')->whereIn('business_id', [$this->b98, $this->b99])->count();

    $this->call('POST', '/webhook/order-created/'.$this->b99, [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_WC_WEBHOOK_SIGNATURE' => $assinatura98,
    ], $corpo);

    expect(DB::table('transactions')->where('woocommerce_order_id', $pedidoId)->count())->toBe(0);
    expect(DB::table('transactions')->whereIn('business_id', [$this->b98, $this->b99])->count())->toBe($vendasAntes);
    expect(DB::table('woocommerce_sync_logs')->whereIn('business_id', [$this->b98, $this->b99])->count())->toBe($logsAntes);
});
