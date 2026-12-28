<?php
// @covers-us US-USER-001

declare(strict_types=1);

use App\Services\Acesso\ConviteDeAcesso;
use App\Services\Acesso\CopiaDosDados;
use App\Services\Acesso\RegrasDaCredencial;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Str;
use Tests\Support\TokenPassport;

/**
 * Planilha de pessoas, link para criar a senha, cópia dos dados e regras da credencial de API.
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_credenciais')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->empresa = $this->seededTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    foreach (['access_all_locations', 'user.create', 'user.update', 'product.view'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    foreach (DB::table('business_locations')->where('business_id', 98)->pluck('id') as $loja) {
        Permission::findOrCreate('location.'.$loja, 'web');
    }
    if (app(\App\Utils\ModuleUtil::class)->isSuperadminInstalled() && Schema::hasTable('subscriptions')) {
        DB::table('subscriptions')->where('business_id', 98)->delete();
        DB::table('subscriptions')->insert(['business_id' => 98, 'package_id' => 0, 'package_price' => 0, 'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(), 'package_details' => json_encode(['user_count' => 0]), 'created_id' => 1, 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now()]);
    }
    $this->papelAdmin = Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    $this->funcao = 'Balcão '.uniqid();
    $this->balcao = Role::create(['name' => $this->funcao.'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions(['product.view']);
    $this->admin = ppPessoa($this->papelAdmin);
    $this->withoutVite();
    ppEntrar($this, $this->admin);
});

function ppPessoa(?Role $papel, int $empresa = 98): User
{
    $u = User::factory()->create(['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user',
        'email' => 'pp'.uniqid().'@exemplo.test', 'username' => 'pp'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
    $papel && $u->assignRole($papel);

    return User::findOrFail($u->id);
}

function ppEntrar($teste, User $u): void
{
    $teste->actingAs($u);
    session(['user.business_id' => $u->business_id, 'user.id' => $u->id, 'business.id' => $u->business_id]);
}

function ppCredencial($teste, User $dono, array $regras): string
{
    $token = TokenPassport::emitir($dono);
    $client = (int) DB::table('oauth_access_tokens')->where('user_id', $dono->id)->latest('created_at')->value('client_id');
    $regras === [] || app(RegrasDaCredencial::class)->salvar($client, 98, $regras);
    $teste->clientId = $client;

    return $token;
}

it('UC-USR-12 · confere sem gravar e depois grava só as linhas boas, cada uma com o seu motivo', function () {
    $sai = ppPessoa($this->balcao);
    $vizinha = ppPessoa(null, 99);
    $novo = 'novo'.uniqid().'@exemplo.test';
    $linhas = [
        ['nome' => 'Ana', 'sobrenome' => 'Souza', 'email' => $novo, 'usuario' => '', 'funcao' => mb_strtoupper($this->funcao), 'acao' => 'incluir'],
        ['nome' => 'Ana', 'email' => $novo, 'funcao' => $this->funcao],
        ['nome' => 'Beto', 'email' => 'beto'.uniqid().'@exemplo.test', 'funcao' => 'Função que não existe'],
        ['nome' => 'Caio', 'email' => 'sem-arroba', 'funcao' => $this->funcao],
        ['email' => $sai->email, 'acao' => 'desligar'],
        ['usuario' => $vizinha->username, 'acao' => 'desligar'],
        ['usuario' => $this->admin->username, 'acao' => 'desligar'],
    ];
    $antes = User::count();

    $r = $this->postJson('/users/planilha', ['linhas' => $linhas])->assertOk();
    expect($r->json('linhas.0.msg'))->toBe('Será incluída.');
    expect(array_column($r->json('linhas'), 'ok'))->toBe([true, false, false, false, true, false, false])
        ->and($r->json('linhas.1.msg'))->toContain('Repetida')->and($r->json('linhas.5.msg'))->toContain('não encontrada')
        ->and(User::count())->toBe($antes)->and($sai->fresh()->status)->toBe('active');

    $r = $this->postJson('/users/planilha', ['linhas' => $linhas, 'gravar' => true])->assertOk();
    $ana = User::where('email', $novo)->first();
    expect($r->json('feitas'))->toBe(2)->and(User::count())->toBe($antes + 1)
        ->and($ana->hasRole($this->funcao.'#98'))->toBeTrue()->and((int) $ana->business_id)->toBe(98)
        ->and($r->json('linhas.0.link'))->toContain('/acesso/convite/'.$ana->id)
        ->and($sai->fresh()->status)->toBe('inactive')->and($vizinha->fresh()->status)->toBe('active')->and($this->admin->fresh()->status)->toBe('active');

    ppEntrar($this, ppPessoa($this->balcao));
    $this->postJson('/users/planilha', ['linhas' => $linhas])->assertForbidden();
});

it('UC-USR-12 · a conferência já mostra o limite do plano', function () {
    if (! app(\App\Utils\ModuleUtil::class)->isSuperadminInstalled()) {
        $this->markTestSkipped('Sem o módulo de planos.');
    }
    $usados = User::where('business_id', 98)->where('user_type', 'user')->where('allow_login', 1)->count();
    DB::table('subscriptions')->where('business_id', 98)->update(['package_details' => json_encode(['user_count' => $usados + 1])]);
    $linha = fn () => ['nome' => 'Novo', 'email' => 'q'.uniqid().'@exemplo.test', 'funcao' => $this->funcao];

    expect(array_column($this->postJson('/users/planilha', ['linhas' => [$linha(), $linha()]])->json('linhas'), 'ok'))->toBe([true, false]);
});

it('UC-USR-13 e UC-SPASSO-04 · o link cria a senha uma vez só e não abre alterado nem vencido', function () {
    $pessoa = ppPessoa($this->balcao);
    $link = $this->postJson("/users/{$pessoa->id}/convite")->assertOk()->json('link');
    auth()->logout();

    $this->get($link)->assertOk();
    $this->get(str_replace("/{$pessoa->id}?", "/{$this->admin->id}?", $link))->assertRedirect(route('login'));
    $this->post($link, ['nova' => 'curta', 'nova_confirmation' => 'curta'])->assertSessionHasErrors('nova');
    $this->post($link, ['nova' => 'Senha-criada-9', 'nova_confirmation' => 'Senha-criada-9'])->assertRedirect(route('login'));
    expect(Hash::check('Senha-criada-9', $pessoa->fresh()->password))->toBeTrue();
    $this->assertGuest();

    $this->post($link, ['nova' => 'Senha-de-novo-9', 'nova_confirmation' => 'Senha-de-novo-9'])->assertRedirect(route('login'));
    expect(Hash::check('Senha-criada-9', $pessoa->fresh()->password))->toBeTrue();

    $outro = app(ConviteDeAcesso::class)->link($pessoa->fresh());
    $this->travel(8)->days();
    $this->get($outro)->assertRedirect(route('login'));
});

it('UC-USR-13 · quem não pode alterar a conta não gera o link dela', function () {
    $this->postJson('/users/'.ppPessoa(null, 99)->id.'/convite')->assertNotFound();

    $papel = Role::create(['name' => 'Rh'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions(['user.update']);
    ppEntrar($this, ppPessoa($papel));
    $this->postJson("/users/{$this->admin->id}/convite")->assertForbidden();
});

it('UC-SEGU-13 · a cópia dos dados pede senha, fica pronta, baixa só na própria empresa e vence', function () {
    config(['backup.exportacao_empresa.enabled' => true, 'backup.exportacao_empresa.horas_validade' => 24, 'queue.default' => 'sync']);
    Storage::fake('copias_da_empresa');
    $this->postJson('/seguranca/copias', ['senha' => 'errada'])->assertStatus(422);
    $this->postJson('/seguranca/copias', ['senha' => 'Senha-atual-1'])->assertOk();

    $c = app(CopiaDosDados::class)->de(98)[0];
    expect($c['situacao'])->toBe('pronta')->and($c['tamanho'])->toBeGreaterThan(100);
    $this->get('/seguranca/copias/'.$c['id'])->assertOk()->assertDownload();
    expect(app(CopiaDosDados::class)->arquivo(99, $c['id']))->toBeNull();
    expect(DB::table('activity_log')->where('business_id', 98)->whereIn('description', ['dados_exportados', 'copia_baixada'])->distinct()->count('description'))->toBe(2);

    session(['acesso_plataforma_por' => 1]);
    $this->get('/seguranca/copias/'.$c['id'])->assertForbidden();
    session()->forget('acesso_plataforma_por');

    $this->travel(25)->hours();
    expect(app(CopiaDosDados::class)->de(98)[0]['situacao'])->toBe('vencida')
        ->and(app(CopiaDosDados::class)->limpar())->toBe(1);
    Storage::disk('copias_da_empresa')->assertMissing(CopiaDosDados::caminho(98, $c['id']));
    $this->get('/seguranca/copias/'.$c['id'])->assertNotFound();
});

it('UC-SEGU-13 · desligada na plataforma não abre, e são no máximo três por dia', function () {
    $this->postJson('/seguranca/copias', ['senha' => 'Senha-atual-1'])->assertNotFound();

    config(['backup.exportacao_empresa.enabled' => true]);
    foreach (range(1, 3) as $i) {
        DB::table('acesso_exportacoes')->insert(['id' => Str::uuid(), 'business_id' => 98, 'situacao' => 'vencida', 'created_at' => now(), 'updated_at' => now()]);
    }
    expect($this->postJson('/seguranca/copias', ['senha' => 'Senha-atual-1'])->assertStatus(422)->json('msg'))->toContain('três');
    // O arquivo nunca fica na pasta pública.
    expect(CopiaDosDados::disco()->path('x'))->not->toContain(public_path());
});

it('UC-CONN-28 · credencial sem regra segue igual; com regra, só o permitido', function () {
    $dono = $this->admin;
    $token = ppCredencial($this, $dono, []);
    $chama = fn (string $metodo, string $rota) => TokenPassport::json($this, $token, $metodo, '/connector/api/'.$rota);
    $regra = fn (array $r) => app(RegrasDaCredencial::class)->salvar($this->clientId, 98, $r);

    $chama('GET', 'product')->assertOk();

    $regra(['so_leitura' => true]);
    $chama('GET', 'product')->assertOk();
    expect($chama('POST', 'expense')->assertForbidden()->json('message'))->toContain('só lê');

    $regra(['so_leitura' => false, 'areas' => ['vendas']]);
    $chama('GET', 'product')->assertForbidden();
    $chama('GET', 'business-location')->assertOk();
    $chama('GET', 'user/loggedin')->assertOk();
    $chama('GET', 'user')->assertForbidden();

    $regra(['areas' => [], 'redes' => ['200.10.0.0/16']]);
    $chama('GET', 'product')->assertForbidden();

    $regra(['redes' => [], 'por_minuto' => 1]);
    $chama('GET', 'product')->assertOk();
    $chama('GET', 'product')->assertStatus(429)->assertHeader('Retry-After');

    $regra(['por_minuto' => null, 'vale_ate' => now()->subMinute()->toDateTimeString()]);
    $chama('GET', 'product')->assertStatus(401);

    config(['connector.delphi_master_user_ids' => [$dono->id]]);
    $chama('GET', 'product')->assertOk();
});

it('UC-CONN-28 · toda área aponta para rota que existe', function () {
    $rotas = collect(app('router')->getRoutes())->map(fn ($r) => $r->uri())->map(fn ($u) => match (true) {
        str_starts_with($u, 'connector/api/') => explode('/', $u)[2],
        str_starts_with($u, 'api/app/') => 'app:'.explode('/', $u)[2],
        str_starts_with($u, 'ponto/api/') => 'ponto:',
        default => null,
    })->filter()->unique()->all();
    foreach (RegrasDaCredencial::AREAS as $area) {
        expect(array_diff($area['rotas'], $rotas))->toBe([]);
    }
});

it('UC-CONN-28 e UC-CONN-29 · regra e troca só para superadmin, na própria empresa, nunca na credencial do desktop', function () {
    Permission::findOrCreate('superadmin', 'web');
    $cria = fn (User $dono) => (int) DB::table('oauth_clients')->insertGetId(['user_id' => $dono->id, 'name' => 'Loja virtual', 'secret' => bcrypt('x'), 'provider' => 'users',
        'redirect' => 'http://localhost', 'personal_access_client' => 0, 'password_client' => 1, 'revoked' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $minha = $cria($this->admin);
    $corpo = ['so_leitura' => true, 'areas' => ['vendas'], 'redes' => ['200.10.5.7'], 'por_minuto' => 30, 'vale_ate' => null];
    $regras = app(RegrasDaCredencial::class);

    ppEntrar($this, ppPessoa($this->balcao));
    $this->put("/connector/client/{$minha}", $corpo)->assertForbidden();

    $dono = ppPessoa($this->papelAdmin);
    $dono->givePermissionTo('superadmin');
    ppEntrar($this, $dono);
    $this->putJson('/connector/client/'.$cria(ppPessoa(null, 99)), $corpo)->assertNotFound();
    $this->putJson("/connector/client/{$minha}", ['redes' => ['não é rede']] + $corpo)->assertStatus(422);
    $this->put("/connector/client/{$minha}", $corpo)->assertRedirect();
    expect($regras->de($minha))->toMatchArray(['so_leitura' => true, 'areas' => ['vendas'], 'por_minuto' => 30]);

    $this->post("/connector/client/{$minha}/trocar", ['dias' => 7])->assertRedirect();
    $nova = session('connector_credencial');
    expect($nova['id'])->not->toBe($minha)->and(strlen($nova['secret']))->toBe(40)
        ->and($regras->de((int) $nova['id']))->toMatchArray(['so_leitura' => true, 'vale_ate' => null])
        ->and($regras->de($minha)['vale_ate'])->toBeGreaterThan(now()->addDays(6)->toDateTimeString());

    DB::table('oauth_access_tokens')->insert(['id' => Str::random(40), 'user_id' => $dono->id, 'client_id' => $minha, 'revoked' => 0, 'created_at' => now(), 'updated_at' => now()]);
    config(['connector.delphi_master_user_ids' => [$dono->id]]);
    $this->putJson("/connector/client/{$minha}", $corpo)->assertStatus(422);
    $this->postJson("/connector/client/{$minha}/trocar", ['dias' => 7])->assertStatus(422);
});

it('trocar a senha pela API encerra os outros acessos e mantém o que está em uso', function () {
    config(['acesso.encerrar_outros_ao_trocar_senha' => true]);
    $outro = TokenPassport::emitir($this->admin);
    $emUso = TokenPassport::emitir($this->admin);

    TokenPassport::json($this, $emUso, 'POST', '/connector/api/update-password', ['current_password' => 'Senha-atual-1', 'new_password' => 'Senha-trocada-2'])->assertOk();

    TokenPassport::json($this, $emUso, 'GET', '/connector/api/user/loggedin')->assertOk();
    TokenPassport::json($this, $outro, 'GET', '/connector/api/user/loggedin')->assertStatus(401);
});
