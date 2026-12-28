<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * UC-CONN-48 e UC-CONN-49 (Modules/Connector/Resources/js/Pages/Api/Index.casos.md): venda e devolução
 * pela API seguem a mesma regra da lista. Empresas fictícias 98 × 99 (ADR 0358).
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    $this->seededSupportClientTenant();
    $this->loja = EstoqueFixture::locationId(98, '-VA');
    $this->outraLoja = EstoqueFixture::locationId(98, '-VB');
});

/** Entra com as permissões dadas e devolve a pessoa. */
function entraNaApi(array $permissoes): \App\User
{
    $pessoa = test()->usuarioComPermissoes($permissoes);
    Passport::actingAs($pessoa, [], 'api');

    return $pessoa;
}

function lancamentoDaApi(array $campos = [], int $empresa = 98): int
{
    return (int) DB::table('transactions')->insertGetId($campos + [
        'business_id' => $empresa, 'location_id' => $empresa === 98 ? test()->loja : EstoqueFixture::locationId($empresa),
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'transaction_date' => '2099-03-10 10:00:00',
        'total_before_tax' => 150, 'final_total' => 150, 'essentials_duration' => 0, 'invoice_no' => 'VA-'.uniqid(),
        'created_by' => EstoqueFixture::userId($empresa), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @return list<int> ids que voltaram, em ordem */
function vendasAbertas(array $ids): array
{
    $r = test()->getJson('/connector/api/sell/'.implode(',', $ids))->assertOk();

    return collect($r->json('data'))->pluck('id')->sort()->values()->all();
}

it('UC-CONN-48 · abrir a venda pede as mesmas permissões da lista', function () {
    $venda = lancamentoDaApi();

    entraNaApi(['access_all_locations', 'product.view']);
    $this->getJson('/connector/api/sell')->assertForbidden();
    $this->getJson("/connector/api/sell/{$venda}")->assertForbidden();

    entraNaApi(['access_all_locations', 'sell.view']);
    $this->getJson("/connector/api/sell/{$venda}")->assertOk()->assertJsonPath('data.0.final_total', '150.0000');
});

it('UC-CONN-48 · a venda aberta e a lista mostram as mesmas vendas', function (array $permissoes, array $espera) {
    $pessoa = entraNaApi($permissoes);
    $minha = ['created_by' => $pessoa->id];
    $v = [
        'minha' => lancamentoDaApi($minha),
        'minhaAPrazo' => lancamentoDaApi($minha + ['payment_status' => 'due']),
        'colega' => lancamentoDaApi(),
        'comissao' => lancamentoDaApi(['commission_agent' => $pessoa->id]),
        'outraLoja' => lancamentoDaApi(['location_id' => $this->outraLoja]),
        'compra' => lancamentoDaApi(['type' => 'purchase', 'status' => 'received']),
        'outraEmpresa' => lancamentoDaApi([], 99),
    ];
    if (! in_array('access_all_locations', $permissoes, true)) {
        \Spatie\Permission\Models\Permission::findOrCreate('location.'.$this->loja, 'web');
        $pessoa->givePermissionTo('location.'.$this->loja);
        Passport::actingAs($pessoa->fresh(), [], 'api');
    }
    $certo = collect($espera)->map(fn ($k) => $v[$k])->sort()->values()->all();

    $lista = collect($this->getJson('/connector/api/sell?per_page=-1')->assertOk()->json('data'))->pluck('id')
        ->intersect($v)->sort()->values()->all();
    expect($lista)->toBe($certo);
    expect(vendasAbertas(array_values($v)))->toBe($certo);
})->with([
    'vê todas' => [['access_all_locations', 'direct_sell.view'], ['minha', 'minhaAPrazo', 'colega', 'comissao', 'outraLoja']],
    'vê todas e registra' => [['access_all_locations', 'sell.view', 'sell.create'], ['minha', 'minhaAPrazo', 'colega', 'comissao', 'outraLoja']],
    'vê as próprias' => [['access_all_locations', 'view_own_sell_only'], ['minha', 'minhaAPrazo']],
    'vê as da sua comissão' => [['access_all_locations', 'view_commission_agent_sell'], ['comissao']],
    'vê uma loja só' => [['direct_sell.view'], ['minha', 'minhaAPrazo', 'colega', 'comissao']],
    'vê só as a prazo' => [['access_all_locations', 'direct_sell.view', 'view_due_sells_only'], ['minhaAPrazo']],
]);

it('UC-CONN-48 · quem tem equipe vê também as vendas dela, na lista e abrindo pelo número', function (string $permissao, string $campo) {
    $lider = entraNaApi(['access_all_locations', $permissao]);
    $membro = test()->usuarioComPermissoes(['access_all_locations', $permissao]);
    $deOutro = test()->usuarioComPermissoes(['access_all_locations', $permissao]);
    $dele = lancamentoDaApi([$campo => $lider->id]);
    $daEquipe = lancamentoDaApi([$campo => $membro->id]);
    $deFora = lancamentoDaApi([$campo => $deOutro->id]);
    $todas = [$dele, $daEquipe, $deFora];
    $lista = fn () => collect($this->getJson('/connector/api/sell?per_page=-1')->assertOk()->json('data'))->pluck('id')
        ->intersect($todas)->sort()->values()->all();

    expect($lista())->toBe([$dele]);
    expect(vendasAbertas($todas))->toBe([$dele]);

    app(\App\Services\Acesso\Alcance::class)->salvar($lider, [$membro->id], []);
    expect($lista())->toBe([$dele, $daEquipe]);
    expect(vendasAbertas($todas))->toBe([$dele, $daEquipe]);

    // A equipe é de quem lidera: o membro segue vendo só as dele.
    Passport::actingAs($membro, [], 'api');
    expect($lista())->toBe([$daEquipe]);
    expect(vendasAbertas($todas))->toBe([$daEquipe]);
})->with([
    'pela autoria' => ['view_own_sell_only', 'created_by'],
    'pela comissão' => ['view_commission_agent_sell', 'commission_agent'],
]);

it('UC-CONN-48 · o administrador abre as vendas de todos', function () {
    $pessoa = entraNaApi(['access_all_locations']);
    $papel = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    $pessoa->assignRole($papel);
    Passport::actingAs($pessoa->fresh(), [], 'api');
    $vendas = [lancamentoDaApi(), lancamentoDaApi(['location_id' => $this->outraLoja]), lancamentoDaApi(['created_by' => $pessoa->id])];

    expect(vendasAbertas($vendas))->toBe($vendas);
});

it('UC-CONN-48 · quem registra venda relê a que registrou', function () {
    $pessoa = entraNaApi(['access_all_locations', 'sell.create']);
    $minha = lancamentoDaApi(['created_by' => $pessoa->id]);

    expect(vendasAbertas([$minha, lancamentoDaApi()]))->toBe([$minha]);
});

it('UC-CONN-49 · a lista de devoluções pede a permissão da tela e responde quando há devolução', function () {
    $venda = lancamentoDaApi();
    $colega = lancamentoDaApi(['type' => 'sell_return', 'return_parent_id' => $venda, 'final_total' => 30]);

    entraNaApi(['access_all_locations', 'sell.view']);
    $this->getJson('/connector/api/list-sell-return')->assertForbidden();

    $pessoa = entraNaApi(['access_all_locations', 'access_own_sell_return']);
    $minha = lancamentoDaApi(['type' => 'sell_return', 'return_parent_id' => $venda, 'final_total' => 20, 'created_by' => $pessoa->id]);
    $r = $this->getJson("/connector/api/list-sell-return?sell_id={$venda}")->assertOk();
    expect(collect($r->json('data'))->pluck('id')->all())->toBe([$minha]);

    entraNaApi(['access_all_locations', 'access_sell_return']);
    $r = $this->getJson("/connector/api/list-sell-return?sell_id={$venda}")->assertOk();
    expect(collect($r->json('data'))->pluck('id')->sort()->values()->all())->toBe([$colega, $minha]);
});
