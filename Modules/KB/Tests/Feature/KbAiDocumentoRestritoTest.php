<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\KB\Entities\KbNode;
use Modules\KB\Services\Dtos\SummaryResult;
use Modules\KB\Services\KbRagService;

/**
 * UC-KB-02 [T0] na IA e na trilha — auditoria KB 2026-12-22, lote 0 (PR 0.2).
 *
 * A lista e a leitura (`/kb`, `/kb/nodes/{slug}`) já escondiam nó-ponte cujo documento
 * é `admin_only` ou pede `scope_required` que o usuário não tem (KbNodeBodyReaderTest I2).
 * Três caminhos não aplicavam a mesma trava e entregavam o conteúdo:
 *   1. `KbRagService::summarize` lia o corpo e mandava ao modelo;
 *   2. `KbRagService::ask` montava o prompt com o que o índice `kb_corpus` devolvesse
 *      (o índice é alimentado por `KbCorpusBuilder::streamDocuments`, sem usuário);
 *   3. `GET /kb/paths/{slug}` devolvia `steps.node.excerpt` (até 400 caracteres do corpo).
 * Os três agora usam `KbNode::scopeAcessivelPara`, a regra da leitura.
 *
 * Não chama LLM: o summarize é provado pelo cache (o mesmo resumo em cache sai para quem
 * pode ler e é negado a quem não pode) e o ask pelo filtro aplicado aos hits do índice.
 *
 * Par fictício 98×99 (ADR 0358). Nunca biz=1 nem biz=4.
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite: roda na lane MySQL (kb-pest) ou no CT 100.');
    }

    kbBootstrapSchema();
    kbCreateBusinessRow(98);
    kbCreateBusinessRow(99);
    config(['cache.default' => 'array']);
});

afterEach(function () {
    kbTeardownSchema();
});

/**
 * Nó-ponte na 98 apontando para um documento da 98, com a restrição pedida.
 *
 * @return array{node_id:int, doc_id:int, slug:string}
 */
function kbL0NoRestrito(string $slug, string $corpo, array $restricao = []): array
{
    $docId = kbCreateMcpDoc(98, 'adr', [
        'slug'       => $slug,
        'title'      => "Doc {$slug}",
        'content_md' => $corpo,
        'git_path'   => "memory/decisions/{$slug}.md",
    ]);
    if ($restricao !== []) {
        DB::table('mcp_memory_documents')->where('id', $docId)->update($restricao);
    }

    $nodeId = DB::table('kb_nodes')->insertGetId([
        'business_id'   => 98,
        'type'          => 'adr',
        'slug'          => $slug,
        'title'         => "Doc {$slug}",
        'excerpt'       => mb_substr($corpo, 0, 400),
        'body_blocks'   => null,
        'is_editable'   => false,
        'source_doc_id' => $docId,
        'status'        => 'ok',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    return ['node_id' => $nodeId, 'doc_id' => $docId, 'slug' => $slug];
}

function kbL0ResumoEmCache(string $slug): void
{
    $node = KbNode::query()->withoutGlobalScopes() // SUPERADMIN: montagem de fixture
        ->where('business_id', 98)->where('slug', $slug)->with('sourceDoc')->firstOrFail();

    $ref = new ReflectionMethod(KbRagService::class, 'summarizeCacheKey');
    $ref->setAccessible(true);
    $key = $ref->invoke(new KbRagService(), $slug, 98, $node);

    Cache::put($key, new SummaryResult(
        tldr: 'RESUMO-DO-RESTRITO-KBL0',
        bulletPoints: ['ponto'],
        audienceHint: null,
        sourceNodeId: (int) $node->id,
        sourceSlug: $slug,
        sourceType: 'adr',
        latencyMs: 1,
        tokensIn: 0,
        tokensOut: 0,
        costEstimatedBrl: 0.0,
        cacheHit: false,
    ), 600);
}

it('summarize nega documento com scope_required a quem nao tem a permissao, e entrega a quem tem', function () {
    $no = kbL0NoRestrito('kbl0-escopado-sum', "# X\n\nSEGREDO-ESCOPADO-SUM\n", ['scope_required' => 'kb.l0.segredo']);
    kbL0ResumoEmCache($no['slug']);
    $rag = new KbRagService();

    $semAcesso = kbActAsUser(bizId: 98, userId: 980201, permissions: ['jana.mcp.memory.manage']);
    expect(fn () => $rag->summarize($no['slug'], 98, $semAcesso))->toThrow(\InvalidArgumentException::class);

    // Controle: mesmo nó, mesmo cache — quem tem a permissão recebe o resumo.
    $comAcesso = kbActAsUser(bizId: 98, userId: 980202, permissions: ['jana.mcp.memory.manage', 'kb.l0.segredo']);
    expect($rag->summarize($no['slug'], 98, $comAcesso)->tldr)->toBe('RESUMO-DO-RESTRITO-KBL0');
});

it('summarize nega documento admin_only e trata usuario nulo como sem privilegio', function () {
    $no = kbL0NoRestrito('kbl0-admin-sum', "# X\n\nSEGREDO-ADMIN-SUM\n", ['admin_only' => 1]);
    kbL0ResumoEmCache($no['slug']);
    $rag = new KbRagService();

    $user = kbActAsUser(bizId: 98, userId: 980203, permissions: ['jana.mcp.memory.manage']);
    expect(fn () => $rag->summarize($no['slug'], 98, $user))->toThrow(\InvalidArgumentException::class)
        ->and(fn () => $rag->summarize($no['slug'], 98, null))->toThrow(\InvalidArgumentException::class);
});

it('POST /kb/ai/summarize devolve 404 e nao vaza o resumo de documento restrito', function () {
    $no = kbL0NoRestrito('kbl0-http-sum', "# X\n\nSEGREDO-HTTP-SUM\n", ['admin_only' => 1]);
    kbL0ResumoEmCache($no['slug']);

    // Papel de Admin da empresa: o middleware `can:kb.ai.ask|jana.mcp.memory.manage` do controller
    // não trata a barra como "ou" e responde 403 a quem só tem a permissão (achado em aberto). O
    // Admin da empresa passa pela porta e NÃO é superadmin: o documento restrito segue escondido.
    $admin = kbActAsUser(bizId: 98, userId: 980204);
    $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(
        ['name' => 'Admin#98', 'guard_name' => 'web', 'business_id' => 98]
    ));

    $resp = $this->postJson("/kb/ai/summarize/{$no['slug']}");

    expect($resp->status())->toBe(404)
        ->and($resp->getContent())->not->toContain('RESUMO-DO-RESTRITO-KBL0');
});

it('ask descarta os hits do indice que o usuario nao pode ler', function () {
    $restrito = kbL0NoRestrito('kbl0-ask-restrito', "# X\n\nSEGREDO-ASK\n", ['admin_only' => 1]);
    $livre    = kbL0NoRestrito('kbl0-ask-livre', "# Y\n\nCONTEUDO-LIVRE-ASK\n");

    $user = kbActAsUser(bizId: 98, userId: 980205, permissions: ['jana.mcp.memory.manage']);

    $hits = collect([
        ['kb_node_id' => $restrito['node_id'], 'slug' => $restrito['slug'], 'snippet' => 'SEGREDO-ASK', 'score' => 0.9],
        ['kb_node_id' => $livre['node_id'],    'slug' => $livre['slug'],    'snippet' => 'CONTEUDO-LIVRE-ASK', 'score' => 0.5],
    ]);

    $ref = new ReflectionMethod(KbRagService::class, 'somenteAcessiveis');
    $ref->setAccessible(true);

    $paraUsuario = $ref->invoke(new KbRagService(), $hits, 98, $user);
    $paraNulo    = $ref->invoke(new KbRagService(), $hits, 98, null);

    expect($paraUsuario->pluck('kb_node_id')->all())->toBe([$livre['node_id']])
        ->and($paraNulo->pluck('kb_node_id')->all())->toBe([$livre['node_id']]);

    // Hit de outra empresa também cai (o índice é por business, mas o filtro não confia nele).
    $outra = $ref->invoke(new KbRagService(), $hits, 99, $user);
    expect($outra)->toHaveCount(0);
});

it('cache do ask separa perfis de acesso diferentes', function () {
    $ref = new ReflectionMethod(KbRagService::class, 'perfilDeAcesso');
    $ref->setAccessible(true);
    $rag = new KbRagService();

    $comum   = kbActAsUser(bizId: 98, userId: 980206, permissions: ['jana.mcp.memory.manage']);
    $escopo  = kbActAsUser(bizId: 98, userId: 980207, permissions: ['jana.mcp.memory.manage', 'kb.l0.segredo']);
    $igual   = kbActAsUser(bizId: 98, userId: 980208, permissions: ['jana.mcp.memory.manage']);

    expect($ref->invoke($rag, $comum))->not->toBe($ref->invoke($rag, $escopo))
        ->and($ref->invoke($rag, $comum))->toBe($ref->invoke($rag, $igual))
        ->and($ref->invoke($rag, null))->toBe('anon');
});

it('trilha nao devolve titulo nem trecho de no restrito, e mantem o no liberado', function () {
    $restrito = kbL0NoRestrito('kbl0-trilha-restrito', "# X\n\nSEGREDO-TRILHA\n", ['admin_only' => 1]);
    $livre    = kbL0NoRestrito('kbl0-trilha-livre', "# Y\n\nTRECHO-LIVRE-TRILHA\n");

    $pathId = DB::table('kb_paths')->insertGetId([
        'business_id' => 98, 'slug' => 'kbl0-trilha', 'title' => 'Trilha L0',
        'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach ([$restrito, $livre] as $i => $no) {
        DB::table('kb_path_steps')->insert([
            'business_id' => 98, 'path_id' => $pathId, 'node_id' => $no['node_id'],
            'position' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    kbActAsUser(bizId: 98, userId: 980209, permissions: ['jana.mcp.memory.manage']);

    $resp = $this->getJson('/kb/paths/kbl0-trilha');

    $resp->assertOk();
    expect($resp->getContent())->not->toContain('SEGREDO-TRILHA')
        ->and($resp->getContent())->not->toContain('kbl0-trilha-restrito')
        ->and($resp->getContent())->toContain('TRECHO-LIVRE-TRILHA');
});
