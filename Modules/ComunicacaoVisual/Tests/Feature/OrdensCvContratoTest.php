<?php
// @covers-us US-COMVIS-020

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\ComunicacaoVisual\Http\Controllers\DataController;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WithSeededTenant;

/**
 * OS da gráfica: lista por etapa e avanço até "Entregue"; cliente no orçamento; abas do módulo no menu.
 *
 * Âncora: auditoria de uso de 2026-12-06 (BRIEFING ComunicacaoVisual): B4 "a etapa da OS nasce `arte` e nada
 * a avança … não há estado entregue que alguém grave … não existe lista das OS da CV"; B3 "a API aceita
 * `contato_id` e a tela nunca o envia"; I1 "a Agenda não tem link no menu".
 * Contratos: Ordens.casos.md UC-CVOSL-01..05 · Index.casos.md UC-CVCLI-01 · UC-CVMENU-01.
 *
 * Arranjo (tenant 98 contra 99, ADR 0358). A OS da CV não é FSM (sem current_stage_id): o avanço é a regra
 * de OrdemController::proximas.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com o schema da Comunicação Visual.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $os = fn (int $biz, string $etapa) => DB::table('comvis_os')->insertGetId([
        'business_id' => $biz, 'numero' => 'OSL-'.substr(uniqid(), -10), 'status_etapa' => $etapa,
        'valor_total' => 350, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->arte = $os($this->biz->id, 'arte');
    $this->entrega = $os($this->biz->id, 'entrega');
    $this->concluida = $os($this->biz->id, 'concluida');
    $this->daOutra = $os($this->outra->id, 'arte');
    $this->operador = $this->usuarioComPermissoes(['comvis.os.update_status'], $this->biz);
});

function cvOrdensSessao($t, \App\User $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => $user->business_id, 'business.id' => $user->business_id, 'user.id' => $user->id]);
}

function cvOrdensAvancar($t, \App\User $user, int $os, ?string $etapa): \Illuminate\Http\JsonResponse
{
    cvOrdensSessao($t, $user);
    app()->instance('request', Request::create("/comunicacao-visual/api/os/{$os}/etapa", 'POST', $etapa === null ? [] : ['etapa' => $etapa]));
    try {
        return app()->call([app(OrdemController::class), 'avancar'], ['os' => $os]);
    } catch (HttpException $e) {
        return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
    } catch (ValidationException $e) {
        return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
    }
}

function cvOrdensPagina($t, \App\User $user, array $query = []): array
{
    cvOrdensSessao($t, $user);
    $request = Request::create('/comunicacao-visual/ordens', 'GET', $query);
    $request->headers->set('X-Inertia', 'true');
    $request->headers->set('X-Inertia-Partial-Component', 'ComunicacaoVisual/Ordens');
    // podeAvancar entra na lista: numa visita parcial o Inertia só devolve as props pedidas,
    // e o UC-CVOSL-05 lê justamente ela.
    $request->headers->set('X-Inertia-Partial-Data', 'ordens,contagem,podeAvancar');
    app()->instance('request', $request);
    try {
        $resposta = app()->call([app(OrdemController::class), 'index']);
    } catch (HttpException $e) {
        return ['status' => $e->getStatusCode()];
    }

    return ['status' => 200] + json_decode($resposta->toResponse($request)->getContent(), true);
}

it('UC-CVFIC-19 · a lista diz se falta agendar, se há ida por concluir ou se já dá para entregar; a ida da outra empresa não conta', function () {
    DB::table('comvis_os')->where('id', $this->entrega)->update(['status_etapa' => 'instalacao']);
    $ida = fn (int $biz, int $os, string $status) => DB::table('cv_instalacoes')->insertGetId(['business_id' => $biz, 'os_id' => $os, 'status' => $status, 'data_agendada' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
    $ver = fn () => collect(cvOrdensPagina($this, $this->operador)['props']['ordens'])->pluck('instalacao', 'id')->only([$this->entrega, $this->arte])->all();
    $ida($this->outra->id, $this->entrega, 'agendada');
    $ida($this->biz->id, $this->entrega, 'cancelada');
    expect($ver())->toEqual([$this->entrega => 'agendar', $this->arte => null]);
    $nossa = $ida($this->biz->id, $this->entrega, 'agendada');
    expect($ver()[$this->entrega])->toBe('aberta');
    expect(cvOrdensAvancar($this, $this->operador, $this->entrega, 'concluida')->getStatusCode())->toBe(422);
    DB::table('cv_instalacoes')->where('id', $nossa)->update(['status' => 'concluida']);
    expect($ver()[$this->entrega])->toBeNull();
});

it('UC-CVOSL-01 · a lista abre só as OS desta empresa em aberto; filtrar por etapa traz a entregue', function () {
    $pagina = cvOrdensPagina($this, $this->operador);
    $ids = collect($pagina['props']['ordens'])->pluck('id');

    expect($pagina['component'])->toBe('ComunicacaoVisual/Ordens')
        ->and($ids)->toContain($this->arte)->and($ids)->toContain($this->entrega)
        ->and($ids)->not->toContain($this->concluida)
        ->and($ids)->not->toContain($this->daOutra);
    $linha = collect($pagina['props']['ordens'])->firstWhere('id', $this->entrega);
    expect($linha['proximas'])->toBe(['instalacao', 'concluida']);

    $entregues = collect(cvOrdensPagina($this, $this->operador, ['etapa' => 'concluida'])['props']['ordens'])->pluck('id');
    expect($entregues)->toContain($this->concluida)->and($entregues)->not->toContain($this->arte);
});

it('UC-CVOSL-02 · avança uma etapa por vez da arte até entregue, gravando a data da entrega', function () {
    foreach (['producao', 'finalizando', 'entrega', 'instalacao', 'concluida'] as $etapa) {
        $r = cvOrdensAvancar($this, $this->operador, $this->arte, $etapa);
        expect($r->getStatusCode())->toBe(200, "para {$etapa}")
            ->and($r->getData(true)['os']['etapa'])->toBe($etapa);
    }
    $linha = DB::table('comvis_os')->where('id', $this->arte)->first();
    expect($linha->status_etapa)->toBe('concluida')
        ->and($linha->data_conclusao)->toStartWith(now()->toDateString())
        ->and((float) $linha->valor_total)->toBe(350.0);
});

it('UC-CVOSL-03 · pronta para entrega pode ir direto a entregue (sem instalação)', function () {
    $r = cvOrdensAvancar($this, $this->operador, $this->entrega, 'concluida');

    expect($r->getStatusCode())->toBe(200)
        ->and($r->getData(true)['os']['proximas'])->toBe([]);
    expect(DB::table('comvis_os')->where('id', $this->entrega)->value('status_etapa'))->toBe('concluida');
});

it('UC-CVOSL-04 · pular etapa, voltar, mexer em entregue e OS da 99 são recusados sem gravar', function () {
    expect(cvOrdensAvancar($this, $this->operador, $this->arte, 'entrega')->getStatusCode())->toBe(422)
        ->and(cvOrdensAvancar($this, $this->operador, $this->entrega, 'arte')->getStatusCode())->toBe(422)
        ->and(cvOrdensAvancar($this, $this->operador, $this->concluida, 'arte')->getStatusCode())->toBe(422)
        ->and(cvOrdensAvancar($this, $this->operador, $this->arte, 'cancelada')->getStatusCode())->toBe(422)
        ->and(cvOrdensAvancar($this, $this->operador, $this->daOutra, 'producao')->getStatusCode())->toBe(404);
    expect(cvOrdensAvancar($this, $this->operador, $this->arte, 'entrega')->getData(true)['message'])
        ->toContain('o próximo passo é Produção');

    expect(DB::table('comvis_os')->where('id', $this->arte)->value('status_etapa'))->toBe('arte')
        ->and(DB::table('comvis_os')->where('id', $this->daOutra)->value('status_etapa'))->toBe('arte')
        ->and(DB::table('comvis_os')->where('id', $this->concluida)->value('status_etapa'))->toBe('concluida');
});

it('UC-CVOSL-05 · quem só vê abre a lista sem poder avançar; sem permissão 403', function () {
    $soVe = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $ninguem = $this->usuarioComPermissoes([], $this->biz);

    $pagina = cvOrdensPagina($this, $soVe);
    expect($pagina['status'])->toBe(200)
        ->and($pagina['props']['podeAvancar'])->toBeFalse();
    expect(cvOrdensAvancar($this, $soVe, $this->arte, 'producao')->getStatusCode())->toBe(403)
        ->and(cvOrdensPagina($this, $ninguem)['status'])->toBe(403);
    expect(DB::table('comvis_os')->where('id', $this->arte)->value('status_etapa'))->toBe('arte');
});

it('UC-CVCLI-01 · o orçamento reaberto traz o cliente com celular; contato da 99 não vem', function () {
    $contato = DB::table('contacts')->insertGetId([
        'business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Padaria Sol', 'mobile' => '48999112233',
        'contact_status' => 'active', 'created_by' => $this->operador->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $alheio = DB::table('contacts')->insertGetId([
        'business_id' => $this->outra->id, 'type' => 'customer', 'name' => 'Cliente alheio', 'mobile' => '48988887777',
        'contact_status' => 'active', 'created_by' => $this->operador->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $orc = fn (int $contatoId) => DB::table('comvis_orcamentos')->insertGetId([
        'business_id' => $this->biz->id, 'numero' => 'ORCC-'.substr(uniqid(), -9), 'status' => 'rascunho',
        'contato_id' => $contatoId, 'data_emissao' => now()->toDateString(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $tela = OrcamentoController::paraTela($this->biz->id, $orc($contato));
    expect($tela['cliente'])->toBe(['id' => $contato, 'nome' => 'Padaria Sol', 'celular' => '48999112233']);

    // Linha corrompida apontando contato de outra empresa: a tela não mostra nome nem número dele.
    expect(OrcamentoController::paraTela($this->biz->id, $orc($alheio))['cliente'])->toBeNull();
});

it('UC-CVMENU-01 · as abas do módulo seguem a permissão: Agenda e Ordens para quem vê OS, Materiais para quem cuida do catálogo', function () {
    cvOrdensSessao($this, $this->usuarioComPermissoes(['comvis.os.view'], $this->biz));
    $chaves = collect(DataController::abas())->pluck('key')->all();
    expect($chaves)->toBe(['orcamento', 'ordens', 'agenda']);

    cvOrdensSessao($this, $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.material.manage'], $this->biz));
    $abas = collect(DataController::abas());
    expect($abas->pluck('key')->all())->toBe(['orcamento', 'materiais'])
        ->and($abas->firstWhere('key', 'materiais')['href'])->toBe('/comunicacao-visual/materiais');
});
