<?php
// @covers-us US-USER-001
// @covers-us US-USER-004
// @covers-us US-USER-005

declare(strict_types=1);

use App\Services\Acesso\Aparelhos;
use App\Services\Acesso\EnderecoDeRede;
use App\Services\Acesso\ProtecaoDeConta;
use App\Services\Acesso\RegrasDaCredencial;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\SegundoFator;
use App\Services\Acesso\SenhaFraca;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\ClientRepository;
use Modules\Jana\Entities\Mcp\McpToken;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TokenPassport;

/**
 * Regras de acesso nos demais caminhos: aplicativo, API, recuperação de senha, suporte e tarefa agendada.
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_credenciais')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    Notification::fake();
    $this->seededTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    foreach (['access_all_locations', 'user.view', 'user.create', 'user.update', 'jana.mcp.use'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $this->papelAdmin = Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    DB::table('model_has_roles')->where('role_id', $this->papelAdmin->id)->delete();
    $this->funcao = Role::create(['name' => 'Ref'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions(['user.view']);
    $this->admin = refPessoa($this->papelAdmin);
    $this->pessoa = refPessoa($this->funcao);
    $this->regras = app(RegrasDaEmpresa::class);
    $this->withoutVite();
});

function refPessoa(?Role $papel, int $empresa = 98): User
{
    $u = User::factory()->create(['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user',
        'email' => 'ref'.uniqid().'@exemplo.test', 'username' => 'ref'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
    $papel && $u->assignRole($papel);

    return User::findOrFail($u->id);
}

/** Loja própria: o teste não depende da semente do banco. */
function refLoja(int $empresa): int
{
    $esquema = DB::table('invoice_schemes')->insertGetId(['business_id' => $empresa, 'name' => 'Esq '.uniqid(), 'scheme_type' => 'blank']);
    $modelo = DB::table('invoice_layouts')->insertGetId(['business_id' => $empresa, 'name' => 'Lay '.uniqid()]);

    return (int) DB::table('business_locations')->insertGetId(['business_id' => $empresa, 'name' => 'Loja '.uniqid(), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Tubarão',
        'zip_code' => '88700000', 'invoice_scheme_id' => $esquema, 'invoice_layout_id' => $modelo, 'is_active' => 1]);
}

function refEntrar($teste, User $u): void
{
    $teste->actingAs($u);
    session(['user.business_id' => $u->business_id, 'user.id' => $u->id, 'business.id' => $u->business_id]);
}

function refApp($teste, User $u, array $extra = []): \Illuminate\Testing\TestResponse
{
    $teste->cliente ??= app(ClientRepository::class)->createPasswordGrantClient('Aplicativo', 'users', true);
    app('auth')->forgetGuards();

    return $teste->postJson('/oauth/token', $extra + ['grant_type' => 'password', 'client_id' => $teste->cliente->id, 'client_secret' => $teste->cliente->plainSecret,
        'username' => $u->username, 'password' => 'Senha-atual-1', 'scope' => '']);
}

function refRenovar($teste, string $renovacao): \Illuminate\Testing\TestResponse
{
    return $teste->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $renovacao, 'client_id' => $teste->cliente->id, 'client_secret' => $teste->cliente->plainSecret, 'scope' => '']);
}

it('UC-CONN-28 · regra da credencial em cada grupo da API', function (string $rota, string $area) {
    $token = TokenPassport::emitir($this->admin);
    $client = (int) DB::table('oauth_access_tokens')->where('user_id', $this->admin->id)->latest('created_at')->value('client_id');
    $regra = fn (array $r) => app(RegrasDaCredencial::class)->salvar($client, 98, $r + ['so_leitura' => false, 'areas' => [], 'redes' => [], 'por_minuto' => null, 'vale_ate' => null]);

    $regra(['areas' => [$area === 'contatos' ? 'produtos' : 'contatos']]);
    TokenPassport::json($this, $token, 'GET', $rota)->assertForbidden()->assertJsonPath('message', 'Esta credencial não alcança esta área.');
    $regra(['redes' => ['203.0.113.9']]);
    TokenPassport::json($this, $token, 'GET', $rota)->assertForbidden()->assertJsonPath('message', 'Esta credencial não vale nesta rede.');
    $regra(['vale_ate' => now()->subMinute()->toDateTimeString()]);
    TokenPassport::json($this, $token, 'GET', $rota)->assertUnauthorized();
    $regra(['areas' => [$area]]);
    expect(TokenPassport::json($this, $token, 'GET', $rota)->json('message'))->not->toBe('Esta credencial não alcança esta área.');
})->with([
    'aplicativo' => ['/api/app/pessoas', 'contatos'],
    'produtos do aplicativo' => ['/api/app/produtos', 'produtos'],
    'ponto' => ['/ponto/api/me', 'equipe'],
]);

it('UC-CONN-28 · o limite por minuto conta cada chamada uma vez', function () {
    $token = TokenPassport::emitir($this->admin);
    $client = (int) DB::table('oauth_access_tokens')->where('user_id', $this->admin->id)->latest('created_at')->value('client_id');
    app(RegrasDaCredencial::class)->salvar($client, 98, ['so_leitura' => false, 'areas' => [], 'redes' => [], 'por_minuto' => 2, 'vale_ate' => null]);
    TokenPassport::json($this, $token, 'GET', '/connector/api/user/loggedin')->assertOk();
    TokenPassport::json($this, $token, 'GET', '/connector/api/user/loggedin')->assertOk();
    TokenPassport::json($this, $token, 'GET', '/connector/api/user/loggedin')->assertStatus(429)->assertHeader('Retry-After');
});

it('UC-SEGU-05 · administrador com data para sair', function () {
    $outro = refPessoa($this->papelAdmin);
    $protecao = app(ProtecaoDeConta::class);
    expect($protecao->ultimoAdministrador($this->admin, 98))->toBeNull();

    DB::table('acesso_contas')->updateOrInsert(['user_id' => $outro->id], ['business_id' => 98, 'valido_ate' => now()->subDay()->toDateString(), 'updated_at' => now()]);
    expect($protecao->ultimoAdministrador($this->admin, 98))->not->toBeNull();

    // Quem ainda entra, mas tem data para sair, também não garante.
    DB::table('acesso_contas')->where('user_id', $outro->id)->update(['valido_ate' => now()->addWeek()->toDateString()]);
    expect($protecao->ultimoAdministrador($this->admin, 98))->not->toBeNull()
        ->and($protecao->ultimoAdministrador($outro, 98))->toBeNull();

    refEntrar($this, $outro);
    $this->putJson('/seguranca/pessoas/'.$this->admin->id, ['valido_ate' => now()->addMonth()->toDateString()])->assertStatus(422);
    expect(DB::table('acesso_contas')->where('user_id', $this->admin->id)->value('valido_ate'))->toBeNull();
});

it('UC-SEGU-05 · contagem de administradores dentro da transação', function () {
    $sql = [];
    DB::listen(function ($q) use (&$sql) { $sql[] = $q->sql; });
    app(ProtecaoDeConta::class)->ultimoAdministrador($this->admin, 98);
    $contagem = collect($sql)->first(fn ($s) => str_contains($s, 'model_has_roles'));
    expect($contagem)->toContain('for update')
        ->and(collect($sql)->search(fn ($s) => str_contains($s, '`business`')))->toBeLessThan(collect($sql)->search($contagem));
});

it('UC-SEGU-06 · encerrar o acesso do aplicativo', function () {
    $r = refApp($this, $this->pessoa)->assertOk()->json();
    $id = (string) DB::table('oauth_access_tokens')->where('user_id', $this->pessoa->id)->value('id');
    refEntrar($this, $this->admin);
    expect(app(Aparelhos::class)->encerrarTudo(98, $this->pessoa->id, $this->admin->id, null))->toBe(1)
        ->and((int) DB::table('oauth_refresh_tokens')->where('access_token_id', $id)->value('revoked'))->toBe(1);
    refRenovar($this, $r['refresh_token'])->assertStatus(400);

    $r = refApp($this, $this->pessoa)->assertOk()->json();
    DB::table('oauth_access_tokens')->where('user_id', $this->pessoa->id)->update(['expires_at' => now()->subDay()]);
    app(Aparelhos::class)->encerrarTudo(98, $this->pessoa->id, $this->admin->id, null);
    refRenovar($this, $r['refresh_token'])->assertStatus(400);
});

it('UC-SEGU-06 · encerrar as conexões desfaz o "lembrar de mim"', function () {
    $this->post('/login', ['username' => $this->pessoa->username, 'password' => 'Senha-atual-1', 'remember' => 'on'])->assertRedirect();
    $antes = (string) DB::table('users')->where('id', $this->pessoa->id)->value('remember_token');
    expect($antes)->not->toBe('');
    app(Aparelhos::class)->encerrarTudo(98, $this->pessoa->id, $this->admin->id, null);
    expect((string) DB::table('users')->where('id', $this->pessoa->id)->value('remember_token'))->not->toBe($antes);
});

it('chave de integração acompanha a situação da conta', function () {
    if (! Schema::hasTable('mcp_tokens')) {
        $this->markTestSkipped('Tabela mcp_tokens ausente.');
    }
    $this->pessoa->givePermissionTo('jana.mcp.use');
    $chave = 'mcp_'.bin2hex(random_bytes(32));
    McpToken::create(['user_id' => $this->pessoa->id, 'name' => 'teste', 'sha256_token' => hash('sha256', $chave)]);
    $chama = fn () => $this->getJson('/api/mcp/health/auth', ['Authorization' => 'Bearer '.$chave]);

    // A chave vale; este endereço é que é só da equipe da plataforma.
    expect($chama()->json('message'))->toBe('Este endereço é só da equipe do oimpresso.');
    DB::table('users')->where('id', $this->pessoa->id)->update(['status' => 'inactive']);
    expect($chama()->assertUnauthorized()->json('message'))->toBe('O dono desta chave não tem mais acesso ao sistema.');
    DB::table('users')->where('id', $this->pessoa->id)->update(['status' => 'active', 'allow_login' => 0]);
    expect($chama()->assertUnauthorized()->json('message'))->toBe('O dono desta chave não tem mais acesso ao sistema.');
    DB::table('users')->where('id', $this->pessoa->id)->update(['allow_login' => 1]);
    DB::table('acesso_contas')->updateOrInsert(['user_id' => $this->pessoa->id], ['business_id' => 98, 'valido_ate' => now()->subDay()->toDateString(), 'updated_at' => now()]);
    expect($chama()->assertUnauthorized()->json('message'))->toBe('O dono desta chave não tem mais acesso ao sistema.');
});

it('permissão para excluir adiantamento', function () {
    $adiantamento = (int) DB::table('transaction_payments')->insertGetId(['business_id' => 98, 'transaction_id' => null, 'amount' => 10, 'method' => 'cash', 'is_return' => 0,
        'payment_for' => null, 'created_by' => $this->admin->id, 'paid_on' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $this->pessoa->givePermissionTo(Permission::findOrCreate('all_expense.access', 'web'));
    refEntrar($this, $this->pessoa->fresh());
    $this->deleteJson('/payments/'.$adiantamento, [], ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
    expect(DB::table('transaction_payments')->where('id', $adiantamento)->exists())->toBeTrue();
});

it('UC-SPASSO-03 · o limite de códigos errados é um só na tela e no aplicativo', function () {
    $fator = app(SegundoFator::class);
    $this->travelTo(now()->startOfMinute()->addSeconds(10)); // o código vale 30 s: parado, a virada não cai no meio do teste
    $passo = fn (int $mais) => intdiv(now()->getTimestamp(), 30) + $mais;
    $segredo = $fator->preparar($this->pessoa);
    $fator->ligar($this->pessoa, $fator->codigo($segredo, $passo(-1)));

    refApp($this, $this->pessoa)->assertStatus(400); // sem código não gasta tentativa
    foreach (range(1, 5) as $i) {
        refApp($this, $this->pessoa, ['codigo' => '000000'])->assertStatus(400);
    }
    refApp($this, $this->pessoa, ['codigo' => $fator->codigo($segredo, $passo(1))])->assertStatus(400);
    refEntrar($this, $this->pessoa);
    $this->post('/acesso/confirmar/codigo', ['codigo' => $fator->codigo($segredo, $passo(1))])->assertSessionHasErrors('codigo');

    $this->travel(6)->minutes();
    refApp($this, $this->pessoa, ['codigo' => $fator->codigo($segredo, $passo(1))])->assertOk();
});

it('UC-SPASSO-01 · ordem dos passos: código e depois senha', function () {
    $fator = app(SegundoFator::class);
    $this->travelTo(now()->startOfMinute()->addSeconds(10)); // o código vale 30 s: parado, a virada não cai no meio do teste
    $fator->ligar($this->pessoa, $fator->codigo($fator->preparar($this->pessoa), intdiv(now()->getTimestamp(), 30)));
    refEntrar($this, $this->pessoa);
    $this->post('/acesso/confirmar/senha', ['atual' => 'Senha-atual-1', 'nova' => 'Outra-senha-9', 'nova_confirmation' => 'Outra-senha-9'])->assertRedirect(route('acesso.passo.ver'));
    expect(Hash::check('Senha-atual-1', (string) DB::table('users')->where('id', $this->pessoa->id)->value('password')))->toBeTrue();
});

it('UC-SUP-11 · sessão de suporte acompanha a conta de quem abriu', function () {
    refEntrar($this, $this->pessoa);
    session(['acesso_plataforma_por' => $this->admin->id, 'previous_user_id' => $this->admin->id, 'acesso_plataforma_desde' => now()->getTimestamp()]);
    $this->get('/users')->assertOk();
    DB::table('users')->where('id', $this->admin->id)->update(['status' => 'inactive']);
    $this->get('/users')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('endereço de rede usado nas regras de acesso', function () {
    $pedido = fn (string $conexao, ?string $declarado) => Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => $conexao] + ($declarado ? ['HTTP_X_FORWARDED_FOR' => $declarado] : []));
    config(['acesso.proxies' => []]);
    expect(EnderecoDeRede::de($pedido('198.51.100.7', '203.0.113.9')))->toBe('198.51.100.7');
    config(['acesso.proxies' => ['10.0.0.0/8']]);
    expect(EnderecoDeRede::de($pedido('198.51.100.7', '203.0.113.9')))->toBe('198.51.100.7')
        ->and(EnderecoDeRede::de($pedido('10.0.0.1', '203.0.113.9, 198.51.100.7')))->toBe('198.51.100.7')
        ->and(EnderecoDeRede::de($pedido('10.0.0.1', '198.51.100.7, 10.0.0.2')))->toBe('198.51.100.7')
        ->and(EnderecoDeRede::de($pedido('10.0.0.1', 'texto')))->toBe('10.0.0.1')
        ->and(EnderecoDeRede::de($pedido('10.0.0.1', null)))->toBe('10.0.0.1');
});

it('UC-SEGU-03 · rede da empresa na entrada da equipe', function () {
    $this->regras->salvar(98, ['redes' => ['203.0.113.9']]);
    refEntrar($this, $this->pessoa);
    $this->get('/users', ['X-Forwarded-For' => '203.0.113.9'])->assertRedirect(route('login'));
});

it('limite de tentativas de entrada e a volta depois do tempo', function () {
    foreach (range(1, 30) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.$i])->post('/login', ['username' => $this->pessoa->username, 'password' => 'errada'])->assertSessionHasErrors('username');
    }
    $certa = fn () => $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.200'])->post('/login', ['username' => $this->pessoa->username, 'password' => 'Senha-atual-1']);
    $certa()->assertSessionHasErrors('username');
    $this->assertGuest();
    $this->travel(16)->minutes();
    $certa()->assertRedirect('/home');
});

it('a senha errada responde igual para conta que existe e para a que não existe', function () {
    $erro = function (string $usuario): string {
        $this->flushSession();
        $this->post('/login', ['username' => $usuario, 'password' => 'errada'])->assertSessionHasErrors('username');

        return (string) session('errors')->first('username');
    };
    expect($erro($this->pessoa->username))->toBe($erro('ninguem'.uniqid()))->not->toBe('');
});

it('o link de recuperar a senha chega por e-mail, vale uma vez e vence', function () {
    $this->post('/password/email', ['email' => $this->pessoa->email])->assertSessionHasNoErrors();
    Notification::assertCount(1);
    $trocar = fn (string $link, string $senha) => $this->post('/password/reset', ['token' => $link, 'email' => $this->pessoa->email, 'password' => $senha, 'password_confirmation' => $senha]);
    $atual = fn () => (string) DB::table('users')->where('id', $this->pessoa->id)->value('password');

    $link = Password::createToken($this->pessoa);
    $trocar($link, 'Primeira-nova-1')->assertSessionHasNoErrors();
    expect(Hash::check('Primeira-nova-1', $atual()))->toBeTrue();
    $this->post('/logout');
    $this->flushSession();
    app('auth')->forgetGuards();
    $trocar($link, 'Segunda-nova-2')->assertSessionHasErrors('email');

    $this->travel(5)->minutes();
    $link = Password::createToken($this->pessoa->fresh());
    $this->travel((int) config('auth.passwords.users.expire') + 1)->minutes();
    $trocar($link, 'Terceira-nova-3')->assertSessionHasErrors('email');
    expect(Hash::check('Primeira-nova-1', $atual()))->toBeTrue();
});

it('UC-SEGU-14 · recuperar a senha segue a regra da empresa e não libera a conta parada', function () {
    $this->regras->salvar(98, ['senha_minimo' => 14]);
    $trocar = fn (string $senha) => $this->post('/password/reset', ['token' => $this->link ??= Password::createToken($this->pessoa), 'email' => $this->pessoa->email, 'password' => $senha, 'password_confirmation' => $senha]);
    $trocar('Dez-letras1')->assertSessionHasErrors('password');

    $this->regras->salvar(98, ['sem_uso_dias' => 30]);
    DB::table('acesso_entradas')->insert(['user_id' => $this->pessoa->id, 'business_id' => 98, 'resultado' => 'entrou', 'created_at' => now()->subDays(90)]);
    $trocar('Senha-bem-comprida-1')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('senha nova fácil de adivinhar é recusada', function (string $senha) {
    expect(SenhaFraca::motivo($senha, null))->not->toBeNull();
})->with(['12345678', '87654321', '1234567890', 'aaaaaaaa', '12121212', 'abcabcabc', 'abcdefgh', 'Senha123', 'password', 'QWERTY123']);

it('senha nova igual ao usuário ou ao e-mail é recusada, e uma comum de verdade passa', function () {
    expect(SenhaFraca::motivo(strtoupper($this->pessoa->username), $this->pessoa))->not->toBeNull()
        ->and(SenhaFraca::motivo($this->pessoa->email, $this->pessoa))->not->toBeNull()
        ->and(SenhaFraca::motivo('Senha-nova-1', $this->pessoa))->toBeNull()
        ->and(SenhaFraca::motivo('cavalo azul 7', $this->pessoa))->toBeNull();
});

it('quem cadastra usuário, na tela ou na API, segue a mesma regra de senha', function () {
    $this->regras->salvar(98, ['senha_minimo' => 12]);
    refEntrar($this, $this->admin);
    $corpo = fn (string $senha) => ['first_name' => 'Nova', 'email' => 'novo'.uniqid().'@exemplo.test', 'username' => 'novo'.uniqid(), 'role' => $this->funcao->id, 'is_active' => 'active',
        'allow_login' => 1, 'password' => $senha, 'password_confirmation' => $senha, 'access_all_locations' => 'access_all_locations'];
    $antes = User::where('business_id', 98)->count();
    $this->postJson('/users', $corpo('Dez-letras1'))->assertStatus(422);
    $this->putJson('/users/'.$this->pessoa->id, ['password' => '123456789012', 'password_confirmation' => '123456789012'])->assertStatus(422);

    $token = TokenPassport::emitir($this->admin);
    foreach (['a', 'Dez-letras1', ['lista']] as $senha) {
        TokenPassport::json($this, $token, 'POST', '/connector/api/user-registration', ['user_type' => 'user', 'password' => $senha] + $corpo('x'))
            ->assertStatus(422)->assertJsonValidationErrors('password');
    }
    expect(User::where('business_id', 98)->count())->toBe($antes);
});

it('formato inesperado recebe recusa clara, nunca erro do sistema', function (string $metodo, string $rota, array $corpo) {
    refEntrar($this, $this->admin);
    $r = $this->json($metodo, $rota, $corpo);
    expect($r->status())->toBeGreaterThanOrEqual(400)->toBeLessThan(500);
})->with([
    'horário sem dias' => ['POST', '/seguranca/previa', ['horario' => ['de' => '08:00', 'ate' => '18:00']]],
    'redes em lista de listas' => ['POST', '/seguranca/previa', ['redes' => [['10.0.0.1']]]],
    'rede como número' => ['PUT', '/seguranca/regras', ['redes' => [10]]],
    'rede como lista' => ['PUT', '/seguranca/regras', ['redes' => [['10.0.0.1']]]],
    'linha da planilha como texto' => ['POST', '/users/planilha', ['linhas' => ['Fulano']]],
    'linha da planilha com lista dentro' => ['POST', '/users/planilha', ['linhas' => [['nome' => ['Fulano']]]]],
    'e-mail do perfil em lista' => ['POST', '/perfil/update', ['first_name' => 'Nome', 'email' => ['a@exemplo.test']]],
    'código em lista' => ['POST', '/perfil/segundo-fator/ligar', ['codigo' => ['1']]],
    'senha em lista' => ['POST', '/perfil/segundo-fator/preparar', ['senha' => ['1']]],
]);

it('tarefa agendada mexe em cada empresa pela regra dela, nunca na vizinha', function () {
    $vizinha = $this->seededSupportClientTenant();
    $ontem = now()->subYears(2);
    $caso = function (int $biz, int $ligada) use ($ontem): int {
        DB::table('business')->where('id', $biz)->update(['enable_rp' => $ligada, 'rp_expiry_period' => 1, 'rp_expiry_type' => 'year']);
        $dono = refPessoa(null, $biz);
        $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente '.$biz, 'mobile' => '000', 'created_by' => $dono->id,
            'total_rp' => 100, 'total_rp_used' => 0, 'total_rp_expired' => 0, 'created_at' => $ontem, 'updated_at' => $ontem]);
        $loja = refLoja($biz);
        DB::table('transactions')->insert(['business_id' => $biz, 'location_id' => $loja, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'contact_id' => $cliente,
            'transaction_date' => $ontem, 'rp_earned' => 40, 'final_total' => 1, 'total_before_tax' => 1, 'created_by' => $dono->id, 'created_at' => $ontem, 'updated_at' => $ontem]);

        return $cliente;
    };
    $daqui = $caso(98, 1);
    $dela = $caso((int) $vizinha->id, 0);
    refEntrar($this, $this->admin);
    $this->artisan('pos:updateRewardPoints')->assertSuccessful();

    expect((int) DB::table('contacts')->where('id', $daqui)->value('total_rp'))->toBe(60)
        ->and((int) DB::table('contacts')->where('id', $dela)->value('total_rp'))->toBe(100);
});

it('desligar e religar os módulos não apaga nem muda o que já foi lançado', function () {
    $contar = fn () => collect(['transactions', 'transaction_payments', 'contacts', 'products', 'purchase_lines', 'transaction_sell_lines'])
        ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    $loja = refLoja(98);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => 'supplier', 'name' => 'Fornecedor', 'mobile' => '000', 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['purchase', 'sell', 'expense', 'stock_adjustment'] as $tipo) {
        DB::table('transactions')->insert(['business_id' => 98, 'location_id' => $loja, 'type' => $tipo, 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $cliente,
            'transaction_date' => now(), 'final_total' => 10, 'total_before_tax' => 10, 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $lancado = fn () => DB::table('transactions')->where('business_id', 98)->orderBy('id')->get()->toJson();
    [$antes, $linhas] = [$contar(), $lancado()];
    $empresa = \App\Business::findOrFail(98);
    $ligados = $empresa->enabled_modules;

    foreach ([[], ['purchases'], $ligados] as $modulos) {
        $empresa->enabled_modules = $modulos;
        $empresa->save();
        expect($contar())->toBe($antes)->and($lancado())->toBe($linhas);
    }
});

it('baixar uma planilha de qualquer tela fica na auditoria, uma vez só', function () {
    \Illuminate\Support\Facades\Route::middleware(['web', 'auth'])->get('/teste/planilha/{tipo}', fn (string $tipo) => response()->streamDownload(fn () => print 'a;b', 'dados.'.$tipo));
    refEntrar($this, $this->admin);
    $registros = fn () => DB::table('activity_log')->where('business_id', 98)->where('description', 'dados_exportados')->count();
    $antes = $registros();
    $this->get('/teste/planilha/pdf')->assertOk();
    expect($registros())->toBe($antes);
    $this->get('/teste/planilha/csv')->assertOk();
    expect($registros())->toBe($antes + 1)
        ->and((int) DB::table('activity_log')->where('description', 'dados_exportados')->latest('id')->value('causer_id'))->toBe((int) $this->admin->id);
    $this->get('/seguranca/permissoes.csv')->assertOk();
    expect($registros())->toBe($antes + 2);
});

it('mudar o limite de crédito do cliente fica na auditoria com antes e depois', function () {
    refEntrar($this, $this->admin);
    $id = (int) DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente', 'mobile' => '000', 'credit_limit' => 100, 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
    \App\Contact::findOrFail($id)->update(['credit_limit' => 250]);
    $p = json_decode((string) DB::table('activity_log')->where('subject_type', \App\Contact::class)->where('subject_id', $id)->latest('id')->value('properties'), true);
    expect((float) $p['old']['credit_limit'])->toBe(100.0)->and((float) $p['attributes']['credit_limit'])->toBe(250.0);
});

it('cadastro de empresa nova: senha recusada volta para o formulário com o motivo, e a boa cria a conta', function () {
    // Funções que toda empresa nova ganha: o banco de teste nem sempre traz as permissões do Caixa.
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $p) {
        \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
    }
    config(['constants.allow_registration' => true]);
    $usuario = 'dono'.uniqid();
    $corpo = fn (string $senha) => ['name' => 'Empresa '.$usuario, 'currency_id' => DB::table('currencies')->value('id'), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Tubarão',
        'zip_code' => '88700000', 'landmark' => 'Centro', 'time_zone' => 'America/Sao_Paulo', 'surname' => '', 'first_name' => 'Dono', 'last_name' => '', 'email' => $usuario.'@exemplo.test', 'username' => $usuario,
        'password' => $senha, 'confirm_password' => $senha, 'fy_start_month' => 1, 'accounting_method' => 'fifo', 'start_date' => '', 'mobile' => '', 'alternate_number' => '', 'website' => '', 'tax_label_1' => '', 'tax_number_1' => '', 'tax_label_2' => '', 'tax_number_2' => ''];
    foreach (['12345' => 'pelo menos 8 caracteres', '12345678' => 'fácil de adivinhar'] as $senha => $motivo) {
        $this->from('/business/register')->post('/business/register', $corpo((string) $senha))->assertRedirect('/business/register')->assertSessionHasErrors('password');
        expect(session('errors')->first('password'))->toContain($motivo)->and(session()->getOldInput('name'))->toBe('Empresa '.$usuario);
    }
    expect(User::where('username', $usuario)->exists())->toBeFalse();
    $this->withSession(['errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['password' => ['Motivo da recusa.']]))])
        ->get('/business/register')->assertOk()->assertSee('Motivo da recusa.');

    $this->post('/business/register', $corpo('Senha-nova-1'))->assertSessionHasNoErrors();
    expect(User::where('username', $usuario)->value('business_id'))->not->toBeNull();
});

it('as páginas avisam o mesmo mínimo que o servidor pede', function () {
    $min = \App\Services\Acesso\TrocaDeSenha::MINIMO;
    $ler = fn (string $f) => (string) file_get_contents(base_path($f));
    expect($ler('public/js/login.js'))->toMatch('/password: \{\s*required: true,\s*minlength: '.$min.',/')
        ->and($ler('public/js/app.js'))->toMatch('/new_password: \{\s*required: true,\s*minlength: '.$min.',/')
        ->and($ler('Modules/Crm/Resources/views/contact_login/contact_login_js.blade.php'))->not->toMatch('/password: \{\s*(required: true,\s*)?minlength: (?!'.$min.')\d/');
    foreach (glob(public_path('js/lang/*.js')) as $f) {
        expect((string) preg_grep('/password_min_length/', file($f))[array_key_first(preg_grep('/password_min_length/', file($f)))])->toContain((string) $min);
    }
});
