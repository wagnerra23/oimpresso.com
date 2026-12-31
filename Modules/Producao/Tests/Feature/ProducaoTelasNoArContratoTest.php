<?php
// @covers-us US-PCP-007
// @covers-us US-PCP-017
// @covers-us US-REL-003

declare(strict_types=1);
// Onda E do gerente (2026-12-14) · "telas da gráfica no ar". Cobre UC-PCTEL-01..03 (as 8 telas da Produção) e os
// comportamentos novos: UC-PCAPA-03 (Apontamento), UC-PCPOS-01 (Postos). Casos nos `*.casos.md` de cada tela.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Producao\Services\ProcessoDaOrdem;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Prova, tela a tela, o que "pronta para entrar no ar" exige (brief da onda E): a rota responde 200 com o
 * componente certo para quem tem a permissão e o pacote, 403 para quem não tem um ou outro, e os dados que a
 * tela recebe são só da empresa da sessão (98 contra 99, ADR 0093/0358). NUNCA biz=4 nem biz=1.
 *
 * O pacote do módulo é simulado só para `producao_module` e pode ser desligado no meio do teste.
 * ⚠️ SKIP em SQLite / sem tabelas pcp_*: leia as assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('pcp_ordens') || ! Schema::hasTable('pcp_ferramentas')) {
        $this->markTestSkipped('Precisa do schema MySQL com as tabelas pcp_*.');
    }
    Carbon::setTestNow('2026-10-15 10:00:00');
    $GLOBALS['pctel_pacote'] = true;
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => $perm === 'producao_module' && $GLOBALS['pctel_pacote']));

    $this->B98 = $this->seededTenant();
    $this->b98 = (int) $this->B98->id;
    $this->B99 = $this->seededSupportClientTenant();
    $this->b99 = (int) $this->B99->id;
    app(ProcessoDaOrdem::class)->garantir($this->b98);
    app(ProcessoDaOrdem::class)->garantir($this->b99);

    $todas = ['producao.access', 'producao.etapa.mover', 'producao.desempenho.ver'];
    $this->g98 = $this->usuarioComPermissoes($todas, $this->B98);
    $this->g99 = $this->usuarioComPermissoes($todas, $this->B99);
    $this->sem = $this->usuarioComPermissoes([], $this->B98);
});

afterEach(fn () => Carbon::setTestNow());

/** Login novo: o SetSessionData só preenche a empresa quando a sessão está vazia. */
function pctelComo($teste, $user)
{
    $teste->flushSession();

    return $teste->actingAs($user);
}

function pctelProp($teste, $user, string $rota, string $componente, string $prop): mixed
{
    pctelComo($teste, $user);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $teste->get($rota, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => $prop, 'X-Inertia-Partial-Component' => $componente]);
    $r->assertOk();

    return $r->json('props.'.$prop);
}

function pctelPosto(int $biz, string $nome, string $tipo = 'maquina'): int
{
    return (int) DB::table('pcp_postos')->insertGetId(['business_id' => $biz, 'codigo' => 'TEL-'.uniqid(), 'nome' => $nome, 'setor' => 'Impressão',
        'tipo_custo' => $tipo, 'custo_hora' => '30.00', 'created_at' => now(), 'updated_at' => now()]);
}

/** Venda com cliente na empresa (cliente com nome único, para o assert discriminar). */
function pctelVenda($teste, int $biz, string $cliente): int
{
    $local = DB::table('business_locations')->where('business_id', $biz)->value('id');
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $cliente,
        'mobile' => '0', 'contact_status' => 'active', 'created_by' => $teste->g98->id, 'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $local, 'type' => 'sell', 'status' => 'final',
        'contact_id' => $contato, 'invoice_no' => 'TEL-'.substr(uniqid(), -6), 'payment_status' => 'due', 'transaction_date' => now(),
        'final_total' => 100, 'essentials_duration' => 0, 'created_by' => $teste->g98->id, 'created_at' => now(), 'updated_at' => now()]);
}

function pctelOrdem(int $biz, int $venda): int
{
    return (int) DB::table('pcp_ordens')->insertGetId(['business_id' => $biz, 'transaction_id' => $venda,
        'transaction_sell_line_id' => random_int(1000000, 9999999), 'product_id' => 1, 'quantidade' => '1.0000',
        'current_stage_id' => app(ProcessoDaOrdem::class)->etapaInicial($biz)->id, 'created_at' => now(), 'updated_at' => now()]);
}

function pctelEtapa(int $biz, int $ordem, int $posto, ?int $user, string $nome = 'Impressão'): int
{
    return (int) DB::table('pcp_programacoes')->insertGetId(['business_id' => $biz, 'os_tipo' => 'pcp_ordem', 'os_id' => $ordem,
        'posto_id' => $posto, 'nome' => $nome, 'inicio_previsto' => '2026-10-15 08:00:00', 'fim_previsto' => '2026-10-15 09:00:00',
        'status' => 'pendente', 'user_id' => $user, 'created_by' => $user ?? 1, 'created_at' => now(), 'updated_at' => now()]);
}

// [rota, componente Inertia]
dataset('pctel_telas', [
    'Painel'         => ['/producao/painel', 'Producao/Painel/Index'],
    'Quadro'         => ['/producao/quadro', 'Producao/Quadro/Index'],
    'Linha do tempo' => ['/producao/linha', 'Producao/Linha/Index'],
    'Pessoas'        => ['/producao/pessoas', 'Producao/Pessoas/Index'],
    'Tarefas'        => ['/producao/tarefas', 'Producao/Tarefas/Index'],
    'Roteiros'       => ['/producao/roteiros', 'Producao/Roteiros/Index'],
    'Postos'         => ['/producao/postos', 'Producao/Postos/Index'],
    'Apontamento'    => ['/producao/apontamento', 'Producao/Apontamento/Index'],
    'Lucro por OS'   => ['/producao/relatorios/lucro-por-os', 'Producao/LucroPorOs/Index'],
]);

it('UC-PCTEL-01 · a tela abre com o componente certo para quem tem a permissão e o pacote; sem um ou outro, 403', function (string $rota, string $componente) {
    pctelComo($this, $this->g98)->get($rota)->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component($componente, false));

    // Controles negativos: usuário da mesma empresa sem permissão; e a empresa sem o módulo no pacote.
    pctelComo($this, $this->sem)->get($rota)->assertForbidden();
    $GLOBALS['pctel_pacote'] = false;
    pctelComo($this, $this->g98)->get($rota)->assertForbidden();
})->with('pctel_telas');

it('UC-PCTEL-02 · a Ficha da OS abre no Quadro para a OS da empresa; a da outra empresa é 404 e não vem no painel', function () {
    $posto98 = pctelPosto($this->b98, 'Plotter '.uniqid());
    $os98 = pctelOrdem($this->b98, pctelVenda($this, $this->b98, 'Cliente 98 '.uniqid()));
    pctelEtapa($this->b98, $os98, $posto98, $this->g98->id);
    $os99 = pctelOrdem($this->b99, pctelVenda($this, $this->b99, 'Cliente 99 '.uniqid()));
    pctelEtapa($this->b99, $os99, pctelPosto($this->b99, 'Plotter 99'), $this->g99->id);

    pctelComo($this, $this->g98)->get("/producao/ordens/{$os98}")->assertRedirect("/producao/quadro?os={$os98}");
    pctelComo($this, $this->g98)->get("/producao/ordens/{$os99}")->assertNotFound();
    pctelComo($this, $this->sem)->get("/producao/ordens/{$os98}")->assertForbidden();

    // O painel lateral: a OS da 98 vem com o número do Quadro; a da 99, pedida pela URL, vem nula.
    $ficha = pctelProp($this, $this->g98, "/producao/quadro?os={$os98}", 'Producao/Quadro/Index', 'ficha');
    expect($ficha['os']['id'] ?? null)->toBe($os98)->and($ficha['os']['numero'] ?? null)->toBe("OP {$os98}");
    expect(pctelProp($this, $this->g98, "/producao/quadro?os={$os99}", 'Producao/Quadro/Index', 'ficha'))->toBeNull();
});

it('UC-PCTEL-03 · Quadro, Linha, Painel, Roteiros e Postos só recebem posto e OS da empresa da sessão', function () {
    $nome98 = 'Plotter da 98 '.uniqid();
    $nome99 = 'Plotter da 99 '.uniqid();
    $posto98 = pctelPosto($this->b98, $nome98);
    $posto99 = pctelPosto($this->b99, $nome99);
    $os98 = pctelOrdem($this->b98, pctelVenda($this, $this->b98, 'Cliente 98 '.uniqid()));
    $os99 = pctelOrdem($this->b99, pctelVenda($this, $this->b99, 'Cliente 99 '.uniqid()));
    pctelEtapa($this->b98, $os98, $posto98, $this->g98->id);
    pctelEtapa($this->b99, $os99, $posto99, $this->g99->id);

    // Quadro: o cartão da 98 está (controle) e o da 99 não.
    $chaves = array_column((array) pctelProp($this, $this->g98, '/producao/quadro', 'Producao/Quadro/Index', 'cartoes'), 'chave');
    expect($chaves)->toContain("pcp_ordem:{$os98}")->and($chaves)->not->toContain("pcp_ordem:{$os99}");

    // Linha do tempo: máquinas e blocos.
    $linha = (array) pctelProp($this, $this->g98, '/producao/linha', 'Producao/Linha/Index', 'linha');
    $maquinas = array_column($linha['postos'] ?? [], 'nome');
    expect($maquinas)->toContain($nome98)->and($maquinas)->not->toContain($nome99)
        ->and(array_column($linha['blocos'] ?? [], 'os_id'))->not->toContain($os99);

    // Painel: a carga das máquinas.
    $carga = array_column((array) (pctelProp($this, $this->g98, '/producao/painel', 'Producao/Painel/Index', 'painel')['carga'] ?? []), 'nome');
    expect($carga)->toContain($nome98)->and($carga)->not->toContain($nome99);

    // Roteiros e Postos: a lista de postos que o editor e o cadastro oferecem.
    foreach ([['/producao/roteiros', 'Producao/Roteiros/Index'], ['/producao/postos', 'Producao/Postos/Index']] as [$rota, $componente]) {
        $nomes = array_column((array) pctelProp($this, $this->g98, $rota, $componente, 'postos'), 'nome');
        expect($nomes)->toContain($nome98)->and($nomes)->not->toContain($nome99);
    }
});

it('UC-PCAPA-03 · as etapas e o que está rodando mostram o número e o cliente da OS; OS de outra empresa não empresta o rótulo', function () {
    $cliente98 = 'Gráfica Cliente '.uniqid();
    $cliente99 = 'Cliente da 99 '.uniqid();
    $posto = pctelPosto($this->b98, 'Acabamento', 'pessoa');
    $os98 = pctelOrdem($this->b98, pctelVenda($this, $this->b98, $cliente98));
    $os99 = pctelOrdem($this->b99, pctelVenda($this, $this->b99, $cliente99));
    $etapa98 = pctelEtapa($this->b98, $os98, $posto, $this->g98->id, 'Acabamento');
    // Adversário: uma etapa da 98 apontando para o id de uma OS que é da 99 (dado torto, mas possível).
    $etapaTorta = pctelEtapa($this->b98, $os99, $posto, $this->g98->id, 'Acabamento');

    $etapas = collect((array) pctelProp($this, $this->g98, '/producao/apontamento', 'Producao/Apontamento/Index', 'etapas'))->keyBy('id');
    expect($etapas[$etapa98]['numero'])->toBe("OP {$os98}")
        ->and($etapas[$etapa98]['cliente'])->toBe($cliente98)
        ->and($etapas[$etapaTorta]['numero'])->toBe("OS {$os99}")
        ->and($etapas[$etapaTorta]['cliente'])->toBeNull();

    // Com a etapa rodando (início gravado como o UC-PCAPA-01 grava; o iniciar é provado no ApontamentoTelaTest),
    // a linha "rodando agora" traz o mesmo rótulo.
    DB::table('pcp_apontamentos')->insert(['business_id' => $this->b98, 'chave_idempotencia' => 'pctel-'.uniqid(), 'tipo' => 'inicio',
        'programacao_id' => $etapa98, 'os_tipo' => 'pcp_ordem', 'os_id' => $os98, 'posto_id' => $posto, 'tipo_custo' => 'pessoa',
        'custo_hora' => '30.00', 'user_id' => $this->g98->id, 'iniciado_por' => $this->g98->id, 'momento' => '2026-10-15 09:30:00',
        'origem' => 'manual', 'created_at' => now()]);
    $rodando = (array) pctelProp($this, $this->g98, '/producao/apontamento', 'Producao/Apontamento/Index', 'rodando');
    expect($rodando['pessoa']['numero'] ?? null)->toBe("OP {$os98}")
        ->and($rodando['pessoa']['cliente'] ?? null)->toBe($cliente98);

    // O QR de uma etapa alheia também responde com o número (o operador lê "OP 57 está em …").
    $outro = $this->usuarioComPermissoes(['producao.access'], $this->B98);
    pctelComo($this, $outro)->postJson('/producao/apontamento/qr', ['os_tipo' => 'pcp_ordem', 'os_id' => $os98])
        ->assertOk()->assertJsonPath('pode_apontar', false)->assertJsonPath('etapa.numero', "OP {$os98}");
});

it('UC-PCPOS-01 · a ferramenta se corrige e se desativa pela tela; a da outra empresa é 404 e fica como estava', function () {
    $f98 = (int) DB::table('pcp_ferramentas')->insertGetId(['business_id' => $this->b98, 'codigo_qr' => 'FER-'.uniqid(), 'nome' => 'Furadeira',
        'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $f99 = (int) DB::table('pcp_ferramentas')->insertGetId(['business_id' => $this->b99, 'codigo_qr' => 'FER-'.uniqid(), 'nome' => 'Lixadeira',
        'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $qr = 'FER-NOVO-'.uniqid();

    pctelComo($this, $this->g98)->put("/producao/ferramentas/{$f98}", ['codigo_qr' => $qr, 'nome' => 'Furadeira de impacto', 'ativo' => false])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect((array) DB::table('pcp_ferramentas')->where('id', $f98)->first(['codigo_qr', 'nome', 'ativo']))
        ->toEqual(['codigo_qr' => $qr, 'nome' => 'Furadeira de impacto', 'ativo' => 0]);

    // A lista da tela traz a ferramenta desativada (a tela marca "Inativa"), e não a da 99.
    $lista = collect((array) pctelProp($this, $this->g98, '/producao/postos', 'Producao/Postos/Index', 'ferramentas'))->keyBy('id');
    expect((bool) $lista[$f98]['ativo'])->toBeFalse()->and($lista->has($f99))->toBeFalse();

    // Sem nome é recusado na validação (a tela mostra o erro na linha) e nada muda.
    pctelComo($this, $this->g98)->put("/producao/ferramentas/{$f98}", ['codigo_qr' => $qr, 'nome' => '', 'ativo' => true])
        ->assertSessionHasErrors('nome');
    expect((int) DB::table('pcp_ferramentas')->where('id', $f98)->value('ativo'))->toBe(0);

    pctelComo($this, $this->g98)->put("/producao/ferramentas/{$f99}", ['codigo_qr' => 'X-'.uniqid(), 'nome' => 'Invadida', 'ativo' => false])
        ->assertNotFound();
    expect(DB::table('pcp_ferramentas')->where('id', $f99)->value('nome'))->toBe('Lixadeira');
});
