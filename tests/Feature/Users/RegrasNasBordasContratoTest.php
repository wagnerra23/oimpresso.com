<?php
// @covers-us US-USER-004

declare(strict_types=1);

use App\Http\Middleware\ModuloDoPlano;
use App\Http\Middleware\SemDetalheTecnico;
use App\Http\Middleware\SomenteLeituraSemAssinatura;
use App\Notifications\EntradaDeLugarNovo;
use App\Services\Acesso\HistoricoDeEntradas;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\Substituicao;
use App\Support\MesmaVersao;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TokenPassport;

/**
 * As mesmas regras nos caminhos menos usados: a API, o botão antigo, o substituto, o aparelho novo.
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_regras')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->seededTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    $this->regras = app(RegrasDaEmpresa::class);
    $this->withoutVite();
});

/** @param  array<int, string>  $permissoes */
function borPessoa(array $permissoes, bool $admin = false): User
{
    $u = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'first_name' => 'Pessoa',
        'email' => 'bor'.uniqid().'@exemplo.test', 'username' => 'bor'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
    foreach ([...$permissoes, 'access_all_locations'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->assignRole($admin ? Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98])
        : Role::create(['name' => 'Bor'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions($permissoes));
    $u->givePermissionTo('access_all_locations');

    return User::findOrFail($u->id);
}

function borEntrar($teste, User $u): void
{
    app()->forgetScopedInstances();
    $teste->actingAs($u);
    session(['user.business_id' => 98, 'user.id' => $u->id, 'user' => ['id' => $u->id, 'business_id' => 98], 'business.id' => 98]);
}

function borPlano(string $fim): void
{
    DB::table('system')->updateOrInsert(['key' => 'superadmin_version'], ['value' => '1.0']);
    DB::table('subscriptions')->where('business_id', 98)->delete();
    $pacote = DB::table('packages')->value('id') ?? DB::table('packages')->insertGetId(['name' => 'P', 'description' => 'P', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0,
        'invoice_count' => 0, 'interval' => 'months', 'interval_count' => 1, 'trial_days' => 0, 'price' => 10, 'created_by' => 1, 'sort_order' => 1, 'is_active' => 1, 'custom_permissions' => '']);
    DB::table('subscriptions')->insert(['business_id' => 98, 'package_id' => $pacote, 'start_date' => now()->subMonths(2)->toDateString(), 'end_date' => $fim, 'package_price' => 10,
        'package_details' => json_encode(['name' => 'Plano', 'connector_module' => 1]), 'created_id' => 1, 'paid_via' => 'offline', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
    Cache::flush();
    app()->forgetInstance(App\Contracts\Acesso\PlanoDaEmpresa::class);
}

function borContato(User $dono): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => 'customer', 'name' => 'Contato', 'mobile' => '48900000000', 'contact_id' => 'B'.uniqid(),
        'created_by' => $dono->id, 'contact_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-SAMA-12 plano vencido só lê também pela API e pelo botão antigo, e o usuário central segue', function () {
    $quem = borPessoa(['customer.view', 'customer.create', 'customer.update'], admin: true);
    $cliente = borContato($quem);
    borPlano(now()->subDays(3)->toDateString());
    $token = TokenPassport::emitir($quem);
    $grava = fn () => TokenPassport::json($this, $token, 'POST', '/connector/api/contactapi', ['type' => 'customer', 'first_name' => 'Novo', 'mobile' => '48911112222'])->getStatusCode();
    $situacao = fn () => DB::table('contacts')->where('id', $cliente)->value('contact_status');
    expect($grava())->not->toBe(403);
    borEntrar($this, $quem);
    $this->get("/contacts/update-status/{$cliente}", ['X-Requested-With' => 'XMLHttpRequest']);
    expect($situacao())->toBe('inactive');

    $this->regras->salvar(98, ['somente_leitura_vencido' => true]);
    app()->forgetInstance(App\Contracts\Acesso\PlanoDaEmpresa::class);
    $this->getJson("/contacts/update-status/{$cliente}")->assertStatus(403)->assertJsonFragment(['message' => SomenteLeituraSemAssinatura::PLANO_VENCIDO]);
    expect($situacao())->toBe('inactive')->and($grava())->toBe(403);
    TokenPassport::json($this, $token, 'GET', '/connector/api/contactapi')->assertOk();

    config(['connector.delphi_master_user_ids' => [$quem->id]]);
    expect($grava())->not->toBe(403);
});

it('UC-CONN-42 chamada interrompida não grava de novo sozinha: diz para conferir', function () {
    $quem = borPessoa([], admin: true);
    $token = TokenPassport::emitir($quem);
    $corpo = ['type' => 'customer', 'first_name' => 'Repetido', 'mobile' => '48933334444'];
    $envia = fn () => $this->withHeaders(['Idempotency-Key' => 'chave-de-teste-1'])->withToken($token)->postJson('/connector/api/contactapi', $corpo);
    $envia();
    DB::table('app_idempotencia')->where('chave', 'chave-de-teste-1')->delete();
    $envia();
    expect(DB::table('app_idempotencia')->where('chave', 'chave-de-teste-1')->count())->toBe(1);
    $quantos = fn () => DB::table('contacts')->where('business_id', 98)->where('mobile', '48933334444')->count();
    $antes = $quantos();

    DB::table('app_idempotencia')->where('chave', 'chave-de-teste-1')->update(['resposta' => null, 'updated_at' => now()]);
    $envia()->assertStatus(409)->assertJsonMissingPath('interrompida');
    DB::table('app_idempotencia')->where('chave', 'chave-de-teste-1')->update(['updated_at' => now()->subMinutes(11)]);
    $envia()->assertStatus(409)->assertJsonPath('interrompida', true);
    expect($quantos())->toBe($antes);

    // A faxina tira só a chave antiga da API; a do aplicativo das lojas fica.
    DB::table('app_idempotencia')->where('chave', 'chave-de-teste-1')->update(['created_at' => now()->subDays(31)]);
    DB::table('app_idempotencia')->insert(['business_id' => 98, 'user_id' => $quem->id, 'rota' => 'pedidos.acao', 'chave' => 'do-app-1234', 'hash_corpo' => str_repeat('a', 64), 'created_at' => now()->subDays(31)]);
    $this->artisan('acesso:limpar-historico')->assertSuccessful();
    expect(DB::table('app_idempotencia')->whereIn('chave', ['chave-de-teste-1', 'do-app-1234'])->pluck('chave')->all())->toBe(['do-app-1234']);
});

it('UC-SEGU-36 função que juntaria tarefas a separar é recusada com a regra ligada, e a que já juntava ainda salva', function () {
    borEntrar($this, borPessoa(['roles.create', 'roles.update'], admin: true));
    $nome = 'Junta '.uniqid();
    $cria = fn (string $n, array $p) => $this->post('/roles', ['name' => $n, 'permissions' => $p]);
    $cria($nome, ['supplier.create', 'purchase.payments'])->assertRedirect();
    $velha = Role::where('name', $nome.'#98')->firstOrFail();

    $this->regras->salvar(98, ['separar_tarefas' => true]);
    $cria('Nova '.$nome, ['supplier.create', 'purchase.payments']);
    expect(session('status')['success'])->toBe(0)->and(session('status')['msg'])->toContain('cadastra fornecedor e paga conta')
        ->and(Role::where('name', 'Nova '.$nome.'#98')->exists())->toBeFalse();
    $cria('Livre '.$nome, ['supplier.create']);
    expect(session('status')['success'])->toBe(1);

    $muda = fn (array $p) => $this->put('/roles/'.$velha->id, ['name' => $nome, 'permissions' => $p]);
    $muda(['supplier.create', 'purchase.payments', 'brand.view']);
    expect(session('status')['success'])->toBe(1);
    $muda(['supplier.create', 'purchase.payments', 'user.create', 'roles.create']);
    expect(session('status')['success'])->toBe(0)->and($velha->fresh()->permissions->pluck('name'))->not->toContain('user.create');
});

it('UC-SEGU-18 o substituto abre a lista de vendas do titular', function () {
    $titular = borPessoa(['sell.view', 'direct_sell.view']);
    $quem = borPessoa(['supplier.view']);
    borEntrar($this, $quem);
    $this->getJson('/sells-list-json')->assertForbidden();
    expect(app(Substituicao::class)->definir($quem, $titular, now()->addDay()->toDateString(), 98))->toBeNull();
    borEntrar($this, $quem);
    expect($quem->hasAnyPermission(['sell.view']))->toBeTrue()->and($quem->hasAnyPermission('sell.delete', 'user.create'))->toBeFalse();
    $this->getJson('/sells-list-json')->assertOk();
});

it('UC-SEGU-16 aparelho que a pessoa nunca usou também avisa, mesmo na rede de sempre', function () {
    Notification::fake();
    $quem = borPessoa([]);
    $this->regras->salvar(98, ['avisar_lugar_novo' => true]);
    $de = fn (string $aparelho) => app(HistoricoDeEntradas::class)->anotar($quem, 'entrou', Request::create('/login', 'POST', server: ['REMOTE_ADDR' => '203.0.113.10', 'HTTP_USER_AGENT' => $aparelho]));
    $de('Mozilla/5.0 (Windows NT 10.0) Chrome/120');
    $de('Mozilla/5.0 (Windows NT 10.0) Chrome/121');
    Notification::assertNothingSent();
    $de('Mozilla/5.0 (Linux; Android 14) Firefox/125');
    Notification::assertSentTo($quem, EntradaDeLugarNovo::class, 1);
});

it('UC-PEDIT-43 mudar as lojas do produto também conta como mudança', function () {
    $id = (int) DB::table('products')->insertGetId(['business_id' => 98, 'name' => 'Peça', 'type' => 'single', 'tax_type' => 'inclusive', 'sku' => 'S'.uniqid(), 'created_by' => 1]);
    $aberta = MesmaVersao::precos($id);
    DB::table('product_locations')->insert(['product_id' => $id, 'location_id' => (int) DB::table('business_locations')->where('business_id', 98)->value('id')]);
    expect(MesmaVersao::precos($id))->not->toBe($aberta);
});

it('falha interna também sai simples no erro do campo, no aviso da próxima tela e na lista de erros', function () {
    $tecnico = 'SQLSTATE[42S22]: Column not found: 1054 Unknown column';
    $simples = __('messages.something_went_wrong');
    $r = (new SemDetalheTecnico)->handle(Request::create('/x', 'POST'), fn () => response()->json(['errors' => ['nome' => [$tecnico, 'Informe o nome.']], 'nota' => $tecnico], 422));
    expect($r->getData(true))->toBe(['errors' => ['nome' => [$simples, 'Informe o nome.']], 'nota' => $tecnico]);

    $pedido = Request::create('/x', 'POST');
    $pedido->setLaravelSession(session()->driver());
    session()->flash('error', $tecnico);
    session()->flash('msg', 'Tudo certo.');
    session()->flash('errors', (new ViewErrorBag)->put('default', new MessageBag(['valor' => [$tecnico], 'nome' => ['Informe o nome.']])));
    (new SemDetalheTecnico)->handle($pedido, fn () => redirect('/y'));
    expect(session('error'))->toBe($simples)->and(session('msg'))->toBe('Tudo certo.')
        ->and(session('errors')->getBag('default')->getMessages())->toBe(['valor' => [$simples], 'nome' => ['Informe o nome.']]);
});

it('todo módulo que o pacote vende é conferido pelo endereço, ou tem a própria porta', function () {
    // Conferem o pacote na própria rota, são da plataforma ou são página pública.
    $comPorta = ['Arquivos', 'Cms', 'Compras', 'ComunicacaoVisual', 'ConsultaOs', 'Forja', 'NfeBrasil', 'Officeimpresso', 'Vestuario'];
    $vende = [];
    foreach (glob(base_path('Modules/*/Http/Controllers/DataController.php')) as $f) {
        if (preg_match('/function superadmin_package\b.*?\'name\'\s*=>\s*\'(\w+_module)\'/s', (string) file_get_contents($f), $m) === 1) {
            $vende[basename(dirname($f, 3))] = $m[1];
        }
    }
    expect($vende)->not->toBeEmpty()->and(array_diff(array_keys(array_diff_key($vende, ModuloDoPlano::MODULOS)), $comPorta))->toBe([])
        ->and(array_diff_assoc(array_intersect_key(ModuloDoPlano::MODULOS, $vende), $vende))->toBe([]);
});

it('UC-SAMA-12 plano vencido só lê também pelo aplicativo e pelos endereços antigos', function () {
    $quem = borPessoa(['product.view', 'product.create', 'product.update', 'sell.create', 'direct_sell.access'], admin: true);
    borPlano(now()->subDays(3)->toDateString());
    $token = TokenPassport::emitir($quem);
    $app = fn (string $m, string $url, array $corpo = []) => TokenPassport::json($this, $token, $m, $url, $corpo)->getStatusCode();
    expect($app('POST', '/api/app/produtos'))->not->toBe(403);

    $this->regras->salvar(98, ['somente_leitura_vencido' => true]);
    app()->forgetInstance(App\Contracts\Acesso\PlanoDaEmpresa::class);
    expect($app('POST', '/api/app/produtos'))->toBe(403)
        ->and($app('GET', '/api/app/produtos'))->not->toBe(403)
        ->and($app('POST', '/api/app/notificacoes/lidas'))->not->toBe(403);

    borEntrar($this, $quem);
    foreach (SomenteLeituraSemAssinatura::GRAVAM_POR_GET as $url) {
        $this->getJson('/'.str_replace('*', '1', $url))->assertStatus(403)->assertJsonFragment(['message' => SomenteLeituraSemAssinatura::PLANO_VENCIDO]);
    }
    expect($app('POST', '/api/app/sair'))->not->toBe(403);
});

it('UC-SANEG-21 a API do módulo Conector segue o plano, e o programa de mesa não para', function () {
    $quem = borPessoa(['customer.view'], admin: true);
    borPlano(now()->addMonth()->toDateString());
    $token = TokenPassport::emitir($quem);
    $abre = fn (string $m = 'GET', string $url = '/connector/api/contactapi') => TokenPassport::json($this, $token, $m, $url)->getStatusCode();
    DB::table('system')->updateOrInsert(['key' => 'connector_version'], ['value' => '1.0']);
    $this->regras->salvar(98, ['conferir_modulos_do_plano' => true]);
    expect($abre())->toBe(200);

    DB::table('subscriptions')->where('business_id', 98)->update(['package_details' => json_encode(['name' => 'Plano', 'connector_module' => 0])]);
    app()->forgetScopedInstances();
    expect($abre())->toBe(403)->and($abre('POST', '/connector/api/check-update'))->not->toBe(403);
    config(['connector.delphi_master_user_ids' => [$quem->id]]);
    expect($abre())->toBe(200);
});

it('UC-SEGU-36 separar tarefas vale para função trazida em arquivo e para o substituto', function () {
    $admin = borPessoa([], admin: true);
    $nome = 'Junta '.uniqid();
    $arquivo = fn (array $regras = []) => json_encode(['formato' => 'oimpresso-funcoes-1', 'regras' => $regras,
        'funcoes' => [['nome' => $nome, 'permissoes' => ['user.create', 'roles.create']], ['nome' => $nome.' B', 'permissoes' => ['user.create']]]]);
    $tem = fn (string $n) => Role::where('name', $n.'#98')->exists();
    borEntrar($this, $admin);

    $previa = $this->postJson('/seguranca/funcoes', ['conteudo' => $arquivo()])->assertOk()->json('previa.funcoes');
    expect($previa[0]['situacao'])->toBe('nova')->and($previa[0]['junta'])->toBe(['Cadastra usuário e monta função'])->and($previa[1]['junta'])->toBe([]);

    // A regra que vem no arquivo já vale para as funções dele.
    $this->postJson('/seguranca/funcoes', ['conteudo' => $arquivo(['separar_tarefas' => true]), 'confirmar' => true, 'com_regras' => true])->assertOk();
    expect($tem($nome))->toBeFalse()->and($tem($nome.' B'))->toBeTrue();
    borEntrar($this, $admin);
    expect($this->postJson('/seguranca/funcoes', ['conteudo' => $arquivo()])->json('previa.funcoes.0.situacao'))->toBe('recusada');

    [$cadastra, $paga, $outro] = [borPessoa(['supplier.create']), borPessoa(['purchase.payments']), borPessoa(['product.view'])];
    $ate = ['titular_id' => $paga->id, 'ate' => now()->addDays(5)->toDateString()];
    $this->putJson("/seguranca/pessoas/{$cadastra->id}/substituicao", $ate)->assertStatus(422);
    $this->putJson("/seguranca/pessoas/{$outro->id}/substituicao", $ate)->assertOk();
    $this->regras->salvar(98, ['separar_tarefas' => false]);
    $this->putJson("/seguranca/pessoas/{$cadastra->id}/substituicao", $ate)->assertOk();
});
