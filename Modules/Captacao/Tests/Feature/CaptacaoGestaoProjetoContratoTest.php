<?php

declare(strict_types=1);
// @covers-us US-CAPT-009
// @covers-us US-CAPT-011
// Cobre UC-CAPTP-10..11 (Projetos.casos.md), UC-CAPTF-06 (Fontes.casos.md) e UC-CAPTG-00..10
// (Projeto.casos.md) e UC-CAPTG-14 (US-CAPT-011), em Modules/Captacao/Resources/js/Pages/Captacao/. ADR 0470.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Captacao\Entities\Etapa;
use Modules\Captacao\Entities\Exigencia;
use Modules\Captacao\Entities\Fonte;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Captacao\Services\GestaoDoProjeto;
use App\Utils\ModuleUtil;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Chamamento público (MROSC) e gestão do projeto (ADR 0470). Tenant 98 contra o 99 (ADR 0358).
 * Nomes e valores fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_projeto_etapas')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Captacao (ADR 0358).');
    }
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake(config('arquivos.disk_vault', 'vault'));
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === CaptacaoAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->editor98 = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR], $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR], $this->t99);
});

function captgComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Props da tela, como o cliente Inertia pede (partial reload quando a prop é deferida). */
function captgProps($t, string $url, string $componente, string $prop): mixed
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => $componente,
        'X-Inertia-Partial-Data' => $prop,
    ])->get($url);
    $r->assertOk();

    return $r->json('props.'.$prop);
}

function captgProjeto(int $biz, array $extra = []): Projeto
{
    // SUPERADMIN: fixture grava na empresa do teste; o escopo é provado nos asserts.
    return Projeto::withoutGlobalScopes()->create($extra + [
        'business_id' => $biz, 'titulo' => 'Projeto Gestão Fixture '.uniqid(), 'proponente_nome' => 'Proponente Fixture',
        'tipo' => 'outro', 'situacao' => 'elaboracao', 'situacao_desde' => '2026-11-01',
    ]);
}

function captgContato(int $biz, int $criadoPor): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Responsavel Fixture '.uniqid(),
        'mobile' => '4890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
        'contact_status' => 'active', 'created_by' => $criadoPor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function captgPdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('estatuto.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF ".uniqid('', true));
}

// ── MROSC ─────────────────────────────────────────────────────────────────

it('UC-CAPTP-10 · chamamento público (MROSC) exige o instrumento; em outro tipo o termo sai limpo', function () {
    captgComo($this, $this->editor98);
    $base = ['proponente_nome' => 'Associação Fixture', 'tipo' => 'chamamento_mrosc'];

    $this->post('/captacao/projetos', $base + ['titulo' => 'Sem instrumento '.uniqid()])->assertSessionHasErrors('instrumento');
    $this->post('/captacao/projetos', $base + ['titulo' => 'Instrumento inválido '.uniqid(), 'instrumento' => 'convenio'])->assertSessionHasErrors('instrumento');

    $titulo = 'Termo de fomento '.uniqid();
    $this->post('/captacao/projetos', $base + ['titulo' => $titulo, 'instrumento' => 'termo_fomento', 'numero_termo' => 'TF 12/2026'])
        ->assertSessionHasNoErrors();
    $p = Projeto::query()->where('titulo', $titulo)->firstOrFail();
    expect($p->tipo)->toBe('chamamento_mrosc')->and($p->instrumento)->toBe('termo_fomento')->and($p->numero_termo)->toBe('TF 12/2026');

    $linha = collect(captgProps($this, '/captacao/projetos', 'Captacao/Projetos', 'projetos'))->firstWhere('id', (int) $p->id);
    expect($linha['instrumento'])->toBe('termo_fomento')->and($linha['numero_termo'])->toBe('TF 12/2026');

    // Mudou o tipo: o termo não fica pendurado num projeto que não é MROSC.
    $this->put('/captacao/projetos/'.$p->id, ['titulo' => $titulo, 'proponente_nome' => 'Associação Fixture', 'tipo' => 'edital_municipal', 'instrumento' => 'termo_fomento', 'numero_termo' => 'TF 12/2026'])
        ->assertSessionHasNoErrors();
    expect($p->fresh()->instrumento)->toBeNull()->and($p->fresh()->numero_termo)->toBeNull();
});

it('UC-CAPTF-06 · fonte do tipo chamamento público (MROSC) é aceita', function () {
    captgComo($this, $this->editor98);
    $nome = 'Chamamento Fixture '.uniqid();
    $this->post('/captacao/fontes', ['tipo' => 'chamamento_mrosc', 'nome' => $nome])->assertSessionHasNoErrors();
    expect(Fonte::query()->where('nome', $nome)->value('tipo'))->toBe('chamamento_mrosc');
});

it('UC-CAPTP-11 · a lista mostra progresso e o próximo prazo, urgente até 7 dias', function () {
    $p = captgProjeto($this->b98, ['prazo_inscricao' => now()->addDays(5)->toDateString()]);
    $longe = captgProjeto($this->b98, ['prazo_inscricao' => now()->addDays(40)->toDateString()]);
    // SUPERADMIN: fixtures do cronograma e do checklist na empresa do teste.
    Etapa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'titulo' => 'Feita', 'ordem' => 1, 'concluida_em' => now()->toDateString()]);
    Etapa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'titulo' => 'Aberta', 'ordem' => 2, 'prazo' => now()->addDays(20)->toDateString()]);
    Exigencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Estatuto', 'obrigatoria' => true, 'atendida_em' => now()]);
    Exigencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Certidão', 'obrigatoria' => true]);

    captgComo($this, $this->leitor98);
    $lista = collect(captgProps($this, '/captacao/projetos', 'Captacao/Projetos', 'projetos'));
    $linha = $lista->firstWhere('id', (int) $p->id);
    expect($linha['progresso'])->toBe(50)
        ->and($linha['proximo_prazo']['rotulo'])->toBe('Inscrição no edital')
        ->and($linha['proximo_prazo']['dias'])->toBe(5)
        ->and($linha['proximo_prazo']['urgente'])->toBeTrue();
    expect($lista->firstWhere('id', (int) $longe->id)['proximo_prazo']['urgente'])->toBeFalse()
        ->and($lista->firstWhere('id', (int) $longe->id)['progresso'])->toBeNull();
});
// ── página do projeto ─────────────────────────────────────────────────────

it('UC-CAPTG-00 · a página do projeto abre com situação, valores, prazos e o caminho da prestação', function () {
    $p = captgProjeto($this->b98, ['valor_solicitado' => 15000, 'prazo_inscricao' => '2027-02-10', 'tipo' => 'chamamento_mrosc', 'instrumento' => 'termo_colaboracao']);
    captgComo($this, $this->leitor98);

    $projeto = captgProps($this, "/captacao/projetos/{$p->id}", 'Captacao/Projeto', 'projeto');
    expect($projeto['id'])->toBe((int) $p->id)
        ->and($projeto['situacao'])->toBe('elaboracao')
        ->and($projeto['valor_solicitado'])->toEqual(15000.0)
        ->and($projeto['prazo_inscricao'])->toBe('2027-02-10')
        ->and($projeto['instrumento'])->toBe('termo_colaboracao')
        ->and($projeto['prestacao_url'])->toBe('/captacao/prestacao?projeto='.$p->id);
    expect(captgProps($this, "/captacao/projetos/{$p->id}?aba=exigencias", 'Captacao/Projeto', 'aba'))->toBe('exigencias');
    expect(captgProps($this, "/captacao/projetos/{$p->id}?aba=qualquer", 'Captacao/Projeto', 'aba'))->toBe('etapas');
});

it('UC-CAPTG-01 · etapa é criada, editada, concluída e reaberta', function () {
    $p = captgProjeto($this->b98);
    captgComo($this, $this->editor98);
    $resp = captgContato($this->b98, (int) $this->editor98->id);

    $this->post("/captacao/projetos/{$p->id}/etapas", ['titulo' => 'Montar o plano de trabalho', 'responsavel_contact_id' => $resp, 'prazo' => '2027-01-15', 'business_id' => $this->b99])
        ->assertSessionHasNoErrors()->assertRedirect("/captacao/projetos/{$p->id}?aba=etapas");
    $e = Etapa::query()->where('projeto_id', $p->id)->firstOrFail();
    expect((int) $e->business_id)->toBe($this->b98)->and($e->ordem)->toBe(1)->and((int) $e->responsavel_contact_id)->toBe($resp);

    $this->put("/captacao/projetos/{$p->id}/etapas/{$e->id}", ['titulo' => 'Plano de trabalho revisado', 'prazo' => '2027-01-20'])->assertSessionHasNoErrors();
    expect($e->fresh()->titulo)->toBe('Plano de trabalho revisado')->and($e->fresh()->prazo->toDateString())->toBe('2027-01-20');

    $this->post("/captacao/projetos/{$p->id}/etapas/{$e->id}/concluir", ['concluida' => true])->assertSessionHasNoErrors();
    expect($e->fresh()->concluida_em?->toDateString())->toBe(now()->toDateString());
    $this->post("/captacao/projetos/{$p->id}/etapas/{$e->id}/concluir", ['concluida' => false])->assertSessionHasNoErrors();
    expect($e->fresh()->concluida_em)->toBeNull();

    $this->post("/captacao/projetos/{$p->id}/etapas", ['titulo' => ''])->assertSessionHasErrors('titulo');
});

it('UC-CAPTG-02 · reordenar exige todas as etapas do projeto, uma vez cada', function () {
    $p = captgProjeto($this->b98);
    $outro = captgProjeto($this->b98);
    // SUPERADMIN: fixtures do cronograma.
    $e1 = Etapa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'titulo' => 'Primeira', 'ordem' => 1]);
    $e2 = Etapa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'titulo' => 'Segunda', 'ordem' => 2]);
    $alheia = Etapa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $outro->id, 'titulo' => 'De outro projeto', 'ordem' => 1]);
    captgComo($this, $this->editor98);

    $this->post("/captacao/projetos/{$p->id}/etapas/ordem", ['ids' => [$e2->id, $e1->id]])->assertSessionHasNoErrors();
    expect($e2->fresh()->ordem)->toBe(1)->and($e1->fresh()->ordem)->toBe(2);

    $this->post("/captacao/projetos/{$p->id}/etapas/ordem", ['ids' => [$e1->id]])->assertSessionHasErrors('ids');
    $this->post("/captacao/projetos/{$p->id}/etapas/ordem", ['ids' => [$e1->id, $e2->id, $alheia->id]])->assertSessionHasErrors('ids');
    expect($e2->fresh()->ordem)->toBe(1)->and($alheia->fresh()->ordem)->toBe(1);
});

it('UC-CAPTG-03 · responsável da etapa precisa ser contato da mesma empresa', function () {
    $p = captgProjeto($this->b98);
    $de99 = captgContato($this->b99, (int) $this->editor99->id);
    captgComo($this, $this->editor98);

    $this->post("/captacao/projetos/{$p->id}/etapas", ['titulo' => 'Etapa com intruso', 'responsavel_contact_id' => $de99])
        ->assertSessionHasErrors('responsavel_contact_id');
    expect(Etapa::query()->where('projeto_id', $p->id)->count())->toBe(0);
});

it('UC-CAPTG-04 · exigência do edital: cadastra, anexa o documento (fica atendida) e o documento abre', function () {
    $p = captgProjeto($this->b98);
    captgComo($this, $this->editor98);

    $this->post("/captacao/projetos/{$p->id}/exigencias", ['descricao' => 'Estatuto registrado', 'obrigatoria' => true])->assertSessionHasNoErrors();
    $x = Exigencia::query()->where('projeto_id', $p->id)->firstOrFail();
    expect($x->obrigatoria)->toBeTrue()->and($x->atendida_em)->toBeNull();

    $this->post("/captacao/projetos/{$p->id}/exigencias/{$x->id}/documento", ['arquivo' => captgPdf()])->assertSessionHasNoErrors();
    expect($x->fresh()->arquivo_id)->not->toBeNull()->and($x->fresh()->atendida_em)->not->toBeNull();

    $linha = collect(captgProps($this, "/captacao/projetos/{$p->id}", 'Captacao/Projeto', 'exigencias'))->firstWhere('id', (int) $x->id);
    $this->get($linha['documento_url'])->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->post("/captacao/projetos/{$p->id}/exigencias/{$x->id}/atender", ['atendida' => false])->assertSessionHasNoErrors();
    expect($x->fresh()->atendida_em)->toBeNull();
    $this->post("/captacao/projetos/{$p->id}/exigencias/{$x->id}/documento", ['arquivo' => UploadedFile::fake()->create('virus.exe', 10)])
        ->assertSessionHasErrors('arquivo');
});

it('UC-CAPTG-05 · o progresso soma etapas concluídas e exigências atendidas', function () {
    expect(GestaoDoProjeto::progresso(0, 0, 0, 0))->toBeNull()
        ->and(GestaoDoProjeto::progresso(3, 1, 1, 1))->toBe(50)
        ->and(GestaoDoProjeto::progresso(2, 2, 2, 2))->toBe(100);

    $p = captgProjeto($this->b98);
    // SUPERADMIN: fixtures do cronograma e do checklist.
    Etapa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'titulo' => 'Feita', 'ordem' => 1, 'concluida_em' => now()->toDateString()]);
    Exigencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Pendente', 'obrigatoria' => true]);
    Exigencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Pendente 2', 'obrigatoria' => false]);
    captgComo($this, $this->leitor98);
    $projeto = captgProps($this, "/captacao/projetos/{$p->id}", 'Captacao/Projeto', 'projeto');
    expect($projeto['progresso'])->toBe(33)->and($projeto['etapas_concluidas'])->toBe(1)->and($projeto['exigencias_total'])->toBe(2);
});

it('UC-CAPTG-06 · empresa 99 não abre nem altera projeto, etapa ou exigência da 98', function () {
    $p = captgProjeto($this->b98);
    // SUPERADMIN: fixtures da empresa 98.
    $e = Etapa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'titulo' => 'Da 98', 'ordem' => 1]);
    $x = Exigencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Da 98', 'obrigatoria' => true]);
    $p99 = captgProjeto($this->b99);
    captgComo($this, $this->editor99);

    $this->get("/captacao/projetos/{$p->id}")->assertNotFound();
    $this->post("/captacao/projetos/{$p->id}/etapas", ['titulo' => 'Invasão'])->assertNotFound();
    $this->put("/captacao/projetos/{$p->id}/etapas/{$e->id}", ['titulo' => 'Invadida'])->assertNotFound();
    $this->post("/captacao/projetos/{$p->id}/etapas/{$e->id}/concluir", ['concluida' => true])->assertNotFound();
    $this->post("/captacao/projetos/{$p->id}/exigencias/{$x->id}/atender", ['atendida' => true])->assertNotFound();
    $this->get("/captacao/projetos/{$p->id}/exigencias/{$x->id}/documento")->assertNotFound();
    // Pelo projeto da própria 99, a etapa e a exigência da 98 também não aparecem.
    $this->put("/captacao/projetos/{$p99->id}/etapas/{$e->id}", ['titulo' => 'Invadida'])->assertNotFound();
    $this->post("/captacao/projetos/{$p99->id}/exigencias/{$x->id}/atender", ['atendida' => true])->assertNotFound();

    // SUPERADMIN: conferência no banco.
    expect(Etapa::withoutGlobalScopes()->find($e->id)->titulo)->toBe('Da 98')
        ->and(Etapa::withoutGlobalScopes()->find($e->id)->concluida_em)->toBeNull()
        ->and(Exigencia::withoutGlobalScopes()->find($x->id)->atendida_em)->toBeNull();
    expect(collect(captgProps($this, '/captacao/projetos', 'Captacao/Projetos', 'projetos'))->pluck('id')->all())->not->toContain((int) $p->id);
});

it('UC-CAPTG-07 · quem só tem acesso vê a página, mas gravar etapa ou exigência responde 403', function () {
    $p = captgProjeto($this->b98);
    captgComo($this, $this->leitor98);

    expect(captgProps($this, "/captacao/projetos/{$p->id}", 'Captacao/Projeto', 'pode_editar'))->toBeFalse();
    $this->post("/captacao/projetos/{$p->id}/etapas", ['titulo' => 'Sem permissão'])->assertForbidden();
    $this->post("/captacao/projetos/{$p->id}/exigencias", ['descricao' => 'Sem permissão'])->assertForbidden();
});

it('UC-CAPTG-08 · o próximo prazo pega a etapa aberta mais cedo e ignora a concluída', function () {
    $p = captgProjeto($this->b98, ['situacao' => 'execucao', 'prestacao_contas_ate' => now()->addDays(60)->toDateString()]);
    // SUPERADMIN: fixtures do cronograma.
    Etapa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'titulo' => 'Concluída antes', 'ordem' => 1, 'prazo' => now()->addDay()->toDateString(), 'concluida_em' => now()->toDateString()]);
    Etapa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'titulo' => 'Atrasada', 'ordem' => 2, 'prazo' => now()->subDays(2)->toDateString()]);
    captgComo($this, $this->leitor98);

    $prazo = captgProps($this, "/captacao/projetos/{$p->id}", 'Captacao/Projeto', 'projeto')['proximo_prazo'];
    expect($prazo['rotulo'])->toBe('Etapa do cronograma')->and($prazo['dias'])->toBe(-2)->and($prazo['urgente'])->toBeTrue();
});
it('UC-CAPTG-09 · "Gerar pelo modelo": a declaração do art. 39 sai em PDF com os dados da associação e, gerada, atende a exigência', function () {
    $p = captgProjeto($this->b98, ['tipo' => 'chamamento_mrosc', 'instrumento' => 'termo_fomento']);
    // SUPERADMIN: fixture da exigência na empresa do teste.
    $x = Exigencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Declaração do art. 39', 'obrigatoria' => true]);
    captgComo($this, $this->editor98);

    $this->get("/captacao/projetos/{$p->id}/declaracao-art39.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->post("/captacao/projetos/{$p->id}/exigencias/{$x->id}/art39")->assertSessionHasNoErrors();
    expect($x->fresh()->arquivo_id)->not->toBeNull()->and($x->fresh()->atendida_em)->not->toBeNull();

    $html = app(\Modules\Captacao\Services\DeclaracaoArt39::class)->html(['nome' => 'Associação Fixture', 'cnpj' => null, 'cidade' => 'Cidade Fixture', 'uf' => 'SC', 'presidente' => 'Presidente Fixture', 'projeto' => 'Projeto Fixture']);
    expect($html)->toContain('art. 39 da Lei nº 13.019/2014')->toContain('Associação Fixture')->toContain('Presidente Fixture');
});

it('UC-CAPTG-10 · a 99 não gera nem abre a declaração do projeto da 98; quem só tem acesso não gera', function () {
    $p = captgProjeto($this->b98);
    // SUPERADMIN: fixture da exigência na empresa do teste.
    $x = Exigencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Declaração do art. 39', 'obrigatoria' => true]);
    captgComo($this, $this->editor99);
    $this->get("/captacao/projetos/{$p->id}/declaracao-art39.pdf")->assertNotFound();
    $this->post("/captacao/projetos/{$p->id}/exigencias/{$x->id}/art39")->assertNotFound();
    captgComo($this, $this->leitor98);
    $this->post("/captacao/projetos/{$p->id}/exigencias/{$x->id}/art39")->assertForbidden();
    expect(Exigencia::withoutGlobalScopes()->find($x->id)->arquivo_id)->toBeNull(); // SUPERADMIN: conferência
});
it('UC-CAPTG-14 · painel "Anexar documento à exigência": o anexo vai só para a exigência escolhida, e a 99 não anexa na exigência da 98', function () {
    $p = captgProjeto($this->b98);
    // SUPERADMIN: duas exigências do mesmo edital.
    $plano = Exigencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Plano de trabalho', 'obrigatoria' => true]);
    $cartas = Exigencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Cartas de apoio', 'obrigatoria' => false]);

    captgComo($this, $this->editor99);
    $this->post("/captacao/projetos/{$p->id}/exigencias/{$cartas->id}/documento", ['arquivo' => captgPdf()])->assertNotFound();
    // SUPERADMIN: conferência no banco.
    expect(Exigencia::withoutGlobalScopes()->find($cartas->id)->arquivo_id)->toBeNull();

    captgComo($this, $this->editor98);
    $this->post("/captacao/projetos/{$p->id}/exigencias/{$cartas->id}/documento", ['arquivo' => captgPdf()])->assertSessionHasNoErrors();
    expect($cartas->fresh()->arquivo_id)->not->toBeNull()->and($cartas->fresh()->atendida_em)->not->toBeNull()
        ->and($plano->fresh()->arquivo_id)->toBeNull()->and($plano->fresh()->atendida_em)->toBeNull();

    // "Marcar como atendida" pelo mesmo painel, sem arquivo.
    $this->post("/captacao/projetos/{$p->id}/exigencias/{$plano->id}/atender", ['atendida' => true])->assertSessionHasNoErrors();
    expect($plano->fresh()->atendida_em)->not->toBeNull()->and($plano->fresh()->arquivo_id)->toBeNull();
});
