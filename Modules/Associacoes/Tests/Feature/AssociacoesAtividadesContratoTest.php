<?php

declare(strict_types=1);
// @covers-us US-ASSOC-035
// @covers-us US-ASSOC-036
// Cobre UC-ASSOCA-00..07 (Atividades.casos.md) e UC-ASSOCR-00..04 (Relatorios.casos.md), em
// Modules/Associacoes/Resources/js/Pages/Associacoes/.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Atividade;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Associacoes\Services\AssociacoesAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Atividades e relatórios da associação (US-ASSOC-035/036). Cada associação é uma empresa (ADR 0470
 * D0): a 98 e a 99 são duas associações, cada uma com a sua ficha (ADR 0358). Nomes fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é a de MySQL.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_atividades')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake(config('arquivos.disk_vault', 'vault'));
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    // SUPERADMIN: a ficha de cada empresa-associação, gravada direto na empresa do teste.
    $this->a98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Atividade 98 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    // SUPERADMIN: idem, na 99.
    $this->a99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Atividade 99 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->editor98 = $this->usuarioComPermissoes($perms, $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes($perms, $this->t99);
});

function ativComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function ativFixture(int $biz, int $associacaoId, string $data, int $presentes = 10, array $extra = []): Atividade
{
    // SUPERADMIN: fixture direto no banco.
    return Atividade::withoutGlobalScopes()->create($extra + [
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'data' => $data, 'titulo' => 'Oficina Fixture '.uniqid(),
        'tipo' => 'oficina', 'local' => 'Sede Fixture', 'duracao_min' => 120, 'presentes' => $presentes,
    ]);
}

/** Props deferidas, como o cliente Inertia pede (partial reload). */
function ativProps($t, string $url, string $componente, string $prop): mixed
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $prop,
    ])->get($url);
    $r->assertOk();

    return $r->json('props.'.$prop);
}

function ativPdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('lista.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF ".uniqid('', true));
}

it('UC-ASSOCA-00 · a lista do ano abre sem id, com resumo, sem lista e agrupamento por projeto', function () {
    ativFixture($this->b98, (int) $this->a98->id, '2026-03-10', 14);
    ativFixture($this->b98, (int) $this->a98->id, '2026-05-12', 64, ['tipo' => 'palestra']);
    ativFixture($this->b98, (int) $this->a98->id, '2025-11-01', 30); // outro ano: fora
    ativComo($this, $this->leitor98);

    $painel = ativProps($this, '/associacoes/atividades?ano=2026', 'Associacoes/Atividades', 'painel');
    expect($painel['atividades'])->toHaveCount(2)
        ->and($painel['resumo']['atividades'])->toBe(2)
        ->and($painel['resumo']['participacoes'])->toBe(78)
        ->and($painel['resumo']['sem_lista'])->toBe(2)
        ->and($painel['por_projeto'][0]['projeto'])->toBe('Recurso próprio')
        ->and($painel['por_projeto'][0]['presentes'])->toBe(78);
});

it('UC-ASSOCA-01 · registrar grava na associação da empresa da sessão; tipo fora da lista e associadas acima do total são recusados', function () {
    ativComo($this, $this->editor98);
    $this->post('/associacoes/atividades', [
        'data' => '2026-11-21', 'titulo' => 'Feira Fixture', 'tipo' => 'feira', 'presentes' => 48, 'associadas_presentes' => 31,
        'business_id' => $this->b99, 'associacao_id' => $this->a99->id,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $a = Atividade::query()->where('titulo', 'Feira Fixture')->firstOrFail();
    expect((int) $a->business_id)->toBe($this->b98)->and((int) $a->associacao_id)->toBe((int) $this->a98->id)
        ->and($a->presentes)->toBe(48);

    $this->post('/associacoes/atividades', ['data' => '2026-11-21', 'titulo' => 'X', 'tipo' => 'show', 'presentes' => 1])->assertSessionHasErrors('tipo');
    $this->post('/associacoes/atividades', ['data' => '2026-11-21', 'titulo' => 'Y', 'tipo' => 'oficina', 'presentes' => 5, 'associadas_presentes' => 9])
        ->assertSessionHasErrors('associadas_presentes');
});

it('UC-ASSOCA-02 · a lista de presença vira documento lista_presenca; anexar de novo tira a anterior com motivo', function () {
    $a = ativFixture($this->b98, (int) $this->a98->id, '2026-10-22');
    ativComo($this, $this->editor98);

    $this->post("/associacoes/atividades/{$a->id}/lista", ['arquivo' => ativPdf()])->assertSessionHasNoErrors();
    $primeira = (int) $a->fresh()->lista_documento_id;
    expect($primeira)->toBeGreaterThan(0)
        ->and(DocumentoAssociacao::query()->find($primeira)->tipo)->toBe('lista_presenca');

    $this->post("/associacoes/atividades/{$a->id}/lista", ['arquivo' => ativPdf()])->assertSessionHasNoErrors();
    $segunda = (int) $a->fresh()->lista_documento_id;
    expect($segunda)->not->toBe($primeira)
        ->and(DocumentoAssociacao::query()->find($primeira)->removido_em)->not->toBeNull()
        ->and(DocumentoAssociacao::query()->find($segunda)->removido_em)->toBeNull();
});

it('UC-ASSOCA-03 · o relatório do ano sai em PDF A4 e, guardado, vira relatorio_anual em Documentos (um por ano)', function () {
    ativFixture($this->b98, (int) $this->a98->id, '2026-02-05', 14);
    ativComo($this, $this->editor98);

    $this->get('/associacoes/atividades/relatorio?ano=2026')->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->post('/associacoes/atividades/relatorio', ['ano' => 2026])->assertSessionHasNoErrors()->assertRedirect();
    $this->post('/associacoes/atividades/relatorio', ['ano' => 2026])->assertSessionHasNoErrors();
    $docs = DocumentoAssociacao::query()->where('associacao_id', $this->a98->id)->where('tipo', 'relatorio_anual')->get();
    expect($docs)->toHaveCount(2)
        ->and($docs->whereNull('removido_em')->count())->toBe(1)
        ->and($docs->first()->descricao)->toBe('Relatório de atividades 2026');
});

it('UC-ASSOCA-04 · a 99 não vê, não edita nem anexa na atividade da 98', function () {
    $a = ativFixture($this->b98, (int) $this->a98->id, '2026-06-18');
    ativComo($this, $this->editor99);

    $this->put("/associacoes/atividades/{$a->id}", ['data' => '2026-06-18', 'titulo' => 'Invadida', 'tipo' => 'oficina', 'presentes' => 1])->assertNotFound();
    $this->post("/associacoes/atividades/{$a->id}/lista", ['arquivo' => ativPdf()])->assertNotFound();
    expect(collect(ativProps($this, '/associacoes/atividades?ano=2026', 'Associacoes/Atividades', 'painel')['atividades'])->pluck('id')->all())
        ->not->toContain((int) $a->id);
    // SUPERADMIN: conferência no banco.
    $depois = Atividade::withoutGlobalScopes()->find($a->id);
    expect($depois->titulo)->not->toBe('Invadida')->and($depois->lista_documento_id)->toBeNull();
});

it('UC-ASSOCA-05 · projeto ligado só da Captação da mesma empresa', function () {
    if (! Schema::hasTable('captacao_projetos')) {
        $this->markTestSkipped('Exige as migrations do Modules/Captacao.');
    }
    $projeto99 = (int) DB::table('captacao_projetos')->insertGetId([
        'business_id' => $this->b99, 'titulo' => 'Projeto da 99 '.uniqid(), 'proponente_nome' => 'Proponente Fixture',
        'tipo' => 'outro', 'situacao' => 'elaboracao', 'situacao_desde' => '2026-11-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $projeto98 = (int) DB::table('captacao_projetos')->insertGetId([
        'business_id' => $this->b98, 'titulo' => 'Projeto da 98 '.uniqid(), 'proponente_nome' => 'Proponente Fixture',
        'tipo' => 'outro', 'situacao' => 'elaboracao', 'situacao_desde' => '2026-11-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
    ativComo($this, $this->editor98);

    $base = ['data' => '2026-08-20', 'tipo' => 'oficina', 'presentes' => 17];
    $this->post('/associacoes/atividades', $base + ['titulo' => 'Com projeto alheio', 'captacao_projeto_id' => $projeto99])->assertSessionHasErrors('captacao_projeto_id');
    expect(Atividade::query()->where('titulo', 'Com projeto alheio')->exists())->toBeFalse();

    $this->post('/associacoes/atividades', $base + ['titulo' => 'Com projeto próprio', 'captacao_projeto_id' => $projeto98])->assertSessionHasNoErrors();
    expect((int) Atividade::query()->where('titulo', 'Com projeto próprio')->value('captacao_projeto_id'))->toBe($projeto98);
});

it('UC-ASSOCA-06 · quem só tem acesso vê a lista, mas registrar, editar, anexar e guardar respondem 403', function () {
    $a = ativFixture($this->b98, (int) $this->a98->id, '2026-07-14');
    ativComo($this, $this->leitor98);

    $this->get('/associacoes/atividades')->assertOk();
    $this->post('/associacoes/atividades', ['data' => '2026-07-14', 'titulo' => 'Z', 'tipo' => 'encontro', 'presentes' => 3])->assertForbidden();
    $this->put("/associacoes/atividades/{$a->id}", ['data' => '2026-07-14', 'titulo' => 'Z', 'tipo' => 'encontro', 'presentes' => 3])->assertForbidden();
    $this->post("/associacoes/atividades/{$a->id}/lista", ['arquivo' => ativPdf()])->assertForbidden();
    $this->post('/associacoes/atividades/relatorio', ['ano' => 2026])->assertForbidden();
});

it('UC-ASSOCA-07 · nenhuma atividade traz saúde ou nome de associada: presença é número', function () {
    ativFixture($this->b98, (int) $this->a98->id, '2026-09-17', 38, ['associadas_presentes' => 20]);
    ativComo($this, $this->leitor98);

    $linha = ativProps($this, '/associacoes/atividades?ano=2026', 'Associacoes/Atividades', 'painel')['atividades'][0];
    expect(array_keys($linha))->not->toContain('cid')->not->toContain('laudo')->not->toContain('associadas')
        ->and($linha['associadas_presentes'])->toBe(20);
});

it('UC-ASSOCR-00 · UC-ASSOCR-02 · os números do ano contam só o que existe, e "antes do relatório" aponta o que falta', function () {
    $ano = (int) now()->year;
    ativFixture($this->b98, (int) $this->a98->id, $ano.'-01-09', 12);
    ativFixture($this->b98, (int) $this->a98->id, $ano.'-01-16', 22);
    // SUPERADMIN: fixture — assembleia realizada sem ata.
    Assembleia::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associacao_id' => $this->a98->id, 'tipo' => 'ordinaria', 'data' => now()->startOfYear()->addDays(5)->setTime(19, 0),
        'local' => 'Sede Fixture', 'pauta' => 'Contas', 'situacao' => 'realizada',
    ]);
    ativComo($this, $this->leitor98);

    $painel = ativProps($this, '/associacoes/relatorios', 'Associacoes/Relatorios', 'painel');
    expect($painel['stats']['atividades'])->toBe(2)
        ->and($painel['stats']['assembleias'])->toBe(1);
    $check = collect($painel['checklist'])->keyBy('titulo');
    expect($check['Atas das assembleias']['ok'])->toBeFalse()
        ->and($check['Atas das assembleias']['href'])->toBe('/associacoes/assembleias');
});

it('UC-ASSOCR-01 · cada relatório aponta para quem já o gera', function () {
    ativComo($this, $this->leitor98);
    $rel = collect(ativProps($this, '/associacoes/relatorios', 'Associacoes/Relatorios', 'painel')['relatorios'])->keyBy('chave');

    expect($rel['inadimplencia']['href'])->toBe('/associacoes/mensalidades/exportar')
        ->and($rel['atividades']['href'])->toStartWith('/associacoes/atividades/relatorio?ano=')
        ->and($rel['assembleias']['href'])->toBe('/associacoes/assembleias')
        ->and($rel['associadas']['href'])->toBe('/associacoes/associadas');
});

it('UC-ASSOCR-03 · a 99 não vê números da 98', function () {
    ativFixture($this->b98, (int) $this->a98->id, now()->toDateString(), 40);
    ativComo($this, $this->editor99);

    $painel = ativProps($this, '/associacoes/relatorios', 'Associacoes/Relatorios', 'painel');
    expect($painel['stats']['atividades'])->toBe(0)->and($painel['stats']['associadas'])->toBe(0);
});

it('UC-ASSOCR-04 · as props da tela de relatórios não trazem nome de associada, saúde nem soma em dinheiro', function () {
    ativComo($this, $this->leitor98);
    $painel = ativProps($this, '/associacoes/relatorios', 'Associacoes/Relatorios', 'painel');

    $json = json_encode($painel, JSON_UNESCAPED_UNICODE);
    expect(array_keys($painel['stats']))->toBe(['associadas', 'em_dia', 'atrasadas', 'assembleias', 'atividades'])
        ->and($json)->not->toContain('R$')
        ->and($json)->not->toContain('"cid"')
        ->and($json)->not->toContain('"nome"');
});
