<?php
// @covers-us US-USER-001
// @covers-us US-USER-004
// @covers-us US-USER-005
// @covers-us US-SUPER-001

declare(strict_types=1);

use App\Notifications\ConviteParaCriarSenha;
use App\Notifications\EntradaDeLugarNovo;
use App\Services\Acesso\PlanoDaEmpresa;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\TentativasDeSenha;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\ClientRepository;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Services\SubscriptionLifecycleService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TokenPassport;

/**
 * Regras que cada empresa, ou a plataforma, liga pela tela; plano da empresa; trilha do que mudou.
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_regras')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    Notification::fake();
    $this->seededTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    foreach (['access_all_locations', 'user.view', 'user.create', 'user.update', 'dashboard.data', 'product.create', 'superadmin'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $this->papelAdmin = Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    DB::table('model_has_roles')->where('role_id', $this->papelAdmin->id)->delete();
    $this->funcao = Role::create(['name' => 'Reg'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions(['user.view', 'user.update']);
    $this->admin = regPessoa($this->papelAdmin);
    $this->pessoa = regPessoa($this->funcao);
    $this->regras = app(RegrasDaEmpresa::class);
    $this->withoutVite();
});

function regPessoa(?Role $papel, int $empresa = 98): User
{
    $u = User::factory()->create(['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user',
        'email' => 'reg'.uniqid().'@exemplo.test', 'username' => 'reg'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
    $papel && $u->assignRole($papel);

    return User::findOrFail($u->id);
}

function regEntrar($teste, User $u): User
{
    $teste->actingAs($u);
    session(['user.business_id' => $u->business_id, 'user.id' => $u->id, 'business.id' => $u->business_id]);

    return $u;
}

function regPlano(array $mais = []): Subscription
{
    DB::table('system')->updateOrInsert(['key' => 'superadmin_version'], ['value' => '1.0']);
    DB::table('subscriptions')->where('business_id', 98)->delete();

    return Subscription::create($mais + ['business_id' => 98, 'package_id' => 1, 'start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->addMonth()->toDateString(),
        'package_price' => 10, 'paid_via' => 'offline', 'package_details' => ['name' => 'Plano', 'user_count' => 0, 'location_count' => 0, 'product_count' => 0, 'invoice_count' => 0],
        'created_id' => 1, 'status' => 'approved']);
}

it('UC-SEGU-15 a empresa liga a conferência na tela, vê antes quem muda, e só ela muda', function () {
    regEntrar($this, $this->admin);
    $nomes = fn (string $regra) => collect($this->getJson('/seguranca/quem-mudaria')->assertOk()->json('regras.'.$regra))->pluck('pessoa');
    expect($nomes('conferir_leituras'))->toContain(trim($this->pessoa->first_name.' '.$this->pessoa->last_name))
        ->not->toContain(trim($this->admin->first_name.' '.$this->admin->last_name));

    $this->putJson('/seguranca/regras', ['conferir_leituras' => true, 'conferir_funcao_de_terceiros' => true, 'encerrar_outros_ao_trocar_senha' => true])->assertOk();
    foreach (['conferir_leituras', 'conferir_funcao_de_terceiros', 'encerrar_outros_ao_trocar_senha'] as $r) {
        expect($this->regras->vale($r, 98))->toBeTrue()->and($this->regras->vale($r, 99))->toBeFalse();
    }
    $this->putJson('/seguranca/regras', ['somente_leitura_vencido' => true, 'encerrar_empresa_desativada' => true])->assertOk();
    expect($this->regras->vale('somente_leitura_vencido', 98))->toBeFalse()->and($this->regras->vale('encerrar_empresa_desativada', 98))->toBeFalse();
});

it('com a conferência ligada, a leitura pede a permissão da tela, só nessa empresa', function () {
    regEntrar($this, $this->pessoa);
    $totais = fn () => $this->getJson('/home/get-totals?start='.now()->toDateString().'&end='.now()->toDateString(), ['X-Requested-With' => 'XMLHttpRequest']);
    expect($totais()->status())->not->toBe(403);
    $this->regras->salvar(98, ['conferir_leituras' => true]);
    expect($totais()->status())->toBe(403);
    $this->funcao->givePermissionTo('dashboard.data');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    regEntrar($this, User::findOrFail($this->pessoa->id));
    expect($totais()->status())->not->toBe(403);
});

it('UC-SANEG-21 a plataforma liga por cliente o que muda para ele, com registro', function () {
    $dono = regPessoa(null, 1);
    $dono->givePermissionTo('superadmin');
    config(['constants.administrator_usernames' => $dono->username]);
    regEntrar($this, $this->pessoa);
    $this->putJson('/superadmin/business/98/regras', ['regra' => 'encerrar_empresa_desativada', 'ligada' => true])->assertStatus(403);

    session()->flush();
    $this->actingAs($dono)->withSession(['user' => ['id' => $dono->id, 'business_id' => 1, 'first_name' => 'X'], 'business' => \App\Business::find(1), 'currency' => ['code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
    $this->putJson('/superadmin/business/98/regras', ['regra' => 'conferir_leituras', 'ligada' => true])->assertStatus(422);
    $r = $this->putJson('/superadmin/business/98/regras', ['regra' => 'encerrar_empresa_desativada', 'ligada' => true])->assertOk();
    expect(collect($r->json('regras'))->firstWhere('chave', 'encerrar_empresa_desativada')['ligada'])->toBeTrue()
        ->and($this->regras->vale('encerrar_empresa_desativada', 98))->toBeTrue()
        ->and(DB::table('activity_log')->where('business_id', 98)->where('description', 'regra_de_acesso_alterada')->exists())->toBeTrue();

    DB::table('business')->where('id', 98)->update(['is_active' => 0]);
    expect(app(\App\Services\Acesso\SituacaoDoAcesso::class)->motivoDoBloqueio($this->admin))->not->toBeNull();
});

it('módulo fora do plano não abre pelo endereço só com a regra ligada', function () {
    regPlano();
    regEntrar($this, $this->admin);
    $abre = fn () => $this->get('/financeiro/unificado');
    expect((string) $abre()->headers->get('Location'))->not->toEndWith('/home');
    $this->regras->salvar(98, ['conferir_modulos_do_plano' => true]);
    $abre()->assertRedirect('/home');
    $this->getJson('/financeiro/unificado')->assertStatus(403);
    regPlano(['package_details' => ['name' => 'Plano', 'financeiro_module' => 1]]);
    expect((string) $abre()->headers->get('Location'))->not->toEndWith('/home');
});

it('plano vencido lê tudo e não grava, só com a regra ligada, e volta ao renovar', function () {
    regPlano(['start_date' => now()->subMonths(2)->toDateString(), 'end_date' => now()->subDay()->toDateString()]);
    regEntrar($this, $this->admin);
    $grava = fn () => $this->putJson('/seguranca/regras', ['senha_minimo' => 9]);
    $grava()->assertOk();
    $this->regras->salvar(98, ['somente_leitura_vencido' => true]);
    app()->forgetInstance(PlanoDaEmpresa::class);
    $grava()->assertStatus(403)->assertJsonFragment(['message' => \App\Http\Middleware\SomenteLeituraSemAssinatura::PLANO_VENCIDO]);
    $this->get('/seguranca')->assertOk();
    regPlano();
    $grava()->assertOk();
});

it('UC-SAMA-07 avisa quando o plano ou o teste está acabando, venceu ou chegou perto do limite', function () {
    $aviso = function (): ?array {
        Cache::flush();

        return app(PlanoDaEmpresa::class)->aviso(98);
    };
    regPlano();
    expect($aviso())->toBeNull();
    regPlano(['end_date' => now()->addDays(3)->toDateString()]);
    expect($aviso())->toMatchArray(['titulo' => 'Seu plano está acabando', 'detalhe' => 'Termina em 3 dias']);
    regPlano(['end_date' => now()->toDateString(), 'package_price' => 0, 'paid_via' => null]);
    expect($aviso())->toMatchArray(['titulo' => 'Seu teste está acabando', 'detalhe' => 'Termina hoje']);
    regPlano(['end_date' => now()->subDay()->toDateString()]);
    expect($aviso()['tom'])->toBe('vencido');
    $usuarios = User::where('business_id', 98)->where('allow_login', 1)->count();
    regPlano(['package_details' => ['name' => 'Plano', 'user_count' => $usuarios]]);
    expect($aviso())->toMatchArray(['titulo' => 'Limite do plano atingido', 'detalhe' => "Usuários: {$usuarios} de {$usuarios}"])
        ->and(collect(app(PlanoDaEmpresa::class)->limites(98))->firstWhere('rotulo', 'Usuários'))->toMatchArray(['usado' => $usuarios, 'teto' => $usuarios, 'pct' => 100]);
});

it('UC-SAMA-07 o aviso do plano só aparece no menu com a regra ligada pela plataforma', function () {
    regPlano(['end_date' => now()->addDays(3)->toDateString()]);
    regEntrar($this, $this->admin);
    $noMenu = fn () => $this->get('/seguranca')->assertOk()->viewData('page')['props']['shell']['aviso_do_plano'] ?? null;
    expect($noMenu())->toBeNull();
    $this->regras->salvar(98, ['avisar_plano' => true]);
    expect($noMenu())->toMatchArray(['titulo' => 'Seu plano está acabando']);
});

it('UC-SAMA-08 cancelar a pedido mantém o plano até o fim do que foi pago; por falta de pagamento, não', function () {
    $servico = app(SubscriptionLifecycleService::class);
    $servico->cancel(regPlano(), 'sem_uso');
    expect(Subscription::active_subscription(98))->not->toBeNull();
    $servico->cancel(regPlano(), 'inadimplencia');
    expect(Subscription::active_subscription(98))->toBeNull();
});

it('UC-SEGU-17 o limite de senhas erradas é o da conta, em qualquer grafia, somando tela e aplicativo', function () {
    $nome = (string) $this->pessoa->username;
    $grafias = [$nome, mb_strtoupper($nome), substr($nome, 0, 3)."\u{200B}".substr($nome, 3), $nome.' '];
    expect(array_unique(array_map(fn ($g) => TentativasDeSenha::conta($g), $grafias)))->toHaveCount(1);

    TokenPassport::chaves();
    $cliente = app(ClientRepository::class)->createPasswordGrantClient('Aplicativo', 'users', true);
    $pedir = fn (string $senha) => $this->postJson('/oauth/token', ['grant_type' => 'password', 'client_id' => $cliente->id, 'client_secret' => $cliente->plainSecret, 'username' => $nome, 'password' => $senha, 'scope' => '']);
    for ($i = 0; $i < 30; $i++) {
        TentativasDeSenha::errou($nome);
    }
    expect($pedir('Senha-atual-1')->baseResponse->getStatusCode())->toBe(400);
    $this->post('/login', ['username' => $nome, 'password' => 'Senha-atual-1'])->assertStatus(302);
    $this->assertGuest('web');

    // De onde a pessoa já entrou, o limite é maior.
    DB::table('acesso_entradas')->insert(['business_id' => 98, 'user_id' => $this->pessoa->id, 'usuario' => $nome, 'resultado' => 'entrou', 'canal' => 'web', 'ip' => '127.0.0.1', 'created_at' => now()]);
    Cache::forget('login.lugar.'.$this->pessoa->id.'.'.hash('sha256', '127.0.0.1'));
    expect($pedir('Senha-atual-1')->baseResponse->getStatusCode())->toBe(200);
});

it('sair pelo aplicativo encerra só aquele acesso', function () {
    [$este, $outro] = [TokenPassport::emitir($this->pessoa), TokenPassport::emitir($this->pessoa)];
    TokenPassport::json($this, $este, 'POST', '/api/app/sair')->assertOk()->assertJson(['ok' => true]);
    $usar = fn (string $t) => TokenPassport::json($this, $t, 'GET', '/api/user')->status();
    expect($usar($este))->toBe(401)->and($usar($outro))->toBe(200);
});

it('UC-SEGU-16 entrada de lugar novo avisa a própria pessoa só com a regra ligada', function () {
    $h = app(\App\Services\Acesso\HistoricoDeEntradas::class);
    $de = fn (string $ip) => $h->anotar($this->pessoa, 'entrou', \Illuminate\Http\Request::create('/login', 'POST', server: ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120']));
    $de('203.0.113.10');
    $de('198.51.100.7');
    Notification::assertNothingSent();
    $this->regras->salvar(98, ['avisar_lugar_novo' => true]);
    $de('203.0.113.10');
    $de('203.0.7.1');
    Notification::assertNothingSent();
    $de('192.0.2.44');
    Notification::assertSentTo($this->pessoa, EntradaDeLugarNovo::class, 1);
});

it('convite por e-mail vai só para a própria pessoa da empresa', function () {
    regEntrar($this, $this->admin);
    $this->postJson("/users/{$this->pessoa->id}/convite", ['enviar' => true])->assertOk()->assertJsonMissingPath('link');
    Notification::assertSentTo($this->pessoa, ConviteParaCriarSenha::class);
    $vizinha = regPessoa(null, 99);
    $this->postJson("/users/{$vizinha->id}/convite", ['enviar' => true])->assertStatus(404);
    Notification::assertNotSentTo($vizinha, ConviteParaCriarSenha::class);
});

it('cadastro excluído e preço de tabela ficam na auditoria com o que era antes', function () {
    regEntrar($this, $this->admin);
    $marca = \App\Brands::create(['business_id' => 98, 'name' => 'Marca que sai', 'created_by' => $this->admin->id]);
    $marca->delete();
    $log = DB::table('activity_log')->where('business_id', 98)->where('subject_type', \App\Brands::class)->where('subject_id', $marca->id)->where('description', 'excluido')->first();
    expect($log)->not->toBeNull()->and($log->properties)->toContain('Marca que sai')->and((int) $log->causer_id)->toBe((int) $this->admin->id);

    $unidade = DB::table('units')->insertGetId(['business_id' => 98, 'actual_name' => 'Un', 'short_name' => 'un', 'allow_decimal' => 0, 'created_by' => $this->admin->id]);
    $produto = DB::table('products')->insertGetId(['business_id' => 98, 'name' => 'Produto', 'type' => 'single', 'unit_id' => $unidade, 'sku' => 'R'.uniqid(), 'created_by' => $this->admin->id, 'tax_type' => 'inclusive', 'barcode_type' => 'C128']);
    $pv = DB::table('product_variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $produto, 'is_dummy' => 1]);
    $variacao = DB::table('variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $produto, 'sub_sku' => 'R1', 'product_variation_id' => $pv]);
    $tabela = DB::table('selling_price_groups')->insertGetId(['business_id' => 98, 'name' => 'Atacado']);
    $salvar = fn (int $preco) => $this->post('/products/save-selling-prices', ['product_id' => $produto, 'group_prices' => [$tabela => [$variacao => ['price' => $preco, 'price_type' => 'fixed']]]])->assertStatus(302);
    $salvar(8);
    $salvar(8);
    $salvar(5);
    $logs = DB::table('activity_log')->where('business_id', 98)->where('subject_type', \App\Product::class)->where('subject_id', $produto)->where('description', 'preco_de_tabela_alterado')->orderBy('id')->pluck('properties');
    expect($logs)->toHaveCount(2)->and(json_decode($logs[1], true))->toMatchArray(['old' => ['preço em Atacado' => '8'], 'attributes' => ['preço em Atacado' => '5']]);
});

it('UC-SEGU-31 formato errado é recusado, e com a regra ligada o próprio limite só sobe com o administrador', function () {
    regEntrar($this, $this->pessoa);
    foreach ([['email' => ['x']], ['username' => ['x']], ['location_permissions' => [['x']]]] as $corpo) {
        $this->putJson("/users/{$this->pessoa->id}", $corpo)->assertStatus(422);
    }
    DB::table('users')->where('id', $this->pessoa->id)->update(['max_sales_discount_percent' => 10]);
    $this->putJson("/users/{$this->pessoa->id}", ['max_sales_discount_percent' => '11'])->assertOk(); // nasce desligada
    $this->regras->salvar(98, ['proprio_limite' => true]);
    $this->putJson("/users/{$this->pessoa->id}", ['max_sales_discount_percent' => '99'])->assertStatus(422);
    $this->putJson("/users/{$this->pessoa->id}", ['max_sales_discount_percent' => '5'])->assertOk();
    foreach ([substr((string) $this->admin->username, 0, 6), ''] as $outro) {
        $this->putJson("/users/{$this->admin->id}", ['username' => $outro])->assertStatus(422);
    }
    expect((float) DB::table('users')->where('id', $this->pessoa->id)->value('max_sales_discount_percent'))->toBe(5.0)
        ->and(DB::table('users')->where('id', $this->admin->id)->value('username'))->toBe($this->admin->username);
});

it('data para sair exige outro administrador sem data', function () {
    regEntrar($this, $this->admin);
    $outro = regPessoa($this->papelAdmin);
    $this->putJson("/seguranca/pessoas/{$outro->id}", ['valido_ate' => now()->addDay()->toDateString()])->assertOk();
    $this->putJson("/seguranca/pessoas/{$this->admin->id}", ['valido_ate' => now()->subDay()->toDateString()])->assertStatus(422);
    $this->putJson("/seguranca/pessoas/{$this->admin->id}", ['valido_ate' => now()->addYear()->toDateString()])->assertStatus(422);
});

it('UC-SEGU-33 com a regra ligada, a pessoa de contato que entra no portal também cria senha difícil', function () {
    $regras = function (): array {
        $r = \App\Http\Requests\Cliente\StoreContactRequest::create('/contacts', 'POST', ['contact_persons' => [['first_name' => 'Ana', 'allow_login' => 1, 'username' => 'ana', 'password' => '1234']]]);
        $r->setLaravelSession(app('session.store'));

        return array_keys($r->rules());
    };
    regEntrar($this, $this->admin);
    expect($regras())->not->toContain('contact_persons.0.password');
    $this->regras->salvar(98, ['senha_em_todo_cadastro' => true]);
    expect($regras())->toContain('contact_persons.0.password');
});
