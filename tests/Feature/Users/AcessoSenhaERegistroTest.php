<?php
// @covers-us US-USER-003

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Senha, recuperação de senha, nome reservado, limite do plano e registro do que muda no acesso
 * (`App\Services\Acesso`). Empresa de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->empresa = $this->seededTenant();
    DB::table('business')->where('id', $this->empresa->id)->update(['is_active' => 1]);
    $papel = Role::firstOrCreate(['name' => 'Admin#'.$this->empresa->id, 'guard_name' => 'web'], ['business_id' => $this->empresa->id]);
    Permission::findOrCreate('access_all_locations', 'web');
    $this->admin = asrConta($this->empresa->id);
    $this->admin->assignRole($papel);
    $this->admin = User::findOrFail($this->admin->id);
    $this->json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    DB::table('system')->updateOrInsert(['key' => 'superadmin_version'], ['value' => '1.0']);
    asrPlano($this->empresa->id, 0);
    Notification::fake();
    Cache::flush();
});

function asrConta(int $empresa, array $campos = []): User
{
    return User::factory()->create($campos + ['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1,
        'user_type' => 'user', 'email' => 'asr'.uniqid().'@exemplo.test', 'password' => Hash::make('Senha-atual-1')]);
}

function asrPlano(int $empresa, int $usuarios): void
{
    DB::table('subscriptions')->where('business_id', $empresa)->delete();
    DB::table('subscriptions')->insert(['business_id' => $empresa, 'package_id' => 0, 'package_price' => 0,
        'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDays(20)->toDateString(),
        'package_details' => json_encode(['user_count' => $usuarios]), 'created_id' => 1, 'status' => 'approved',
        'created_at' => now(), 'updated_at' => now()]);
}

function asrEntrar($teste, User $u): User
{
    $teste->actingAs($u);
    session(['user.business_id' => $u->business_id, 'user.id' => $u->id, 'business.id' => $u->business_id]);

    return $u;
}

function asrRegistro(string $acao, int $sobre): ?object
{
    $l = DB::table('activity_log')->where('description', $acao)->where('subject_id', $sobre)->orderByDesc('id')->first();
    if ($l) {
        $l->properties = json_decode($l->properties, true);
    }

    return $l;
}

it('pedir a recuperação responde igual com e sem cadastro', function () {
    $com = $this->postJson('/password/email', ['email' => $this->admin->email]);
    $sem = $this->postJson('/password/email', ['email' => 'nao'.uniqid().'@exemplo.test']);
    $deNovo = $this->postJson('/password/email', ['email' => $this->admin->email]);

    expect([$sem->status(), $sem->json()])->toBe([$com->status(), $com->json()])
        ->and([$deNovo->status(), $deNovo->json()])->toBe([$com->status(), $com->json()])
        ->and($com->status())->toBe(200);
});

it('pedir e redefinir a senha têm limite de tentativas', function (string $url, array $corpo) {
    $ultima = null;
    for ($i = 0; $i < 12; $i++) {
        $ultima = $this->postJson($url, $corpo)->status();
    }
    expect($ultima)->toBe(429);
})->with([
    ['/password/email', ['email' => 'x@exemplo.test']],
    ['/password/reset', ['token' => 'x', 'email' => 'x@exemplo.test', 'password' => 'Nova-senha-1', 'password_confirmation' => 'Nova-senha-1']],
]);

it('senha nova curta é recusada na troca, no aplicativo e no cadastro', function () {
    $u = asrEntrar($this, $this->admin);
    $senha = fn () => (string) DB::table('users')->where('id', $u->id)->value('password');
    $antes = $senha();

    $this->post('/user/update-password', ['current_password' => 'Senha-atual-1', 'new_password' => 'curta12']);
    Passport::actingAs($u);
    $this->postJson('/connector/api/update-password', ['current_password' => 'Senha-atual-1', 'new_password' => 'curta12']);
    expect($senha())->toBe($antes);

    asrEntrar($this, $u);
    $colega = asrConta($this->empresa->id);
    $this->putJson('/users/'.$colega->id, ['password' => 'curta12', 'password_confirmation' => 'curta12'], $this->json)
        ->assertStatus(422)->assertJsonPath('msg', 'A senha precisa de pelo menos 8 caracteres.');

    $this->post('/user/update-password', ['current_password' => 'Senha-atual-1', 'new_password' => 'Senha-nova-1']);
    expect(Hash::check('Senha-nova-1', $senha()))->toBeTrue();
});

it('trocar a senha encerra os outros aparelhos só com a chave ligada', function (bool $ligada) {
    config(['acesso.encerrar_outros_ao_trocar_senha' => $ligada]);
    $u = asrEntrar($this, $this->admin);
    $this->get('/users')->assertOk();
    $outroAparelho = session()->all();

    // Outro aparelho troca a senha.
    DB::table('users')->where('id', $u->id)->update(['password' => Hash::make('Senha-nova-1')]);
    $this->app['auth']->forgetGuards();
    $this->actingAs(User::findOrFail($u->id));
    session($outroAparelho);

    $ligada ? $this->get('/users')->assertRedirect(route('login')) : $this->get('/users')->assertOk();
})->with([true, false]);

it('quem troca a própria senha continua onde está, e o aplicativo pede a senha de novo', function () {
    config(['acesso.encerrar_outros_ao_trocar_senha' => true]);
    $u = asrEntrar($this, $this->admin);
    DB::table('oauth_access_tokens')->insert(['id' => $id = 'asr'.uniqid(), 'user_id' => $u->id, 'client_id' => 1,
        'revoked' => 0, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addYear()]);

    $this->get('/users')->assertOk();
    $this->post('/user/update-password', ['current_password' => 'Senha-atual-1', 'new_password' => 'Senha-nova-1']);

    $this->get('/users')->assertOk();
    expect((int) DB::table('oauth_access_tokens')->where('id', $id)->value('revoked'))->toBe(1);
});

it('desmarcar todas as permissões de uma função tira todas e fica registrado', function () {
    asrEntrar($this, $this->admin);
    Permission::findOrCreate('user.view', 'web');
    $funcao = Role::create(['name' => 'Asr'.uniqid().'#'.$this->empresa->id, 'business_id' => $this->empresa->id, 'guard_name' => 'web']);
    $funcao->syncPermissions(['user.view']);

    $this->put('/roles/'.$funcao->id, ['name' => str_replace('#'.$this->empresa->id, '', $funcao->name)]);

    expect(DB::table('role_has_permissions')->where('role_id', $funcao->id)->count())->toBe(0);
    $r = asrRegistro('funcao_alterada', $funcao->id);
    expect($r->properties['old']['permissoes'])->toBe(['user.view'])
        ->and($r->properties['attributes']['permissoes'])->toBe([])
        ->and((int) $r->causer_id)->toBe($this->admin->id)
        ->and((int) $r->business_id)->toBe($this->empresa->id);
});

it('mudar função, situação e login de alguém registra antes e depois', function () {
    asrEntrar($this, $this->admin);
    $colega = asrConta($this->empresa->id);
    $funcao = Role::create(['name' => 'Balcão#'.$this->empresa->id, 'business_id' => $this->empresa->id, 'guard_name' => 'web']);

    $this->putJson('/users/'.$colega->id, ['role' => $funcao->id, 'is_active' => 'inactive'], $this->json)->assertOk();

    $r = asrRegistro('acesso_alterado', $colega->id);
    expect($r->properties['old'])->toMatchArray(['situacao' => 'active', 'funcao' => ''])
        ->and($r->properties['attributes'])->toMatchArray(['situacao' => 'inactive', 'funcao' => 'Balcão'])
        ->and(array_keys($r->properties['attributes']))->not->toContain('entra_no_sistema');
});

it('ligar o login de um cadastro respeita o limite de usuários do plano', function () {
    asrEntrar($this, $this->admin);
    $semLogin = asrConta($this->empresa->id, ['allow_login' => 0, 'username' => null, 'password' => null]);
    asrPlano($this->empresa->id, 1);
    $corpo = ['allow_login' => 1, 'username' => 'asr'.uniqid(), 'password' => 'Senha-nova-1', 'password_confirmation' => 'Senha-nova-1'];

    $this->putJson('/users/'.$semLogin->id, $corpo, $this->json)->assertStatus(422)
        ->assertJsonPath('msg', 'O plano da empresa não permite mais usuários.');
    asrPlano($this->empresa->id, 0);
    $this->putJson('/users/'.$semLogin->id, $corpo, $this->json)->assertOk();
});

it('o perfil não aceita o e-mail de outra pessoa e aceita manter o próprio', function () {
    $outra = asrConta(99);
    $u = asrEntrar($this, $this->admin);

    $this->post(route('perfil.update'), ['first_name' => 'Eu', 'email' => $outra->email])->assertSessionHasErrors('email');
    expect($u->fresh()->email)->toBe($u->email);
    $this->post(route('perfil.update'), ['first_name' => 'Eu Novo', 'email' => strtoupper($u->email)])->assertSessionHasNoErrors();
});

it('nome de usuário da plataforma não é criado por empresa', function () {
    config(['constants.administrator_usernames' => 'plataforma_teste, outra_conta']);
    asrEntrar($this, $this->admin);
    $colega = asrConta($this->empresa->id);

    $this->putJson('/users/'.$colega->id, ['username' => 'Plataforma_Teste'], $this->json)->assertStatus(422);
    expect($colega->fresh()->username)->toBe($colega->username);
});

it('página do instalador não limpa o cache de quem já instalou', function () {
    Cache::put('asr-prova', 'fica', 60);
    $this->get('/install/check-server');
    expect(Cache::get('asr-prova'))->toBe('fica');
});

it('configuração da empresa registra só o que mudou, sem guardar segredo', function () {
    $registro = app(App\Services\Acesso\RegistroDeAcesso::class);
    $e = App\Business::findOrFail($this->empresa->id);
    $antes = $e->getRawOriginal();
    $e->fill(['transaction_edit_days' => 77, 'email_settings' => ['mail_host' => 'novo.exemplo.test', 'mail_password' => 'segredo-asr']]);
    $e->save();
    $registro->daEmpresa($e, $antes);

    $r = asrRegistro('configuracao_alterada', $e->id);
    expect($r->properties['attributes']['transaction_edit_days'])->toEqual(77)
        ->and($r->properties['attributes']['email_settings.mail_host'])->toBe('novo.exemplo.test')
        ->and($r->properties['attributes']['email_settings.mail_password'])->toBe('alterado')
        ->and(json_encode($r->properties))->not->toContain('segredo-asr')
        ->and($r->properties['attributes'])->not->toHaveKey('name');
});
