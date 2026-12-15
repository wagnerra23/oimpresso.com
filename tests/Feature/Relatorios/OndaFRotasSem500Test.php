<?php

declare(strict_types=1);
// Regra: rota chamada sem os parâmetros que espera responde erro de entrada (422) ou 404, nunca 500.

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// Achados do teste de telas da onda F no banco de teste do CI (workflow onda-f-smoke-ci, run
// 49505155232, 2026-12-15): quatro rotas devolviam 500 quando abertas sem os parâmetros que o
// formulário de origem manda. Empresa de teste 98, adversário 99 (ADR 0358). Nunca 1 nem 4.

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    $this->business = $this->seededTenant();
});

/** Usuário novo da empresa 98, com as permissões dadas direto e, se pedido, papel Admin#98. */
function ofsUsuario($teste, array $permissoes, bool $admin = false): User
{
    $biz = (int) $teste->business->id;
    $u = User::factory()->create(['business_id' => $biz, 'user_type' => 'user', 'allow_login' => 1]);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $u->givePermissionTo($p);
    }
    if ($admin) {
        $papel = Role::firstOrCreate(['name' => 'Admin#' . $biz, 'business_id' => $biz, 'guard_name' => 'web']);
        $u->assignRole($papel);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $u = $u->fresh();
    $teste->actingAs($u);
    session(['user.business_id' => $biz, 'user.id' => $u->id, 'business.id' => $biz]);

    return $u;
}

function ofsJson($teste, string $url)
{
    return $teste->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->get($url);
}

it('estoque pelo preço de venda sem as datas responde 422, não 500', function () {
    ofsUsuario($this, ['profit_loss_report.view']);

    $r = ofsJson($this, '/reports/get-stock-by-sell-price');

    $r->assertStatus(422);
    expect(array_keys((array) $r->json('errors')))->toContain('start_date');
});

it('a rota de estoque inicial sem método no controller deixou de existir (404, não 500)', function () {
    ofsUsuario($this, ['profit_loss_report.view']);

    ofsJson($this, '/reports/get-opening-stock')->assertStatus(404);
});

it('criar folha sem mês/ano responde 422, não 500', function () {
    ofsUsuario($this, ['essentials.create_payroll']);

    $r = ofsJson($this, '/hrm/payroll/create');

    $r->assertStatus(422);
    expect(array_keys((array) $r->json('errors')))->toContain('month_year');
});

it('resumo de afastamentos de usuário de outra empresa responde 404, não 500', function () {
    $alheio = User::factory()->create(['business_id' => 99, 'user_type' => 'user']);
    // superadmin só para passar o filtro de pacote do Essentials, que a empresa 98 pode não ter no CI.
    ofsUsuario($this, ['superadmin'], admin: true);

    ofsJson($this, '/hrm/user-leave-summary?user_id=' . $alheio->id)->assertStatus(404);
});

it('resumo de afastamentos de usuário da própria empresa abre (controle positivo)', function () {
    $proprio = User::factory()->create(['business_id' => (int) $this->business->id, 'user_type' => 'user']);
    ofsUsuario($this, ['superadmin'], admin: true);

    ofsJson($this, '/hrm/user-leave-summary?user_id=' . $proprio->id)->assertStatus(200);
});
