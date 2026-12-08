<?php

declare(strict_types=1);
// @covers-us US-ASSOC-006
// @covers-us US-ASSOC-026
// @covers-us US-ASSOC-016

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\VinculoDaAssociacao;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Cada associação é uma empresa (ADR 0464 · US-ASSOC-006), sem papel de rede (ADR 0469 ·
 * US-ASSOC-026) — contrato em Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.casos.md
 * (UC-ASSOCE-00..07).
 *
 * Duas empresas: a 98 faz o papel da PLATAFORMA (guarda as fichas), a 99 o de uma ASSOCIAÇÃO.
 * Só o superadmin abre a tela e vincula; a adesão por código saiu.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_associacoes', 'vinculada_em')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->plataforma = (int) $this->seededTenant()->id;
    $this->assoc = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $fake);

    // Superadmin = quem está em administrator_usernames (Gate::before), cadastrado na plataforma.
    $this->superadmin = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    config(['constants.administrator_usernames' => $this->superadmin->username]);
    // Quem tinha o papel de "diretoria da rede": editar na empresa da plataforma, sem ser superadmin.
    $this->editor = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    // Admin da empresa da associação (Admin#99: o Gate::before libera tudo, menos `superadmin`).
    $this->adminAssoc = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededSupportClientTenant());
    $this->adminAssoc->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#'.$this->assoc, 'business_id' => $this->assoc, 'guard_name' => 'web']));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    // Duas fichas na plataforma.
    $this->ficha = assocEmpFicha($this->plataforma, 'Associação Empresa A');
    $this->outra = assocEmpFicha($this->plataforma, 'Associação Empresa B');
});

function assocEmpFicha(int $biz, string $nome): Associacao
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    return Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => $nome.' '.uniqid(), 'cidade' => 'Cidade Fixture']);
}

function assocEmpComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user' => ['business_id' => (int) $user->business_id, 'id' => $user->id]]);
}

/** Props deferidas da tela (partial reload, como o browser pede). */
function assocEmpTela($t): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Associacoes/Empresas', 'X-Inertia-Partial-Data' => 'fichas',
    ])->get('/associacoes/empresas');
    $r->assertOk();

    return (array) $r->json('props');
}

it('UC-ASSOCE-00 · "Empresas das associações" e "Painel da plataforma" só no menu da plataforma; a rota segue a mesma regra', function () {
    $fonte = (string) file_get_contents(base_path('Modules/Associacoes/Http/Controllers/DataController.php'));
    // ADR 0470 D6: "Associação" é UM link + `ghosts`; as abas da plataforma moram na lista `$abas`.
    expect($fonte)->toContain("'href' => '/associacoes/empresas'")
        ->and($fonte)->toContain("url(\$plataforma ? '/associacoes/plataforma' : '/associacoes')")
        ->and($fonte)->toContain('Painel da plataforma')
        ->and($fonte)->toContain('if ($plataforma) {');

    assocEmpComo($this, $this->superadmin);
    $this->get('/associacoes/empresas')->assertOk();
    $this->get('/associacoes/plataforma')->assertOk();

    // Quem não é superadmin, mesmo podendo editar na empresa da plataforma: 403.
    assocEmpComo($this, $this->editor);
    $this->get('/associacoes/empresas')->assertForbidden();
    $this->get('/associacoes/plataforma')->assertForbidden();
});

it('UC-ASSOCE-01 · a adesão por código saiu: não há rota nem serviço para entrar numa "rede"', function () {
    assocEmpComo($this, $this->adminAssoc);
    $this->post('/associacoes/empresas/aderir', ['codigo' => 'XXXXX-XXXXX'])->assertNotFound();
    assocEmpComo($this, $this->superadmin);
    $this->postJson("/associacoes/empresas/{$this->ficha->id}/codigo")->assertNotFound();

    expect(method_exists(VinculoDaAssociacao::class, 'aderir'))->toBeFalse()
        ->and(method_exists(VinculoDaAssociacao::class, 'gerarCodigo'))->toBeFalse()
        ->and(\Illuminate\Support\Facades\Route::has('associacoes.empresas.aderir'))->toBeFalse()
        ->and(\Illuminate\Support\Facades\Route::has('associacoes.empresas.codigo'))->toBeFalse();
});

it('UC-ASSOCE-02 · o Admin da associação não abre a tela nem mexe em vínculo', function () {
    assocEmpComo($this, $this->adminAssoc);
    $this->get('/associacoes/empresas')->assertForbidden();
    $this->post("/associacoes/empresas/{$this->ficha->id}/vinculo", ['business_id' => $this->assoc])->assertForbidden();
    $this->delete("/associacoes/empresas/{$this->ficha->id}/vinculo")->assertForbidden();
    expect(DB::table('assoc_associacoes')->where('id', $this->ficha->id)->value('empresa_id'))->toBeNull();
});

it('UC-ASSOCE-03 · na empresa da associação, nada da plataforma nem de outra associação aparece', function () {
    app(VinculoDaAssociacao::class)->vincular($this->ficha, $this->assoc);
    $acesso = app(AssociacoesAcesso::class);

    assocEmpComo($this, $this->adminAssoc);
    expect($acesso->ehEmpresaDeAssociacao($this->assoc))->toBeTrue()
        ->and($acesso->vePlataforma($this->adminAssoc))->toBeFalse()
        ->and($acesso->associacoesVisiveis($this->adminAssoc))->toBeNull();
    // Nenhuma ficha da plataforma aparece na lista de associações da empresa da associação.
    $ids = Associacao::query()->pluck('id')->map('intval')->all();
    expect($ids)->not->toContain((int) $this->ficha->id)->not->toContain((int) $this->outra->id);

    // Controle: na plataforma o superadmin vê as duas fichas.
    assocEmpComo($this, $this->superadmin);
    expect(app(AssociacoesAcesso::class)->vePlataforma($this->superadmin))->toBeTrue();
    $fichas = collect(assocEmpTela($this)['fichas'] ?? [])->pluck('id')->all();
    expect($fichas)->toContain((int) $this->ficha->id)->toContain((int) $this->outra->id);
});

it('UC-ASSOCE-04 · só o superadmin vincula direto; a própria empresa da plataforma é recusada', function () {
    assocEmpComo($this, $this->editor);
    $this->post("/associacoes/empresas/{$this->ficha->id}/vinculo", ['business_id' => $this->assoc])->assertForbidden();

    assocEmpComo($this, $this->superadmin);
    $this->post("/associacoes/empresas/{$this->ficha->id}/vinculo", ['business_id' => $this->plataforma])->assertSessionHasErrors('business_id');
    $this->post("/associacoes/empresas/{$this->ficha->id}/vinculo", ['business_id' => $this->assoc])->assertSessionHasNoErrors();
    expect((int) DB::table('assoc_associacoes')->where('id', $this->ficha->id)->value('empresa_id'))->toBe($this->assoc);
    // Uma empresa é de uma associação só.
    expect(fn () => app(VinculoDaAssociacao::class)->vincular($this->outra, $this->assoc))->toThrow(DomainException::class);
});

it('UC-ASSOCE-05 · desfazer o vínculo não apaga associada', function () {
    app(VinculoDaAssociacao::class)->vincular($this->ficha, $this->assoc);
    $propria = Associacao::withoutGlobalScopes()->where('business_id', $this->assoc)->firstOrFail(); // SUPERADMIN: fixture.
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->assoc, 'type' => 'customer', 'name' => 'Associada Empresa '.uniqid(),
        'mobile' => '4890'.random_int(1000000, 9999999), 'contact_status' => 'active', 'created_by' => $this->adminAssoc->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: fixture na empresa da associação.
    $associada = Associada::withoutGlobalScopes()->create([
        'business_id' => $this->assoc, 'associacao_id' => $propria->id, 'contact_id' => $contato,
        'entrou_em' => now()->toDateString(), 'situacao' => 'ativa',
    ]);

    assocEmpComo($this, $this->superadmin);
    $this->delete("/associacoes/empresas/{$this->ficha->id}/vinculo")->assertRedirect();

    expect(DB::table('assoc_associacoes')->where('id', $this->ficha->id)->value('empresa_id'))->toBeNull()
        ->and(DB::table('assoc_associadas')->where('id', $associada->id)->where('business_id', $this->assoc)->exists())->toBeTrue();
});

it('UC-ASSOCE-06 · um vínculo só (empresa_id, único) e um caminho só para criar a empresa', function () {
    // Nenhuma coluna paralela de vínculo; empresa_id é único.
    expect(Schema::hasColumn('assoc_associacoes', 'business_id_membro'))->toBeFalse()
        ->and(Schema::hasIndex('assoc_associacoes', 'assoc_assoc_empresa_unique'))->toBeTrue();

    // Criar a empresa (EmpresaDaAssociacao) termina no mesmo vínculo do superadmin.
    $criar = (string) file_get_contents(base_path('Modules/Associacoes/Services/EmpresaDaAssociacao.php'));
    expect($criar)->toContain('$this->vinculo->vincular(')
        ->and($criar)->not->toContain("'empresa_id' =>");
    $dossie = (string) file_get_contents(base_path('Modules/Associacoes/Http/Controllers/DossieController.php'));
    expect($dossie)->toContain('$this->empresas->criar(')->and($dossie)->not->toContain('createNewBusiness');
    $demo = (string) file_get_contents(base_path('Modules/Associacoes/Console/DemoRedeCommand.php'));
    expect($demo)->toContain('$empresas->criar(');

    // Gravar empresa_id só no VinculoDaAssociacao.
    foreach (glob(base_path('Modules/Associacoes/{Services,Http/Controllers,Console}/*.php'), GLOB_BRACE) ?: [] as $arq) {
        if (str_ends_with($arq, 'VinculoDaAssociacao.php')) {
            continue;
        }
        expect((string) file_get_contents($arq))->not->toMatch("/(update|forceFill|insert|create|make)\(\[[^\]]*'empresa_id'\s*=>/s");
    }

    // O vínculo grava a data e a ficha própria.
    app(VinculoDaAssociacao::class)->vincular($this->ficha, $this->assoc);
    $linha = DB::table('assoc_associacoes')->where('id', $this->ficha->id)->first(['empresa_id', 'vinculada_em']);
    expect((int) $linha->empresa_id)->toBe($this->assoc)->and($linha->vinculada_em)->not->toBeNull();
    // Ficha já vinculada não vincula de novo.
    expect(fn () => app(VinculoDaAssociacao::class)->vincular($this->ficha->refresh(), $this->assoc))->toThrow(DomainException::class);
});

it('UC-ASSOCE-07 · o dossiê da plataforma não leva dado de associada nem dado clínico (ADR 0464 D4)', function () {
    foreach (['Http/Controllers/DossieController.php', 'Http/Controllers/RedePrivadaController.php', 'Services/ProntidaoDaRede.php', 'Services/BibliotecaDeLeis.php'] as $rel) {
        $fonte = (string) file_get_contents(base_path('Modules/Associacoes/'.$rel));
        expect($fonte)->not->toContain('assoc_associadas')
            ->and($fonte)->not->toContain("table('contacts')")
            ->and($fonte)->not->toMatch('/\b(lc_|fisio_|saude_)[a-z_]+/');
    }
});

it('US-ASSOC-006 · a demonstração (associacoes:demo-rede) está registrada e nunca roda em produção', function () {
    // Registrado no Artisan vivo, não só no disco.
    expect(array_keys(\Illuminate\Support\Facades\Artisan::all()))->toContain('associacoes:demo-rede');

    $antes = DB::table('business')->count();
    app()->detectEnvironment(fn () => 'production');
    try {
        $this->artisan('associacoes:demo-rede', ['--aplicar' => true])->assertFailed();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
    expect(DB::table('business')->count())->toBe($antes);

    // Fora de produção, sem --aplicar é só simulação: nada gravado.
    $this->artisan('associacoes:demo-rede')->assertSuccessful();
    expect(DB::table('business')->count())->toBe($antes);
});

it('UC-ASSOCE-08 · a plataforma vê, por associação, se o termo de operador foi aceito (só data e versão)', function () {
    if (! Schema::hasTable('assoc_contrato_operador_aceites')) {
        $this->markTestSkipped('Exige a migration da onda D.');
    }
    app(VinculoDaAssociacao::class)->vincular($this->ficha, $this->assoc);
    assocEmpComo($this, $this->superadmin);
    $linha = collect(assocEmpTela($this)['fichas'])->firstWhere('id', (int) $this->ficha->id);
    expect($linha['contrato_operador']['aceito'])->toBeFalse();

    // A associação aceita na empresa dela; a plataforma só lê a situação.
    assocEmpComo($this, $this->adminAssoc);
    $this->post('/associacoes/contrato-operador/aceite', ['versao' => \Modules\Associacoes\Services\ContratoDeOperador::VERSAO])->assertSessionHasNoErrors();

    assocEmpComo($this, $this->superadmin);
    $linha = collect(assocEmpTela($this)['fichas'])->firstWhere('id', (int) $this->ficha->id);
    expect($linha['contrato_operador']['aceito'])->toBeTrue()
        ->and($linha['contrato_operador']['aceito_em'])->toBe(now()->toDateString())
        ->and(array_keys($linha['contrato_operador']))->toBe(['aceito', 'aceito_em', 'versao_aceita']);
    // A plataforma não aceita em nome da associação.
    $this->post('/associacoes/contrato-operador/aceite', ['versao' => \Modules\Associacoes\Services\ContratoDeOperador::VERSAO])->assertForbidden();
});
