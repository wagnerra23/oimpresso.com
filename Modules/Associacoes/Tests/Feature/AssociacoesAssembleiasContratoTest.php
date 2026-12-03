<?php

declare(strict_types=1);
// @covers-us US-ASSOC-025
// Cobre UC-ASSOCG-00..08 (Modules/Associacoes/Resources/js/Pages/Associacoes/Assembleias.casos.md). ADR 0470.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Associacoes\Entities\PresencaAssembleia;
use Modules\Associacoes\Entities\Representante;
use Modules\Associacoes\Services\AssociacoesAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Assembleias (ADR 0470): convocar, presença, quórum, realizada e ata em PDF. Cada associação é
 * uma empresa (D0): a 98 e a 99 são duas associações, cada uma com a sua ficha (ADR 0358).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é a de MySQL.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_assembleias')) {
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
    $this->a98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Assembleia 98 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    // SUPERADMIN: idem, na 99.
    $this->a99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Assembleia 99 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->editor98 = $this->usuarioComPermissoes($perms, $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes($perms, $this->t99);
});

function assocgComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function assocgAssociada(int $biz, int $associacaoId, int $criadoPor, string $situacao = 'ativa'): Associada
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Assembleia '.uniqid(),
        'mobile' => '4890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
        'contact_status' => 'active', 'created_by' => $criadoPor, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: fixture direto no banco.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'contact_id' => $contato,
        'entrou_em' => now()->subYear()->toDateString(), 'situacao' => $situacao,
    ]);
}

function assocgAssembleia(int $biz, int $associacaoId, string $situacao = 'convocada'): Assembleia
{
    // SUPERADMIN: fixture direto no banco.
    return Assembleia::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'tipo' => 'ordinaria',
        'data' => now()->addDays(15)->setTime(19, 0), 'local' => 'Salão Fixture', 'pauta' => "1. Contas do ano\n2. Eleição", 'situacao' => $situacao,
    ]);
}

function assocgProps($t, string $url, string $prop): mixed
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'])->get($url);
    $r->assertOk();

    return $r->json('props.'.$prop);
}

function assocgConvocar(): array
{
    return ['tipo' => 'extraordinaria', 'data' => now()->addDays(20)->format('Y-m-d H:i'), 'local' => 'Sede Fixture', 'pauta' => 'Reforma do estatuto', 'edital_publicado_em' => now()->toDateString()];
}
it('UC-ASSOCG-00 · a ficha da associação leva às assembleias, aos documentos e às mensalidades, e a lista da empresa abre sem id', function () {
    assocgComo($this, $this->editor98);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $ficha = $this->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Associacoes/Index', 'X-Inertia-Partial-Data' => 'ficha',
    ])->get('/associacoes/lista?ver='.$this->a98->id)->assertOk()->json('props.ficha');
    expect($ficha['links']['assembleias'])->toBe('/associacoes/assembleias')
        ->and($ficha['links']['documentos'])->toContain('/associacoes/lista?ver='.$this->a98->id)
        ->and($ficha['links']['mensalidades'])->toBe('/associacoes/associadas?mensalidade=inadimplentes');

    expect(assocgProps($this, '/associacoes/assembleias', 'associacao')['id'])->toBe((int) $this->a98->id)
        ->and(assocgProps($this, '/associacoes/assembleias', 'associacoes'))->toBe([]);
});

it('UC-ASSOCG-01 · convocar pela lista da empresa grava na associação dela, como convocada; tipo fora da lista é recusado', function () {
    assocgComo($this, $this->editor98);
    $this->post('/associacoes/assembleias', assocgConvocar() + ['business_id' => $this->b99, 'associacao_id' => $this->a99->id])
        ->assertSessionHasNoErrors()->assertRedirect();
    $a = Assembleia::query()->where('local', 'Sede Fixture')->firstOrFail();
    expect((int) $a->business_id)->toBe($this->b98)->and((int) $a->associacao_id)->toBe((int) $this->a98->id)
        ->and($a->situacao)->toBe('convocada')->and($a->tipo)->toBe('extraordinaria');

    $this->post('/associacoes/assembleias', ['tipo' => 'secreta'] + assocgConvocar())->assertSessionHasErrors('tipo');
});

it('UC-ASSOCG-02 · presença só de associada ativa da associação, e o quórum é presentes sobre ativas', function () {
    $p1 = assocgAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $p2 = assocgAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assocgAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id); // ativa ausente
    $desligada = assocgAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id, 'desligada');
    $da99 = assocgAssociada($this->b99, (int) $this->a99->id, (int) $this->editor99->id);
    $asmb = assocgAssembleia($this->b98, (int) $this->a98->id);
    assocgComo($this, $this->editor98);

    $this->post("/associacoes/assembleias/{$asmb->id}/presencas", ['contact_ids' => [$p1->contact_id, $p2->contact_id, $desligada->contact_id, $da99->contact_id]])
        ->assertSessionHasNoErrors();
    expect(PresencaAssembleia::query()->where('assembleia_id', $asmb->id)->pluck('contact_id')->map('intval')->sort()->values()->all())
        ->toBe(collect([(int) $p1->contact_id, (int) $p2->contact_id])->sort()->values()->all());

    $aberta = assocgProps($this, "/associacoes/assembleias?ver={$asmb->id}", 'aberta');
    expect($aberta['quorum'])->toBe(['presentes' => 2, 'ativas' => 3, 'percentual' => 66])
        ->and(collect($aberta['associadas'])->where('presente', true)->count())->toBe(2);

    // A lista enviada substitui a anterior.
    $this->post("/associacoes/assembleias/{$asmb->id}/presencas", ['contact_ids' => [$p1->contact_id]])->assertSessionHasNoErrors();
    expect(PresencaAssembleia::query()->where('assembleia_id', $asmb->id)->count())->toBe(1);
});

it('UC-ASSOCG-03 · realizada, a ata vira PDF nos documentos da associação; gerar de novo tira a anterior da lista', function () {
    $p1 = assocgAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $asmb = assocgAssembleia($this->b98, (int) $this->a98->id);
    assocgComo($this, $this->editor98);

    $this->post("/associacoes/assembleias/{$asmb->id}/ata")->assertSessionHasErrors('assembleia');
    $this->post("/associacoes/assembleias/{$asmb->id}/presencas", ['contact_ids' => [$p1->contact_id]])->assertSessionHasNoErrors();
    $this->post("/associacoes/assembleias/{$asmb->id}/realizada")->assertSessionHasNoErrors();
    expect($asmb->fresh()->situacao)->toBe('realizada');

    $this->post("/associacoes/assembleias/{$asmb->id}/ata")->assertSessionHasNoErrors()->assertRedirect(); // 500 sem erro de sessão passava calado
    $doc = DocumentoAssociacao::query()->findOrFail((int) $asmb->fresh()->ata_documento_id);
    expect($doc->tipo)->toBe('ata_assembleia')->and((int) $doc->associacao_id)->toBe((int) $this->a98->id)->and($doc->arquivo_id)->not->toBeNull();
    $this->get("/associacoes/documentos/{$doc->id}/arquivo")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $this->post("/associacoes/assembleias/{$asmb->id}/ata")->assertSessionHasNoErrors();
    expect($doc->fresh()->removido_em)->not->toBeNull()->and((int) $asmb->fresh()->ata_documento_id)->not->toBe((int) $doc->id);
});

it('UC-ASSOCG-04 · cancelada não vira realizada, e realizada não se cancela', function () {
    $c = assocgAssembleia($this->b98, (int) $this->a98->id);
    $r = assocgAssembleia($this->b98, (int) $this->a98->id, 'realizada');
    assocgComo($this, $this->editor98);

    $this->post("/associacoes/assembleias/{$c->id}/cancelar")->assertSessionHasNoErrors();
    $this->post("/associacoes/assembleias/{$c->id}/realizada")->assertSessionHasErrors('assembleia');
    $this->post("/associacoes/assembleias/{$c->id}/presencas", ['contact_ids' => []])->assertSessionHasErrors('assembleia');
    $this->post("/associacoes/assembleias/{$r->id}/cancelar")->assertSessionHasErrors('assembleia');
    expect($c->fresh()->situacao)->toBe('cancelada')->and($r->fresh()->situacao)->toBe('realizada');
});

it('UC-ASSOCG-05 · a associação 99 não vê nem altera a assembleia da 98; cada lista mostra só a sua empresa', function () {
    $asmb98 = assocgAssembleia($this->b98, (int) $this->a98->id);
    $asmb99 = assocgAssembleia($this->b99, (int) $this->a99->id);

    assocgComo($this, $this->editor99);
    expect(collect(assocgProps($this, '/associacoes/assembleias', 'assembleias'))->pluck('id')->all())->toBe([(int) $asmb99->id]);
    expect(assocgProps($this, "/associacoes/assembleias?ver={$asmb98->id}", 'aberta'))->toBeNull();
    $this->get("/associacoes/{$this->a98->id}/assembleias")->assertNotFound();
    $this->post("/associacoes/assembleias/{$asmb98->id}/presencas", ['contact_ids' => []])->assertNotFound();
    $this->post("/associacoes/assembleias/{$asmb98->id}/realizada")->assertNotFound();
    $this->post("/associacoes/assembleias/{$asmb98->id}/ata")->assertNotFound();

    assocgComo($this, $this->editor98);
    expect(collect(assocgProps($this, '/associacoes/assembleias', 'assembleias'))->pluck('id')->all())->toBe([(int) $asmb98->id]);

    // SUPERADMIN: conferência no banco.
    expect(Assembleia::withoutGlobalScopes()->find($asmb98->id)->situacao)->toBe('convocada');
});

it('UC-ASSOCG-06 · quem só tem acesso vê as assembleias, mas convocar e marcar presença respondem 403', function () {
    $asmb = assocgAssembleia($this->b98, (int) $this->a98->id);
    assocgComo($this, $this->leitor98);

    expect(assocgProps($this, '/associacoes/assembleias', 'pode_editar'))->toBeFalse();
    $this->post('/associacoes/assembleias', assocgConvocar())->assertForbidden();
    $this->post("/associacoes/assembleias/{$asmb->id}/presencas", ['contact_ids' => []])->assertForbidden();
});

it('UC-ASSOCG-07 · na empresa da associação todos veem os nomes; na empresa da plataforma (várias fichas) só quem representa abre', function () {
    $a1 = assocgAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $asmb = assocgAssembleia($this->b98, (int) $this->a98->id);
    $nome = (string) DB::table('contacts')->where('id', $a1->contact_id)->value('name');
    assocgComo($this, $this->editor98);

    $linha = collect(assocgProps($this, "/associacoes/assembleias?ver={$asmb->id}", 'aberta')['associadas'])->firstWhere('associada_id', (int) $a1->id);
    expect($linha['nome_visivel'])->toBeTrue()->and($linha['nome'])->toBe($nome);

    // Empresa legada com várias fichas = empresa da plataforma (ADR 0469): sem representar, não abre.
    // SUPERADMIN: fixture da segunda ficha na empresa do teste.
    Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Segunda Ficha '.uniqid(), 'cidade' => 'Cidade Fixture']);
    expect(assocgProps($this, "/associacoes/assembleias?ver={$asmb->id}", 'aberta'))->toBeNull();

    // SUPERADMIN: quem representa a associação abre e vê os nomes.
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $this->a98->id, 'user_id' => $this->editor98->id]);
    $linha = collect(assocgProps($this, "/associacoes/assembleias?ver={$asmb->id}", 'aberta')['associadas'])->firstWhere('associada_id', (int) $a1->id);
    expect($linha['nome_visivel'])->toBeTrue()->and($linha['nome'])->toBe($nome);
});

it('UC-ASSOCG-08 · empresa da plataforma com várias fichas diz a associação ao convocar; empresa sem ficha é recusada', function () {
    // SUPERADMIN: segunda ficha na 98 (vira empresa da plataforma) e o editor representando as duas.
    $b = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Ficha B '.uniqid(), 'cidade' => 'Cidade Fixture']);
    foreach ([$this->a98->id, $b->id] as $ficha) {
        // SUPERADMIN: vínculo representante → ficha.
        Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $ficha, 'user_id' => $this->editor98->id]);
    }
    assocgComo($this, $this->editor98);
    $this->post('/associacoes/assembleias', assocgConvocar())->assertSessionHasErrors('associacao_id');
    $this->post('/associacoes/assembleias', assocgConvocar() + ['associacao_id' => $this->a99->id])->assertSessionHasErrors('associacao_id');
    $this->post('/associacoes/assembleias', assocgConvocar() + ['associacao_id' => $b->id])->assertSessionHasNoErrors();
    expect(Assembleia::query()->where('associacao_id', $b->id)->count())->toBe(1);

    // A 99 fica sem ficha: filtro de empresa explícito, sem escopo de sessão.
    DB::table('assoc_associacoes')->where('business_id', $this->b99)->where('id', $this->a99->id)->delete();
    assocgComo($this, $this->editor99);
    $this->post('/associacoes/assembleias', assocgConvocar())->assertSessionHasErrors('assembleia');
});