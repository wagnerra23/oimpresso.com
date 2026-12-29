<?php

declare(strict_types=1);
// @covers-us US-CAPT-013

// Cobre UC-EDITAI-00..05 (Editais.casos.md), em Modules/Captacao/Resources/js/Pages/Captacao/.

use App\Facades\Menu;
use App\Services\LegacyMenuAdapter;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Captacao\Entities\EditalDoCatalogo;
use Modules\Captacao\Entities\PaginaDeEditais;
use Modules\Captacao\Http\Controllers\DataController;
use Modules\Captacao\Services\CaptacaoAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Catálogo comum de editais — tela da plataforma (US-CAPT-013 · ADR 0504 onda 3). Só superadmin:
 * superadmin = username em `constants.administrator_usernames` (Gate::before). O dono da empresa
 * com `captacao.access` + `captacao.editar` é o controle negativo. Tenant 98 (ADR 0358). Editais e
 * páginas fictícios em domínio .test.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_editais_catalogo')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Captacao (ADR 0358).');
    }
    $this->t98 = $this->seededTenant();
    $b98 = (int) $this->t98->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === CaptacaoAcesso::PACOTE && (int) $biz === $b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->dono = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR], $this->t98);
    $this->plataforma = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO], $this->t98);
    config(['constants.administrator_usernames' => (string) $this->plataforma->username]);
});

function edCatComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function edCatProps($t, string $url, string $prop): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Captacao/Editais',
        'X-Inertia-Partial-Data' => $prop,
    ])->get($url);
    $r->assertOk();

    return (array) $r->json('props.'.$prop);
}

function edCatEdital(string $situacao = EditalDoCatalogo::PENDENTE, array $extra = []): EditalDoCatalogo
{
    return EditalDoCatalogo::query()->create(array_merge([
        'origem' => EditalDoCatalogo::ROBO, 'origem_id' => hash('sha256', uniqid('ed', true)),
        'situacao' => $situacao, 'tipo' => 'edital', 'titulo' => 'Edital Fixture '.uniqid(),
        'link' => 'https://editais.exemplo.test/'.uniqid().'.pdf',
    ], $extra));
}

function edCatMenu($t, $user): string
{
    edCatComo($t, $user);
    Menu::create('admin-sidebar-menu', fn ($m) => $m);
    (new DataController())->modifyAdminMenu();

    return (string) json_encode((new LegacyMenuAdapter())->build(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

it('UC-EDITAI-00 · a aba "Catálogo de editais" aparece só para superadmin', function () {
    expect(edCatMenu($this, $this->plataforma))->toContain('/captacao/editais');

    // Controle negativo: dono da empresa, mesmo pacote, sem superadmin.
    $dono = edCatMenu($this, $this->dono);
    expect($dono)->toContain('/captacao/fontes')->not->toContain('/captacao/editais');
});

it('UC-EDITAI-01 · a fila mostra só a situação escolhida, com a contagem', function () {
    $pendente = edCatEdital();
    $publicado = edCatEdital(EditalDoCatalogo::PUBLICADO);
    edCatComo($this, $this->plataforma);

    $ids = array_column(edCatProps($this, '/captacao/editais', 'editais'), 'id');
    expect($ids)->toContain($pendente->id)->not->toContain($publicado->id);

    $ids = array_column(edCatProps($this, '/captacao/editais?situacao=publicado', 'editais'), 'id');
    expect($ids)->toContain($publicado->id)->not->toContain($pendente->id);

    $contagem = edCatProps($this, '/captacao/editais', 'contagem');
    expect($contagem['pendente'])->toBeGreaterThanOrEqual(1)->and($contagem['publicado'])->toBeGreaterThanOrEqual(1);
});

it('UC-EDITAI-02 · conferir corrige o título, publica e guarda quem revisou; recusar também', function () {
    $e = edCatEdital();
    edCatComo($this, $this->plataforma);

    $this->put("/captacao/editais/{$e->id}", [
        'titulo' => 'Título conferido', 'link' => $e->link, 'inscricao_ate' => '2027-03-31', 'situacao' => 'publicado',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $e->refresh();
    expect($e->situacao)->toBe(EditalDoCatalogo::PUBLICADO)
        ->and($e->titulo)->toBe('Título conferido')
        ->and((int) $e->revisado_por)->toBe((int) $this->plataforma->id)
        ->and($e->revisado_em)->not->toBeNull();

    $outro = edCatEdital();
    $this->put("/captacao/editais/{$outro->id}", ['titulo' => $outro->titulo, 'situacao' => 'recusado'])->assertSessionHasNoErrors();
    expect($outro->fresh()->situacao)->toBe(EditalDoCatalogo::RECUSADO);

    $this->put("/captacao/editais/{$outro->id}", ['titulo' => $outro->titulo, 'situacao' => 'apagado'])->assertSessionHasErrors('situacao');
});

it('UC-EDITAI-03 · edital digitado entra publicado, e sem título é recusado', function () {
    edCatComo($this, $this->plataforma);
    $titulo = 'Edital digitado '.uniqid();

    $this->post('/captacao/editais', ['titulo' => $titulo, 'link' => 'https://editais.exemplo.test/digitado.pdf', 'valor_maximo' => 80000.5])
        ->assertSessionHasNoErrors()->assertRedirect('/captacao/editais?situacao=publicado');

    $e = EditalDoCatalogo::query()->where('titulo', $titulo)->sole();
    expect($e->situacao)->toBe(EditalDoCatalogo::PUBLICADO)
        ->and($e->origem)->toBe(EditalDoCatalogo::MANUAL)
        ->and((string) $e->valor_maximo)->toBe('80000.50');

    $this->post('/captacao/editais', ['titulo' => ' '])->assertSessionHasErrors('titulo');
});

it('UC-EDITAI-04 · página nova não repete endereço, recusa sem http e pausa', function () {
    edCatComo($this, $this->plataforma);
    $url = 'https://editais.exemplo.test/pagina-'.uniqid();

    $this->post('/captacao/editais/paginas', ['nome' => 'Secretaria Fictícia', 'url' => $url])->assertSessionHasNoErrors();
    $this->post('/captacao/editais/paginas', ['nome' => 'De novo', 'url' => $url])->assertSessionHasErrors('url');
    $this->post('/captacao/editais/paginas', ['nome' => 'Sem protocolo', 'url' => 'editais.exemplo.test/x'])->assertSessionHasErrors('url');

    $p = PaginaDeEditais::query()->where('url', $url)->sole();
    $this->put("/captacao/editais/paginas/{$p->id}", ['ativa' => false])->assertSessionHasNoErrors();
    expect($p->fresh()->ativa)->toBeFalse();

    $nomes = array_column(edCatProps($this, '/captacao/editais', 'paginas'), 'nome');
    expect($nomes)->toContain('Secretaria Fictícia');
});

it('UC-EDITAI-05 · dono da empresa toma 403 em ler e gravar, e nada muda', function () {
    $e = edCatEdital();
    edCatComo($this, $this->dono);

    $this->get('/captacao/editais')->assertForbidden();
    $this->put("/captacao/editais/{$e->id}", ['titulo' => 'Invasão', 'situacao' => 'publicado'])->assertForbidden();
    $this->post('/captacao/editais', ['titulo' => 'Invasão'])->assertForbidden();
    $this->post('/captacao/editais/paginas', ['nome' => 'Invasão', 'url' => 'https://editais.exemplo.test/invasao'])->assertForbidden();

    expect($e->fresh()->situacao)->toBe(EditalDoCatalogo::PENDENTE)
        ->and(EditalDoCatalogo::query()->where('titulo', 'Invasão')->exists())->toBeFalse();
});
