<?php
// @covers-us US-USER-004
// @covers-us US-USER-005

declare(strict_types=1);

use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\SegundoFator;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Segurança da empresa (`/seguranca`): segundo fator, horário, rede, validade, conexões e histórico.
 * Tudo nasce desligado. Empresa de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->travelTo(now()->startOfMinute()->addSeconds(10)); // o código vale 30 s: parado, a virada não cai no meio do teste
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_regras')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }

    Cache::flush();
    $this->empresa = $this->seededTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1, 'time_zone' => 'America/Sao_Paulo']);
    foreach (['user.view', 'access_all_locations'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $this->papelAdmin = Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    $this->balcao = Role::create(['name' => 'Seg'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions(['user.view']);
    $this->admin = segConta($this->papelAdmin);
    $this->pessoa = segConta($this->balcao);
    $this->regras = app(RegrasDaEmpresa::class);
    $this->fator = app(SegundoFator::class);
    $this->withoutVite();
});

function segConta(?Role $papel, int $empresa = 98): User
{
    $u = User::factory()->create(['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user',
        'email' => 'seg'.uniqid().'@exemplo.test', 'username' => 'seg'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
    if ($papel) {
        $u->assignRole($papel);
    }

    return User::findOrFail($u->id);
}

function segEntrar($teste, User $u): User
{
    $teste->actingAs($u);
    session(['user.business_id' => $u->business_id, 'user.id' => $u->id, 'business.id' => $u->business_id]);

    return $u;
}

function segCodigo(User $u, string $segredo, int $adiante = 0): string
{
    return app(SegundoFator::class)->codigo($segredo, intdiv(now()->getTimestamp(), 30) + $adiante);
}

it('o código segue a RFC 6238', function () {
    // Vetores do apêndice B (SHA-1), últimos 6 dígitos.
    $s = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
    expect($this->fator->codigo($s, intdiv(59, 30)))->toBe('287082')
        ->and($this->fator->codigo($s, intdiv(1111111109, 30)))->toBe('081804')
        ->and($this->fator->codigo($s, intdiv(20000000000, 30)))->toBe('353130');
});

it('sem regra ligada, a pessoa entra e usa como sempre', function () {
    segEntrar($this, $this->pessoa);
    $this->get('/users')->assertOk();
});

it('UC-SPASSO-01 · liga o segundo fator, pede o código na sessão nova e aceita cada código uma vez', function () {
    $u = $this->pessoa;
    $segredo = $this->fator->preparar($u);
    expect($this->fator->ligar($u, '000000'))->toBeNull();
    $reserva = $this->fator->ligar($u, segCodigo($u, $segredo));
    expect($reserva)->toHaveCount(10)
        ->and((string) DB::table('acesso_contas')->where('user_id', $u->id)->value('fator_segredo'))->not->toContain($segredo);

    segEntrar($this, $u);
    $this->get('/users')->assertRedirect(route('acesso.passo.ver'));
    $this->post('/acesso/confirmar/codigo', ['codigo' => segCodigo($u, $segredo)])->assertSessionHasErrors('codigo'); // já usado ao ligar
    $this->post('/acesso/confirmar/codigo', ['codigo' => segCodigo($u, $segredo, 1)])->assertRedirect();
    $this->get('/users')->assertOk();
});

it('UC-SPASSO-02 · código de reserva entra uma vez só', function () {
    $u = $this->pessoa;
    $reserva = $this->fator->ligar($u, segCodigo($u, $this->fator->preparar($u)));

    expect($this->fator->confere($u, strtoupper($reserva[3])))->toBeTrue()
        ->and($this->fator->confere($u, $reserva[3]))->toBeFalse()
        ->and($this->fator->codigosRestantes($u))->toBe(9);
});

it('UC-SPASSO-03 · cinco códigos errados travam por um tempo', function () {
    $u = $this->pessoa;
    $segredo = $this->fator->preparar($u);
    $this->fator->ligar($u, segCodigo($u, $segredo));
    segEntrar($this, $u);
    for ($i = 0; $i < 5; $i++) {
        $this->post('/acesso/confirmar/codigo', ['codigo' => '000000']);
    }
    $this->post('/acesso/confirmar/codigo', ['codigo' => segCodigo($u, $segredo, 1)])->assertSessionHasErrors('codigo');
});

it('UC-SEGU-02 · a empresa exige o segundo fator de todos ou só de uma função', function () {
    $this->regras->salvar(98, ['segundo_fator' => 'funcoes', 'segundo_fator_funcoes' => [$this->papelAdmin->id]]);
    expect($this->fator->exigido($this->admin))->toBeTrue()->and($this->fator->exigido($this->pessoa))->toBeFalse();

    $this->regras->salvar(98, ['segundo_fator' => 'todos']);
    segEntrar($this, $this->pessoa);
    $this->get('/users')->assertRedirect(route('acesso.passo.ver'));
    $this->get('/acesso/confirmar')->assertInertia(fn ($p) => $p->component('Site/PassoDeAcesso', false)->where('passo', 'configurar'));
    $segredo = session('acesso.segredo');
    $this->post('/acesso/confirmar/configurar', ['codigo' => segCodigo($this->pessoa, $segredo)])->assertRedirect(route('perfil'));
    $this->get('/users')->assertOk();
});

it('UC-SEGU-03 · horário e rede valem para a equipe, nunca para o administrador', function () {
    $req = fn (string $ip) => Request::create('/', 'GET', server: ['REMOTE_ADDR' => $ip]);
    $quarta = CarbonImmutable::parse('2026-12-23 10:00', 'America/Sao_Paulo');
    $this->regras->salvar(98, ['horario' => ['dias' => [1, 2, 3, 4, 5], 'de' => '08:00', 'ate' => '18:00'], 'redes' => ['203.0.113.0/24']]);
    $fora = fn (User $u, string $ip, CarbonImmutable $q) => $this->regras->foraDeHoraOuLugar($u, $req($ip), $q) !== null;

    expect($fora($this->pessoa, '203.0.113.9', $quarta))->toBeFalse()
        ->and($fora($this->pessoa, '198.51.100.1', $quarta))->toBeTrue()
        ->and($fora($this->pessoa, '203.0.113.9', $quarta->setTime(18, 1)))->toBeTrue()
        ->and($fora($this->pessoa, '203.0.113.9', $quarta->addDays(3)))->toBeTrue()
        ->and($fora($this->admin, '198.51.100.1', $quarta->setTime(23, 0)))->toBeFalse();
});

it('turno que passa da meia-noite conta no dia em que começou', function () {
    $this->regras->salvar(98, ['horario' => ['dias' => [5], 'de' => '22:00', 'ate' => '06:00']]);
    $sexta = CarbonImmutable::parse('2026-12-25 23:00', 'America/Sao_Paulo');

    expect($this->regras->foraDeHoraOuLugar($this->pessoa, null, $sexta))->toBeNull()
        ->and($this->regras->foraDeHoraOuLugar($this->pessoa, null, $sexta->addHours(6)))->toBeNull()
        ->and($this->regras->foraDeHoraOuLugar($this->pessoa, null, $sexta->subHours(18)))->not->toBeNull();
});

it('rede fora da regra encerra a sessão aberta', function () {
    segEntrar($this, $this->pessoa);
    $this->get('/users')->assertOk();
    $this->regras->salvar(98, ['redes' => ['203.0.113.0/24']]);
    $this->get('/users')->assertRedirect(route('login'));
});

it('UC-SEGU-05 · acesso com data para acabar vale até o último dia', function () {
    segEntrar($this, $this->admin);
    $this->putJson('/seguranca/pessoas/'.$this->pessoa->id, ['valido_ate' => now()->toDateString()])->assertOk();
    segEntrar($this, $this->pessoa);
    $this->get('/users')->assertOk();
    $this->travel(1)->days();
    $this->get('/users')->assertRedirect(route('login'));
});

it('a única conta de administrador não recebe data para acabar', function () {
    DB::table('model_has_roles')->where('role_id', $this->papelAdmin->id)->where('model_id', '!=', $this->admin->id)->delete();
    segEntrar($this, $this->admin);
    $this->putJson('/seguranca/pessoas/'.$this->admin->id, ['valido_ate' => now()->addMonth()->toDateString()])->assertStatus(422);
});

it('UC-SEGU-10 · regra de senha da empresa: tamanho, repetição e validade', function () {
    $this->regras->salvar(98, ['senha_minimo' => 12, 'senha_sem_repetir' => 3, 'senha_validade_dias' => 90]);
    $u = segEntrar($this, $this->pessoa);

    $this->post('/user/update-password', ['current_password' => 'Senha-atual-1', 'new_password' => 'Curta-1234']);
    expect(Hash::check('Senha-atual-1', (string) $u->fresh()->password))->toBeTrue();
    $this->post('/user/update-password', ['current_password' => 'Senha-atual-1', 'new_password' => 'Senha-comprida-1']);
    expect(Hash::check('Senha-comprida-1', (string) $u->fresh()->password))->toBeTrue();

    segEntrar($this, $u->fresh());
    $this->get('/users')->assertOk();
    $this->travel(91)->days();
    $this->get('/users')->assertRedirect(route('acesso.passo.ver'));
    $this->post('/acesso/confirmar/senha', ['atual' => 'Senha-comprida-1', 'nova' => 'Senha-comprida-1', 'nova_confirmation' => 'Senha-comprida-1'])
        ->assertSessionHasErrors('nova');
    $this->post('/acesso/confirmar/senha', ['atual' => 'Senha-comprida-1', 'nova' => 'Senha-comprida-2', 'nova_confirmation' => 'Senha-comprida-2'])
        ->assertRedirect();
    $this->get('/users')->assertOk();
});

it('UC-SEGU-06 · mostra quem está conectado e encerra de longe, só na própria empresa', function () {
    $aparelho = Illuminate\Support\Str::random(40);
    $dela = fn () => $this->withCookie((string) config('session.cookie'), $aparelho)->get('/users');
    segEntrar($this, $this->pessoa);
    $dela()->assertOk();
    $linha = DB::table('acesso_aparelhos')->where('sessao', hash('sha256', $aparelho))->first();
    expect((int) $linha->user_id)->toBe($this->pessoa->id);
    $vizinho = DB::table('acesso_aparelhos')->insertGetId(['business_id' => 99, 'user_id' => segConta(null, 99)->id, 'sessao' => hash('sha256', uniqid())]);

    $this->defaultCookies = [];
    segEntrar($this, $this->admin);
    $this->deleteJson('/seguranca/conexoes/web-'.$vizinho)->assertNotFound();
    $this->deleteJson('/seguranca/conexoes/web-'.$linha->id)->assertOk();
    expect(DB::table('acesso_aparelhos')->where('id', $vizinho)->value('encerrado_em'))->toBeNull();

    segEntrar($this, $this->pessoa);
    $dela()->assertRedirect(route('login'));
});

it('encerrar o aplicativo de alguém revoga só os acessos dela', function () {
    $t = fn (User $u) => tap('seg'.uniqid(), fn ($id) => DB::table('oauth_access_tokens')->insert(['id' => $id, 'user_id' => $u->id,
        'client_id' => 1, 'revoked' => 0, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addYear()]));
    [$dela, $doAdmin] = [$t($this->pessoa), $t($this->admin)];

    segEntrar($this, $this->admin);
    $this->deleteJson('/seguranca/pessoas/'.$this->pessoa->id.'/conexoes')->assertOk();

    expect((int) DB::table('oauth_access_tokens')->where('id', $dela)->value('revoked'))->toBe(1)
        ->and((int) DB::table('oauth_access_tokens')->where('id', $doAdmin)->value('revoked'))->toBe(0);
});

it('UC-SEGU-07 · entradas e recusas ficam no histórico, sem a senha, e saem em planilha', function () {
    $this->post('/login', ['username' => $this->pessoa->username, 'password' => 'errada-xyz']);
    $this->post('/login', ['username' => $this->pessoa->username, 'password' => 'Senha-atual-1']);

    $linhas = DB::table('acesso_entradas')->where('user_id', $this->pessoa->id)->orderBy('id')->get();
    expect($linhas->pluck('resultado')->all())->toBe(['senha_errada', 'entrou'])
        ->and(json_encode($linhas))->not->toContain('errada-xyz')
        ->and((int) $linhas[0]->business_id)->toBe(98);

    segEntrar($this, $this->admin);
    $csv = $this->get('/seguranca/entradas.csv?resultado=senha_errada')->assertOk()->streamedContent();
    expect($csv)->toContain($this->pessoa->username)->toContain('Senha errada')->not->toContain('Entrou');
    expect(DB::table('activity_log')->where('description', 'dados_exportados')->where('causer_id', $this->admin->id)->exists())->toBeTrue();
});

it('usuário que não existe fica sem empresa no histórico', function () {
    $this->post('/login', ['username' => $n = 'nao'.uniqid(), 'password' => 'x']);
    expect(DB::table('acesso_entradas')->where('usuario', $n)->value('business_id'))->toBeNull();
});

it('UC-SEGU-01 · só o administrador abre a segurança, e as regras são da empresa dele', function () {
    segEntrar($this, $this->pessoa);
    $this->get('/seguranca')->assertForbidden();
    $this->putJson('/seguranca/regras', ['segundo_fator' => 'todos'])->assertForbidden();

    segEntrar($this, $this->admin);
    $this->get('/seguranca')->assertOk();
    $this->putJson('/seguranca/regras', ['redes' => ['não é ip']])->assertStatus(422);
    $this->putJson('/seguranca/regras', ['senha_minimo' => 10])->assertOk();
    expect($this->regras->de(98)['senha_minimo'])->toBe(10)->and($this->regras->de(99)['senha_minimo'])->toBe(8)
        ->and(DB::table('activity_log')->where('description', 'regra_de_acesso_alterada')->where('business_id', 98)->exists())->toBeTrue();
});

it('UC-SEGU-04 · a prévia mostra quem ficaria de fora antes de ligar', function () {
    DB::table('acesso_entradas')->insert(['business_id' => 98, 'user_id' => $this->pessoa->id, 'usuario' => $this->pessoa->username,
        'resultado' => 'entrou', 'ip' => '198.51.100.7', 'created_at' => now()]);
    segEntrar($this, $this->admin);

    $this->postJson('/seguranca/previa', ['redes' => ['203.0.113.0/24']])->assertOk()
        ->assertJsonPath('pessoas.0.pessoa', $this->pessoa->username);
    $this->postJson('/seguranca/previa', ['redes' => ['198.51.100.0/24']])->assertJsonPath('pessoas', []);
});

it('UC-SEGU-08 · avisa muitas recusas, entrada de madrugada e rede nova', function () {
    $h = app(App\Services\Acesso\HistoricoDeEntradas::class);
    $linha = fn (string $r, string $ip, $quando) => DB::table('acesso_entradas')->insert(['business_id' => 98, 'user_id' => $this->pessoa->id,
        'usuario' => $this->pessoa->username, 'resultado' => $r, 'ip' => $ip, 'created_at' => $quando]);
    for ($i = 0; $i < 5; $i++) {
        $linha('senha_errada', '198.51.100.7', now()->subDay());
    }
    $linha('entrou', '203.0.113.1', now()->subDays(20));
    $madrugada = CarbonImmutable::now('America/Sao_Paulo')->subDay()->setTime(3, 0)->setTimezone((string) config('app.timezone'));
    $linha('entrou', '198.51.100.7', $madrugada);

    expect(collect($h->alertas(98))->pluck('tipo')->unique()->sort()->values()->all())->toBe(['horario', 'recusas', 'rede']);
});

it('UC-SEGU-09 · a nota de segurança sobe quando o administrador liga o segundo fator', function () {
    $c = app(App\Services\Acesso\ConferenciaDeSeguranca::class);
    DB::table('model_has_roles')->where('role_id', $this->papelAdmin->id)->where('model_id', '!=', $this->admin->id)->delete();
    $antes = $c->da(98)['nota'];
    $this->fator->ligar($this->admin, segCodigo($this->admin, $this->fator->preparar($this->admin)));
    expect($c->da(98)['nota'])->toBeGreaterThan($antes);
});

it('UC-P07 · em Meu perfil, ligar e desligar pedem a senha, e a empresa que exige não deixa desligar', function () {
    $u = segEntrar($this, $this->pessoa);
    $pedir = fn (string $acao, array $c) => $this->postJson('/perfil/segundo-fator/'.$acao, $c);

    $pedir('preparar', ['senha' => 'errada'])->assertStatus(422);
    $segredo = $pedir('preparar', ['senha' => 'Senha-atual-1'])->assertOk()->json('segredo');
    $pedir('ligar', ['codigo' => segCodigo($u, $segredo)])->assertOk()->assertJsonCount(10, 'codigos');
    expect($this->fator->ligado($u))->toBeTrue();
    $this->get('/perfil')->assertOk(); // quem acabou de ligar continua dentro

    $this->regras->salvar(98, ['segundo_fator' => 'todos']);
    $pedir('desligar', ['senha' => 'Senha-atual-1'])->assertStatus(422);
    $this->regras->salvar(98, ['segundo_fator' => 'livre']);
    $pedir('desligar', ['senha' => 'Senha-atual-1'])->assertOk();
    expect($this->fator->ligado($u))->toBeFalse();
});

it('o histórico sai pelo prazo de guarda', function () {
    config(['acesso.guardar_entradas_dias' => 90]);
    $linha = fn ($quando) => DB::table('acesso_entradas')->insertGetId(['business_id' => 98, 'resultado' => 'entrou', 'created_at' => $quando]);
    [$velha, $nova] = [$linha(now()->subDays(91)), $linha(now()->subDays(89))];

    $this->artisan('acesso:limpar-historico', ['--simular' => true])->assertSuccessful();
    expect(DB::table('acesso_entradas')->where('id', $velha)->exists())->toBeTrue();
    $this->artisan('acesso:limpar-historico')->assertSuccessful();
    expect(DB::table('acesso_entradas')->whereIn('id', [$velha, $nova])->pluck('id')->all())->toBe([$nova]);
});

function segPergunta($teste, string $consulta, string $so): \Illuminate\Testing\TestResponse
{
    return $teste->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Seguranca/Index', 'X-Inertia-Partial-Data' => $so,
    ])->get('/seguranca'.$consulta);
}

it('UC-SEGU-11 · o que a pessoa pode, com os nomes do formulário, e só da própria empresa', function () {
    segEntrar($this, $this->admin);

    $r = segPergunta($this, '?pessoa='.$this->pessoa->id, 'pode')->assertOk();
    $rotulos = collect($r->json('props.pode.grupos'))->flatMap(fn ($g) => $g['itens']);
    expect($r->json('props.pode.tudo'))->toBeFalse()->and($rotulos)->toHaveCount(1)
        ->and($r->json('props.pode.lojas'))->toBe('0 lojas');
    expect(segPergunta($this, '?pessoa='.$this->admin->id, 'pode')->json('props.pode.tudo'))->toBeTrue();

    $vizinha = segConta(null, 99);
    segPergunta($this, '?pessoa='.$vizinha->id, 'pode')->assertNotFound();
});

it('UC-SEGU-11 · quem pode isto diz por qual função, e a planilha registra que saiu', function () {
    segEntrar($this, $this->admin);

    $quem = collect(segPergunta($this, '?permissao=user.view', 'quem')->assertOk()->json('props.quem'))->keyBy('id');
    expect($quem[$this->admin->id]['por'])->toBe('Administrador')
        ->and($quem[$this->pessoa->id]['por'])->toBe(preg_replace('/#\d+$/', '', $this->balcao->name));
    expect(collect(segPergunta($this, '?permissao=product.delete', 'quem')->json('props.quem'))->pluck('id'))->not->toContain($this->pessoa->id);

    $csv = $this->flushHeaders()->get('/seguranca/permissoes.csv')->assertOk()->streamedContent();
    expect($csv)->toContain($this->pessoa->username)->toContain('Administrador da empresa');
    expect(DB::table('activity_log')->where('business_id', 98)->where('description', 'dados_exportados')->exists())->toBeTrue();

    segEntrar($this, $this->pessoa);
    $this->get('/seguranca/permissoes.csv')->assertForbidden();
});

it('UC-SEGU-12 · a empresa vê as entradas do suporte na conta dela e libera por prazo', function () {
    $linha = fn (int $biz, string $acao, string $motivo) => \App\SupportAccessLog::create(['support_user_id' => $this->admin->id, 'business_id' => $biz,
        'target_user_id' => $this->pessoa->id, 'action' => $acao, 'motivo' => $motivo]);
    $linha(98, 'acessou_como', 'Nota não sai');
    $linha(98, 'negado', 'Tentativa');
    $linha(99, 'acessou_como', 'Da vizinha');
    segEntrar($this, $this->admin);

    $r = segPergunta($this, '', 'suporte')->assertOk();
    expect(collect($r->json('props.suporte.entradas'))->pluck('motivo')->all())->toContain('Nota não sai')->not->toContain('Tentativa')->not->toContain('Da vizinha')
        ->and($r->json('props.suporte.fechado'))->toBeFalse();

    $this->putJson('/seguranca/regras', ['suporte_pede_sim' => true])->assertOk();
    $libera = app(\App\Services\Acesso\LiberacaoDoSuporte::class);
    expect($libera->fechada(98))->toBeTrue();
    $this->postJson('/seguranca/suporte', ['horas' => 5])->assertStatus(422);
    $this->postJson('/seguranca/suporte', ['horas' => 4])->assertOk();
    expect($libera->fechada(98))->toBeFalse();
    $this->travel(5)->hours();
    expect($libera->fechada(98))->toBeTrue();
    $this->travelBack();

    session(['acesso_plataforma_por' => 1, 'acesso_plataforma_desde' => now()->getTimestamp()]);
    $this->postJson('/seguranca/suporte', ['horas' => 72])->assertForbidden();
    $this->putJson('/seguranca/regras', ['suporte_pede_sim' => false])->assertForbidden();
    expect($this->regras->de(98)['suporte_pede_sim'])->toBeTrue();
});

it('UC-VFMOD-09 · pelo endereço com a marca, quem precisa confirmar o acesso confirma e chega ao sistema', function () {
    $casa = 'https://app.vivafibro.com.br';
    $u = $this->pessoa;
    $segredo = $this->fator->preparar($u);
    $this->fator->ligar($u, segCodigo($u, $segredo));

    segEntrar($this, $u);
    $this->get($casa.'/users')->assertRedirect(route('acesso.passo.ver'));
    $this->get($casa.'/acesso/confirmar')->assertOk()->assertInertia(fn ($p) => $p->component('Site/PassoDeAcesso', false)->where('passo', 'codigo'));
    $this->post($casa.'/acesso/confirmar/codigo', ['codigo' => segCodigo($u, $segredo, 1)])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($casa.'/users')->assertOk();
    $this->get($casa.'/perfil')->assertOk();

    // senha vencida: a mesma volta, terminando na troca
    $this->regras->salvar(98, ['senha_validade_dias' => 90]);
    $this->travel(91)->days();
    $this->get($casa.'/users')->assertRedirect(route('acesso.passo.ver'));
    $this->get($casa.'/acesso/confirmar')->assertOk()->assertInertia(fn ($p) => $p->where('passo', 'senha'));

    // e o administrador abre a segurança por lá
    $this->flushSession();
    segEntrar($this, $this->admin);
    $this->regras->salvar(98, ['senha_validade_dias' => 0]);
    $this->get($casa.'/seguranca')->assertOk();
});
