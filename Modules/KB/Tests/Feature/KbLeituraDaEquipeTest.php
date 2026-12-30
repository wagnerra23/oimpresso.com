<?php

declare(strict_types=1);

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\KB\Http\Controllers\DataController;
use Modules\KB\Services\AcessoDaKb;
use Modules\KB\Services\KbRagService;

/**
 * UC-KBV2-19 — com os níveis ligados, a equipe abre a /kb só para ler.
 *
 * @covers-us US-KB-016
 *
 * Percorre as rotas de artigo, histórico, comentário, trilha, árvore e ligação. Empresa fictícia 98, adversária 99 (ADR 0358).
 */
const KB_LEITOR = ['kb.view', 'kb.softdelete', 'kb.restore', 'kb.history.view'];

function kbLeituraLimpa(): void
{
    DB::table('empresa_funcoes')->whereIn('business_id', [98, 99])->where('area', AcessoDaKb::AREA)->delete();
}

function kbLeituraLiga(int $biz = 98): void
{
    app(FuncoesDaEmpresa::class)->definir($biz, AcessoDaKb::AREA, AcessoDaKb::FUNCAO, true);
}

function kbLeituraNo(int $biz, string $slug, ?string $nivel, ?int $doc = null): int
{
    return DB::table('kb_nodes')->insertGetId(['business_id' => $biz, 'type' => $doc ? 'adr' : 'article', 'slug' => $slug, 'title' => "Titulo {$slug}", 'is_editable' => $doc === null,
        'source_doc_id' => $doc, 'status' => 'ok', 'nivel_acesso' => $nivel, 'created_at' => now(), 'updated_at' => now()]);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa de MySQL (CI ou CT 100).');
    }
    kbBootstrapSchema();
    kbCreateBusinessRow(98);
    kbCreateBusinessRow(99);
    kbLeituraLimpa();
    config(['inertia.testing.ensure_pages_exist' => false, 'cache.default' => 'array']);

    kbLeituraNo(98, 'manual', 'equipe');
    kbLeituraNo(98, 'decisao', null, kbCreateMcpDoc(98, 'adr', ['slug' => 'decisao', 'content_md' => "# D\n\nzarabatanakb16 SEGREDO-INTERNO\n"]));
    kbLeituraNo(99, 'da-outra', 'equipe');
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        kbLeituraLimpa();
        kbTeardownSchema();
    }
});

it('desligada, quem só tem kb.view ou o nível interno continua de fora', function (array $permissoes) {
    kbLeituraLiga(99);
    kbActAsUser(98, 981611, $permissoes);

    $this->get('/kb')->assertForbidden();
    $this->getJson('/kb/nodes')->assertForbidden();
    $this->getJson('/kb/nodes/manual')->assertForbidden();
})->with(['leitor' => [KB_LEITOR], 'interno' => [['documentacao.interno.ver']]]);

it('desligada, quem gerencia vê o mesmo de sempre', function () {
    kbActAsUser(98, 981612, ['jana.mcp.memory.manage', 'kb.write']);

    $this->get('/kb')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('nodes.data', 2)
        ->where('can.write', true)->where('can.favorite', true)->where('can.paths', true)->where('can.publish_path', true));
});

it('UC-KBV2-19 · ligada, a equipe lê só os manuais, na tela, na busca e pelo endereço', function () {
    kbLeituraLiga();
    kbActAsUser(98, 981611, [...KB_LEITOR, 'kb.write', 'kb.comment']);

    $r = $this->get('/kb')->assertOk();
    $r->assertInertia(fn (AssertableInertia $p) => $p->has('nodes.data', 1)->where('nodes.data.0.slug', 'manual')->where('nodes.total', 1)
        ->where('can.write', false)->where('can.favorite', false)->where('can.paths', false)->where('can.comment', false)->where('can.publish_path', false)->where('can.publish_troubleshoot', false));
    expect($r->getContent())->not->toContain('Titulo decisao');

    $this->get('/kb/v2')->assertRedirect('/kb');
    expect($this->getJson('/kb/nodes?q=Titulo')->assertOk()->getContent())->toContain('Titulo manual')->not->toContain('Titulo decisao')->not->toContain('da-outra');
    $this->getJson('/kb/nodes/manual')->assertOk();
    expect($this->getJson('/kb/nodes/decisao')->assertNotFound()->getContent())->not->toContain('Titulo decisao');
    $this->getJson('/kb/nodes/da-outra')->assertNotFound();
});

it('UC-KBV2-19 · ligada, o nível interno abre sem kb.view e lê também os documentos', function () {
    kbLeituraLiga();
    kbActAsUser(98, 981613, ['documentacao.interno.ver']);

    $this->get('/kb')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('nodes.data', 2)->where('can.write', false));
    expect($this->getJson('/kb/nodes/decisao')->assertOk()->json('content_md'))->toContain('SEGREDO-INTERNO');
    $this->putJson('/kb/nodes/manual', ['title' => 'x'])->assertForbidden();
});

it('UC-KBV2-19 · ligada, sem kb.view nem nível interno não abre', function () {
    kbLeituraLiga();
    kbActAsUser(98, 981614, ['kb.history.view']);

    $this->get('/kb')->assertForbidden();
    $this->getJson('/kb/nodes/manual')->assertForbidden();
});

it('UC-KBV2-19 · quem só lê é recusado na rota que grava, no histórico, nas trilhas e nas ligações', function (string $metodo, string $rota, array $dados) {
    kbLeituraLiga();
    $antes = fn () => DB::table('kb_nodes')->orderBy('id')->get()->toJson().DB::table('kb_comments')->count().DB::table('kb_favorites')->count().DB::table('kb_paths')->count().DB::table('kb_edges')->count();
    $foto = $antes();

    foreach ([981611 => [...KB_LEITOR, 'kb.write', 'kb.comment'], 981613 => ['documentacao.interno.ver']] as $id => $permissoes) {
        kbActAsUser(98, $id, $permissoes);
        $this->json($metodo, $rota, $dados)->assertForbidden();
    }
    expect($antes())->toBe($foto);
})->with([
    ['POST', '/kb/nodes', ['title' => 'novo']],
    ['PUT', '/kb/nodes/manual', ['title' => 'mudado']],
    ['DELETE', '/kb/nodes/manual', ['confirm' => 'CONFIRMO']],
    ['POST', '/kb/nodes/manual/restore', []],
    ['POST', '/kb/nodes/manual/reverify', []],
    ['GET', '/kb/nodes/manual/versions', []],
    ['POST', '/kb/nodes/manual/restore-version', ['version_id' => 1]],
    ['POST', '/kb/nodes/manual/favorite', []],
    ['POST', '/kb/nodes/manual/comments', ['block_idx' => 0, 'text' => 'oi']],
    ['DELETE', '/kb/comments/1', []],
    ['GET', '/kb/paths', []],
    ['POST', '/kb/paths', ['title' => 't']],
    ['GET', '/kb/paths/x', []],
    ['PUT', '/kb/paths/x', ['title' => 't']],
    ['GET', '/kb/decision-trees', []],
    ['POST', '/kb/decision-trees', ['title' => 't']],
    ['GET', '/kb/decision-trees/x', []],
    ['PUT', '/kb/decision-trees/x', ['title' => 't']],
    ['GET', '/kb/edges', []],
    ['POST', '/kb/edges', []],
    ['DELETE', '/kb/edges/1', []],
]);

it('a IA só usa o documento interno para quem o vê', function () {
    kbLeituraLiga();
    $rag = new KbRagService;
    $fontes = new ReflectionMethod(KbRagService::class, 'buscarFontes');
    $equipe = kbActAsUser(98, 981611, KB_LEITOR);
    $interno = kbActAsUser(98, 981613, ['documentacao.interno.ver']);

    expect($fontes->invoke($rag, 'zarabatanakb16', 98, $equipe)->all())->toBe([])
        ->and($fontes->invoke($rag, 'zarabatanakb16', 98, null)->all())->toBe([])
        ->and($fontes->invoke($rag, 'zarabatanakb16', 98, $interno)->pluck('slug')->all())->toBe(['decisao'])
        ->and(fn () => $rag->summarize('decisao', 98, $equipe))->toThrow(InvalidArgumentException::class);
});

it('o item do menu aparece para quem a rota deixa entrar', function (bool $ligada, bool $pacote, array $permissoes, bool $aparece) {
    if ($ligada) {
        kbLeituraLiga();
    }
    $this->mock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')->andReturn($pacote));
    kbActAsUser(98, 981615, $permissoes);
    $menu = Menu::create('admin-sidebar-menu', fn () => null);
    (new DataController)->modifyAdminMenu();

    expect(collect($menu->toArray())->isNotEmpty())->toBe($aparece);
})->with([
    'desligada, leitor' => [false, true, KB_LEITOR, false],
    'desligada, quem gerencia' => [false, true, ['jana.mcp.memory.manage'], true],
    'ligada, leitor' => [true, true, KB_LEITOR, true],
    'ligada, interno' => [true, true, ['documentacao.interno.ver'], true],
    'ligada, sem permissão' => [true, true, [], false],
    'ligada, fora do pacote' => [true, false, KB_LEITOR, false],
]);

it('kb:niveis não liga empresa sem a Base de Conhecimento no pacote, mas desliga', function () {
    $this->mock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')->with(98, 'kb_module', 'superadmin_package')->andReturn(false));
    $ligado = fn () => app(AcessoDaKb::class)->ligado(98);

    expect(Artisan::call('kb:niveis', ['--business' => 98, '--ligar' => true, '--apply' => true]))->toBe(1)
        ->and(Artisan::output())->toContain('kb_module')
        ->and($ligado())->toBeFalse()
        ->and(Artisan::call('kb:niveis', ['--business' => 98]))->toBe(0);

    kbLeituraLiga();
    expect(Artisan::call('kb:niveis', ['--business' => 98, '--desligar' => true, '--apply' => true]))->toBe(0)
        ->and($ligado())->toBeFalse();
});

it('kb:niveis mostra hoje e depois; só liga e desliga com --apply', function () {
    $this->mock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')->andReturn(true));
    kbActAsUser(98, 981611, KB_LEITOR);
    kbActAsUser(98, 981612, ['jana.mcp.memory.manage']);
    DB::table('users')->whereIn('id', [981611, 981612])->update(['status' => 'active', 'allow_login' => 1, 'user_type' => 'user']);
    $ligado = fn () => app(AcessoDaKb::class)->ligado(98);

    expect(Artisan::call('kb:niveis', ['--business' => 98, '--ligar' => true]))->toBe(0);
    expect(Artisan::output())->toContain('níveis desligados')->toContain('Nada foi gravado')
        ->toMatch('/981611 \S+\s*\|\s*TOTAL\s*\|\s*0\s*\|\s*1\s*\|/')
        ->toMatch('/981612 \S+\s*\|\s*TOTAL\s*\|\s*2\s*\|\s*2\s*\|/')
        ->toMatch('/Atendimento\s*\|\s*Artigos\s*\|\s*1\s*\|\s*1\s*\|/')
        ->and($ligado())->toBeFalse();

    Artisan::call('kb:niveis', ['--business' => 98, '--ligar' => true, '--apply' => true]);
    expect($ligado())->toBeTrue()->and(app(AcessoDaKb::class)->ligado(99))->toBeFalse();
    Artisan::call('kb:niveis', ['--business' => 98, '--desligar' => true, '--apply' => true]);
    expect($ligado())->toBeFalse()
        ->and(Artisan::call('kb:niveis'))->toBe(1)
        ->and(Artisan::call('kb:niveis', ['--business' => 98, '--ligar' => true, '--desligar' => true, '--apply' => true]))->toBe(1);
});
