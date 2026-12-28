<?php

declare(strict_types=1);
// @covers-us US-INFRA-002
// @covers-us US-WA-335
// Cobre UC-VOZ-01, UC-VOZ-02, UC-VOZ-03, UC-VOZ-04, UC-VOZ-07, UC-VOZ-12, UC-VOZ-13, UC-VOZ-15, UC-VOZ-18, UC-VOZ-19, UC-VOZ-21, UC-VOZ-22, UC-VOZ-23, UC-VOZ-24, UC-VOZ-25 (VozDoCliente/Caixa.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Thread modulos-faltantes/playbook/03 — /voz-do-cliente em Inertia. A flag useV2VozDoClienteCaixa
 * valeu true para todas as empresas de 2026-10-13 a 2026-10-27; no F5 (2026-10-27) a flag, o ?legacy=1
 * e a Blade saíram, e a rota serve só a Page.
 *
 * Mora em tests/Feature e roda na lane acessos-pest.yml (MySQL): o teste autentica, monta
 * papel Spatie e bate na rota HTTP com sessão de negócio — na lista sqlite pularia. O teste
 * do módulo (SinalCrossTenantTest) segue na lista sqlite, e prova o global scope; este prova
 * a ROTA. Tenant de teste 98 × cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    // Sem a tabela do módulo a lane NÃO mediu — falha alto em vez de pular (LC-13).
    expect(Schema::hasTable('voz_sinais'))->toBeTrue();

    $this->business = $this->seededTenant();
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
});

function vozEntrar($teste, array $permissoes): void
{
    $user = $teste->usuarioComPermissoes($permissoes, $teste->business);
    $teste->actingAs($user);
    session(['user.business_id' => $teste->business->id, 'user.id' => $user->id, 'business.id' => $teste->business->id]);
}

function vozSinal(int $biz, string $texto, string $status, int $horasAtras, ?string $autor = 'Fulano', ?int $sev = null): void
{
    DB::table('voz_sinais')->insert([
        'business_id' => $biz, 'autor_nome' => $autor, 'canal' => 'sistema', 'texto' => $texto,
        'severidade' => $sev, 'url_vista' => '/sells/create', 'status' => $status,
        'hash_origem' => hash('sha256', $biz . '|' . $texto . '|' . uniqid()),
        'created_at' => now()->subHours($horasAtras),
    ]);
}

function vozAbrir($teste, string $query = '', array $extra = [])
{
    // X-Requested-With junto do X-Inertia, como o browser manda.
    return $teste->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => $teste->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest',
    ] + $extra)->get('/voz-do-cliente' . $query);
}

function vozLista($teste, string $query = '')
{
    return vozAbrir($teste, $query, [
        'X-Inertia-Partial-Component' => 'VozDoCliente/Caixa', 'X-Inertia-Partial-Data' => 'sinais,filtro',
    ]);
}

function vozCenario(int $biz): void
{
    vozSinal($biz, 'pendente velho', 'pending', 30);
    vozSinal($biz, 'pendente novo', 'pending', 2, null, 4);
    vozSinal($biz, 'pendente meio', 'pending', 10);
    vozSinal($biz, 'triado A', 'triaged', 5);
    vozSinal($biz, 'triado B', 'triaged', 1);
    vozSinal($biz, 'fechado', 'closed', 0);
}

test('UC-VOZ-01 a caixa renderiza Inertia VozDoCliente/Caixa com contagem e lista adiada', function () {
    vozEntrar($this, ['vozdocliente.triar']);
    vozCenario($this->business->id);

    $r = vozAbrir($this)->assertOk();

    expect($r->json('component'))->toBe('VozDoCliente/Caixa');
    expect($r->json('props.contagem'))->toMatchArray(['pending' => 3, 'triaged' => 2, 'closed' => 1]);
    expect($r->json('deferredProps.default'))->toContain('sinais');
    expect($r->json('props'))->not->toHaveKey('sinais');
});

test('UC-VOZ-02 a Blade saiu: ?legacy=1 também serve a Page', function () {
    vozEntrar($this, ['vozdocliente.triar']);

    expect(view()->exists('vozdocliente::caixa'))->toBeFalse();

    $r = vozAbrir($this, '?legacy=1')->assertOk();
    expect($r->json('component'))->toBe('VozDoCliente/Caixa');
});

test('UC-VOZ-03 cada aba traz só a situação dela, e a tela abre na Entrada', function () {
    vozEntrar($this, ['vozdocliente.triar']);
    vozCenario($this->business->id);

    foreach (['' => ['pending', 3], '?situacao=qualquer' => ['pending', 3], '?situacao=triaged' => ['triaged', 2], '?situacao=closed' => ['closed', 1]] as $query => [$situacao, $quantos]) {
        $r = vozLista($this, $query)->assertOk();
        expect($r->json('props.filtro.situacao'))->toBe($situacao);
        expect(collect($r->json('props.sinais.itens'))->pluck('status')->unique()->values()->all())->toBe([$situacao]);
        expect($r->json('props.sinais.itens'))->toHaveCount($quantos);
    }
});

test('UC-VOZ-04 na Entrada quem não consegue trabalhar vem primeiro, e depois do mais novo ao mais velho', function () {
    vozEntrar($this, ['vozdocliente.triar']);
    vozCenario($this->business->id);
    vozSinal($this->business->id, 'urgente antigo', 'pending', 200, 'Fulano', 4);

    $textos = collect(vozLista($this)->assertOk()->json('props.sinais.itens'))->pluck('texto')->all();

    expect($textos)->toBe(['pendente novo', 'urgente antigo', 'pendente meio', 'pendente velho']);
});

test('UC-VOZ-07 relato anônimo chega com autor nulo', function () {
    vozEntrar($this, ['vozdocliente.triar']);
    vozSinal($this->business->id, 'sem autor', 'pending', 1, null);

    $item = vozLista($this)->assertOk()->json('props.sinais.itens.0');

    expect($item['texto'])->toBe('sem autor');
    expect($item['autor'])->toBeNull();
});

test('UC-VOZ-12 sem vozdocliente.triar dá 403', function () {
    vozEntrar($this, ['vozdocliente.reportar']);
    vozSinal($this->business->id, 'texto que não pode vazar', 'pending', 1);

    $r = vozAbrir($this)->assertForbidden();

    expect($r->getContent())->not->toContain('texto que não pode vazar');
});

test('UC-VOZ-13 contagem e lista trazem só o negócio da sessão', function () {
    vozEntrar($this, ['vozdocliente.triar']);
    $outro = $this->seededSupportClientTenant();
    vozSinal($this->business->id, 'relato meu', 'pending', 1);
    vozSinal($outro->id, 'relato alheio', 'pending', 1);

    $pagina = vozAbrir($this)->assertOk();
    expect($pagina->json('props.contagem.pending'))->toBe(1);
    expect($pagina->json('props.todas_empresas'))->toBeFalse();

    $lista = vozLista($this)->assertOk();
    expect(collect($lista->json('props.sinais.itens'))->pluck('texto')->all())->toBe(['relato meu']);
    expect($lista->getContent())->not->toContain('relato alheio');
});

test('UC-VOZ-15 superadmin vê a caixa de todas as empresas, com o nome de cada uma', function () {
    vozEntrar($this, ['superadmin']);
    $outro = $this->seededSupportClientTenant();
    vozSinal($this->business->id, 'relato meu', 'pending', 2);
    vozSinal($outro->id, 'relato de outra empresa', 'pending', 1);

    $pagina = vozAbrir($this)->assertOk();
    expect($pagina->json('props.todas_empresas'))->toBeTrue();
    expect($pagina->json('props.contagem.pending'))->toBeGreaterThanOrEqual(2);

    $itens = collect(vozLista($this)->assertOk()->json('props.sinais.itens'))->keyBy('texto');
    expect($itens->has('relato meu'))->toBeTrue();
    expect($itens->has('relato de outra empresa'))->toBeTrue();
    expect($itens['relato meu']['empresa'])->toBe($this->business->name);
    expect($itens['relato de outra empresa']['empresa'])->toBe($outro->name);
});

test('UC-VOZ-18 Chamados fica em PLATAFORMA para o superadmin e em SISTEMA para quem só tria, com os pendentes de cada um', function () {
    // Módulos dados como instalados: o que se mede é onde o item é publicado.
    App\System::addProperty('vozdocliente_version', '1.0');
    App\System::addProperty('superadmin_version', '4.0');

    $montar = function (): Illuminate\Support\Collection {
        App\Facades\Menu::create('admin-sidebar-menu', fn ($m) => $m->url('/home', 'Visão geral'));
        app(Modules\Superadmin\Http\Controllers\DataController::class)->modifyAdminMenu();
        app(Modules\VozDoCliente\Http\Controllers\DataController::class)->modifyAdminMenu();
        $user = auth()->user();

        return collect(app(App\Services\ShellMenuBuilder::class)->build(request()->setUserResolver(fn () => $user)));
    };

    $outro = $this->seededSupportClientTenant();
    DB::table('voz_sinais')->delete();
    vozSinal($this->business->id, 'pendente meu', 'pending', 1);
    vozSinal($this->business->id, 'fechado meu', 'closed', 1);
    vozSinal($outro->id, 'pendente de outra empresa', 'pending', 1);

    vozEntrar($this, ['superadmin']);
    $chamados = $montar()->where('label', 'Chamados')->values();
    expect($chamados)->toHaveCount(1);
    expect($chamados[0]['group'] ?? null)->toBe('plataforma');
    expect($chamados[0]['pendentes'] ?? null)->toBe(2);

    vozEntrar($this, ['vozdocliente.triar']);
    DB::table('subscriptions')->insert([
        'business_id' => $this->business->id, 'package_id' => 0, 'package_price' => 0,
        'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString(),
        'package_details' => json_encode(['vozdocliente_module' => 1]), 'created_id' => auth()->id(),
        'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $menu = $montar();
    expect($menu->firstWhere('label', 'Super Admin'))->toBeNull();
    expect($menu->firstWhere('label', 'Chamados')['group'] ?? null)->toBe('sistema');
    // [T0] só a empresa dele: o pendente da outra não entra na conta.
    expect($menu->firstWhere('label', 'Chamados')['pendentes'] ?? null)->toBe(1);
});

test('UC-VOZ-19 o topo diz há quanto tempo o pendente mais antigo espera', function () {
    vozEntrar($this, ['vozdocliente.triar']);
    vozCenario($this->business->id);
    vozSinal($this->business->id, 'fechado grave e antigo', 'closed', 90, 'Fulano', 4);

    $r = vozAbrir($this)->assertOk();
    expect(now()->diffInHours($r->json('props.mais_antigo'), true))->toEqualWithDelta(30, 0.1);
    expect(vozLista($this)->json('props.sinais.itens.0.canal'))->toBe('sistema');

    DB::table('voz_sinais')->where('business_id', $this->business->id)->update(['status' => 'closed']);
    expect(vozAbrir($this)->assertOk()->json('props.mais_antigo'))->toBeNull();
});

function vozNovo($teste, string $texto = 'o total mudou sozinho', ?int $biz = null, string $status = 'pending'): int
{
    vozSinal($biz ?? $teste->business->id, $texto, $status, 1);

    return (int) DB::table('voz_sinais')->where('texto', $texto)->value('id');
}

function vozAgir($teste, int $id, string $acao, array $dados = [])
{
    return $teste->from('/voz-do-cliente')->post("/voz-do-cliente/{$id}/{$acao}", $dados);
}

/** Muda a situação do trabalho como a mesa, o quadro ou o MCP fazem: salvando a tarefa. */
function vozTrabalho(string $tarefa, string $situacao, ?string $motivo = null): void
{
    $t = Modules\Jana\Entities\Mcp\McpTask::where('task_id', $tarefa)->firstOrFail();
    if ($motivo !== null) {
        $t->custom_fields = [Modules\Jana\Entities\Mcp\McpTask::REFUSAL_REASON_KEY => $motivo];
    }
    $t->status = $situacao;
    $t->save();
}

test('UC-VOZ-21 aceitar cria o trabalho com o número do chamado: direto para o superadmin, à espera da Jana para os outros', function (array $permissoes, string $situacao, bool $espera) {
    vozEntrar($this, $permissoes);
    $id = vozNovo($this);

    vozAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total da venda'])->assertRedirect('/voz-do-cliente');

    $tarefa = DB::table('mcp_tasks')->where('task_id', "CHAM-{$id}")->first();
    expect($tarefa)->not->toBeNull();
    expect($tarefa->status)->toBe($situacao);
    expect($tarefa->title)->toBe('Corrigir o total da venda');
    // [T0] a equipe vê o trabalho: nem o relato, nem quem relatou, nem a empresa vão junto.
    $tudo = json_encode((array) $tarefa, JSON_UNESCAPED_UNICODE);
    expect($tudo)->not->toContain('o total mudou sozinho');
    expect($tudo)->not->toContain('Fulano');

    $item = vozLista($this, '?situacao=triaged')->assertOk()->json('props.sinais.itens.0');
    expect($item['status'])->toBe('triaged');
    expect($item['us'])->toBe("CHAM-{$id}");
    expect($item['espera_decisao'])->toBe($espera);
    expect($item['texto'])->toBe('o total mudou sozinho');
    expect($item['historico'][0]['acao'])->toBe('aceito');

    // Dois cliques não criam dois trabalhos.
    vozAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total da venda']);
    expect(DB::table('mcp_tasks')->where('task_id', 'like', "CHAM-{$id}%")->count())->toBe(1);
})->with([
    'superadmin' => [['superadmin'], 'todo', false],
    'quem só tria' => [['vozdocliente.triar'], 'pending_approval', true],
]);

test('UC-VOZ-22 recusado volta para a Entrada com o motivo, e aceito de novo ganha o número seguinte', function () {
    vozEntrar($this, ['vozdocliente.triar']);
    $id = vozNovo($this);
    vozAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total da venda']);

    vozTrabalho("CHAM-{$id}", 'cancelled', 'esperar a tela nova');

    $item = vozLista($this)->json('props.sinais.itens.0');
    expect($item['status'])->toBe('pending');
    expect($item['us'])->toBeNull();
    expect($item['historico'][0])->toMatchArray(['acao' => 'recusado', 'motivo' => 'esperar a tela nova']);

    vozAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total da venda']);
    expect(DB::table('voz_sinais')->where('id', $id)->value('triado_para_us'))->toBe("CHAM-{$id}-2");

    // O trabalho antigo já não manda no chamado.
    vozTrabalho("CHAM-{$id}", 'todo');
    expect(DB::table('voz_sinais')->where('id', $id)->value('triado_para_us'))->toBe("CHAM-{$id}-2");
});

test('UC-VOZ-23 trabalho concluído fecha o chamado, e retomado volta a andar', function () {
    vozEntrar($this, ['superadmin']);
    $id = vozNovo($this);
    vozAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total da venda']);

    vozTrabalho("CHAM-{$id}", 'done');
    expect(DB::table('voz_sinais')->where('id', $id)->value('status'))->toBe('closed');

    vozTrabalho("CHAM-{$id}", 'review');
    expect(DB::table('voz_sinais')->where('id', $id)->value('status'))->toBe('triaged');

    // Tarefa CHAM criada por fora não mexe no chamado de mesmo número.
    $outro = vozNovo($this, 'nunca aceito');
    DB::table('mcp_tasks')->insert([
        'task_id' => "CHAM-{$outro}", 'title' => 'criada por fora', 'module' => 'x', 'status' => 'todo',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    vozTrabalho("CHAM-{$outro}", 'done');
    expect(DB::table('voz_sinais')->where('id', $outro)->value('status'))->toBe('pending');
});

test('UC-VOZ-24 fechar exige como terminou e a resposta, e fechado reabre', function () {
    vozEntrar($this, ['vozdocliente.triar']);
    $id = vozNovo($this);

    vozAgir($this, $id, 'fechar')->assertSessionHasErrors('motivo');
    vozAgir($this, $id, 'fechar', ['motivo' => 'qualquer', 'resposta' => 'x'])->assertSessionHasErrors('motivo');
    vozAgir($this, $id, 'fechar', ['motivo' => 'nao_vamos_fazer'])->assertSessionHasErrors('resposta');
    expect(DB::table('voz_sinais')->where('id', $id)->value('status'))->toBe('pending');

    vozAgir($this, $id, 'fechar', ['motivo' => 'duvida', 'resposta' => 'O desconto fica no rodapé.'])->assertSessionHasNoErrors();
    $item = vozLista($this, '?situacao=closed')->json('props.sinais.itens.0');
    expect($item['status'])->toBe('closed');
    expect($item['resposta'])->toBe('O desconto fica no rodapé.');
    expect($item['historico'][0])->toMatchArray(['acao' => 'fechado', 'motivo' => 'Era uma dúvida']);

    vozAgir($this, $id, 'reabrir');
    $linha = DB::table('voz_sinais')->where('id', $id)->first();
    expect($linha->status)->toBe('pending');
    expect($linha->resposta)->toBeNull();
});

test('UC-VOZ-25 ninguém age em chamado de outra empresa nem sem permissão', function () {
    $outra = $this->seededSupportClientTenant();
    $alheio = vozNovo($this, 'relato alheio', $outra->id);
    $meu = vozNovo($this, 'relato meu');
    $acoes = ['aceitar' => ['titulo' => 'Corrigir o total'], 'fechar' => ['motivo' => 'resolvido', 'resposta' => 'Pronto.'], 'reabrir' => [], 'perguntar' => ['pergunta' => 'Qual pedido?']];

    vozEntrar($this, ['vozdocliente.triar']);
    foreach ($acoes as $acao => $dados) {
        vozAgir($this, $alheio, $acao, $dados)->assertNotFound();
    }

    vozEntrar($this, ['vozdocliente.reportar']);
    foreach ($acoes as $acao => $dados) {
        vozAgir($this, $meu, $acao, $dados)->assertForbidden();
    }

    expect(DB::table('voz_sinais')->whereIn('id', [$alheio, $meu])->pluck('status')->unique()->all())->toBe(['pending']);
    expect(DB::table('mcp_tasks')->where('task_id', 'like', 'CHAM-%')->count())->toBe(0);
});

test('UC-VOZ-41 o chamado mostra até quando responder, pela gravidade, só na empresa que ligou', function () {
    vozEntrar($this, ['vozdocliente.triar']);
    vozSinal($this->business->id, 'não consigo vender', 'pending', 5, 'Ana', 4);
    vozSinal($this->business->id, 'cor errada', 'pending', 5, 'Ana', 1);
    $prazos = function () {
        $r = collect(vozLista($this)->json('props.sinais.itens'))->whereIn('texto', ['não consigo vender', 'cor errada']);

        return $r->pluck('responder_ate', 'texto')->all();
    };
    expect($prazos())->toBe(['não consigo vender' => null, 'cor errada' => null]);

    $recursos = app(\Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento::class);
    $recursos->definir($this->business->id, ['prazo_do_chamado']);
    $com = $prazos();
    expect(\Illuminate\Support\Carbon::parse($com['não consigo vender'])->diffInMinutes(now()))->toBeGreaterThan(55)->toBeLessThan(65) // abriu há 5 h, prazo de 4 h
        ->and($com['cor errada'])->toBeNull(); // gravidade sem prazo combinado
});
