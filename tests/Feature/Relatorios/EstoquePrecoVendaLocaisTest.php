<?php

declare(strict_types=1);
// Regra: /reports/get-stock-by-sell-price soma só os locais que o usuário pode ver.

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\EstoqueFixture;

// estoquePorPrecoDeVenda passava $permitted_locations na posição de $filters de getOpeningClosingStock, e o parâmetro
// $permitted_locations ficava null: quem só podia ver o local A recebia o estoque de todos os locais. Mesmo valor
// alimenta a página de lucro e prejuízo (telaLucro). Tenant 98 (ADR 0358). Conta à mão: A = 7 × 20 = 140; B = 3 × 20 = 60.

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $biz = (int) $this->business->id;
    $sufixo = uniqid();
    $this->localA = EstoqueFixture::locationId($biz, '-EPVL-A-' . $sufixo);
    $this->localB = EstoqueFixture::locationId($biz, '-EPVL-B-' . $sufixo);
    $p = EstoqueFixture::singleProduct($biz);
    $variacao = $p->variations[0]['variation_id'];
    DB::table('variations')->where('id', $variacao)->update(['sell_price_inc_tax' => 20]);
    foreach ([[$this->localA, 7], [$this->localB, 3]] as [$local, $qtd]) {
        $compra = DB::table('transactions')->insertGetId([
            'business_id' => $biz, 'location_id' => $local, 'type' => 'purchase', 'status' => 'received',
            'payment_status' => 'paid', 'transaction_date' => now()->subDay()->toDateTimeString(), 'final_total' => $qtd * 12,
            'total_before_tax' => $qtd * 12, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0,
            'ref_no' => 'EPVL-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('purchase_lines')->insert([
            'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $variacao, 'quantity' => $qtd,
            'purchase_price' => 12, 'purchase_price_inc_tax' => 12, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
});

/** Permissões dadas direto ao usuário: User::permitted_locations() lê $user->permissions, não as do papel. */
function epvlPedir($teste, array $permissoes)
{
    $u = User::factory()->create(['business_id' => $teste->business->id, 'user_type' => 'user', 'allow_login' => 1]);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $u->givePermissionTo($p);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $teste->actingAs($u);
    session(['user.business_id' => $teste->business->id, 'user.id' => $u->id, 'business.id' => $teste->business->id]);

    return $teste->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/reports/get-stock-by-sell-price?' . http_build_query([
            'start_date' => now()->subDays(30)->format('Y-m-d'), 'end_date' => now()->format('Y-m-d'), 'location_id' => '',
        ]));
}

test('UC-T0-EST-03 [T0] estoque pelo preço de venda soma só os locais permitidos ao usuário', function () {
    $r = epvlPedir($this, ['profit_loss_report.view', 'location.' . $this->localA]);
    $r->assertOk();

    // Anti-vácuo: os dois locais existem no total da empresa (sem o filtro de local, o B entraria).
    $util = app(\App\Utils\TransactionUtil::class);
    $hoje = now()->format('Y-m-d');
    $soA = (float) $util->getOpeningClosingStock($this->business->id, $hoje, null, false, true, [], [$this->localA]);
    $soB = (float) $util->getOpeningClosingStock($this->business->id, $hoje, null, false, true, [], [$this->localB]);
    $this->assertEquals([140.0, 60.0], [$soA, $soB], 'Fixture: 7 × 20 no local A e 3 × 20 no local B.');

    $this->assertEquals(
        140.0,
        (float) $r->json('closing_stock_by_sp'),
        'Usuário só com o local A recebeu estoque de outros locais: ' . $r->json('closing_stock_by_sp')
    );
});

test('UC-T0-EST-04 com access_all_locations o valor não muda (mesmo número que o util com "all")', function () {
    $r = epvlPedir($this, ['profit_loss_report.view', 'access_all_locations']);
    $r->assertOk();

    $util = app(\App\Utils\TransactionUtil::class);
    $tudo = (float) $util->getOpeningClosingStock($this->business->id, now()->format('Y-m-d'), null, false, true, [], 'all');
    $this->assertEquals($tudo, (float) $r->json('closing_stock_by_sp'), 'Quem vê todos os locais devia receber o total da empresa.');
});
