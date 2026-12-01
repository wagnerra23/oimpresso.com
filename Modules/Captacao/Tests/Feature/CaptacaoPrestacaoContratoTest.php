<?php

declare(strict_types=1);
// @covers-us US-CAPT-004
// Cobre UC-CAPTC-00..08 (Prestacao.casos.md), em Modules/Captacao/Resources/js/Pages/Captacao/.

use App\Facades\Menu;
use App\Services\LegacyMenuAdapter;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Captacao\Entities\Aporte;
use Modules\Captacao\Entities\Comprovante;
use Modules\Captacao\Entities\PlanoItem;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Http\Controllers\DataController;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Captacao\Services\PrestacaoDeContas;
use Modules\Captacao\Services\RelatorioPrestacaoPdf;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Prestação de contas (US-CAPT-004 · ADR 0452 onda 4, D6 · MROSC). Tenant 98 contra o 99
 * (ADR 0358). Nomes e valores são fictícios. O total executado segue a regra mestre de valor:
 * dupla prova (soma do servidor contra a soma das linhas) e antes→depois.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_plano_itens')) {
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

function capt4Como($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Props deferidas da tela, como o cliente Inertia pede (partial reload). */
function capt4Props($t, string $url, string $prop): mixed
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Captacao/Prestacao',
        'X-Inertia-Partial-Data' => $prop,
    ])->get($url);
    $r->assertOk();
    $t->flushHeaders();

    return $r->json('props.'.$prop);
}

/** Projeto em execução: começou há 6 meses e termina daqui a 1 mês. */
function capt4Projeto(int $biz, array $extra = []): Projeto
{
    // SUPERADMIN: fixture grava na empresa do teste; o escopo é provado nos asserts.
    return Projeto::withoutGlobalScopes()->create($extra + [
        'business_id' => $biz, 'titulo' => 'Projeto Prestação Fixture '.uniqid(), 'proponente_nome' => 'Proponente Fixture',
        'tipo' => 'outro', 'situacao' => 'execucao', 'situacao_desde' => now()->subMonths(6)->toDateString(),
        'execucao_inicio' => now()->subMonths(6)->toDateString(), 'execucao_fim' => now()->addMonth()->toDateString(),
    ]);
}

function capt4Item(Projeto $p, int $numero, float $previsto, string $descricao = 'Item Fixture'): PlanoItem
{
    // SUPERADMIN: fixture.
    return PlanoItem::withoutGlobalScopes()->create([
        'business_id' => (int) $p->business_id, 'projeto_id' => (int) $p->id, 'numero' => $numero,
        'descricao' => $descricao.' '.$numero, 'valor_previsto' => $previsto,
    ]);
}

function capt4Pdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF ".uniqid('', true));
}

/** Corpo válido de uma despesa do item. */
function capt4Despesa(PlanoItem $i, float $valor, array $extra = []): array
{
    return $extra + [
        'plano_item_id' => $i->id, 'descricao' => 'Despesa Fixture', 'numero_nota' => 'NF '.random_int(100, 99999),
        'fornecedor' => 'Fornecedor Fixture', 'valor' => $valor, 'pago_em' => now()->subDays(10)->toDateString(), 'arquivo' => capt4Pdf(),
    ];
}

/** Resumo financeiro que a tela recebe (a conta do servidor). */
function capt4Financeiro($t, int $projetoId): array
{
    return (array) (capt4Props($t, '/captacao/prestacao?projeto='.$projetoId, 'prestacao')['financeiro'] ?? []);
}

it('UC-CAPTC-00 · o dropdown "Captação" leva à prestação de contas, e sem o pacote o item some e a rota responde 403', function () {
    capt4Como($this, $this->leitor98);
    Menu::create('admin-sidebar-menu', fn ($m) => $m);
    (new DataController())->modifyAdminMenu();
    expect((string) json_encode((new LegacyMenuAdapter())->build(), JSON_UNESCAPED_SLASHES))->toContain('/captacao/prestacao');

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    app()->instance(ModuleUtil::class, $fake);
    Menu::create('admin-sidebar-menu', fn ($m) => $m);
    (new DataController())->modifyAdminMenu();
    expect((string) json_encode((new LegacyMenuAdapter())->build(), JSON_UNESCAPED_SLASHES))->not->toContain('/captacao/prestacao');
    $this->get('/captacao/prestacao')->assertForbidden();
});

it('UC-CAPTC-01 · plano de trabalho: o item nasce numerado na empresa do projeto, e o resultado da meta fica registrado', function () {
    $p = capt4Projeto($this->b98);
    capt4Como($this, $this->editor98);

    $this->post("/captacao/prestacao/projetos/{$p->id}/plano", ['descricao' => 'Oficinas', 'meta' => '24 encontros', 'valor_previsto' => 1500, 'business_id' => $this->b99])
        ->assertSessionHasNoErrors()->assertRedirect('/captacao/prestacao?projeto='.$p->id);
    $this->post("/captacao/prestacao/projetos/{$p->id}/plano", ['descricao' => 'Material', 'valor_previsto' => 300])->assertSessionHasNoErrors();
    $this->post("/captacao/prestacao/projetos/{$p->id}/plano", ['descricao' => 'Negativo', 'valor_previsto' => -1])->assertSessionHasErrors('valor_previsto');
    $this->post("/captacao/prestacao/projetos/{$p->id}/plano", ['valor_previsto' => 10])->assertSessionHasErrors('descricao');

    $itens = PlanoItem::query()->where('projeto_id', $p->id)->orderBy('numero')->get();
    expect($itens)->toHaveCount(2)
        ->and($itens->pluck('numero')->all())->toBe([1, 2])
        ->and($itens->pluck('business_id')->unique()->map('intval')->all())->toBe([$this->b98]);

    $this->post("/captacao/prestacao/plano/{$itens[0]->id}/resultado", ['resultado' => ''])->assertSessionHasErrors('resultado');
    $this->post("/captacao/prestacao/plano/{$itens[0]->id}/resultado", ['resultado' => 'Foram 26 encontros com média de 18 pessoas.'])->assertSessionHasNoErrors();
    $linha = collect(capt4Financeiro($this, (int) $p->id)['itens'])->firstWhere('id', (int) $itens[0]->id);
    expect($linha['resultado'])->toBe('Foram 26 encontros com média de 18 pessoas.')
        ->and($linha['resultado_em'])->toBe(now()->toDateString())
        ->and($linha['previsto'])->toEqual(1500.0)
        ->and(is_string($linha['previsto']))->toBeFalse();
});
it('UC-CAPTC-02 · despesa do MROSC: sem nota, comprovante ou item do plano é recusada; fora do período também; completa grava com o arquivo', function () {
    $p = capt4Projeto($this->b98);
    $outro = capt4Projeto($this->b98);
    $p99 = capt4Projeto($this->b99);
    $i = capt4Item($p, 1, 1000);
    $iOutro = capt4Item($outro, 1, 1000);
    $i99 = capt4Item($p99, 1, 1000);
    capt4Como($this, $this->editor98);
    $url = "/captacao/prestacao/projetos/{$p->id}/despesas";

    $semNota = capt4Despesa($i, 100);
    unset($semNota['numero_nota']);
    $this->post($url, $semNota)->assertSessionHasErrors('numero_nota');
    $semArquivo = capt4Despesa($i, 100);
    unset($semArquivo['arquivo']);
    $this->post($url, $semArquivo)->assertSessionHasErrors('arquivo');
    $semItem = capt4Despesa($i, 100);
    unset($semItem['plano_item_id']);
    $this->post($url, $semItem)->assertSessionHasErrors('plano_item_id');
    $this->post($url, capt4Despesa($i, 100, ['plano_item_id' => $iOutro->id]))->assertSessionHasErrors('plano_item_id');
    $this->post($url, capt4Despesa($i, 100, ['plano_item_id' => $i99->id]))->assertSessionHasErrors('plano_item_id');
    $this->post($url, capt4Despesa($i, 100, ['pago_em' => now()->subMonths(7)->toDateString()]))->assertSessionHasErrors('pago_em');
    $this->post($url, capt4Despesa($i, 100, ['pago_em' => now()->addDays(2)->toDateString()]))->assertSessionHasErrors('pago_em');
    $this->post($url, capt4Despesa($i, 100, ['fornecedor_cnpj' => '12.345.678/'.'0001-00'] /* dígito errado, montado para não ser literal */))->assertSessionHasErrors('fornecedor_cnpj');
    $this->post($url, capt4Despesa($i, 0))->assertSessionHasErrors('valor');
    expect(Comprovante::query()->where('projeto_id', $p->id)->count())->toBe(0);

    $this->post($url, capt4Despesa($i, 250.75, ['numero_nota' => 'NF 4521', 'business_id' => $this->b99]))
        ->assertSessionHasNoErrors()->assertRedirect('/captacao/prestacao?projeto='.$p->id);
    $d = Comprovante::query()->where('projeto_id', $p->id)->firstOrFail();
    expect((int) $d->business_id)->toBe($this->b98)
        ->and((int) $d->plano_item_id)->toBe((int) $i->id)
        ->and($d->numero_nota)->toBe('NF 4521')
        ->and($d->arquivo_id)->not->toBeNull();

    $linha = collect(capt4Props($this, '/captacao/prestacao?projeto='.$p->id, 'prestacao')['despesas'])->firstWhere('id', (int) $d->id);
    expect($linha['valor'])->toEqual(250.75)
        ->and(is_string($linha['valor']))->toBeFalse()
        ->and($linha['completa'])->toBeTrue()
        ->and($linha['item'])->toBe(1);
    $this->get($linha['comprovante_url'])->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('UC-CAPTC-03 · a 99 não vê nem mexe na prestação de contas da 98: tudo responde 404', function () {
    $p = capt4Projeto($this->b98);
    $i = capt4Item($p, 1, 500);
    capt4Como($this, $this->editor98);
    $this->post("/captacao/prestacao/projetos/{$p->id}/despesas", capt4Despesa($i, 80))->assertSessionHasNoErrors();
    $d = Comprovante::query()->where('projeto_id', $p->id)->firstOrFail();

    capt4Como($this, $this->editor99);
    expect(capt4Props($this, '/captacao/prestacao?projeto='.$p->id, 'prestacao'))->toBeNull();
    expect(collect(capt4Props($this, '/captacao/prestacao', 'alertas'))->pluck('projeto_id')->all())->not->toContain((int) $p->id);
    $this->post("/captacao/prestacao/projetos/{$p->id}/plano", ['descricao' => 'Intruso', 'valor_previsto' => 1])->assertNotFound();
    $this->post("/captacao/prestacao/projetos/{$p->id}/despesas", capt4Despesa($i, 10))->assertNotFound();
    $this->post("/captacao/prestacao/plano/{$i->id}/resultado", ['resultado' => 'Resultado de outra empresa'])->assertNotFound();
    $this->post("/captacao/prestacao/despesas/{$d->id}/remover", ['motivo' => 'Tentativa de outra empresa'])->assertNotFound();
    $this->get("/captacao/prestacao/despesas/{$d->id}/comprovante")->assertNotFound();
    $this->get("/captacao/prestacao/projetos/{$p->id}/relatorio-financeiro.pdf")->assertNotFound();
    $this->post("/captacao/prestacao/projetos/{$p->id}/entregue", ['entregue_em' => now()->toDateString()])->assertNotFound();
    // SUPERADMIN: conferência no banco.
    expect(Comprovante::withoutGlobalScopes()->find($d->id)->removido_em)->toBeNull()
        ->and(PlanoItem::withoutGlobalScopes()->where('projeto_id', $p->id)->count())->toBe(1);
});

it('UC-CAPTC-04 · quem só tem acesso vê a prestação de contas; gravar responde 403', function () {
    $p = capt4Projeto($this->b98);
    $i = capt4Item($p, 1, 500);
    capt4Como($this, $this->leitor98);

    expect(collect(capt4Financeiro($this, (int) $p->id)['itens'])->pluck('id')->all())->toContain((int) $i->id);
    $this->post("/captacao/prestacao/projetos/{$p->id}/plano", ['descricao' => 'Sem permissão', 'valor_previsto' => 1])->assertForbidden();
    $this->post("/captacao/prestacao/projetos/{$p->id}/despesas", capt4Despesa($i, 10))->assertForbidden();
    $this->post("/captacao/prestacao/plano/{$i->id}/resultado", ['resultado' => 'Sem permissão alguma'])->assertForbidden();
    $this->post("/captacao/prestacao/projetos/{$p->id}/entregue", ['entregue_em' => now()->toDateString()])->assertForbidden();
    $this->get("/captacao/prestacao/projetos/{$p->id}/relatorio-objeto.pdf")->assertOk();
});

it('UC-CAPTC-05 · despesa e item não se apagam: saem com motivo; item com despesa não sai do plano', function () {
    $p = capt4Projeto($this->b98);
    $i = capt4Item($p, 1, 500);
    capt4Como($this, $this->editor98);
    $this->post("/captacao/prestacao/projetos/{$p->id}/despesas", capt4Despesa($i, 90))->assertSessionHasNoErrors();
    $d = Comprovante::query()->where('projeto_id', $p->id)->firstOrFail();

    $this->post("/captacao/prestacao/plano/{$i->id}/remover", ['motivo' => 'Item cortado do plano'])->assertSessionHasErrors('motivo');
    expect($i->refresh()->removido_em)->toBeNull();

    $this->post("/captacao/prestacao/despesas/{$d->id}/remover", [])->assertSessionHasErrors('motivo');
    $this->post("/captacao/prestacao/despesas/{$d->id}/remover", ['motivo' => 'Nota lançada no projeto errado'])->assertSessionHasNoErrors();
    $d->refresh();
    expect($d->removido_em)->not->toBeNull()
        ->and($d->removido_motivo)->toBe('Nota lançada no projeto errado')
        ->and((int) $d->removido_por)->toBe((int) $this->editor98->id)
        ->and($d->arquivo_id)->not->toBeNull();
    expect(collect(capt4Props($this, '/captacao/prestacao?projeto='.$p->id, 'prestacao')['despesas'])->pluck('id')->all())->not->toContain((int) $d->id);

    DB::table('captacao_comprovantes')->where('id', $d->id)->update(['removido_em' => '2026-11-03 10:00:00']);
    $this->post("/captacao/prestacao/despesas/{$d->id}/remover", ['motivo' => 'Outro motivo qualquer'])->assertSessionHasNoErrors();
    expect($d->refresh()->removido_motivo)->toBe('Nota lançada no projeto errado')
        ->and($d->removido_em?->format('Y-m-d H:i:s'))->toBe('2026-11-03 10:00:00');
    expect(fn () => $d->delete())->toThrow(LogicException::class);

    $this->post("/captacao/prestacao/plano/{$i->id}/remover", ['motivo' => 'Item cortado do plano'])->assertSessionHasNoErrors();
    expect($i->refresh()->removido_motivo)->toBe('Item cortado do plano');
    expect(fn () => $i->delete())->toThrow(LogicException::class);
    $this->post("/captacao/prestacao/projetos/{$p->id}/despesas", capt4Despesa($i, 10))->assertSessionHasErrors('plano_item_id');
});
it('UC-CAPTC-06 · execução financeira: dupla prova por item e pelas linhas, e antes→depois de lançar e de retirar', function () {
    $p = capt4Projeto($this->b98, ['valor_aprovado' => 5000]);
    $outro = capt4Projeto($this->b98);
    $a = capt4Item($p, 1, 1000);
    $b = capt4Item($p, 2, 500);
    $x = capt4Item($outro, 1, 999);
    // SUPERADMIN: fixtures de aporte (só o dinheiro entra no recebido).
    Aporte::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'natureza' => 'financeiro', 'valor' => 2000, 'recebido_em' => now()->subMonths(5)->toDateString()]);
    Aporte::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'natureza' => 'bens', 'valor' => 300, 'recebido_em' => now()->subMonths(5)->toDateString()]);
    capt4Como($this, $this->editor98);

    $antes = capt4Financeiro($this, (int) $p->id);
    expect($antes['executado'])->toEqual(0.0)->and($antes['despesas'])->toBe(0)->and($antes['previsto'])->toEqual(1500.0);

    $lancar = fn (PlanoItem $i, float $v) => $this->post("/captacao/prestacao/projetos/{$i->projeto_id}/despesas", capt4Despesa($i, $v))->assertSessionHasNoErrors();
    $lancar($a, 300.10);
    $lancar($a, 199.90);
    $lancar($b, 120);
    $lancar($x, 777); // outro projeto: não entra na conta deste.

    // Prova 1: a soma do servidor (UMA soma no banco).
    $depois = capt4Financeiro($this, (int) $p->id);
    // Prova 2: as linhas que a própria tela lista, somadas aqui de forma independente.
    $itens = collect($depois['itens'])->keyBy('id');
    $linhas = collect(capt4Props($this, '/captacao/prestacao?projeto='.$p->id, 'prestacao')['despesas']);
    expect($depois['executado'])->toEqual(620.0)
        ->toEqual(round($linhas->sum('valor'), 2))
        ->toEqual(round($itens->sum('executado') + $depois['sem_item']['executado'], 2))
        ->and($itens[$a->id]['executado'])->toEqual(500.0)
        ->and($itens[$a->id]['saldo'])->toEqual(500.0)
        ->and($itens[$b->id]['executado'])->toEqual(120.0)
        ->and($itens[$b->id]['despesas'])->toBe(1)
        ->and($depois['recebido'])->toEqual(2000.0)
        ->and($depois['saldo'])->toEqual(1380.0)
        ->and($depois['despesas'])->toBe(3)->toBe($linhas->count())
        ->and($depois['incompletas'])->toBe(0)
        ->and(round($depois['executado'] - $antes['executado'], 2))->toEqual(620.0);

    // Antes→depois de retirar: volta exatamente o valor retirado.
    $d = Comprovante::query()->where('plano_item_id', $b->id)->firstOrFail();
    $this->post("/captacao/prestacao/despesas/{$d->id}/remover", ['motivo' => 'Nota cancelada pelo fornecedor'])->assertSessionHasNoErrors();
    $retirado = capt4Financeiro($this, (int) $p->id);
    expect($retirado['executado'])->toEqual(500.0)
        ->and(round($depois['executado'] - $retirado['executado'], 2))->toEqual(120.0)
        ->and($retirado['saldo'])->toEqual(1500.0)
        ->and($retirado['despesas'])->toBe(2);

    // Despesa antiga sem nota nem item (de antes da onda 4) aparece como incompleta e sem item.
    // SUPERADMIN: fixture.
    Comprovante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'projeto_id' => $p->id, 'descricao' => 'Despesa antiga', 'valor' => 40, 'pago_em' => now()->subMonths(2)->toDateString()]);
    $velha = capt4Financeiro($this, (int) $p->id);
    expect($velha['incompletas'])->toBe(1)
        ->and($velha['sem_item'])->toEqual(['executado' => 40.0, 'quantas' => 1])
        ->and($velha['executado'])->toEqual(540.0);
});

it('UC-CAPTC-07 · prazo: o do projeto ou 90 dias do fim da execução; alerta perto e atrasado; entrega para o alerta', function () {
    $hoje = Carbon::parse('2027-03-10');
    $svc = app(PrestacaoDeContas::class);
    $novo = fn (array $a) => new Projeto($a + ['situacao' => 'execucao']);

    $definido = $svc->prazo($novo(['prestacao_contas_ate' => '2027-03-25', 'execucao_fim' => '2026-12-31']), $hoje);
    expect($definido)->toMatchArray(['prazo' => '2027-03-25', 'origem' => 'definido', 'estado' => 'vencendo', 'dias' => 15]);
    $mrosc = $svc->prazo($novo(['execucao_fim' => '2026-12-31']), $hoje);
    expect($mrosc)->toMatchArray(['prazo' => '2027-03-31', 'origem' => 'mrosc', 'estado' => 'vencendo', 'dias' => 21]);
    expect($svc->prazo($novo(['prestacao_contas_ate' => '2027-03-01']), $hoje))->toMatchArray(['estado' => 'atrasado', 'dias' => -9])
        ->and($svc->prazo($novo(['prestacao_contas_ate' => '2027-06-01']), $hoje)['estado'])->toBe('em_dia')
        ->and($svc->prazo($novo([]), $hoje)['estado'])->toBe('sem_prazo')
        ->and($svc->prazo(new Projeto(['situacao' => 'captando', 'prestacao_contas_ate' => '2027-03-01']), $hoje)['estado'])->toBe('fora_do_periodo')
        ->and($svc->prazo($novo(['prestacao_contas_ate' => '2027-03-01', 'prestacao_entregue_em' => '2027-02-20']), $hoje)['estado'])->toBe('entregue');

    $atrasado = capt4Projeto($this->b98, ['prestacao_contas_ate' => now()->subDays(3)->toDateString()]);
    $perto = capt4Projeto($this->b98, ['situacao' => 'prestacao_contas', 'execucao_fim' => now()->subDays(80)->toDateString()]);
    $longe = capt4Projeto($this->b98, ['prestacao_contas_ate' => now()->addMonths(4)->toDateString()]);
    capt4Como($this, $this->editor98);

    $alertas = collect(capt4Props($this, '/captacao/prestacao', 'alertas'))->keyBy('projeto_id');
    expect($alertas[$atrasado->id]['estado'])->toBe('atrasado')
        ->and($alertas[$perto->id]['estado'])->toBe('vencendo')
        ->and($alertas[$perto->id]['origem'])->toBe('mrosc')
        ->and($alertas->has($longe->id))->toBeFalse()
        ->and($alertas->keys()->search($atrasado->id))->toBeLessThan($alertas->keys()->search($perto->id));

    $this->post("/captacao/prestacao/projetos/{$atrasado->id}/entregue", ['entregue_em' => now()->addDay()->toDateString()])->assertSessionHasErrors('entregue_em');
    $this->post("/captacao/prestacao/projetos/{$atrasado->id}/entregue", ['entregue_em' => now()->toDateString()])->assertSessionHasNoErrors();
    expect(collect(capt4Props($this, '/captacao/prestacao', 'alertas'))->pluck('projeto_id')->all())->not->toContain((int) $atrasado->id)
        ->and(capt4Props($this, '/captacao/prestacao?projeto='.$atrasado->id, 'prestacao')['prazo']['estado'])->toBe('entregue');
});

it('UC-CAPTC-08 · relatórios em PDF: execução do objeto com metas e resultados, e execução financeira com os mesmos números da tela', function () {
    $p = capt4Projeto($this->b98, ['objetivo' => 'Acolher pessoas com fibromialgia']);
    $i = capt4Item($p, 1, 1234.5, 'Oficinas de alongamento');
    $sem = capt4Item($p, 2, 0, 'Divulgação');
    capt4Como($this, $this->editor98);
    $this->post("/captacao/prestacao/plano/{$i->id}/resultado", ['resultado' => 'Vinte encontros <realizados> no semestre'])->assertSessionHasNoErrors();
    $this->post("/captacao/prestacao/projetos/{$p->id}/despesas", capt4Despesa($i, 1000.25, ['numero_nota' => 'NF 77']))->assertSessionHasNoErrors();

    $pdf = app(RelatorioPrestacaoPdf::class);
    $objeto = $pdf->htmlObjeto($p->refresh());
    expect($objeto)->toContain('Relatório de execução do objeto')
        ->toContain('Oficinas de alongamento 1')
        ->toContain('Vinte encontros &lt;realizados&gt; no semestre')
        ->toContain('Acolher pessoas com fibromialgia')
        ->toContain('1 meta(s) sem resultado registrado');
    $financeiro = $pdf->htmlFinanceiro($p);
    $fin = capt4Financeiro($this, (int) $p->id);
    expect($fin['executado'])->toEqual(1000.25)
        ->and($financeiro)->toContain('Relatório de execução financeira')
        ->toContain(number_format($fin['executado'], 2, ',', '.'))
        ->toContain(number_format(1234.5, 2, ',', '.'))
        ->toContain('NF 77');

    foreach (['relatorio-objeto.pdf', 'relatorio-financeiro.pdf'] as $arquivo) {
        $r = $this->get("/captacao/prestacao/projetos/{$p->id}/{$arquivo}");
        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect(substr((string) $r->getContent(), 0, 4))->toBe('%PDF');
    }
});