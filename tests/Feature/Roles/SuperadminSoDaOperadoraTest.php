<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(DatabaseTransactions::class);

/** A empresa 98 faz o papel da operadora e a 99 o de cliente (ADR 0358). Exige MySQL. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('roles')) {
        $this->markTestSkipped('Exige o schema MySQL.');
    }
    $this->operadora = $this->seededTenant();
    $this->cliente = $this->seededSupportClientTenant();
    config(['constants.operator_business_id' => (int) $this->operadora->id]);
    foreach (['superadmin', 'sell.view'] as $nome) {
        Permission::findOrCreate($nome, 'web');
    }
    $this->migration = require base_path('database/migrations/2027_01_01_150000_tira_superadmin_de_empresa_cliente.php');
});

/** Pessoa da empresa com `superadmin` e `sell.view`, pelo papel ou direto nela. */
function ssPessoa($empresa, string $caminho): User
{
    $pessoa = test()->usuarioComPermissoes([], $empresa);
    if ($caminho === 'papel') {
        $pessoa->assignRole(Role::create(['name' => 'Ss'.uniqid().'#'.$empresa->id, 'guard_name' => 'web', 'business_id' => $empresa->id])
            ->givePermissionTo('superadmin', 'sell.view'));
    } else {
        $pessoa->givePermissionTo('superadmin', 'sell.view');
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $pessoa;
}

function ssPode(User $pessoa, string $permissao): bool
{
    return User::findOrFail($pessoa->id)->can($permissao);
}

it('tira superadmin da empresa cliente e deixa a operadora e as outras permissões como estavam', function (string $caminho) {
    $cliente = ssPessoa($this->cliente, $caminho);
    $equipe = ssPessoa($this->operadora, $caminho);
    expect([ssPode($cliente, 'superadmin'), ssPode($equipe, 'superadmin')])->toBe([true, true]);

    $this->migration->up();
    $this->migration->up();

    expect([ssPode($cliente, 'superadmin'), ssPode($equipe, 'superadmin')])->toBe([false, true])
        ->and([ssPode($cliente, 'sell.view'), ssPode($equipe, 'sell.view')])->toBe([true, true]);
})->with(['papel', 'direta']);

it('sem superadmin, a pessoa da empresa cliente não entra como usuário de outra empresa', function () {
    $cliente = ssPessoa($this->cliente, 'papel');
    $alvo = $this->usuarioComPermissoes([], $this->operadora);
    $this->migration->up();

    $cliente = User::findOrFail($cliente->id);
    $this->actingAs($cliente)->withSession([
        'user' => ['business_id' => (int) $cliente->business_id, 'id' => $cliente->id], 'business' => ['id' => (int) $cliente->business_id],
    ])->get('/sign-in-as-user/'.$alvo->id.'?motivo=teste')->assertForbidden();
    expect(auth()->id())->toBe($cliente->id);
});
