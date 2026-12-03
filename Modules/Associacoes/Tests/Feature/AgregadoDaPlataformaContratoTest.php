<?php

declare(strict_types=1);
// @covers-us US-ASSOC-004
// @covers-us US-ASSOC-006
// @covers-us US-ASSOC-026

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AgregadoDaPlataforma;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\VinculoDaAssociacao;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Só a PLATAFORMA vê o agregado das associações (ADR 0469, emenda à ADR 0464 D4) — UC-PAINEL-06..09
 * em resources/js/Pages/Associacoes/Painel.casos.md.
 *
 * A 98 é a empresa da plataforma (guarda as fichas); a 99 é a empresa de uma associação. O
 * `AgregadoDaPlataforma` é o único leitor entre empresas: números, plano e módulos ligados, sem
 * nome de pessoa e sem tabela clínica. Usuário de associação, mesmo o Admin dela, não vê o painel
 * da plataforma nem outra associação.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_associacoes', 'vinculada_em')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->plataforma = (int) $this->seededTenant()->id;
    $this->assoc = (int) $this->seededSupportClientTenant()->id;
    $assoc = $this->assoc;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(
        fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE || ((int) $biz === $assoc && $perm === 'linhacuidado_module')
    );
    app()->instance(ModuleUtil::class, $fake);

    // Superadmin = quem está em administrator_usernames (Gate::before), cadastrado na plataforma.
    $this->superadmin = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    config(['constants.administrator_usernames' => $this->superadmin->username]);
    // Admin da associação: papel Admin#99 (o Gate::before libera tudo, menos `superadmin`).
    $this->adminAssoc = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededSupportClientTenant());
    $this->adminAssoc->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#'.$assoc, 'business_id' => $assoc, 'guard_name' => 'web']));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    // SUPERADMIN: fixtures das fichas na plataforma (duas: a 98 é a empresa da plataforma).
    $this->ficha = Associacao::withoutGlobalScopes()->create(['business_id' => $this->plataforma, 'nome' => 'Associação Agregado '.uniqid(), 'cidade' => 'Cidade Agregado']);
    $this->outra = Associacao::withoutGlobalScopes()->create(['business_id' => $this->plataforma, 'nome' => 'Associação Outra '.uniqid(), 'cidade' => 'Cidade Outra']);
    DB::table('assoc_associacoes')->where('id', $this->ficha->id)->update(['plano' => 'premium']);
    app(VinculoDaAssociacao::class)->vincular($this->ficha, $this->assoc);
    $this->propria = Associacao::withoutGlobalScopes()->where('business_id', $this->assoc)->firstOrFail(); // SUPERADMIN: ficha própria criada no vínculo.
});

function plataformaAssociada(int $biz, int $associacaoId, int $userId, string $nome, string $celular): Associada
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => $celular,
        'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: fixture na empresa da associação.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'contact_id' => $contato,
        'entrou_em' => now()->toDateString(), 'situacao' => 'ativa',
    ]);
}

function plataformaPlano(int $biz, string $situacao = 'ativo'): void
{
    $linha = (int) (DB::table('lc_linhas')->where('business_id', $biz)->value('id') ?? DB::table('lc_linhas')->insertGetId([
        'business_id' => $biz, 'codigo' => 'fibro-'.uniqid(), 'nome' => 'Fibromialgia', 'created_at' => now(), 'updated_at' => now(),
    ]));
    DB::table('lc_planos')->insert([
        'business_id' => $biz, 'fhir_id' => (string) \Illuminate\Support\Str::uuid(), 'linha_id' => $linha,
        'paciente_id' => random_int(100000, 999999), 'titulo' => 'Plano fictício', 'situacao' => $situacao,
        'inicio' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Props deferidas do painel (partial reload, como o browser pede). */
function plataformaProps($t, $user, string $url): array
{
    $biz = (int) $user->business_id;
    $sessao = ['user.business_id' => $biz, 'user' => ['business_id' => $biz, 'id' => $user->id], 'business.date_format' => 'd/m/Y'];
    $t->flushHeaders();
    $page = $t->actingAs($user)->withSession($sessao)->get($url)->viewData('page');

    return (array) $t->actingAs($user)->withSession($sessao)->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) data_get($page, 'version'),
        'X-Inertia-Partial-Component' => 'Associacoes/Painel',
        'X-Inertia-Partial-Data' => 'kpis,associadasPorAssociacao,pendencias',
    ])->get($url)->json('props');
}

it('UC-PAINEL-06 · o superadmin vê o agregado por associação, sem nome de pessoa', function () {
    if (! Schema::hasTable('lc_planos')) {
        $this->markTestSkipped('Exige as migrations do Modules/LinhaCuidado.');
    }
    plataformaAssociada($this->assoc, (int) $this->propria->id, $this->adminAssoc->id, 'Associada Agregado Um', '48911112222');
    plataformaAssociada($this->assoc, (int) $this->propria->id, $this->adminAssoc->id, 'Associada Agregado Dois', '48933334444');
    plataformaPlano($this->assoc);
    plataformaPlano($this->assoc);
    plataformaPlano($this->assoc, 'concluido');

    // Pelo serviço.
    $linhas = collect(app(AgregadoDaPlataforma::class)->porAssociacao($this->plataforma, null))->keyBy('id');
    $l = $linhas[$this->ficha->id];
    expect($l['vinculada'])->toBeTrue()
        ->and($l['plano'])->toBe('premium')
        ->and($l['ativas'])->toBeGreaterThanOrEqual(2)
        ->and($l['planosAtivos'])->toBeGreaterThanOrEqual(2)
        ->and($l['modulos'])->toBe(['Linha de cuidado'])
        ->and(array_keys($l))->toBe(['id', 'nome', 'cidade', 'plano', 'vinculada', 'ativas', 'planosAtivos', 'modulos']);

    // Pela tela: /associacoes leva o superadmin ao painel da plataforma.
    $this->actingAs($this->superadmin)->withSession(['user.business_id' => $this->plataforma, 'user' => ['business_id' => $this->plataforma, 'id' => $this->superadmin->id]])
        ->get('/associacoes')->assertRedirect(route('associacoes.plataforma'));
    $props = plataformaProps($this, $this->superadmin, '/associacoes/plataforma');
    $daTela = collect($props['associadasPorAssociacao'] ?? [])->keyBy('id');
    expect($daTela->has($this->ficha->id))->toBeTrue()
        ->and($daTela[$this->ficha->id]['ativas'])->toBeGreaterThanOrEqual(2)
        ->and($daTela[$this->ficha->id])->toHaveKey('pendencias')
        ->and($props['kpis']['premium'] ?? null)->toBeGreaterThanOrEqual(1)
        ->and($props)->not->toHaveKey('associadasVisiveis');

    // Nenhum nome nem celular de associada, nem no serviço nem na tela.
    $json = json_encode([$linhas->all(), $props]);
    expect($json)->not->toContain('Associada Agregado')->not->toContain('48911112222')->not->toContain('Plano fictício');
});

it('UC-PAINEL-07 · usuário de associação, mesmo o Admin dela, não vê o painel da plataforma nem outra associação', function () {
    $acesso = app(AssociacoesAcesso::class);
    $sessao = ['user.business_id' => $this->assoc, 'user' => ['business_id' => $this->assoc, 'id' => $this->adminAssoc->id]];

    expect($this->adminAssoc->can('superadmin'))->toBeFalse();
    $this->actingAs($this->adminAssoc)->withSession($sessao)->get('/associacoes/plataforma')->assertForbidden();
    $this->actingAs($this->adminAssoc)->withSession($sessao)->get('/associacoes/empresas')->assertForbidden();

    // O painel dele é o da associação, com as fichas da empresa DELA só.
    $props = plataformaProps($this, $this->adminAssoc, '/associacoes');
    $ids = collect($props['associadasPorAssociacao'] ?? [])->pluck('id')->map('intval')->all();
    expect($ids)->toContain((int) $this->propria->id)
        ->not->toContain((int) $this->ficha->id)
        ->not->toContain((int) $this->outra->id);

    // A regra: na empresa da associação ele vê a empresa inteira (a própria associação), e só.
    session(['user.business_id' => $this->assoc]);
    $this->actingAs($this->adminAssoc);
    expect($acesso->vePlataforma($this->adminAssoc))->toBeFalse()
        ->and($acesso->ehEmpresaDeAssociacao($this->assoc))->toBeTrue()
        ->and(Associacao::query()->pluck('id')->map('intval')->all())->not->toContain((int) $this->ficha->id)->not->toContain((int) $this->outra->id);
});

it('UC-PAINEL-08 · o serviço do agregado não alcança tabela clínica nem nome de pessoa (lido do código)', function () {
    $fonte = (string) file_get_contents(base_path('Modules/Associacoes/Services/AgregadoDaPlataforma.php'));

    // Toda tabela lida está na lista declarada, e a lista não tem nada clínico nem pessoal.
    preg_match_all("/DB::table\\('([a-z_]+)'\\)/", $fonte, $m);
    expect($m[1])->not->toBeEmpty();
    foreach (array_unique($m[1]) as $tabela) {
        expect(AgregadoDaPlataforma::TABELAS)->toContain($tabela);
    }
    expect(AgregadoDaPlataforma::TABELAS)->toBe(['assoc_associacoes', 'assoc_associadas', 'lc_planos']);
    expect($fonte)->not->toContain("'contacts'")->not->toContain("'assoc_consentimentos'")->not->toContain('nomesComAceite');

    // Nenhum Model/Service de módulo clínico, de Direitos, do Juridico ou do NucleoPaciente.
    foreach (['Medicina', 'Psicologia', 'Nutricao', 'ServicoSocial', 'EducacaoFisica', 'TerapiaOcupacional', 'Direitos', 'Juridico', 'NucleoPaciente', 'Fisio', 'LinhaCuidado'] as $modulo) {
        expect($fonte)->not->toContain('Modules\\'.$modulo.'\\');
    }
    // Nenhum prefixo de tabela clínica, nem em SQL cru.
    foreach (['med_', 'psi_', 'nut_', 'ss_', 'ef_', 'to_', 'dr_', 'jr_', 'np_', 'fisio_', 'lc_membros', 'lc_metas'] as $prefixo) {
        // `fisio_module` & cia. são nomes de PACOTE (só sim/não do plano), não tabela: ficam de fora.
        expect($fonte)->not->toMatch('/[\'"`]'.preg_quote($prefixo, '/').'(?![a-z]*module[\'"`])/');
    }
    // Do plano de cuidado, só COUNT: nenhuma coluna do plano sai do serviço.
    expect($fonte)->not->toMatch("/lc_planos'\\)[^;]*->(get|first|pluck\\('(titulo|paciente_id)')/s");
});

it('UC-PAINEL-09 · a plataforma abrindo dado clínico dentro da empresa da associação fica marcada no registro de acesso', function () {
    $marca = \App\Support\Plataforma\AcessoDaPlataforma::class;

    // Superadmin (cadastrado na 98) abrindo dado da 99: marcado.
    expect($marca::marcar($this->superadmin, $this->assoc, ['campos' => ['x']]))
        ->toBe(['campos' => ['x'], 'suporte_plataforma' => true]);
    // A equipe da própria associação: nada muda.
    expect($marca::marcar($this->adminAssoc, $this->assoc, null))->toBeNull();
    // Superadmin na própria empresa: nada muda.
    expect($marca::marcar($this->superadmin, $this->plataforma, null))->toBeNull();

    // Os três registros de acesso clínicos passam pela marca.
    foreach (['LinhaCuidado/Services/RegistroDeAcesso.php', 'Medicina/Services/RegistroDeAcessoMedico.php', 'Psicologia/Services/RegistroDeAcesso.php'] as $rel) {
        expect((string) file_get_contents(base_path('Modules/'.$rel)))->toContain('AcessoDaPlataforma::marcar(');
    }
});
