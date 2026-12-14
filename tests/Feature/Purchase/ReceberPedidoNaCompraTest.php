<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * "Receber" da lista de pedidos de compra (onda E parte 3): `/purchases/create?pedido={id}` entrega à tela
 * o pedido em `pedido_inicial` (fornecedor e filial), e a tela puxa as linhas que faltam pelo mesmo
 * `GET /purchases/pedidos-abertos` do seletor "Receber de um pedido".
 *
 * Só o pedido aberto DESTA empresa, com fornecedor, num local permitido ao usuário. Tier 0 (ADR 0093):
 * o id vem da URL, a empresa da sessão. Tenant de teste 98 x cliente fictício 99 (ADR 0358). NUNCA biz=4.
 *
 * @covers-uc UC-PURCRE-20  "Receber" abre a compra com o pedido certo, nunca com o de outra empresa
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    $this->business = $this->seededTenant();
    $this->local = EstoqueFixture::locationId((int) $this->business->id, '-RPC');
    $this->user = $this->usuarioComPermissoes(['purchase.create', 'access_all_locations'], $this->business);
    session(['user.business_id' => $this->business->id, 'user.id' => $this->user->id,
        'currency' => ['code' => 'BRL', 'symbol' => 'R$', 'decimal_separator' => ',', 'thousand_separator' => '.']]);
    $this->actingAs($this->user);
    $this->partialMock(ModuleUtil::class, function ($m) {
        $m->shouldReceive('isSubscribed')->andReturn(true);
    });
});

function rpcFornecedor(int $businessId, int $userId, string $nome, string $razao = ''): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $businessId, 'type' => 'supplier', 'name' => $nome, 'supplier_business_name' => $razao,
        'mobile' => '', 'contact_id' => 'RPC-'.uniqid(), 'created_by' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function rpcPedido(int $businessId, int $localId, int $userId, int $fornecedorId, array $campos = []): int
{
    $id = (int) DB::table('transactions')->insertGetId(array_merge([
        'business_id' => $businessId, 'location_id' => $localId, 'created_by' => $userId, 'contact_id' => $fornecedorId,
        'type' => 'purchase_order', 'status' => 'ordered', 'shipping_status' => 'ordered',
        'ref_no' => 'PO-RPC-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => 10,
        'final_total' => 10, 'tax_amount' => 0, 'discount_amount' => 0, 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ], $campos));
    $produto = EstoqueFixture::singleProduct($businessId);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $id, 'product_id' => $produto->productId,
        'variation_id' => $produto->variations[0]['variation_id'], 'quantity' => 10,
        'po_quantity_purchased' => 0, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1,
        'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $id;
}

/** Só a prop `pedido_inicial` da tela Purchase/Create (partial reload do Inertia). */
function rpcPedidoInicial($teste, string $query): mixed
{
    $teste->flushHeaders();
    $r = $teste->withHeaders([
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Purchase/Create', 'X-Inertia-Partial-Data' => 'pedido_inicial',
    ])->get('/purchases/create'.($query !== '' ? '?'.$query : ''));
    $r->assertOk();
    expect($r->json('component'))->toBe('Purchase/Create');

    return $r->json('props.pedido_inicial');
}

it('UC-PURCRE-20 · ?pedido= de um pedido aberto da própria empresa entra com fornecedor e filial', function () {
    $fornecedor = rpcFornecedor((int) $this->business->id, (int) $this->user->id, 'Papel RPC', 'PAPEL RPC LTDA');
    $pedido = rpcPedido((int) $this->business->id, $this->local, (int) $this->user->id, $fornecedor, ['ref_no' => 'PO-RPC-MEU', 'status' => 'partial']);

    expect(rpcPedidoInicial($this, 'pedido='.$pedido))->toBe([
        'id' => $pedido, 'ref' => 'PO-RPC-MEU', 'contact_id' => $fornecedor,
        'contact_name' => 'PAPEL RPC LTDA', 'location_id' => $this->local,
    ]);
    // Sem o parâmetro a tela abre vazia, como sempre abriu.
    expect(rpcPedidoInicial($this, ''))->toBeNull();
});

it('UC-PURCRE-20 · cross-tenant — ?pedido= de um pedido da empresa 99 não entra na compra da 98 [T0]', function () {
    $outro = $this->seededSupportClientTenant();
    $fornecedorAlheio = rpcFornecedor((int) $outro->id, (int) $this->user->id, 'Fornecedor 99 RPC');
    $alheio = rpcPedido((int) $outro->id, EstoqueFixture::locationId((int) $outro->id, '-RPC'), (int) $this->user->id, $fornecedorAlheio);

    expect(rpcPedidoInicial($this, 'pedido='.$alheio))->toBeNull();
});

it('UC-PURCRE-20 · pedido concluído, compra comum ou de local não permitido não entra', function () {
    $fornecedor = rpcFornecedor((int) $this->business->id, (int) $this->user->id, 'Tinta RPC');
    $concluido = rpcPedido((int) $this->business->id, $this->local, (int) $this->user->id, $fornecedor, ['status' => 'completed']);
    $compra = rpcPedido((int) $this->business->id, $this->local, (int) $this->user->id, $fornecedor, ['type' => 'purchase', 'status' => 'received']);
    expect(rpcPedidoInicial($this, 'pedido='.$concluido))->toBeNull();
    expect(rpcPedidoInicial($this, 'pedido='.$compra))->toBeNull();

    // Usuário restrito a um local não recebe o pedido de outro local da mesma empresa.
    $outroLocal = EstoqueFixture::locationId((int) $this->business->id, '-RPC2');
    $vetado = rpcPedido((int) $this->business->id, $outroLocal, (int) $this->user->id, $fornecedor);
    $permitido = rpcPedido((int) $this->business->id, $this->local, (int) $this->user->id, $fornecedor);
    $restrito = $this->usuarioComPermissoes(['purchase.create'], $this->business);
    \Spatie\Permission\Models\Permission::findOrCreate("location.{$this->local}", 'web');
    $restrito->givePermissionTo("location.{$this->local}");
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $restrito = \App\User::findOrFail($restrito->id);
    $this->actingAs($restrito);
    session(['user.id' => $restrito->id]);

    expect(rpcPedidoInicial($this, 'pedido='.$vetado))->toBeNull();
    expect(rpcPedidoInicial($this, 'pedido='.$permitido)['id'] ?? null)->toBe($permitido); // controle positivo
});

it('UC-PURCRE-20 · sem purchase.create a tela de compra segue fechada (403)', function () {
    $semCompra = $this->usuarioComPermissoes(['purchase_order.view_all', 'access_all_locations'], $this->business);
    $this->actingAs($semCompra);
    session(['user.id' => $semCompra->id]);
    $fornecedor = rpcFornecedor((int) $this->business->id, (int) $this->user->id, 'Cola RPC');
    $pedido = rpcPedido((int) $this->business->id, $this->local, (int) $this->user->id, $fornecedor);

    $this->get('/purchases/create?pedido='.$pedido)->assertForbidden();
});
