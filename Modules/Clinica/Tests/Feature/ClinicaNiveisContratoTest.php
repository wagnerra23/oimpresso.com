<?php

declare(strict_types=1);
// @covers-us US-CLIN-002
// @covers-us US-CLIN-003
// @covers-us US-CLIN-004

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Clinica\Entities\Atendimento;
use Modules\Clinica\Services\AgendaDaClinica;
use Modules\Clinica\Tests\Support\ClinicaFixtures as F;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * PR C4 · lista fechada C4-09 e C4-10 (ADR 0474 D6/D7). Contratos:
 * Modules/Clinica/Resources/js/Pages/Clinica/Hoje.casos.md (UC-CLIHOJ-01..04),
 * Paciente.casos.md (UC-CLIPAC-*) e Equipe.casos.md (UC-CLINEQ-01..05).
 *
 * A matriz nível × ação é DADO (dataset): cada linha é um nível, uma ação e a resposta esperada do
 * servidor — pela rota, como o navegador chamaria. Os níveis são papéis do Spatie (`clinica.<nivel>#<empresa>`).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + triggers. A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('clinica_atendimentos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do C4 (ADR 0358).');
    }
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->b98 = (int) $this->seededTenant()->id;
    F::ambiente();
    F::conselhoFalso();
    $portal = F::associadoNoPortal($this->b98, (int) DB::table('business')->where('id', $this->b98)->value('owner_id'));
    $this->c = F::clinicaIndicada($this, $portal['token']);
    $this->rt = $this->c['user'];
});

/** Registro pendente de um supervisionado sem supervisor marcado (qualquer supervisor pode aceitar). */
function c4nPendente(int $biz, int $contato): int
{
    $sup = F::membro($biz, 'supervisionado');

    // SUPERADMIN: fixture grava na clínica do teste.
    return (int) Atendimento::withoutGlobalScopes()->create([
        'business_id' => $biz, 'contact_id' => $contato, 'user_id' => $sup->id, 'profissao' => 'medicina',
        'atendido_em' => now()->toDateString(), 'evolucao' => 'Pendente fixture', 'situacao' => Atendimento::PENDENTE,
    ])->id;
}

dataset('c4_matriz', function () {
    $esperado = [
        //                       ver_pacientes  abrir_ficha  escrever  aceitar  equipe  agenda
        'responsavel_tecnico' => [200,          200,         201,      200,     200,    200],
        'profissional' => [200,          200,         201,      200,     403,    200],
        'supervisionado' => [200,          200,         201,      403,     403,    403],
        'recepcao' => [200,          403,         403,      403,     403,    200],
        'leitura' => [200,          200,         403,      403,     403,    403],
    ];
    $acoes = ['ver_pacientes', 'abrir_ficha', 'escrever', 'aceitar', 'equipe', 'agenda'];
    foreach ($esperado as $nivel => $linha) {
        foreach ($acoes as $i => $acao) {
            yield "{$nivel} × {$acao} → {$linha[$i]}" => [$nivel, $acao, $linha[$i]];
        }
    }
});

it('C4-09 · UC-CLINEQ-01 · UC-CLINEQ-02 · cada nível da clínica faz só o que deve (matriz nível × ação)', function (string $nivel, string $acao, int $status) {
    $biz = $this->c['biz'];
    $pessoa = $nivel === 'responsavel_tecnico' ? $this->rt : F::membro($biz, $nivel);
    $pendente = c4nPendente($biz, $this->c['contato']);
    F::como($this, $pessoa, $biz);

    $r = match ($acao) {
        'ver_pacientes' => $this->get('/clinica'),
        'abrir_ficha' => $this->get("/clinica/pacientes/{$this->c['contato']}"),
        'escrever' => $this->postJson("/clinica/pacientes/{$this->c['contato']}/atendimentos", ['evolucao' => 'Fixture da matriz']),
        'aceitar' => $this->postJson("/clinica/atendimentos/{$pendente}/aceitar"),
        'equipe' => $this->get('/clinica/equipe'),
        'agenda' => $this->get('/clinica/agenda'),
    };
    $r->assertStatus($status);
})->with('c4_matriz');

it('C4-09 · UC-CLIHOJ-02 · a recepção nunca abre dado clínico, nem pela tela nem por URL', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    $this->postJson("/clinica/pacientes/{$this->c['contato']}/atendimentos", ['evolucao' => 'EVOLUCAO CLINICA FIXTURE'])->assertCreated();

    $recepcao = F::membro($biz, 'recepcao');
    F::como($this, $recepcao, $biz);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $hoje = $this->get('/clinica', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $hoje->assertOk();
    expect($hoje->json('props.pode.clinico'))->toBeFalse()
        ->and($hoje->json('props.pacientes.0'))->toHaveKeys(['id', 'nome'])
        ->and($hoje->getContent())->not->toContain('EVOLUCAO CLINICA FIXTURE');
    foreach (["/clinica/pacientes/{$this->c['contato']}"] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->postJson("/clinica/pacientes/{$this->c['contato']}/atendimentos", ['evolucao' => 'x'])->assertForbidden();
    expect($recepcao->can('clinica.clinico.ver'))->toBeFalse()->and($recepcao->can('clinica.compartilhado.ver'))->toBeFalse();
});

it('C4-09 · UC-CLIPAC-04 · nota privada (psicologia) só o autor lê, nem o Responsável técnico; e fica cifrada no banco', function () {
    $biz = $this->c['biz'];
    $psi = F::membro($biz, 'profissional', 'psicologia');
    F::como($this, $psi, $biz);
    $this->postJson("/clinica/pacientes/{$this->c['contato']}/atendimentos", ['evolucao' => 'Sessão fixture', 'nota_privada' => 'NOTA PRIVADA FIXTURE'])->assertCreated();

    $props = fn () => $this->get("/clinica/pacientes/{$this->c['contato']}", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->json('props.atendimentos');
    expect(collect($props())->firstWhere('minha', true)['nota_privada'])->toBe('NOTA PRIVADA FIXTURE');
    F::como($this, $this->rt, $biz);
    expect(collect($props())->pluck('nota_privada')->filter()->all())->toBe([])
        ->and(json_encode($props()))->not->toContain('NOTA PRIVADA FIXTURE');
    $cru = (array) DB::table('clinica_atendimentos')->where('business_id', $biz)->where('user_id', $psi->id)->first();
    expect($cru['nota_privada'])->not->toContain('NOTA PRIVADA')->and($cru['evolucao'])->not->toContain('Sessão fixture');
});

it('C4-10 · UC-CLIPAC-05 · UC-CLIHOJ-03 · o registro do supervisionado fica pendente até o aceite do supervisor', function () {
    $biz = $this->c['biz'];
    $sup = F::membro($biz, 'supervisionado', 'medicina', (int) $this->rt->id);
    $outro = F::membro($biz, 'profissional');
    F::como($this, $sup, $biz);
    $id = (int) $this->postJson("/clinica/pacientes/{$this->c['contato']}/atendimentos", ['evolucao' => 'Registro do estagiário fixture'])
        ->assertCreated()->assertJsonPath('situacao', 'pendente')->json('id');
    // Pendente: não vale e não vai para o plano do paciente.
    expect(DB::table('np_contribuicoes')->where('compartilhamento_id', $this->c['compartilhamento'])->count())->toBe(0);
    // Ninguém aceita o próprio registro; quem não é o supervisor dele também não.
    $this->postJson("/clinica/atendimentos/{$id}/aceitar")->assertForbidden();
    F::como($this, $outro, $biz);
    $this->postJson("/clinica/atendimentos/{$id}/aceitar")->assertForbidden();
    expect(DB::table('clinica_atendimentos')->where('id', $id)->value('situacao'))->toBe('pendente');

    // O supervisor aceita: vale, com quem e quando, e só então vai para o plano.
    F::como($this, $this->rt, $biz);
    $this->postJson("/clinica/atendimentos/{$id}/aceitar")->assertOk()->assertJsonPath('situacao', 'valido');
    $linha = (array) DB::table('clinica_atendimentos')->where('id', $id)->first();
    expect((int) $linha['aceito_por'])->toBe((int) $this->rt->id)->and($linha['aceito_em'])->not->toBeNull()
        ->and(DB::table('np_contribuicoes')->where('compartilhamento_id', $this->c['compartilhamento'])->count())->toBe(1);
    $this->postJson("/clinica/atendimentos/{$id}/aceitar")->assertStatus(422);
});

it('UC-CLINEQ-03 · com a regra ligada pela plataforma, a equipe da clínica conta no limite de usuários do plano', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    $modulos = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $modulos->shouldReceive('isSubscribed')->andReturn(true);
    $modulos->shouldReceive('isQuotaAvailable')->with('users', $biz)->andReturn(false);
    app()->instance(\App\Utils\ModuleUtil::class, $modulos);
    $nova = fn () => ['nome' => 'Fixture Nova', 'email' => uniqid().'@exemplo.test', 'usuario' => 'fx'.uniqid(), 'senha' => 'Outra-fixture-456', 'nivel' => 'recepcao'];

    expect($this->postJson('/clinica/equipe', $nova())->status())->toBeIn([200, 201]); // nasce desligada
    app(\App\Services\Acesso\RegrasDaEmpresa::class)->salvar($biz, ['cota_na_equipe' => true]);
    $this->postJson('/clinica/equipe', $nova())->assertStatus(422)->assertJsonPath('errors.nome.0', 'O plano da clínica não permite mais usuários.');

    // Quem já tem login já conta no plano: entra na equipe mesmo com o limite cheio.
    $u = User::factory()->create(['business_id' => $biz]);
    $this->postJson('/clinica/equipe', ['user_id' => $u->id, 'nivel' => 'leitura', 'profissao' => 'medicina'])->assertCreated();
});

/** Props da tela da equipe, pela rota, como o navegador pediria. */
function c4nEquipe(Tests\TestCase $t): array
{
    return $t->get('/clinica/equipe', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props');
}

it('UC-CLINEQ-05 · quem já tem login na empresa entra na equipe com o mesmo usuário, senha e papéis', function () {
    $biz = $this->c['biz'];
    $u = User::factory()->create(['business_id' => $biz, 'first_name' => 'Nina', 'last_name' => 'Fixture']);
    $papel = Role::query()->create(['name' => 'Vendas#'.$biz, 'guard_name' => 'web', 'business_id' => $biz, 'is_default' => 0]);
    $u->assignRole($papel);
    $antes = (array) DB::table('users')->where('id', $u->id)->first(['username', 'email', 'password', 'first_name', 'business_id']);
    $logins = DB::table('users')->count();
    F::como($this, $this->rt, $biz);
    expect(c4nEquipe($this)['pessoas'])->toContain(['chave' => (string) $u->id, 'rotulo' => 'Nina Fixture'])
        ->and(collect(c4nEquipe($this)['pessoas'])->pluck('chave')->all())->not->toContain((string) $this->rt->id);

    // O registro no conselho grava de verdade aqui, para conferir o estado (a fixture usa um dublê).
    app()->bind(\Modules\Clinica\Contracts\RegistroProfissional::class, \Modules\Clinica\Services\RegistroPeloConselho::class);
    // Nome, usuário e senha que venham junto não são lidos.
    // UC-CLINEQ-06 · Número sem o estado não some em silêncio: a tela pede o estado do conselho.
    $this->postJson('/clinica/equipe', ['user_id' => $u->id, 'nivel' => 'profissional', 'profissao' => 'medicina', 'numero' => '0001234'])
        ->assertStatus(422)->assertJsonValidationErrors('uf_conselho');
    $r = $this->postJson('/clinica/equipe', ['user_id' => $u->id, 'nivel' => 'profissional', 'profissao' => 'medicina', 'numero' => '0001234', 'uf_conselho' => 'RS', 'nome' => 'Outro Nome', 'usuario' => 'outro.login', 'senha' => 'x'])->assertCreated();
    expect($r->json('id'))->toBe((int) $u->id)->and(collect($r->json('pessoas'))->pluck('chave')->all())->not->toContain((string) $u->id)
        ->and(collect($r->json('membros'))->firstWhere('id', $u->id))->toMatchArray(['nome' => 'Nina Fixture', 'nivel' => 'profissional', 'profissao' => 'medicina'])
        ->and((array) DB::table('users')->where('id', $u->id)->first(['username', 'email', 'password', 'first_name', 'business_id']))->toBe($antes)
        ->and(DB::table('users')->count())->toBe($logins)
        ->and(User::query()->findOrFail($u->id)->hasRole('Vendas#'.$biz))->toBeTrue()
        ->and(collect(app(AgendaDaClinica::class)->profissionais($biz))->pluck('id')->all())->toContain((int) $u->id);

    expect(DB::table('lc_registros_conselho')->where('business_id', $biz)->where('user_id', $u->id)->value('uf'))->toBe('RS');

    // De novo: recusa, e continua uma vez só, no mesmo nível.
    $this->postJson('/clinica/equipe', ['user_id' => $u->id, 'nivel' => 'leitura', 'profissao' => 'medicina'])->assertStatus(422)->assertJsonPath('errors.user_id.0', 'Esta pessoa já está na equipe.');
    expect(DB::table('clinica_membros')->where('business_id', $biz)->where('user_id', $u->id)->count())->toBe(1)
        ->and(User::query()->findOrFail($u->id)->hasRole('clinica.profissional#'.$biz))->toBeTrue();
});

it('UC-CLINEQ-05 · não entra na equipe quem é de outra empresa, está inativo, sem login ou não é usuário do sistema', function (array $o) {
    $biz = $this->c['biz'];
    $fora = ($o['fora'] ?? false) === true;
    unset($o['fora']);
    $u = User::factory()->create($o + ['business_id' => $fora ? $this->b98 : $biz]);
    F::como($this, $this->rt, $biz);
    expect(collect(c4nEquipe($this)['pessoas'])->pluck('chave')->all())->not->toContain((string) $u->id);
    $this->postJson('/clinica/equipe', ['user_id' => $u->id, 'nivel' => 'profissional', 'profissao' => 'medicina'])->assertStatus(422);
    expect(DB::table('clinica_membros')->where('user_id', $u->id)->count())->toBe(0)
        ->and(DB::table('model_has_roles')->where('model_id', $u->id)->where('model_type', User::class)->count())->toBe(0);
})->with([
    'outra empresa' => [['fora' => true]],
    'inativo' => [['status' => 'inactive']],
    'sem login' => [['allow_login' => 0]],
    'cliente com acesso ao portal' => [['user_type' => 'user_customer']],
]);

it('UC-CLINEQ-05 · só o responsável põe pessoas; ele não troca o próprio nível por aqui e ninguém supervisiona a si mesmo', function () {
    $biz = $this->c['biz'];
    $u = User::factory()->create(['business_id' => $biz]);
    F::como($this, F::membro($biz, 'profissional'), $biz);
    $this->postJson('/clinica/equipe', ['user_id' => $u->id, 'nivel' => 'leitura', 'profissao' => 'medicina'])->assertForbidden();

    // Responsável que tem o papel mas ainda não está na lista da equipe.
    DB::table('clinica_membros')->where('business_id', $biz)->where('user_id', $this->rt->id)->delete();
    F::como($this, $this->rt, $biz);
    $this->postJson('/clinica/equipe', ['user_id' => $this->rt->id, 'nivel' => 'leitura', 'profissao' => 'medicina'])->assertStatus(422)->assertJsonValidationErrors('nivel');
    expect(User::query()->findOrFail($this->rt->id)->hasRole('clinica.responsavel_tecnico#'.$biz))->toBeTrue();
    $this->postJson('/clinica/equipe', ['user_id' => $this->rt->id, 'nivel' => 'responsavel_tecnico', 'profissao' => 'medicina'])->assertCreated();

    $this->postJson('/clinica/equipe', ['user_id' => $u->id, 'nivel' => 'supervisionado', 'profissao' => 'medicina', 'supervisor_user_id' => $u->id])->assertStatus(422)->assertJsonValidationErrors('supervisor_user_id');
    $this->postJson('/clinica/equipe', ['user_id' => $u->id, 'nivel' => 'recepcao'])->assertCreated();
    expect(DB::table('clinica_membros')->where('business_id', $biz)->where('user_id', $u->id)->value('profissao'))->toBeNull();
});

it('UC-CLINEQ-05 · a primeira pessoa entra na equipe também na clínica que recebeu o módulo pelo pacote', function () {
    // Sem o cadastro pelo site: nenhum papel da clínica nem gente na equipe. Quem administra a empresa abre a tela.
    $biz = $this->c['biz'];
    DB::table('clinica_membros')->where('business_id', $biz)->delete();
    Role::query()->where('name', 'like', 'clinica.%#'.$biz)->get()->each->delete();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $rt = User::query()->findOrFail($this->rt->id);
    expect($rt->hasRole('Admin#'.$biz))->toBeTrue()->and($rt->can('clinica.equipe'))->toBeTrue();

    F::como($this, $rt, $biz);
    $r = $this->postJson('/clinica/equipe', ['user_id' => $rt->id, 'nivel' => 'responsavel_tecnico', 'profissao' => 'fisio'])->assertCreated();
    expect(collect($r->json('membros'))->firstWhere('id', $rt->id))->toMatchArray(['nivel' => 'responsavel_tecnico', 'profissao' => 'fisio'])
        ->and(Role::query()->where('name', 'like', 'clinica.%#'.$biz)->where('business_id', $biz)->count())->toBe(count(\Modules\Clinica\Services\NiveisDaClinica::niveis()))
        ->and(User::query()->findOrFail($rt->id)->hasRole('Admin#'.$biz))->toBeTrue();
});

it('UC-CLINEQ-04 · da Equipe, só quem administra a empresa vê o caminho para a Segurança, e ele abre', function () {
    $biz = $this->c['biz'];
    // Cuida da equipe, mas não administra a empresa.
    F::como($this, F::membro($biz, 'responsavel_tecnico'), $biz);
    expect(c4nEquipe($this)['seguranca'])->toBeNull();
    $this->get('/seguranca')->assertForbidden();

    F::como($this, $this->rt, $biz);
    expect(c4nEquipe($this)['seguranca'])->toBe('/seguranca');
    $this->get('/seguranca')->assertOk();
});
