<?php

declare(strict_types=1);
// @covers-us US-CAPT-002
// @covers-us US-CAPT-008
// Cobre UC-CAPTF-00..04 (Fontes.casos.md) e UC-CAPTP-00..07 (Projetos.casos.md),
// em Modules/Captacao/Resources/js/Pages/Captacao/.

use App\Facades\Menu;
use App\Services\LegacyMenuAdapter;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Captacao\Entities\Aporte;
use Modules\Captacao\Entities\Emenda;
use Modules\Captacao\Entities\Fonte;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Http\Controllers\DataController;
use Modules\Captacao\Services\CaptacaoAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Fontes e projetos (US-CAPT-002 · ADR 0452 onda 2). Tenant 98 contra o 99 (ADR 0358). Nomes,
 * CNPJ e valores são fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_projetos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Captacao (ADR 0358).');
    }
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

function capt2Como($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Props deferidas da tela, como o cliente Inertia pede (partial reload). */
function capt2Props($t, string $url, string $componente, string $prop): array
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

    return (array) $r->json('props.'.$prop);
}

function capt2Fonte(int $biz, string $nome = 'Fonte Fixture'): Fonte
{
    // SUPERADMIN: fixture grava na empresa do teste; o escopo é provado nos asserts.
    return Fonte::withoutGlobalScopes()->create(['business_id' => $biz, 'tipo' => 'edital', 'nome' => $nome.' '.uniqid()]);
}

function capt2Projeto(int $biz, string $situacao = 'ideia'): Projeto
{
    // SUPERADMIN: idem.
    return Projeto::withoutGlobalScopes()->create([
        'business_id' => $biz, 'titulo' => 'Projeto Fixture '.uniqid(), 'proponente_nome' => 'Proponente Fixture',
        'tipo' => 'outro', 'situacao' => $situacao, 'situacao_desde' => '2026-01-10',
    ]);
}

function capt2Contato(int $biz, int $criadoPor): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Lider Fixture '.uniqid(),
        'mobile' => '4890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
        'contact_status' => 'active', 'created_by' => $criadoPor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** CNPJ fictício gerado por chamada, com dígitos verificadores certos (nunca literal no repo). */
function capt2Cnpj(bool $digitoErrado = false): string
{
    $n = array_map('intval', str_split(str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT).'0001'));
    foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
        $soma = 0;
        foreach ($pesos as $i => $peso) {
            $soma += $n[$i] * $peso;
        }
        $resto = $soma % 11;
        $n[] = $resto < 2 ? 0 : 11 - $resto;
    }
    if ($digitoErrado) {
        $n[13] = ($n[13] + 1) % 10;
    }
    $d = implode('', $n);

    return substr($d, 0, 2).'.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-'.substr($d, 12, 2);
}

function capt2Menu($t, $user): string
{
    capt2Como($t, $user);
    Menu::create('admin-sidebar-menu', fn ($m) => $m);
    (new DataController())->modifyAdminMenu();

    return (string) json_encode((new LegacyMenuAdapter())->build(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
// ── Fontes ─────────────────────────────────────────────────────────────────

it('UC-CAPTF-00 · UC-CAPTP-00 · o dropdown "Captação" leva a projetos e fontes, e some sem o pacote', function () {
    $menu = capt2Menu($this, $this->leitor98);
    expect($menu)->toContain('/captacao/projetos')->toContain('/captacao/fontes');

    // Controle negativo: mesma pessoa, empresa sem o pacote.
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    app()->instance(ModuleUtil::class, $fake);
    $semPacote = capt2Menu($this, $this->leitor98);
    expect($semPacote)->not->toContain('/captacao/projetos')->not->toContain('/captacao/fontes');
    $this->get('/captacao/fontes')->assertForbidden();
});

it('UC-CAPTF-01 · cadastra fonte do tipo emenda parlamentar e ela aparece na lista', function () {
    capt2Como($this, $this->editor98);
    $nome = 'Emenda Fixture '.uniqid();

    $this->post('/captacao/fontes', [
        'tipo' => 'emenda_parlamentar', 'nome' => $nome, 'orgao' => 'Gabinete Fixture',
        'inscricao_ate' => '2027-03-31', 'business_id' => $this->b99,
    ])->assertSessionHasNoErrors()->assertRedirect('/captacao/fontes');

    $fonte = Fonte::query()->where('nome', $nome)->firstOrFail();
    expect((int) $fonte->business_id)->toBe($this->b98)
        ->and($fonte->tipo)->toBe('emenda_parlamentar')
        ->and($fonte->ativa)->toBeTrue();

    $lista = capt2Props($this, '/captacao/fontes?tipo=emenda_parlamentar', 'Captacao/Fontes', 'fontes');
    expect(collect($lista)->pluck('nome')->all())->toContain($nome)
        ->and(collect($lista)->pluck('tipo')->unique()->values()->all())->toBe(['emenda_parlamentar']);
});

it('UC-CAPTF-02 · empresa 99 não vê nem edita fonte da 98; o nome é único só dentro da empresa', function () {
    $f98 = capt2Fonte($this->b98, 'Fonte da 98');

    capt2Como($this, $this->editor99);
    $lista = capt2Props($this, '/captacao/fontes', 'Captacao/Fontes', 'fontes');
    expect(collect($lista)->pluck('id')->all())->not->toContain((int) $f98->id);
    $this->put('/captacao/fontes/'.$f98->id, ['tipo' => 'fundo', 'nome' => 'Invadida'])->assertNotFound();
    expect(Fonte::withoutGlobalScopes()->find($f98->id)->nome)->toBe($f98->nome); // SUPERADMIN: conferência

    // O mesmo nome na 99 é outra fonte; repetir dentro da mesma empresa é recusado.
    $this->post('/captacao/fontes', ['tipo' => 'edital', 'nome' => $f98->nome])->assertSessionHasNoErrors();
    $this->post('/captacao/fontes', ['tipo' => 'edital', 'nome' => $f98->nome])->assertSessionHasErrors('nome');
});

it('UC-CAPTF-03 · quem só tem acesso vê a lista, mas cadastrar e editar respondem 403', function () {
    $f = capt2Fonte($this->b98);
    capt2Como($this, $this->leitor98);

    expect(capt2Props($this, '/captacao/fontes', 'Captacao/Fontes', 'fontes'))->not->toBeEmpty();
    $this->post('/captacao/fontes', ['tipo' => 'edital', 'nome' => 'Sem permissão'])->assertForbidden();
    $this->put('/captacao/fontes/'.$f->id, ['tipo' => 'edital', 'nome' => 'Sem permissão'])->assertForbidden();
});

it('UC-CAPTF-04 · tipo fora da lista é recusado e desativar não apaga a fonte', function () {
    capt2Como($this, $this->editor98);
    $this->post('/captacao/fontes', ['tipo' => 'loteria', 'nome' => 'Tipo inválido'])->assertSessionHasErrors('tipo');

    $f = capt2Fonte($this->b98);
    $this->put('/captacao/fontes/'.$f->id, ['tipo' => 'edital', 'nome' => $f->nome, 'ativa' => false])->assertSessionHasNoErrors();
    expect(Fonte::query()->find($f->id))->not->toBeNull()->and(Fonte::query()->find($f->id)->ativa)->toBeFalse();
});
// ── Projetos ───────────────────────────────────────────────────────────────

it('UC-CAPTP-01 · cadastra projeto de grupo sem CNPJ, que nasce como ideia com a data de hoje', function () {
    capt2Como($this, $this->editor98);
    $titulo = 'Projeto Grupo Fixture '.uniqid();

    $this->post('/captacao/projetos', [
        'titulo' => $titulo, 'proponente_nome' => 'Grupo em formação Fixture', 'proponente_cnpj' => null,
        'tipo' => 'emenda_parlamentar', 'area' => 'saude', 'situacao' => 'encerrado', 'business_id' => $this->b99,
    ])->assertSessionHasNoErrors()->assertRedirect('/captacao/projetos');

    $p = Projeto::query()->where('titulo', $titulo)->firstOrFail();
    expect((int) $p->business_id)->toBe($this->b98)
        ->and($p->proponente_cnpj)->toBeNull()
        ->and($p->situacao)->toBe('ideia')
        ->and($p->situacao_desde?->toDateString())->toBe(now()->toDateString())
        ->and((int) $p->created_by)->toBe((int) $this->editor98->id);

    $lista = capt2Props($this, '/captacao/projetos', 'Captacao/Projetos', 'projetos');
    expect(collect($lista)->pluck('titulo')->all())->toContain($titulo);
});

it('UC-CAPTP-02 · CNPJ do proponente com dígito errado é recusado; o válido é aceito', function () {
    capt2Como($this, $this->editor98);
    $base = ['proponente_nome' => 'Associação Fixture', 'tipo' => 'edital_estadual'];

    $valido = capt2Cnpj();
    $this->post('/captacao/projetos', $base + ['titulo' => 'CNPJ errado', 'proponente_cnpj' => capt2Cnpj(true)])
        ->assertSessionHasErrors('proponente_cnpj');
    $this->post('/captacao/projetos', $base + ['titulo' => 'CNPJ certo', 'proponente_cnpj' => $valido])
        ->assertSessionHasNoErrors();
    expect(Projeto::query()->where('titulo', 'CNPJ errado')->exists())->toBeFalse()
        ->and(Projeto::query()->where('titulo', 'CNPJ certo')->value('proponente_cnpj'))->toBe($valido);
});

it('UC-CAPTP-03 · líder tem de ser contato da empresa da sessão (D8)', function () {
    $lider98 = capt2Contato($this->b98, (int) $this->editor98->id);
    $lider99 = capt2Contato($this->b99, (int) $this->editor99->id);
    capt2Como($this, $this->editor98);
    $base = ['proponente_nome' => 'Associação Fixture', 'tipo' => 'outro'];

    $this->post('/captacao/projetos', $base + ['titulo' => 'Líder de fora', 'lider_contact_id' => $lider99])
        ->assertSessionHasErrors('lider_contact_id');
    $this->post('/captacao/projetos', $base + ['titulo' => 'Líder da casa '.$lider98, 'lider_contact_id' => $lider98])
        ->assertSessionHasNoErrors();

    $lista = collect(capt2Props($this, '/captacao/projetos', 'Captacao/Projetos', 'projetos'));
    $linha = $lista->firstWhere('lider_contact_id', $lider98);
    expect($linha)->not->toBeNull()->and($linha['lider'])->toStartWith('Lider Fixture');

    // A busca do líder só devolve contatos da empresa da sessão.
    $ids = collect($this->getJson('/captacao/projetos/contatos?q=Lider%20Fixture')->assertOk()->json('contatos'))->pluck('id')->all();
    expect($ids)->toContain($lider98)->not->toContain($lider99);
});

it('UC-CAPTP-04 · mudar a situação grava a data; repetir não mexe; fora da lista é recusado', function () {
    $p = capt2Projeto($this->b98, 'ideia');
    capt2Como($this, $this->editor98);

    $this->post("/captacao/projetos/{$p->id}/situacao", ['situacao' => 'inscrito'])->assertSessionHasNoErrors();
    $p->refresh();
    expect($p->situacao)->toBe('inscrito')->and($p->situacao_desde?->toDateString())->toBe(now()->toDateString());

    DB::table('captacao_projetos')->where('id', $p->id)->update(['situacao_desde' => '2026-02-01']);
    $this->post("/captacao/projetos/{$p->id}/situacao", ['situacao' => 'inscrito'])->assertSessionHasNoErrors();
    expect($p->refresh()->situacao_desde?->toDateString())->toBe('2026-02-01');

    $this->post("/captacao/projetos/{$p->id}/situacao", ['situacao' => 'arquivado'])->assertSessionHasErrors('situacao');
    expect($p->refresh()->situacao)->toBe('inscrito');
});

it('UC-CAPTP-05 · empresa 99 não vê, não edita e não muda a situação de projeto da 98', function () {
    $p98 = capt2Projeto($this->b98);
    capt2Como($this, $this->editor99);

    $lista = capt2Props($this, '/captacao/projetos', 'Captacao/Projetos', 'projetos');
    expect(collect($lista)->pluck('id')->all())->not->toContain((int) $p98->id);
    $this->put('/captacao/projetos/'.$p98->id, ['titulo' => 'Invadido', 'proponente_nome' => 'X', 'tipo' => 'outro'])->assertNotFound();
    $this->post("/captacao/projetos/{$p98->id}/situacao", ['situacao' => 'encerrado'])->assertNotFound();

    // SUPERADMIN: conferência direta no banco de que nada mudou.
    $lido = Projeto::withoutGlobalScopes()->find($p98->id);
    expect($lido->titulo)->toBe($p98->titulo)->and($lido->situacao)->toBe('ideia');
});

it('UC-CAPTP-06 · quem só tem acesso vê a lista; gravar, mudar situação e buscar líder respondem 403', function () {
    $p = capt2Projeto($this->b98);
    capt2Como($this, $this->leitor98);

    expect(capt2Props($this, '/captacao/projetos', 'Captacao/Projetos', 'projetos'))->not->toBeEmpty();
    $this->post('/captacao/projetos', ['titulo' => 'X', 'proponente_nome' => 'X', 'tipo' => 'outro'])->assertForbidden();
    $this->put('/captacao/projetos/'.$p->id, ['titulo' => 'X', 'proponente_nome' => 'X', 'tipo' => 'outro'])->assertForbidden();
    $this->post("/captacao/projetos/{$p->id}/situacao", ['situacao' => 'inscrito'])->assertForbidden();
    $this->getJson('/captacao/projetos/contatos')->assertForbidden();
});

it('UC-CAPTP-07 · valores voltam como número, sem texto de moeda, e negativo é recusado', function () {
    capt2Como($this, $this->editor98);
    $titulo = 'Projeto Valor Fixture '.uniqid();
    $base = ['proponente_nome' => 'Associação Fixture', 'tipo' => 'lei_incentivo'];

    $this->post('/captacao/projetos', $base + ['titulo' => 'Negativo', 'valor_solicitado' => -1])->assertSessionHasErrors('valor_solicitado');
    $this->post('/captacao/projetos', $base + [
        'titulo' => $titulo, 'valor_solicitado' => 12345.67, 'valor_aprovado' => 10000,
        'execucao_inicio' => '2027-02-01', 'execucao_fim' => '2027-01-01',
    ])->assertSessionHasErrors('execucao_fim');
    $this->post('/captacao/projetos', $base + [
        'titulo' => $titulo, 'valor_solicitado' => 12345.67, 'valor_aprovado' => 10000,
        'execucao_inicio' => '2027-02-01', 'execucao_fim' => '2027-12-31',
    ])->assertSessionHasNoErrors();

    $linha = collect(capt2Props($this, '/captacao/projetos', 'Captacao/Projetos', 'projetos'))->firstWhere('titulo', $titulo);
    expect($linha['valor_solicitado'])->toEqual(12345.67)
        ->and($linha['valor_aprovado'])->toEqual(10000.0)
        ->and(is_string($linha['valor_solicitado']))->toBeFalse();
});
// ── Tudo ligado (US-CAPT-008) ──────────────────────────────────────────────

/** Aporte e emenda de fixture, ligados ao projeto e à fonte. Valores fictícios. */
function capt2Ligar(int $biz, Projeto $p, Fonte $f, bool $aporteRemovido = false): void
{
    // SUPERADMIN: fixture grava na empresa do teste; o escopo é provado nos asserts.
    Aporte::withoutGlobalScopes()->create([
        'business_id' => $biz, 'projeto_id' => $p->id, 'fonte_id' => $f->id, 'natureza' => 'financeiro',
        'valor' => 10, 'recebido_em' => now()->toDateString(),
        'removido_em' => $aporteRemovido ? now() : null, 'removido_motivo' => $aporteRemovido ? 'lançado em duplicidade' : null,
    ]);
    // SUPERADMIN: idem.
    Emenda::withoutGlobalScopes()->create([
        'business_id' => $biz, 'numero' => (string) random_int(1000, 999999), 'ano' => 2026, 'deputado_nome' => 'Deputado Fixture',
        'beneficiaria_tipo' => 'entidade', 'beneficiaria_nome' => 'Entidade Fixture', 'valor_indicado' => 10,
        'situacao' => 'indicada', 'projeto_id' => $p->id, 'fonte_id' => $f->id,
    ]);
}

it('UC-CAPTP-08 · projeto se liga a uma fonte da mesma empresa; a de outra empresa é recusada; a lista filtra pela fonte', function () {
    $f98 = capt2Fonte($this->b98, 'Edital Ligado');
    $f99 = capt2Fonte($this->b99, 'Edital Alheio');
    capt2Como($this, $this->editor98);
    $base = ['proponente_nome' => 'Associação Fixture', 'tipo' => 'edital_estadual'];

    $this->post('/captacao/projetos', $base + ['titulo' => 'Fonte de fora', 'fonte_id' => $f99->id])->assertSessionHasErrors('fonte_id');
    $titulo = 'Projeto Ligado '.uniqid();
    $this->post('/captacao/projetos', $base + ['titulo' => $titulo, 'fonte_id' => $f98->id])->assertSessionHasNoErrors();
    $p = Projeto::query()->where('titulo', $titulo)->firstOrFail();
    expect((int) $p->fonte_id)->toBe((int) $f98->id)->and($p->fonte->nome)->toBe($f98->nome);

    $outro = capt2Projeto($this->b98);
    $lista = collect(capt2Props($this, '/captacao/projetos?fonte='.$f98->id, 'Captacao/Projetos', 'projetos'));
    expect($lista->pluck('id')->all())->toContain((int) $p->id)->not->toContain((int) $outro->id)
        ->and($lista->firstWhere('id', (int) $p->id)['fonte'])->toBe($f98->nome);

    // Fonte de outra empresa no filtro é ignorada: a lista não esvazia nem vaza.
    $todas = collect(capt2Props($this, '/captacao/projetos?fonte='.$f99->id, 'Captacao/Projetos', 'projetos'));
    expect($todas->pluck('id')->all())->toContain((int) $outro->id);
});

it('UC-CAPTP-09 · a lista de projetos conta os aportes na lista e as emendas ligadas', function () {
    $f = capt2Fonte($this->b98);
    $p = capt2Projeto($this->b98);
    capt2Ligar($this->b98, $p, $f);
    capt2Ligar($this->b98, $p, $f, aporteRemovido: true);
    capt2Como($this, $this->leitor98);

    $linha = collect(capt2Props($this, '/captacao/projetos', 'Captacao/Projetos', 'projetos'))->firstWhere('id', (int) $p->id);
    expect($linha['aportes'])->toBe(1)->and($linha['emendas'])->toBe(2);
});

it('UC-CAPTF-05 · a fonte mostra quantos projetos, aportes na lista e emendas estão ligados a ela', function () {
    $f = capt2Fonte($this->b98);
    $p = capt2Projeto($this->b98);
    DB::table('captacao_projetos')->where('id', $p->id)->update(['fonte_id' => $f->id]);
    capt2Ligar($this->b98, $p, $f);
    capt2Ligar($this->b98, $p, $f, aporteRemovido: true);
    capt2Como($this, $this->leitor98);

    $linha = collect(capt2Props($this, '/captacao/fontes', 'Captacao/Fontes', 'fontes'))->firstWhere('id', (int) $f->id);
    expect($linha['projetos'])->toBe(1)->and($linha['aportes'])->toBe(1)->and($linha['emendas'])->toBe(2);
});

it('UC-CAPTE-07 · emendas filtram pelo projeto e pela fonte de origem; id de outra empresa não filtra', function () {
    $f = capt2Fonte($this->b98);
    $p = capt2Projeto($this->b98);
    $solta = capt2Projeto($this->b98);
    capt2Ligar($this->b98, $p, $f);
    capt2Ligar($this->b98, $solta, capt2Fonte($this->b98));
    $p99 = capt2Projeto($this->b99);
    capt2Como($this, $this->leitor98);

    $doProjeto = collect(capt2Props($this, '/captacao/emendas?projeto='.$p->id, 'Captacao/Emendas', 'emendas'));
    expect($doProjeto->pluck('projeto_id')->unique()->values()->all())->toBe([(int) $p->id]);
    $daFonte = collect(capt2Props($this, '/captacao/emendas?fonte='.$f->id, 'Captacao/Emendas', 'emendas'));
    expect($daFonte->pluck('fonte_id')->unique()->values()->all())->toBe([(int) $f->id]);

    $ignorado = collect(capt2Props($this, '/captacao/emendas?projeto='.$p99->id, 'Captacao/Emendas', 'emendas'));
    expect($ignorado->pluck('projeto_id')->unique()->all())->toContain((int) $p->id, (int) $solta->id);
});