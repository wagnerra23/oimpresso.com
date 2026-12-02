<?php

declare(strict_types=1);
// @covers-us US-ASSOC-004
// @covers-us US-ASSOC-006

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AgregadoDaRede;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\Consentimentos;
use Modules\Associacoes\Services\VinculoDaAssociacao;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * A rede vê só o AGREGADO das associações-membro (ADR 0464 D4) — UC-PAINEL-06..08 em
 * resources/js/Pages/Associacoes/Painel.casos.md.
 *
 * A 98 é a federação; a 99 é uma associação que aderiu. O `AgregadoDaRede` é o único leitor entre
 * empresas: número de associadas e de planos ativos, e nome só de quem aceitou `visivel_rede`.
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
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $fake);

    $this->diretoria = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_REDE], $this->seededTenant());
    $this->equipe = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());

    // SUPERADMIN: fixture da ficha na federação.
    $this->ficha = Associacao::withoutGlobalScopes()->create(['business_id' => $this->rede, 'nome' => 'Associação Agregado '.uniqid(), 'cidade' => 'Cidade Agregado']);
    app(VinculoDaAssociacao::class)->vincular($this->ficha, $this->assoc);
    $this->propria = Associacao::withoutGlobalScopes()->where('business_id', $this->assoc)->firstOrFail(); // SUPERADMIN: ficha própria criada na adesão.
});

function agregadoAssociada(int $biz, int $associacaoId, int $userId, string $nome, string $celular): Associada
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

function agregadoPlano(int $biz, string $situacao = 'ativo'): void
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

it('UC-PAINEL-06 · a rede vê o número de associadas e de planos da associação que aderiu, sem linha nenhuma', function () {
    if (! Schema::hasTable('lc_planos')) {
        $this->markTestSkipped('Exige as migrations do Modules/LinhaCuidado.');
    }
    agregadoAssociada($this->assoc, (int) $this->propria->id, $this->equipe->id, 'Associada Agregado Um', '48911112222');
    agregadoAssociada($this->assoc, (int) $this->propria->id, $this->equipe->id, 'Associada Agregado Dois', '48933334444');
    agregadoPlano($this->assoc);
    agregadoPlano($this->assoc);
    agregadoPlano($this->assoc, 'concluido');

    $linhas = collect(app(AgregadoDaRede::class)->porAssociacao($this->rede, null))->keyBy('id');

    expect($linhas->has($this->ficha->id))->toBeTrue();
    $l = $linhas[$this->ficha->id];
    expect($l['vinculada'])->toBeTrue()
        ->and($l['ativas'])->toBeGreaterThanOrEqual(2)
        ->and($l['planosAtivos'])->toBeGreaterThanOrEqual(2)
        ->and(array_keys($l))->toBe(['id', 'nome', 'cidade', 'vinculada', 'ativas', 'planosAtivos']);
    // Nenhum nome nem celular no agregado.
    $json = json_encode($linhas->all());
    expect($json)->not->toContain('Associada Agregado')->not->toContain('48911112222');

    // A outra empresa (associação) não enxerga a federação pelo serviço: o alcance é a ficha DELA.
    expect(collect(app(AgregadoDaRede::class)->porAssociacao($this->assoc, null))->pluck('id')->all())->not->toContain((int) $this->ficha->id);
});

it('UC-PAINEL-07 · nome só de quem aceitou visivel_rede, com celular mascarado; o painel da diretoria mostra', function () {
    $com = agregadoAssociada($this->assoc, (int) $this->propria->id, $this->equipe->id, 'Associada Com Aceite '.uniqid(), '48955556677');
    $sem = agregadoAssociada($this->assoc, (int) $this->propria->id, $this->equipe->id, 'Associada Sem Aceite '.uniqid(), '48988889999');
    app(Consentimentos::class)->conceder($com, Consentimentos::VISIVEL_REDE, 'cadastro');

    $nomes = app(AgregadoDaRede::class)->nomesComAceite($this->rede, null);
    $json = json_encode($nomes);
    expect($json)->toContain('Associada Com Aceite')
        ->and($json)->not->toContain('Associada Sem Aceite')
        ->and($json)->not->toContain('48955556677')
        ->and($json)->toContain('(48) 9****-**77');
    expect(array_keys($nomes[0]))->toBe(['associacao_id', 'associacao', 'nome', 'celular', 'cidade']);

    // Revogou: some.
    app(Consentimentos::class)->revogar($com, Consentimentos::VISIVEL_REDE);
    expect(json_encode(app(AgregadoDaRede::class)->nomesComAceite($this->rede, null)))->not->toContain('Associada Com Aceite');

    // Pela tela: o painel da diretoria lê o mesmo serviço; a equipe da associação não recebe nomes da rede.
    app(Consentimentos::class)->conceder($com, Consentimentos::VISIVEL_REDE, 'cadastro');
    $ler = function ($user) {
        $biz = (int) $user->business_id;
        $sessao = ['user.business_id' => $biz, 'user' => ['business_id' => $biz, 'id' => $user->id], 'business.date_format' => 'd/m/Y'];
        $this->flushHeaders();
        $page = $this->actingAs($user)->withSession($sessao)->get('/associacoes')->viewData('page');

        return (array) $this->actingAs($user)->withSession($sessao)->withHeaders([
            'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) data_get($page, 'version'),
            'X-Inertia-Partial-Component' => 'Associacoes/Painel',
            'X-Inertia-Partial-Data' => 'associadasVisiveis,associadasPorAssociacao',
        ])->get('/associacoes')->json('props');
    };
    expect(json_encode($ler($this->diretoria)['associadasVisiveis'] ?? []))->toContain('Associada Com Aceite');
    $daEquipe = $ler($this->equipe);
    expect($daEquipe['associadasVisiveis'] ?? null)->toBe([])
        ->and(collect($daEquipe['associadasPorAssociacao'] ?? [])->pluck('id')->all())->not->toContain((int) $this->ficha->id);
});

it('UC-PAINEL-08 · o serviço de agregado não alcança tabela clínica nenhuma (lido do código)', function () {
    $fonte = (string) file_get_contents(base_path('Modules/Associacoes/Services/AgregadoDaRede.php'));

    // Toda tabela lida está na lista declarada, e a lista não tem nada clínico.
    preg_match_all("/DB::table\\('([a-z_]+)'\\)/", $fonte, $m);
    expect($m[1])->not->toBeEmpty();
    foreach (array_unique($m[1]) as $tabela) {
        expect(AgregadoDaRede::TABELAS)->toContain($tabela);
    }
    expect(AgregadoDaRede::TABELAS)->toBe(['assoc_associacoes', 'assoc_associadas', 'assoc_consentimentos', 'contacts', 'lc_planos']);

    // Nenhum Model/Service de módulo clínico, de Direitos, do Juridico ou do NucleoPaciente.
    foreach (['Medicina', 'Psicologia', 'Nutricao', 'ServicoSocial', 'EducacaoFisica', 'TerapiaOcupacional', 'Direitos', 'Juridico', 'NucleoPaciente', 'Fisio', 'LinhaCuidado'] as $modulo) {
        expect($fonte)->not->toContain('Modules\\'.$modulo.'\\');
    }
    // Nenhum prefixo de tabela clínica, nem em SQL cru.
    foreach (['med_', 'psi_', 'nut_', 'ss_', 'ef_', 'to_', 'dr_', 'jr_', 'np_', 'fisio_', 'lc_membros', 'lc_metas'] as $prefixo) {
        expect($fonte)->not->toMatch('/[\'"`]'.preg_quote($prefixo, '/').'/');
    }
    // Do plano de cuidado, só COUNT: nenhuma coluna do plano sai do serviço.
    expect($fonte)->not->toMatch("/lc_planos'\\)[^;]*->(get|first|pluck\\('(titulo|paciente_id)')/s");
});
