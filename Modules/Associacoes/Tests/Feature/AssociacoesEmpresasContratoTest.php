<?php

declare(strict_types=1);
// @covers-us US-ASSOC-006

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
 * Cada associação é uma empresa (ADR 0464 · US-ASSOC-006) — contrato em
 * Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.casos.md (UC-ASSOCE-00..05).
 *
 * Três empresas: a 98 faz o papel da FEDERAÇÃO, a 99 o de uma ASSOCIAÇÃO que adere, e uma
 * terceira, criada aqui (fictícia, some com a transação), o de uma associação que nunca aderiu.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_associacoes', 'vinculada_em')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->rede = (int) $this->seededTenant()->id;
    $this->assoc = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $fake);

    $this->diretoria = $this->usuarioComPermissoes(
        [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_REDE, AssociacoesAcesso::PERMISSAO_EDITAR],
        $this->seededTenant(),
    );
    $this->adminAssoc = $this->usuarioComPermissoes(
        [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_REDE, AssociacoesAcesso::PERMISSAO_EDITAR],
        $this->seededSupportClientTenant(),
    );
    // Duas fichas na federação: ela é rede.
    $this->ficha = assocEmpFicha($this->rede, 'Associação Empresa A');
    $this->outra = assocEmpFicha($this->rede, 'Associação Empresa B');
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
        'X-Inertia-Partial-Component' => 'Associacoes/Empresas', 'X-Inertia-Partial-Data' => 'fichas,papel',
    ])->get('/associacoes/empresas');
    $r->assertOk();

    return (array) $r->json('props');
}

it('UC-ASSOCE-00 · o item "Empresas das associações" está no menu, na mesma regra da rota', function () {
    $fonte = (string) file_get_contents(base_path('Modules/Associacoes/Http/Controllers/DataController.php'));
    expect($fonte)->toContain("url('/associacoes/empresas')")
        ->and($fonte)->toContain('Empresas das associações');

    assocEmpComo($this, $this->diretoria);
    $this->get('/associacoes/empresas')->assertOk();
});

it('UC-ASSOCE-01 · a rede gera o código; o banco guarda só o hash', function () {
    assocEmpComo($this, $this->diretoria);
    $r = $this->postJson("/associacoes/empresas/{$this->ficha->id}/codigo")->assertCreated();
    $codigo = (string) $r->json('codigo');

    expect($codigo)->toMatch('/^[A-Z0-9]{5}-[A-Z0-9]{5}$/');
    $linha = (array) DB::table('assoc_associacoes')->where('id', $this->ficha->id)->first();
    expect($linha['adesao_codigo_hash'])->toBe(VinculoDaAssociacao::hash($codigo))
        ->and(json_encode($linha))->not->toContain($codigo);

    // Quem não tem `associacoes.rede` não gera código.
    $semRede = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    assocEmpComo($this, $semRede);
    $this->postJson("/associacoes/empresas/{$this->ficha->id}/codigo")->assertForbidden();
});

it('UC-ASSOCE-02 · a associação entra na rede com o código, uma vez só', function () {
    $codigo = app(VinculoDaAssociacao::class)->gerarCodigo($this->ficha);

    assocEmpComo($this, $this->adminAssoc);
    $this->post('/associacoes/empresas/aderir', ['codigo' => strtolower($codigo)])->assertSessionHasNoErrors();

    $ficha = Associacao::withoutGlobalScopes()->findOrFail($this->ficha->id); // SUPERADMIN: confere a ficha da federação.
    expect((int) $ficha->empresa_id)->toBe($this->assoc)
        ->and($ficha->adesao_codigo_hash)->toBeNull();
    // A empresa da associação ganhou a ficha dela, com o mesmo nome.
    expect(Associacao::withoutGlobalScopes()->where('business_id', $this->assoc)->where('nome', $this->ficha->nome)->exists())->toBeTrue(); // SUPERADMIN: confere a outra empresa.

    // O mesmo código não serve de novo, nem código errado.
    $this->post('/associacoes/empresas/aderir', ['codigo' => $codigo])->assertSessionHasErrors('codigo');
    $this->post('/associacoes/empresas/aderir', ['codigo' => 'XXXXX-XXXXX'])->assertSessionHasErrors('codigo');

    // Código vencido é recusado.
    $vencido = app(VinculoDaAssociacao::class)->gerarCodigo($this->outra);
    DB::table('assoc_associacoes')->where('id', $this->outra->id)->update(['adesao_expira_em' => now()->subMinute()]);
    expect(fn () => app(VinculoDaAssociacao::class)->aderir(999999, $vencido))->toThrow(DomainException::class);
});

it('UC-ASSOCE-03 · na empresa da associação, `associacoes.rede` não abre a federação', function () {
    app(VinculoDaAssociacao::class)->vincular($this->ficha, $this->assoc);
    $acesso = app(AssociacoesAcesso::class);

    assocEmpComo($this, $this->adminAssoc);
    expect($acesso->ehEmpresaDeAssociacao($this->assoc))->toBeTrue()
        ->and($acesso->veARede($this->adminAssoc))->toBeFalse()
        ->and($acesso->associacoesVisiveis($this->adminAssoc))->toBeNull();

    $props = assocEmpTela($this);
    expect($props['papel'] ?? null)->toBe('associacao')
        ->and($props['fichas'] ?? [])->toBe([]);
    // Nenhuma ficha da federação aparece na lista de associações da empresa da associação.
    $ids = Associacao::query()->pluck('id')->map('intval')->all();
    expect($ids)->not->toContain((int) $this->ficha->id)->not->toContain((int) $this->outra->id);

    // Controle: na federação a diretoria continua vendo a rede e as duas fichas.
    assocEmpComo($this, $this->diretoria);
    expect(app(AssociacoesAcesso::class)->veARede($this->diretoria))->toBeTrue();
    $fichas = collect(assocEmpTela($this)['fichas'] ?? [])->pluck('id')->all();
    expect($fichas)->toContain((int) $this->ficha->id)->toContain((int) $this->outra->id);
});

it('UC-ASSOCE-04 · só o superadmin vincula direto; a própria empresa da rede é recusada', function () {
    assocEmpComo($this, $this->diretoria);
    $this->post("/associacoes/empresas/{$this->ficha->id}/vinculo", ['business_id' => $this->assoc])->assertForbidden();

    expect(fn () => app(VinculoDaAssociacao::class)->vincular($this->ficha, $this->rede))->toThrow(DomainException::class);
    app(VinculoDaAssociacao::class)->vincular($this->ficha, $this->assoc);
    // Uma empresa adere a uma rede só.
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

    assocEmpComo($this, $this->diretoria);
    $this->delete("/associacoes/empresas/{$this->ficha->id}/vinculo")->assertRedirect();

    expect(DB::table('assoc_associacoes')->where('id', $this->ficha->id)->value('empresa_id'))->toBeNull()
        ->and(DB::table('assoc_associadas')->where('id', $associada->id)->where('business_id', $this->assoc)->exists())->toBeTrue();
});

it('UC-ASSOCE-06 · um vínculo só (empresa_id, único) e um caminho só para criar a empresa', function () {
    // Nenhuma coluna paralela de vínculo; empresa_id é único.
    expect(Schema::hasColumn('assoc_associacoes', 'business_id_membro'))->toBeFalse()
        ->and(Schema::hasIndex('assoc_associacoes', 'assoc_assoc_empresa_unique'))->toBeTrue();

    // Criar a empresa (EmpresaDaAssociacao) termina no mesmo vínculo da adesão.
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

it('UC-ASSOCE-07 · o dossiê da rede não leva dado de associada nem dado clínico (ADR 0464 D4)', function () {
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
