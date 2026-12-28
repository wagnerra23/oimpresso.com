<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Situação da conta e alcance de quem administra usuários (`App\Services\Acesso`, `config/acesso.php`).
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->empresa = $this->seededTenant();
    DB::table('business')->where('id', $this->empresa->id)->update(['is_active' => 1]);
    Permission::findOrCreate('access_all_locations', 'web');
    $this->papelAdmin = Role::firstOrCreate(['name' => 'Admin#'.$this->empresa->id, 'guard_name' => 'web'], ['business_id' => $this->empresa->id]);
    DB::table('model_has_roles')->where('role_id', $this->papelAdmin->id)->delete();
    $this->admin = acdConta($this->empresa->id);
    $this->admin->assignRole($this->papelAdmin);
    $this->admin = User::findOrFail($this->admin->id);
    $this->json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    Notification::fake();
});

function acdConta(int $empresa, array $campos = []): User
{
    return User::factory()->create($campos + ['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1,
        'user_type' => 'user', 'email' => 'acd'.uniqid().'@exemplo.test']);
}

function acdEntrar($teste, User $u): User
{
    $teste->actingAs($u);
    session(['user.business_id' => $u->business_id, 'user.id' => $u->id, 'business.id' => $u->business_id]);

    return $u;
}

function acdFuncao(int $empresa, array $permissoes): Role
{
    $r = Role::create(['name' => 'Acd'.uniqid().'#'.$empresa, 'business_id' => $empresa, 'guard_name' => 'web']);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
    }

    return $r->syncPermissions($permissoes);
}

function acdCom($teste, array $permissoes): User
{
    $u = acdConta($teste->empresa->id);
    $u->assignRole(acdFuncao($teste->empresa->id, $permissoes));

    return acdEntrar($teste, User::findOrFail($u->id));
}

it('sessão aberta acompanha a situação da conta', function (array $mudanca) {
    $u = acdCom($this, ['user.view']);
    $this->get('/users')->assertOk();

    DB::table('users')->where('id', $u->id)->update($mudanca);
    $this->actingAs(User::findOrFail($u->id));

    $this->get('/users')->assertRedirect(route('login'));
    $this->assertGuest();
})->with([[['status' => 'inactive']], [['allow_login' => 0]]]);

it('o aplicativo acompanha a situação da conta', function () {
    $u = acdCom($this, ['user.view']);
    Passport::actingAs($u);
    $this->getJson('/connector/api/user/loggedin')->assertOk();

    DB::table('users')->where('id', $u->id)->update(['status' => 'inactive']);
    Passport::actingAs(User::findOrFail($u->id));
    $this->getJson('/connector/api/user/loggedin')->assertUnauthorized();
});

it('o suporte e o usuário central do programa de mesa seguem entrando', function () {
    $u = acdCom($this, ['user.view']);
    DB::table('users')->where('id', $u->id)->update(['status' => 'inactive']);
    $u = User::findOrFail($u->id);

    acdEntrar($this, $u);
    $this->withSession(['previous_user_id' => $this->admin->id])->get('/users')->assertOk();

    config(['connector.delphi_master_user_ids' => [$u->id]]);
    Passport::actingAs($u);
    $this->getJson('/connector/api/user/loggedin')->assertOk();
});

it('empresa desativada só encerra a sessão com a chave ligada', function () {
    acdCom($this, ['user.view']);
    DB::table('business')->where('id', $this->empresa->id)->update(['is_active' => 0]);

    $this->get('/users')->assertOk();
    config(['acesso.encerrar_empresa_desativada' => true]);
    $this->get('/users')->assertRedirect(route('login'));
});

it('redefinir a senha entra direto só com a conta em dia', function (string $status, bool $entra) {
    $u = acdConta($this->empresa->id, ['status' => $status]);
    $this->post('/password/reset', ['token' => Password::createToken($u), 'email' => $u->email,
        'password' => 'Nova-senha-1', 'password_confirmation' => 'Nova-senha-1'])->assertRedirect();

    expect(auth()->check())->toBe($entra)
        ->and(Hash::check('Nova-senha-1', (string) $u->fresh()->password))->toBeTrue();
})->with([['active', true], ['inactive', false]]);

it('o acesso do administrador só é alterado por administrador', function (array $corpo) {
    acdCom($this, ['user.view', 'user.update']);
    $antes = DB::table('users')->where('id', $this->admin->id)->first(['password', 'email', 'status', 'allow_login', 'username']);

    $this->putJson('/users/'.$this->admin->id, $corpo, $this->json)->assertStatus(422);

    expect(DB::table('users')->where('id', $this->admin->id)->first(['password', 'email', 'status', 'allow_login', 'username']))->toEqual($antes);
})->with([
    [['password' => 'Outra-senha-1', 'password_confirmation' => 'Outra-senha-1']],
    [['email' => 'outro@exemplo.test']],
    [['is_active' => 'inactive']],
    [['allow_login' => 0]],
    [['username' => 'outronome']],
]);

it('quem edita usuários segue alterando o resto do cadastro do administrador', function () {
    acdCom($this, ['user.view', 'user.update']);

    $this->putJson('/users/'.$this->admin->id, ['first_name' => 'Nome Novo', 'email' => $this->admin->email,
        'username' => $this->admin->username, 'is_active' => 'active', 'allow_login' => 1, 'role' => $this->papelAdmin->id], $this->json)
        ->assertOk();

    expect($this->admin->fresh()->first_name)->toBe('Nome Novo');
});

it('quem edita usuários segue trocando a senha de quem não é administrador', function () {
    acdCom($this, ['user.view', 'user.update']);
    $colega = acdConta($this->empresa->id);
    $colega->assignRole(acdFuncao($this->empresa->id, ['user.view']));

    $this->putJson('/users/'.$colega->id, ['password' => 'Outra-senha-1', 'password_confirmation' => 'Outra-senha-1'], $this->json)->assertOk();

    expect(Hash::check('Outra-senha-1', (string) $colega->fresh()->password))->toBeTrue();
});

it('a própria função e as próprias lojas só mudam até onde a pessoa já vai', function () {
    $eu = acdCom($this, ['user.view', 'user.update']);
    $maior = acdFuncao($this->empresa->id, ['user.view', 'user.update', 'profit_loss_report.view']);
    $menor = acdFuncao($this->empresa->id, ['user.view']);

    $this->putJson('/users/'.$eu->id, ['role' => $maior->id], $this->json)->assertStatus(422);
    $this->putJson('/users/'.$eu->id, ['access_all_locations' => 'access_all_locations'], $this->json)->assertStatus(422);
    expect(User::findOrFail($eu->id)->hasRole($maior->name))->toBeFalse();

    $this->putJson('/users/'.$eu->id, ['role' => $menor->id], $this->json)->assertOk();
    expect(User::findOrFail($eu->id)->hasRole($menor->name))->toBeTrue();
});

it('dar função mais ampla a outra pessoa só é conferido com a chave ligada', function () {
    acdCom($this, ['user.view', 'user.update']);
    $colega = acdConta($this->empresa->id);
    $maior = acdFuncao($this->empresa->id, ['profit_loss_report.view']);

    config(['acesso.conferir_funcao_de_terceiros' => true]);
    $this->putJson('/users/'.$colega->id, ['role' => $maior->id], $this->json)->assertStatus(422);
    config(['acesso.conferir_funcao_de_terceiros' => false]);
    $this->putJson('/users/'.$colega->id, ['role' => $maior->id], $this->json)->assertOk();
});

it('a função da própria pessoa só recebe permissão que ela tem', function () {
    $eu = acdCom($this, ['roles.view', 'roles.update', 'user.view']);
    $funcao = $eu->roles->first();
    $nome = str_replace('#'.$this->empresa->id, '', $funcao->name);

    $this->put('/roles/'.$funcao->id, ['name' => $nome, 'permissions' => ['roles.view', 'roles.update', 'profit_loss_report.view']]);
    expect(DB::table('role_has_permissions')->where('role_id', $funcao->id)->count())->toBe(3)
        ->and(Role::findOrFail($funcao->id)->hasPermissionTo('user.view'))->toBeTrue();

    $this->put('/roles/'.$funcao->id, ['name' => $nome, 'permissions' => ['roles.view', 'roles.update']]);
    expect(DB::table('role_has_permissions')->where('role_id', $funcao->id)->count())->toBe(2);
});

it('o administrador segue mudando funções e contas', function () {
    acdEntrar($this, $this->admin);
    $colega = acdConta($this->empresa->id);

    $this->putJson('/users/'.$colega->id, ['role' => $this->papelAdmin->id], $this->json)->assertOk();
    $this->putJson('/users/'.$colega->id, ['allow_login' => 0], $this->json)->assertOk();
    $this->deleteJson('/users/'.$colega->id, [], $this->json)->assertOk()->assertJson(['success' => true]);
});

it('a empresa mantém um administrador que consegue entrar', function () {
    // O segundo administrador existe, mas não entra: não conta.
    $parado = acdConta($this->empresa->id, ['status' => 'inactive']);
    $parado->assignRole($this->papelAdmin);
    acdEntrar($this, $this->admin);
    $outra = acdFuncao($this->empresa->id, ['user.view']);

    $this->putJson('/users/'.$this->admin->id, ['allow_login' => 0], $this->json)->assertStatus(422);
    $this->putJson('/users/'.$this->admin->id, ['role' => $outra->id], $this->json)->assertStatus(422);
    $this->deleteJson('/users/'.$this->admin->id, [], $this->json)->assertStatus(422);

    $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'allow_login' => 1, 'status' => 'active', 'deleted_at' => null]);
    expect(User::findOrFail($this->admin->id)->hasRole($this->papelAdmin->name))->toBeTrue();
});

it('excluir administrador pede administrador', function () {
    $segundo = acdConta($this->empresa->id);
    $segundo->assignRole($this->papelAdmin);
    acdCom($this, ['user.view', 'user.delete']);

    $this->deleteJson('/users/'.$segundo->id, [], $this->json)->assertStatus(422);
    $this->assertDatabaseHas('users', ['id' => $segundo->id, 'deleted_at' => null]);
});

it('a API troca a própria senha, ou a de quem a pessoa pode editar', function (array $permissoes, string $alvo, bool $troca) {
    $eu = acdCom($this, $permissoes);
    $conta = ['eu' => $eu, 'colega' => acdConta($this->empresa->id), 'admin' => $this->admin, 'vizinha' => acdConta(99)][$alvo];
    $antes = (string) DB::table('users')->where('id', $conta->id)->value('password');

    Passport::actingAs($eu);
    $this->postJson('/connector/api/forget-password', ['email' => $conta->email]);

    expect((string) DB::table('users')->where('id', $conta->id)->value('password') !== $antes)->toBe($troca);
})->with([
    [['user.view'], 'eu', true],
    [['user.view'], 'colega', false],
    [['user.update'], 'colega', true],
    [['user.update'], 'admin', false],
    [['user.update'], 'vizinha', false],
]);

it('leituras seguem como estão até a chave ligar, e então pedem a permissão da tela', function (string $url, string $permissao, bool $api) {
    $entrar = fn (User $u) => $api ? Passport::actingAs($u) : acdEntrar($this, $u);
    $ler = fn () => $this->getJson($url, $this->json)->status();

    $sem = acdCom($this, ['tax_rate.view']);
    $com = acdCom($this, [$permissao]);

    $entrar($sem);
    expect($ler())->not->toBe(403);

    config(['acesso.conferir_leituras' => true]);
    expect($ler())->toBe(403);
    $entrar($com);
    expect($ler())->not->toBe(403);
})->with([
    ['/connector/api/profit-loss-report', 'profit_loss_report.view', true],
    ['/connector/api/payment-accounts', 'account.access', true],
    ['/connector/api/expense', 'all_expense.access', true],
    ['/connector/api/cash-register', 'view_cash_register', true],
    ['/connector/api/product-stock-report', 'stock_report.view', true],
    ['/connector/api/product', 'product.view', true],
    ['/home/sales-payment-dues', 'dashboard.data', false],
    ['/home/purchase-payment-dues', 'dashboard.data', false],
    ['/reports/items-report', 'purchase_n_sell_report.view', false],
]);

it('com a chave ligada o cadastro dos colegas vai sem documento e banco', function () {
    $colega = acdConta($this->empresa->id, ['id_proof_number' => 'DOC-1', 'bank_details' => '{"bank_name":"B"}']);
    $eu = acdCom($this, ['tax_rate.view']);
    Passport::actingAs($eu);

    $this->getJson('/connector/api/user/'.$colega->id)->assertJsonPath('data.0.id_proof_number', 'DOC-1');
    config(['acesso.conferir_leituras' => true]);
    $this->getJson('/connector/api/user/'.$colega->id)
        ->assertJsonPath('data.0.first_name', $colega->first_name)
        ->assertJsonMissingPath('data.0.id_proof_number')->assertJsonMissingPath('data.0.bank_details');
});

it('acesso:conferir conta por empresa e não grava nada', function () {
    acdCom($this, ['user.update']);
    $antes = [DB::table('users')->max('updated_at'), DB::table('role_has_permissions')->count()];

    expect(Artisan::call('acesso:conferir', ['--business' => $this->empresa->id, '--quem' => true]))->toBe(0);

    expect(Artisan::output())->toContain('conferir_leituras: lucro')->toContain('conferir_funcao_de_terceiros')->toContain('função')
        ->and([DB::table('users')->max('updated_at'), DB::table('role_has_permissions')->count()])->toBe($antes);
});

it('UC-SEGU-30 · acesso:conferir diz se o endereço de rede que chega é o de cada pessoa', function () {
    DB::table('acesso_entradas')->delete();
    $linha = function (): string {
        Artisan::call('acesso:conferir', ['--business' => $this->empresa->id]);

        return Artisan::output();
    };
    expect($linha())->toContain('ainda não há entrada registrada');

    $entrou = fn (string $ip) => DB::table('acesso_entradas')->insert(['business_id' => $this->empresa->id, 'resultado' => 'entrou', 'ip' => $ip]);
    $entrou('203.0.113.10');
    $entrou('198.51.100.7');
    expect($linha())->toContain('2 endereços diferentes')->toContain('Parece o endereço de cada pessoa.');

    DB::table('acesso_entradas')->delete();
    $entrou('10.0.0.5');
    expect($linha())->toContain('intermediário da hospedagem (10.0.0.5)');
});
