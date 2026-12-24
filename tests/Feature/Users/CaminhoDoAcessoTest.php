<?php
// @covers-us US-USER-005

declare(strict_types=1);

use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * O caminho completo de entrar e sair, pelas rotas de verdade (sem actingAs).
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_entradas')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->seededTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    Permission::findOrCreate('dashboard.data', 'web');
    Permission::findOrCreate('user.view', 'web');
    $this->papel = Role::create(['name' => 'Cam'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions(['dashboard.data', 'user.view']);
    $this->pessoa = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user',
        'username' => 'cam'.uniqid(), 'email' => 'cam'.uniqid().'@exemplo.test', 'password' => Hash::make('Senha-certa-1')]);
    $this->pessoa->assignRole($this->papel);
    $this->withoutVite();
});

function camEntrar($teste, string $senha = 'Senha-certa-1'): \Illuminate\Testing\TestResponse
{
    return $teste->post('/login', ['username' => $teste->pessoa->username, 'password' => $senha]);
}

it('entra com a senha certa e cai na própria empresa', function () {
    camEntrar($this)->assertRedirect('/home');
    $this->assertAuthenticatedAs($this->pessoa);
    $this->get('/perfil')->assertOk();
    expect((int) session('user.business_id'))->toBe(98)->and((int) session('business.id'))->toBe(98);
});

it('muitas tentativas travam até a senha certa, e o tempo libera', function () {
    foreach (range(1, 5) as $i) {
        camEntrar($this, 'errada-'.$i)->assertSessionHasErrors('username');
    }
    camEntrar($this)->assertSessionHasErrors('username');
    $this->assertGuest();

    $this->travel(2)->minutes();
    camEntrar($this)->assertRedirect('/home');
});

it('sair encerra a sessão, e a tela protegida volta a pedir login', function () {
    camEntrar($this);
    $this->get('/logout');
    $this->assertGuest();
    $this->get('/perfil')->assertRedirect(route('login'));
});

it('tirar a permissão vale no clique seguinte, sem sair e entrar', function () {
    camEntrar($this);
    $this->get('/users')->assertOk();

    $this->papel->revokePermissionTo('user.view');
    // Cada clique é um processo novo: nada do usuário fica em memória.
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    auth()->forgetGuards();

    $this->get('/users')->assertForbidden();
});

it('UC-SEGU-14 · conta sem uso é barrada na entrada até o administrador liberar', function () {
    $regras = app(RegrasDaEmpresa::class);
    $entrada = fn (int $dias) => DB::table('acesso_entradas')->insert(['business_id' => 98, 'user_id' => $this->pessoa->id, 'usuario' => $this->pessoa->username,
        'resultado' => 'entrou', 'canal' => 'web', 'created_at' => now()->subDays($dias)]);

    $regras->salvar(98, ['sem_uso_dias' => 30]);
    expect($regras->contaParada($this->pessoa))->toBeNull(); // sem histórico não é parada
    $entrada(40);
    camEntrar($this)->assertRedirect('/login');
    $this->assertGuest();
    expect(session('status')['msg'])->toContain('sem uso');

    $admin = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'username' => 'adm'.uniqid(), 'email' => 'adm'.uniqid().'@exemplo.test']);
    $admin->assignRole(Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]));
    $this->actingAs($admin);
    session(['user.business_id' => 98, 'user.id' => $admin->id, 'business.id' => 98]);
    $this->putJson('/seguranca/regras', ['sem_uso_dias' => 3])->assertStatus(422);
    $this->putJson('/seguranca/regras', ['sem_uso_dias' => 0])->assertOk();
    $regras->salvar(98, ['sem_uso_dias' => 30]);
    $this->putJson("/seguranca/pessoas/{$this->pessoa->id}", ['liberar' => true])->assertOk();
    auth()->logout();

    camEntrar($this)->assertRedirect('/home');
});

it('quem já tem senha menor que o mínimo continua entrando, no sistema e no aplicativo', function () {
    DB::table('users')->where('id', $this->pessoa->id)->update(['password' => Hash::make('1234')]);

    camEntrar($this, '1234')->assertRedirect('/home');
    $this->assertAuthenticatedAs($this->pessoa);
    $this->get('/users')->assertOk();
    $this->get('/logout');

    $app = app(\Laravel\Passport\ClientRepository::class)->createPasswordGrantClient('Senha antiga', 'users', true);
    $this->postJson('/oauth/token', ['grant_type' => 'password', 'client_id' => $app->id, 'client_secret' => $app->plainSecret,
        'username' => $this->pessoa->username, 'password' => '1234', 'scope' => ''])->assertOk()->assertJsonStructure(['access_token']);
});

it('editar o cadastro sem mexer na senha não pede senha maior, e a senha curta serve para trocar por uma nova', function () {
    DB::table('users')->where('id', $this->pessoa->id)->update(['password' => Hash::make('1234')]);
    $senha = fn () => (string) DB::table('users')->where('id', $this->pessoa->id)->value('password');

    $papel = Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    $admin = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user']);
    $admin->assignRole($papel);
    $this->actingAs(User::findOrFail($admin->id))->withSession(['user.business_id' => 98, 'user.id' => $admin->id, 'business.id' => 98])
        ->putJson('/users/'.$this->pessoa->id, ['first_name' => 'Nome novo', 'email' => $this->pessoa->email, 'username' => $this->pessoa->username,
            'is_active' => 'active', 'allow_login' => 1, 'role' => $this->papel->id, 'password' => '', 'password_confirmation' => '',
            'access_all_locations' => 'access_all_locations'], ['X-Requested-With' => 'XMLHttpRequest'])->assertSuccessful();
    expect(DB::table('users')->where('id', $this->pessoa->id)->value('first_name'))->toBe('Nome novo')
        ->and(Hash::check('1234', $senha()))->toBeTrue();

    auth()->forgetGuards();
    $this->flushSession();
    camEntrar($this, '1234')->assertRedirect('/home');
    $this->post('/user/update-password', ['current_password' => '1234', 'new_password' => 'Senha-nova-1']);
    expect(Hash::check('Senha-nova-1', $senha()))->toBeTrue();
});
