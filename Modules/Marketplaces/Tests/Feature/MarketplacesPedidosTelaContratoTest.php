<?php

declare(strict_types=1);
// @covers-us US-MKT-008
// Cobre UC-PEDIDO-00 a UC-PEDIDO-05 e UC-PEDIDO-08 (Marketplaces/Pedidos.casos.md); UC-PEDIDO-05 aqui é só o botão e o selo — o OAuth está em MarketplacesOAuthNuvemshopContratoTest.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\Marketplaces\Services\MarketplacesAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato da tela "Pedidos dos marketplaces" (US-MKT-008). Tenant 98 contra 99 (ADR 0358).
 * ⚠️ SKIP em SQLite (schema UltimatePOS).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('mkt_account_credentials', 'location_id')) {
        $this->markTestSkipped('Precisa do schema MySQL com as tabelas mkt_* (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([MarketplacesAcesso::PERMISSAO, MarketplacesAcesso::PERMISSAO_CONECTAR], $this->seededTenant());
    $this->u98SoVer = $this->usuarioComPermissoes([MarketplacesAcesso::PERMISSAO], $this->seededTenant());
    $this->ml = Marketplace::query()->where('slug', Marketplace::MERCADO_LIVRE)->firstOrFail();
    // O seed do CI só cria local para o tenant do seed e o biz=2: o 99 nasce sem local.
    // O teste cria o que faltar; a DatabaseTransactions desfaz no fim de cada caso.
    $this->loc98 = mktTelaLocal($this->b98);
    $this->loc99 = mktTelaLocal($this->b99);

    $GLOBALS['mkt_tela_pacote'] = [$this->b98, $this->b99];
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === MarketplacesAcesso::PACOTE ? in_array((int) $biz, $GLOBALS['mkt_tela_pacote'], true) : true);
    app()->instance(ModuleUtil::class, $fake);

    // SUPERADMIN: fixture grava contas e pedidos nas duas empresas.
    $this->conta98 = ContaVendedor::withoutGlobalScopes()->create(['business_id' => $this->b98, 'marketplace_id' => $this->ml->id, 'seller_id_external' => 'tela-98']);
    $this->conta99 = ContaVendedor::withoutGlobalScopes()->create(['business_id' => $this->b99, 'marketplace_id' => $this->ml->id, 'seller_id_external' => 'tela-99']);
    $pedido = fn (int $biz, int $conta, string $num, ?int $tx) => PedidoMarketplace::withoutGlobalScopes()->create([
        'business_id' => $biz, 'account_id' => $conta, 'marketplace_id' => $this->ml->id, 'order_id_external' => $num,
        'status_external' => 'paid', 'total_amount' => 10, 'transaction_id' => $tx, 'date_created_external' => now(),
    ]);
    $tx98 = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->b98, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now(),
        'total_before_tax' => 10, 'final_total' => 10, 'created_by' => $this->u98->id, 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->comVenda98 = $pedido($this->b98, $this->conta98->id, 'TELA-98-COM', $tx98);
    $this->semVenda98 = $pedido($this->b98, $this->conta98->id, 'TELA-98-SEM', null);
    $this->pedido99 = $pedido($this->b99, $this->conta99->id, 'TELA-99', null);
});

/** Local de venda da empresa: o primeiro que existir, ou um criado para o caso. */
function mktTelaLocal(int $biz): int
{
    $existente = (int) DB::table('business_locations')->where('business_id', $biz)->value('id');
    if ($existente > 0) {
        return $existente;
    }
    $esquema = DB::table('invoice_schemes')->insertGetId(['business_id' => $biz, 'name' => 'Esq mkt '.uniqid(), 'scheme_type' => 'blank']);
    $layout = DB::table('invoice_layouts')->insertGetId(['business_id' => $biz, 'name' => 'Lay mkt '.uniqid()]);

    return (int) DB::table('business_locations')->insertGetId([
        'business_id' => $biz, 'name' => 'Local mkt '.$biz, 'country' => 'Brasil', 'state' => 'SP', 'city' => 'Teste',
        'zip_code' => '0', 'invoice_scheme_id' => $esquema, 'invoice_layout_id' => $layout, 'is_active' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function mktTelaComo($t, $user)
{
    return $t->actingAs($user)->withSession(['user.business_id' => (int) $user->business_id]);
}

/** Prop deferida pela visita parcial do Inertia (mesmos cabeçalhos que o navegador manda). */
function mktTelaProp($t, $user, string $rota, string $prop): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = mktTelaComo($t, $user)->get($rota, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) $versao, 'X-Inertia-Partial-Data' => $prop, 'X-Inertia-Partial-Component' => 'Marketplaces/Pedidos']);
    $r->assertOk();

    return (array) $r->json('props.'.$prop);
}

it('UC-PEDIDO-01 · a lista traz só os pedidos da empresa, com a venda quando já virou venda', function () {
    mktTelaComo($this, $this->u98)->get('/marketplaces/pedidos')->assertOk();

    $pedidos = collect(mktTelaProp($this, $this->u98, '/marketplaces/pedidos', 'pedidos'));
    expect($pedidos->pluck('numero')->sort()->values()->all())->toBe(['TELA-98-COM', 'TELA-98-SEM'])
        ->and($pedidos->firstWhere('numero', 'TELA-98-COM')['venda_id'])->not->toBeNull()
        ->and($pedidos->firstWhere('numero', 'TELA-98-SEM')['venda_id'])->toBeNull();

    $contas = collect(mktTelaProp($this, $this->u98, '/marketplaces/pedidos', 'contas'));
    expect($contas->pluck('id')->all())->toBe([(int) $this->conta98->id]);
});

it('UC-PEDIDO-02 · o filtro separa pedidos com e sem venda', function () {
    foreach (['sem_venda' => ['TELA-98-SEM'], 'com_venda' => ['TELA-98-COM']] as $situacao => $esperado) {
        $pedidos = collect(mktTelaProp($this, $this->u98, '/marketplaces/pedidos?situacao='.$situacao, 'pedidos'));
        expect($pedidos->pluck('numero')->all())->toBe($esperado);
    }
});

it('UC-PEDIDO-03 · escolher o local: aceita local da empresa, recusa local e conta de outra empresa, e exige a permissão', function () {
    expect($this->loc98)->toBeGreaterThan(0)->and($this->loc99)->toBeGreaterThan(0);

    mktTelaComo($this, $this->u98)->patch('/marketplaces/contas/'.$this->conta98->id.'/local', ['location_id' => $this->loc98])->assertRedirect();
    // SUPERADMIN: releitura direta.
    expect((int) ContaVendedor::withoutGlobalScopes()->find($this->conta98->id)->location_id)->toBe($this->loc98);

    mktTelaComo($this, $this->u98)->patch('/marketplaces/contas/'.$this->conta98->id.'/local', ['location_id' => $this->loc99])->assertSessionHasErrors('location_id');
    expect((int) ContaVendedor::withoutGlobalScopes()->find($this->conta98->id)->location_id)->toBe($this->loc98);

    mktTelaComo($this, $this->u98)->patch('/marketplaces/contas/'.$this->conta99->id.'/local', ['location_id' => $this->loc98])->assertNotFound();
    mktTelaComo($this, $this->u98SoVer)->patch('/marketplaces/contas/'.$this->conta98->id.'/local', ['location_id' => $this->loc98])->assertForbidden();
});

it('UC-PEDIDO-04 · sem o pacote a tela não abre', function () {
    $GLOBALS['mkt_tela_pacote'] = [$this->b99];

    mktTelaComo($this, $this->u98)->get('/marketplaces/pedidos')->assertForbidden();
});

it('UC-PEDIDO-00 · o item Marketplaces aparece no menu para quem pode ver e some sem o pacote', function () {
    $labels = function () {
        \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
        (new \Modules\Marketplaces\Http\Controllers\DataController())->modifyAdminMenu();

        return collect((new \App\Services\LegacyMenuAdapter())->build());
    };

    mktTelaComo($this, $this->u98);
    session(['user.business_id' => $this->b98]);
    $item = $labels()->firstWhere('label', 'Marketplaces');
    expect($item)->not->toBeNull()
        ->and((string) $item['href'])->toContain('/marketplaces/pedidos');

    // Controle negativo: a mesma usuária, empresa sem o pacote → sem item.
    $GLOBALS['mkt_tela_pacote'] = [$this->b99];
    expect($labels()->firstWhere('label', 'Marketplaces'))->toBeNull();
});

it('UC-PEDIDO-05 · o botão Conectar Nuvemshop só aparece com a integração ligada e a permissão de conectar', function () {
    $prop = fn ($user) => mktTelaComo($this, $user)
        ->get('/marketplaces/pedidos', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
        ->assertOk()->json('props.pode_conectar_nuvemshop');

    config(['services.nuvemshop.ativo' => true, 'services.nuvemshop.app_id' => '4321', 'services.nuvemshop.client_secret' => 'segredo-app-teste']);
    expect($prop($this->u98))->toBeTrue()
        // Controle negativo 1: mesma integração ligada, usuária sem a permissão de conectar.
        ->and($prop($this->u98SoVer))->toBeFalse();

    // Controle negativo 2: a flag MARKETPLACES_NUVEMSHOP_ATIVO desligada esconde o botão.
    config(['services.nuvemshop.ativo' => false]);
    expect($prop($this->u98))->toBeFalse();
});

it('UC-PEDIDO-05 · cada conta traz o canal, para o selo Reconectar apontar para o conectar certo', function () {
    $contas = collect(mktTelaProp($this, $this->u98, '/marketplaces/pedidos', 'contas'));

    expect($contas->firstWhere('id', (int) $this->conta98->id)['canal'])->toBe(Marketplace::MERCADO_LIVRE);
});

it('UC-PEDIDO-08 · a pendência do pedido aparece com o motivo, só para a empresa dele', function () {
    DB::table('mkt_orders')->where('id', $this->comVenda98->id)->update(['falha_etapa' => 'cancelamento', 'falha_motivo' => 'a venda já foi enviada', 'falha_em' => now()]);
    DB::table('mkt_orders')->where('id', $this->pedido99->id)->update(['falha_etapa' => 'venda', 'falha_motivo' => 'motivo da 99', 'falha_em' => now()]);

    $pedidos = collect(mktTelaProp($this, $this->u98, '/marketplaces/pedidos', 'pedidos'));
    expect($pedidos->pluck('pendencia', 'numero')->sortKeys()->all())->toBe(['TELA-98-COM' => 'a venda já foi enviada', 'TELA-98-SEM' => null]);
});
