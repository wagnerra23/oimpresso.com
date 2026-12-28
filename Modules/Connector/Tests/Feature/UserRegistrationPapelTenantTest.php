<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tier 0 (ADR 0093) — POST /connector/api/user-registration.
 *
 * O papel vem do corpo. Contrato: só vale papel da empresa do usuário do token (e o Admin só para
 * quem já é Admin, como na tela web). A recusa vem ANTES de gravar: sem usuário criado e sem mexer
 * no papel alheio. Tenants fictícios 98 × 99 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    $this->seededSupportClientTenant();
    Permission::findOrCreate('access_all_locations', 'web');
    // O createUser confere uma permissão por local da empresa; sem ela o Spatie lança exceção.
    foreach (DB::table('business_locations')->where('business_id', 98)->pluck('id') as $id) {
        Permission::findOrCreate('location.'.$id, 'web');
    }
    $this->email = 'papel-'.uniqid().'@example.com';
    $this->logado = $this->usuarioComPermissoes(['user.create']);
    Passport::actingAs($this->logado, [], 'api');
});

function papelDaEmpresa(int $biz, ?string $nome = null): Role
{
    $papel = Role::firstOrCreate(
        ['name' => ($nome ?? 'Caixa'.uniqid()).'#'.$biz, 'business_id' => $biz, 'guard_name' => 'web']
    );
    $papel->givePermissionTo('access_all_locations');

    return $papel;
}

function registrarPelaApi(string $email, int $papelId)
{
    return test()->postJson('/connector/api/user-registration', [
        'first_name' => 'Teste', 'email' => $email, 'user_type' => 'user', 'is_active' => 'active',
        'allow_login' => 0, 'role' => $papelId,
    ]);
}

function papelTemTodosOsLocais(Role $papel): bool
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return Role::findOrFail($papel->id)->hasPermissionTo('access_all_locations');
}

it('papel de outra empresa é recusado, não é alterado e nenhum usuário é criado', function () {
    $papel99 = papelDaEmpresa(99);

    $r = registrarPelaApi($this->email, $papel99->id);

    expect(papelTemTodosOsLocais($papel99))->toBeTrue('o papel da 99 perdeu access_all_locations');
    expect(DB::table('users')->where('email', $this->email)->count())->toBe(0);
    $r->assertStatus(422)->assertJsonValidationErrors('role');
});

it('createUser do núcleo recusa papel de outra empresa antes de criar o usuário', function () {
    $papel99 = papelDaEmpresa(99);
    $request = new Illuminate\Http\Request([
        'first_name' => 'Teste', 'email' => $this->email, 'user_type' => 'user', 'role' => $papel99->id,
    ]);

    try {
        app(App\Utils\Util::class)->createUser($request);
    } catch (Illuminate\Database\Eloquent\ModelNotFoundException) {
        // recusa esperada
    }

    expect(DB::table('users')->where('email', $this->email)->count())->toBe(0);
    expect(papelTemTodosOsLocais($papel99))->toBeTrue('o papel da 99 perdeu access_all_locations');
});

it('papel Admin é recusado para quem não é Admin, como na tela web', function () {
    $admin = papelDaEmpresa(98, 'Admin');

    $r = registrarPelaApi($this->email, $admin->id);

    expect(DB::table('users')->where('email', $this->email)->count())->toBe(0);
    $r->assertStatus(422);
});

it('papel da própria empresa cria o usuário com o papel (controle positivo)', function () {
    $papel98 = papelDaEmpresa(98);

    registrarPelaApi($this->email, $papel98->id)->assertOk()->assertJsonPath('success', 1);

    $novo = User::where('email', $this->email)->firstOrFail();
    expect((int) $novo->business_id)->toBe(98);
    expect($novo->hasRole($papel98->name))->toBeTrue();
});
