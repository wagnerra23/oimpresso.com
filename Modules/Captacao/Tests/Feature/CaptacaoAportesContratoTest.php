<?php

declare(strict_types=1);
// @covers-us US-CAPT-003
// Cobre UC-CAPTA-00..06 (Aportes.casos.md), em Modules/Captacao/Resources/js/Pages/Captacao/.

use App\Facades\Menu;
use App\Services\LegacyMenuAdapter;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Captacao\Entities\Aporte;
use Modules\Captacao\Entities\Fonte;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Http\Controllers\DataController;
use Modules\Captacao\Services\CaptacaoAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Aportes (US-CAPT-003 · ADR 0452 onda 3). Tenant 98 contra o 99 (ADR 0358). Nomes e valores
 * são fictícios. O total captado segue a regra mestre de valor: dupla prova (soma do servidor
 * contra a soma das linhas) e antes→depois (lançar soma, retirar volta ao que era).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_aportes')) {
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

function capt3Como($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Props deferidas da tela, como o cliente Inertia pede (partial reload). */
function capt3Props($t, string $url, string $prop): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Captacao/Aportes',
        'X-Inertia-Partial-Data' => $prop,
    ])->get($url);
    $r->assertOk();

    return (array) $r->json('props.'.$prop);
}

function capt3Projeto(int $biz, ?float $aprovado = null): Projeto
{
    // SUPERADMIN: fixture grava na empresa do teste; o escopo é provado nos asserts.
    return Projeto::withoutGlobalScopes()->create([
        'business_id' => $biz, 'titulo' => 'Projeto Aporte Fixture '.uniqid(), 'proponente_nome' => 'Proponente Fixture',
        'tipo' => 'outro', 'situacao' => 'captando', 'situacao_desde' => '2026-01-10', 'valor_aprovado' => $aprovado,
    ]);
}

function capt3Fonte(int $biz): Fonte
{
    // SUPERADMIN: idem.
    return Fonte::withoutGlobalScopes()->create(['business_id' => $biz, 'tipo' => 'doacao_pj', 'nome' => 'Fonte Aporte Fixture '.uniqid()]);
}

function capt3Contato(int $biz, int $criadoPor): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Doador Fixture '.uniqid(),
        'mobile' => '4890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
        'contact_status' => 'active', 'created_by' => $criadoPor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Resumo do projeto na tela (a conta do servidor). */
function capt3Resumo($t, int $projetoId): array
{
    $linha = collect(capt3Props($t, '/captacao/aportes?projeto='.$projetoId, 'resumo'))->firstWhere('projeto_id', $projetoId);

    return $linha ?? ['captado' => 0.0, 'dinheiro' => 0.0, 'horas' => 0.0, 'quantos' => 0, 'aprovado' => null];
}

it('UC-CAPTA-00 · o dropdown "Captação" leva a aportes, e sem o pacote o item some e a rota responde 403', function () {
    capt3Como($this, $this->leitor98);
    Menu::create('admin-sidebar-menu', fn ($m) => $m);
    (new DataController())->modifyAdminMenu();
    expect((string) json_encode((new LegacyMenuAdapter())->build(), JSON_UNESCAPED_SLASHES))->toContain('/captacao/aportes');

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    app()->instance(ModuleUtil::class, $fake);
    Menu::create('admin-sidebar-menu', fn ($m) => $m);
    (new DataController())->modifyAdminMenu();
    expect((string) json_encode((new LegacyMenuAdapter())->build(), JSON_UNESCAPED_SLASHES))->not->toContain('/captacao/aportes');
    $this->get('/captacao/aportes')->assertForbidden();
});

it('UC-CAPTA-01 · lança aporte em dinheiro na empresa da sessão, com fonte e doador, e ele aparece na lista como número', function () {
    $p = capt3Projeto($this->b98, 5000);
    $f = capt3Fonte($this->b98);
    $doador = capt3Contato($this->b98, (int) $this->editor98->id);
    capt3Como($this, $this->editor98);

    $this->post('/captacao/aportes', [
        'projeto_id' => $p->id, 'natureza' => 'financeiro', 'fonte_id' => $f->id, 'contact_id' => $doador,
        'valor' => 1234.56, 'recebido_em' => now()->toDateString(), 'business_id' => $this->b99,
    ])->assertSessionHasNoErrors()->assertRedirect('/captacao/aportes?projeto='.$p->id);

    $a = Aporte::query()->where('projeto_id', $p->id)->firstOrFail();
    expect((int) $a->business_id)->toBe($this->b98)->and((int) $a->contact_id)->toBe($doador);

    $linha = collect(capt3Props($this, '/captacao/aportes?projeto='.$p->id, 'aportes'))->firstWhere('id', (int) $a->id);
    expect($linha['valor'])->toEqual(1234.56)
        ->and(is_string($linha['valor']))->toBeFalse()
        ->and($linha['fonte'])->toBe($f->nome)
        ->and($linha['doador'])->toStartWith('Doador Fixture')
        ->and($linha['natureza'])->toBe('financeiro');
});

it('UC-CAPTA-02 · horas de voluntário pedem horas e descrição; dinheiro pede valor; natureza e data futura são recusadas', function () {
    $p = capt3Projeto($this->b98);
    capt3Como($this, $this->editor98);
    $base = ['projeto_id' => $p->id, 'recebido_em' => now()->toDateString()];

    $this->post('/captacao/aportes', $base + ['natureza' => 'horas_voluntarias'])->assertSessionHasErrors(['horas', 'descricao']);
    $this->post('/captacao/aportes', $base + ['natureza' => 'horas_voluntarias', 'horas' => 12.5, 'descricao' => 'Oficina de alongamento'])
        ->assertSessionHasNoErrors();
    $horas = Aporte::query()->where('projeto_id', $p->id)->where('natureza', 'horas_voluntarias')->firstOrFail();
    expect((float) $horas->horas)->toEqual(12.5)->and((float) $horas->valor)->toEqual(0.0);

    $this->post('/captacao/aportes', $base + ['natureza' => 'financeiro'])->assertSessionHasErrors('valor');
    $this->post('/captacao/aportes', $base + ['natureza' => 'financeiro', 'valor' => 0])->assertSessionHasErrors('valor');
    $this->post('/captacao/aportes', $base + ['natureza' => 'rifa', 'valor' => 10])->assertSessionHasErrors('natureza');
    $this->post('/captacao/aportes', ['projeto_id' => $p->id, 'natureza' => 'financeiro', 'valor' => 10, 'recebido_em' => now()->addDays(3)->toDateString()])
        ->assertSessionHasErrors('recebido_em');
    expect(Aporte::query()->where('projeto_id', $p->id)->count())->toBe(1);
});
it('UC-CAPTA-03 · projeto, fonte e doador de outra empresa são recusados; a 99 não vê nem retira aporte da 98', function () {
    $p98 = capt3Projeto($this->b98);
    $p99 = capt3Projeto($this->b99);
    $f99 = capt3Fonte($this->b99);
    $doador99 = capt3Contato($this->b99, (int) $this->editor99->id);
    capt3Como($this, $this->editor98);
    $base = ['natureza' => 'financeiro', 'valor' => 50, 'recebido_em' => now()->toDateString()];

    $this->post('/captacao/aportes', $base + ['projeto_id' => $p99->id])->assertSessionHasErrors('projeto_id');
    $this->post('/captacao/aportes', $base + ['projeto_id' => $p98->id, 'fonte_id' => $f99->id])->assertSessionHasErrors('fonte_id');
    $this->post('/captacao/aportes', $base + ['projeto_id' => $p98->id, 'contact_id' => $doador99])->assertSessionHasErrors('contact_id');
    $this->post('/captacao/aportes', $base + ['projeto_id' => $p98->id])->assertSessionHasNoErrors();
    $a98 = Aporte::query()->where('projeto_id', $p98->id)->firstOrFail();

    capt3Como($this, $this->editor99);
    expect(collect(capt3Props($this, '/captacao/aportes', 'aportes'))->pluck('id')->all())->not->toContain((int) $a98->id)
        ->and(collect(capt3Props($this, '/captacao/aportes', 'resumo'))->pluck('projeto_id')->all())->not->toContain((int) $p98->id);
    $this->post("/captacao/aportes/{$a98->id}/remover", ['motivo' => 'Tentativa de outra empresa'])->assertNotFound();
    expect(Aporte::withoutGlobalScopes()->find($a98->id)->removido_em)->toBeNull(); // SUPERADMIN: conferência
});

it('UC-CAPTA-04 · quem só tem acesso vê a lista; lançar e retirar respondem 403', function () {
    $p = capt3Projeto($this->b98);
    // SUPERADMIN: fixture.
    $a = Aporte::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'natureza' => 'bens', 'valor' => 80, 'recebido_em' => '2026-11-01']);
    capt3Como($this, $this->leitor98);

    expect(collect(capt3Props($this, '/captacao/aportes', 'aportes'))->pluck('id')->all())->toContain((int) $a->id);
    $this->post('/captacao/aportes', ['projeto_id' => $p->id, 'natureza' => 'financeiro', 'valor' => 10, 'recebido_em' => '2026-11-01'])->assertForbidden();
    $this->post("/captacao/aportes/{$a->id}/remover", ['motivo' => 'Sem permissão'])->assertForbidden();
});

it('UC-CAPTA-05 · retirar pede motivo, não apaga, guarda quem e quando; retirar de novo não muda nada', function () {
    $p = capt3Projeto($this->b98);
    // SUPERADMIN: fixture.
    $a = Aporte::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'natureza' => 'financeiro', 'valor' => 300, 'recebido_em' => '2026-11-02']);
    capt3Como($this, $this->editor98);

    $this->post("/captacao/aportes/{$a->id}/remover", [])->assertSessionHasErrors('motivo');
    $this->post("/captacao/aportes/{$a->id}/remover", ['motivo' => 'Lançado em dobro'])->assertSessionHasNoErrors();
    $a->refresh();
    expect($a->removido_em)->not->toBeNull()
        ->and($a->removido_motivo)->toBe('Lançado em dobro')
        ->and((int) $a->removido_por)->toBe((int) $this->editor98->id);
    expect(collect(capt3Props($this, '/captacao/aportes?projeto='.$p->id, 'aportes'))->pluck('id')->all())->not->toContain((int) $a->id);

    DB::table('captacao_aportes')->where('id', $a->id)->update(['removido_em' => '2026-11-03 10:00:00']);
    $this->post("/captacao/aportes/{$a->id}/remover", ['motivo' => 'Outro motivo qualquer'])->assertSessionHasNoErrors();
    expect($a->refresh()->removido_motivo)->toBe('Lançado em dobro')
        ->and($a->removido_em?->format('Y-m-d H:i:s'))->toBe('2026-11-03 10:00:00');
    expect(fn () => $a->delete())->toThrow(LogicException::class);
});

it('UC-CAPTA-06 · total captado contra o aprovado: dupla prova e antes→depois de lançar e de retirar', function () {
    $p = capt3Projeto($this->b98, 10000);
    $outro = capt3Projeto($this->b98, 999);
    capt3Como($this, $this->editor98);
    $hoje = now()->toDateString();

    // Antes: projeto sem aporte.
    $antes = capt3Resumo($this, (int) $p->id);
    expect($antes['captado'])->toEqual(0.0)->and($antes['quantos'])->toBe(0);

    $lancar = fn (array $d) => $this->post('/captacao/aportes', $d + ['projeto_id' => $p->id, 'recebido_em' => $hoje])->assertSessionHasNoErrors();
    $lancar(['natureza' => 'financeiro', 'valor' => 1500.5]);
    $lancar(['natureza' => 'bens', 'valor' => 250]);
    $lancar(['natureza' => 'horas_voluntarias', 'horas' => 8, 'valor' => 120, 'descricao' => 'Plantão de acolhimento']);
    // Aporte de outro projeto não entra na conta deste.
    $this->post('/captacao/aportes', ['projeto_id' => $outro->id, 'natureza' => 'financeiro', 'valor' => 777, 'recebido_em' => $hoje])->assertSessionHasNoErrors();

    // Prova 1: a soma do servidor (SUM no banco).
    $depois = capt3Resumo($this, (int) $p->id);
    // Prova 2: a soma das linhas que a própria tela lista, feita aqui de forma independente.
    $linhas = collect(capt3Props($this, '/captacao/aportes?projeto='.$p->id, 'aportes'));
    $somaLinhas = round($linhas->sum('valor'), 2);
    $dinheiroLinhas = round($linhas->where('natureza', 'financeiro')->sum('valor'), 2);

    expect($depois['captado'])->toEqual(1870.5)->toEqual($somaLinhas)
        ->and($depois['dinheiro'])->toEqual(1500.5)->toEqual($dinheiroLinhas)
        ->and($depois['horas'])->toEqual(8.0)
        ->and($depois['quantos'])->toBe(3)->toBe($linhas->count())
        ->and($depois['aprovado'])->toEqual(10000.0)
        ->and(round($depois['captado'] - $antes['captado'], 2))->toEqual(1870.5);

    // Antes→depois de retirar: volta exatamente o valor retirado.
    $bens = Aporte::query()->where('projeto_id', $p->id)->where('natureza', 'bens')->firstOrFail();
    $this->post("/captacao/aportes/{$bens->id}/remover", ['motivo' => 'Doação devolvida'])->assertSessionHasNoErrors();
    $retirado = capt3Resumo($this, (int) $p->id);
    expect($retirado['captado'])->toEqual(1620.5)
        ->and(round($depois['captado'] - $retirado['captado'], 2))->toEqual(250.0)
        ->and($retirado['quantos'])->toBe(2);
});