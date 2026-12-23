<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
