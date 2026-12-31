<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

/**
 * Contrato da tela VIVA `/kb` — SOPs / KB Unificado tri-pane. Desde 2026-12-17 ([W]: fica a v2)
 * `/kb` serve esta tela; `/kb/v2` e `/sops` são 302 para `/kb`.
 *
 * `uses(Tests\TestCase::class)` já aplicado globalmente em tests/Pest.php
 * (uses(TestCase::class)->in(Modules/KB/Tests/Feature)). NÃO redeclarar aqui.
 *
 * Estado (2026-07-17): `kb.v2` e o alias `sops.index` agora roteiam pra
 * `KbController@indexV2`, que serve DADO REAL de kb_nodes (charter §8-bis passo 2).
 * A tela saiu do mock (`usingMock = !props.nodes` → false). Este teste blinda o
 * contrato da rota: auth + permissão (`jana.mcp.memory.manage`, do constructor),
 * render, read-only, sem side-effects, e Tier 0 FORTE (V5: o payload serve nodes e
 * o global scope isola biz=99). UC-06 (fallback mock) foi REVOGADO com o Controller.
 *
 * Multi-tenant Tier 0 IRREVOGÁVEL (ADR 0093): NUNCA biz=4 (ROTA LIVRE prod).
 * biz=1 canônico (ADR 0101); biz=99 = cliente fictício cross-tenant.
 *
 * Casos: resources/js/Pages/kb/Index.v2.casos.md (UC-KBV2-01..06 + UC-KBV2-13)
 *
 * @covers-us US-KB-004
 * @covers-us US-KB-005
 * @covers-us US-KB-008
 * @see resources/js/Pages/kb/Index.v2.charter.md
 * @see Modules/KB/Http/routes.php — Route::get('/v2') + prefix('sops')
 * @see Modules/KB/Tests/Feature/Wave26KbSmokeTest.php — pattern smoke rota Inertia
 */

// Guard SQLite: kbActAsUser/kbBootstrapSchema montam schema kb_* + business/users.
// KB dogfooding roda em MySQL real (CT 100, oimpresso-staging biz=1) — ADR 0101.
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped(
            'SQLite: rodar no CT 100 (oimpresso-staging MySQL, biz=1). ADR 0101 / ADR 0061.'
        );
    }

    // BLOQUEADOR 1 (lane, não prod): a lane kb-pest NÃO builda o front — stub de manifest
    // só, sem os .tsx resolvíveis pelo view-finder. `config/inertia.php` tem
    // `testing.ensure_pages_exist => true` (SEPARADO de `pages.ensure_pages_exist => false`),
    // então `assertInertia(->component('kb/Index.v2'))` tenta localizar o arquivo em disco e
    // falha "Inertia page component file [kb/Index.v2] does not exist" (AssertableInertia:110).
    // O contrato aqui é o NOME do componente Inertia servido pela rota, não que o bundle exista —
    // desligamos a checagem de disco (padrão canônico pra testar componente sem build). O
    // arquivo resources/js/Pages/kb/Index.v2.tsx EXISTE e prod renderiza; é artefato de lane.
    config(['inertia.testing.ensure_pages_exist' => false]);

    kbBootstrapSchema();
});

afterEach(function () {
    kbTeardownSchema();
});

// ── UC-KBV2-01 — rota viva exige autenticação ──────────────────────────────
it('UC-KBV2-01 · V1: GET /kb anonimo redireciona login (nunca 200 nem 500)', function () {
    $response = $this->get('/kb');

    expect($response->status())->not->toBe(200);
    expect($response->status())->not->toBe(500);
    // stack middleware `auth` → redirect login (302) OR 401/403.
    expect(in_array($response->status(), [302, 401, 403], true))->toBeTrue();
});

it('UC-KBV2-01 · V1b: GET /sops anonimo tambem exige auth', function () {
    $response = $this->get('/sops');

    expect($response->status())->not->toBe(200);
    expect($response->status())->not->toBe(500);
    expect(in_array($response->status(), [302, 401, 403], true))->toBeTrue();
});

// ── UC-KBV2-02 — renderiza o componente Inertia kb/Index.v2 ─────────────────
it('V2: rotas kb.v2 e sops.index estao registradas nomeadas', function () {
    expect(\Route::has('kb.v2'))->toBeTrue();
    expect(\Route::has('sops.index'))->toBeTrue();
});

// NOTA: o Controller `KbController@indexV2` exige `can:jana.mcp.memory.manage`
// (constructor do KbController — MESMA permissão da V3 /kb, consistente). Por isso os
// testes autenticados concedem a permissão ao user biz=1.
$permKb = ['jana.mcp.memory.manage'];

it('UC-KBV2-02 · V2b: GET /kb autenticado renderiza Inertia kb/Index.v2', function () use ($permKb) {
    kbActAsUser(bizId: 1, permissions: $permKb);

    $response = $this->get('/kb');

    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $p) => $p->component('kb/Index.v2'));
});

// Decisão [W] 2026-12-17: fica a v2, servida em /kb. /kb/v2 e /sops viram 302 para /kb
// e levam a query junto (filtro e link antigo continuam valendo).
it('UC-KBV2-02 · V2c: /kb/v2 e /sops redirecionam 302 para /kb preservando a query', function () use ($permKb) {
    kbActAsUser(bizId: 1, permissions: $permKb);

    $this->get('/kb/v2')->assertStatus(302)->assertRedirect('/kb');
    $this->get('/sops')->assertStatus(302)->assertRedirect('/kb');
    $this->get('/kb/v2?category=fiscal&q=nfe')->assertStatus(302)->assertRedirect('/kb?category=fiscal&q=nfe');
});

// ── UC-KBV2-03 — GET é read-only (não muta estado) ─────────────────────────
it('UC-KBV2-03 · V3: GET /kb/v2 nao escreve em kb_nodes nem kb_node_versions (read-only)', function () use ($permKb) {
    kbActAsUser(bizId: 1, permissions: $permKb);

    $nodesAntes    = DB::table('kb_nodes')->count();
    $versionsAntes = DB::table('kb_node_versions')->count();

    $this->get('/kb')->assertOk();

    expect(DB::table('kb_nodes')->count())->toBe($nodesAntes);
    expect(DB::table('kb_node_versions')->count())->toBe($versionsAntes);
});

// ── UC-KBV2-04 — abrir a tela não dispara Jobs nem IA ──────────────────────
it('UC-KBV2-04 · V4: GET /kb/v2 nao enfileira nenhum Job (sem IA/email/whatsapp no render)', function () use ($permKb) {
    kbActAsUser(bizId: 1, permissions: $permKb);
    Queue::fake();

    $this->get('/kb')->assertOk();

    Queue::assertNothingPushed();
});

// ── UC-KBV2-05 — Tier 0: rota não vaza nós de outro business_id (PROVA FORTE) ─
it('UC-KBV2-05 · V5: payload servido a biz=1 nao contem no de biz=99 (ADR 0093)', function () use ($permKb) {
    // Nó seedado no tenant CLIENTE fictício (biz=99), NUNCA biz=4 (ROTA LIVRE prod).
    kbActAsUser(bizId: 99, permissions: $permKb);
    DB::table('kb_nodes')->insert([
        'business_id' => 99,
        'type'        => 'article',
        'slug'        => 'segredo-biz99-nao-vaza',
        'title'       => 'SEGREDO BIZ99 NAO PODE VAZAR',
        'is_editable' => true,
        'body_blocks' => json_encode([['kind' => 'para', 'text' => 'confidencial']]),
        'status'      => 'ok',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);
    // Um nó do PRÓPRIO business (biz=1) — pra provar que o payload NÃO é vazio.
    kbActAsUser(bizId: 1, permissions: $permKb);
    DB::table('kb_nodes')->insert([
        'business_id' => 1,
        'type'        => 'article',
        'slug'        => 'doc-biz1-visivel',
        'title'       => 'DOC BIZ1 VISIVEL',
        'is_editable' => false,
        'status'      => 'ok',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $response = $this->get('/kb');

    $response->assertOk();
    // PROVA FORTE (o Controller agora SERVE nodes, então isto morde de verdade):
    // o payload TEM nodes.data (não é mais mock), e o nó de biz=99 NÃO está lá —
    // é o global scope do KbNode isolando o tenant (ADR 0093), não "por construção".
    $response->assertInertia(fn (AssertableInertia $p) =>
        $p->component('kb/Index.v2')->has('nodes.data')
    );
    expect($response->getContent())->not->toContain('SEGREDO BIZ99 NAO PODE VAZAR');
    expect($response->getContent())->not->toContain('segredo-biz99-nao-vaza');
    // e o do próprio business aparece:
    expect($response->getContent())->toContain('doc-biz1-visivel');
});

// ── UC-KBV2-06 — ⚰️ REVOGADO: o Controller entrega props, a tela sai do mock ──
// A V6 antiga assertava `missing('nodes')` — o contrato da era-mock. O Controller
// `indexV2` agora PASSA `nodes`/`categories`/`business`, então `missing('nodes')`
// seria FALSO. Revogado no MESMO commit do Controller (charter §8-bis passo 2).
// Substituído pela prova de que a tela recebe DADO REAL:
it('V6: GET /kb/v2 serve DADO REAL — nodes + categories + business (não mock)', function () use ($permKb) {
    kbActAsUser(bizId: 1, permissions: $permKb);
    DB::table('kb_nodes')->insert([
        'business_id' => 1, 'type' => 'adr', 'slug' => 'adr-real-0001',
        'title' => 'ADR real', 'is_editable' => false, 'status' => 'ok',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $response = $this->get('/kb');

    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $p) =>
        $p->component('kb/Index.v2')
            ->has('nodes.data')          // serve nós reais (usingMock = !props.nodes → false)
            ->has('categories')          // lateral real
            ->has('subcategories')
            ->has('business.name')       // NOVO-A: rótulo da empresa ativa
    );
});

// ── UC-KBV2-13 — Fase #5: code_drift_state chega no payload, scopado (Tier 0) ─
// O sinal doc↔código (kb:drift-detector A1/A2) surface na UI (5º quadrante +
// badge). Aqui o contrato de BACKEND: o campo já viaja (buildListQuery = select *),
// e o drift de outro business NÃO vaza (global scope de KbNode, ADR 0093).
it('V7: payload de biz=1 carrega code_drift_state e nao vaza drift de biz=99 (UC-KBV2-13)', function () use ($permKb) {
    // nó driftado no tenant fictício biz=99 — NUNCA pode aparecer pra biz=1.
    // Insert RAW (business_id explícito) — dispensa actingAs(99), então o footprint
    // de permissão fica idêntico a V6/V3 (1 grant só), sem adicionar churn ao
    // PermissionRegistrar compartilhado (ver kbActAsUser BLOQUEADOR 2, flake 403).
    kbCreateBusinessRow(99);
    DB::table('kb_nodes')->insert([
        'business_id'      => 99,
        'type'             => 'article',
        'slug'             => 'drift-biz99-oculto',
        'title'            => 'DRIFT BIZ99 OCULTO',
        'is_editable'      => true,
        'body_blocks'      => json_encode([['kind' => 'para', 'text' => 'x']]),
        'status'           => 'ok',
        'code_drift_state' => json_encode([
            'checked_at' => now()->toIso8601String(),
            'refs'       => [['path' => 'ModulesSecretoBiz99.php', 'drift_type' => 'reference_deleted_path']],
        ]),
        'created_at'       => now(),
        'updated_at'       => now(),
    ]);
    // nó driftado do PRÓPRIO business (biz=1) — deve chegar no payload com o campo.
    kbActAsUser(bizId: 1, permissions: $permKb);
    DB::table('kb_nodes')->insert([
        'business_id'      => 1,
        'type'             => 'adr',
        'slug'             => 'adr-biz1-com-drift',
        'title'            => 'ADR BIZ1 COM DRIFT',
        'is_editable'      => false,
        'status'           => 'ok',
        'code_drift_state' => json_encode([
            'checked_at' => now()->toIso8601String(),
            'refs'       => [['path' => 'memory-decisions-0000-removida.md', 'drift_type' => 'reference_deleted_path']],
        ]),
        'created_at'       => now(),
        'updated_at'       => now(),
    ]);

    $response = $this->get('/kb');

    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $p) => $p->component('kb/Index.v2')->has('nodes.data'));

    // (substrings sem barra "/" pra não depender do escape JSON do data-page)
    // o path driftado do próprio business viaja serializado no payload:
    expect($response->getContent())->toContain('memory-decisions-0000-removida.md');
    // Tier 0: nada do drift de biz=99 (nem título nem path):
    expect($response->getContent())->not->toContain('DRIFT BIZ99 OCULTO');
    expect($response->getContent())->not->toContain('ModulesSecretoBiz99.php');
});

// ── UC-KBV2-15 — Trilhas e troubleshooter vêm da empresa, nunca de exemplo ──────
// Lote 1 da auditoria KB (2026-12-22): a tela caía em MOCK_PATHS/MOCK_TROUBLESHOOTERS
// em produção porque o controller não mandava `paths` nem `decision_trees`. Agora manda,
// adiadas (Inertia::defer). Tenant 98 (o da empresa) × 99 (outra empresa), ADR 0358.
it('UC-KBV2-15 · V8: paths e decision_trees chegam adiados, da empresa 98, sem nada da 99', function () use ($permKb) {
    kbCreateBusinessRow(99);
    $agora = now();
    DB::table('kb_paths')->insert([
        'business_id' => 99, 'slug' => 'trilha-biz99-oculta', 'title' => 'TRILHA BIZ99 OCULTA',
        'status' => 'published', 'hue' => 240, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    DB::table('kb_decision_trees')->insert([
        'business_id' => 99, 'slug' => 'arvore-biz99-oculta', 'title' => 'ARVORE BIZ99 OCULTA',
        'status' => 'published', 'hue' => 240, 'created_at' => $agora, 'updated_at' => $agora,
    ]);

    kbActAsUser(bizId: 98, userId: 9801, permissions: $permKb);
    $noId = DB::table('kb_nodes')->insertGetId([
        'business_id' => 98, 'type' => 'article', 'slug' => 'passo-biz98', 'title' => 'Passo 98',
        'is_editable' => true, 'body_blocks' => json_encode([]), 'status' => 'ok',
        'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $trilhaId = DB::table('kb_paths')->insertGetId([
        'business_id' => 98, 'slug' => 'trilha-biz98', 'title' => 'Trilha 98',
        'status' => 'published', 'hue' => 145, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    DB::table('kb_paths')->insert([
        'business_id' => 98, 'slug' => 'trilha-biz98-rascunho', 'title' => 'Rascunho 98',
        'status' => 'draft', 'hue' => 145, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    DB::table('kb_path_steps')->insert([
        'business_id' => 98, 'path_id' => $trilhaId, 'node_id' => $noId, 'position' => 1,
        'step_type' => 'leitura', 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $arvoreId = DB::table('kb_decision_trees')->insertGetId([
        'business_id' => 98, 'slug' => 'arvore-biz98', 'title' => 'Arvore 98',
        'status' => 'published', 'hue' => 60, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    foreach ([1, 2] as $pos) {
        DB::table('kb_decision_tree_steps')->insert([
            'business_id' => 98, 'tree_id' => $arvoreId, 'position' => $pos,
            'question' => "Pergunta {$pos}", 'yes_fix' => 'sim', 'no_fix' => 'nao',
            'created_at' => $agora, 'updated_at' => $agora,
        ]);
    }

    $props = null;
    $response = $this->get('/kb');
    $response->assertOk();
    // Closure comum (não arrow fn): a arrow fn captura $props por valor.
    $response->assertInertia(function (AssertableInertia $p) use (&$props) {
        $p->component('kb/Index.v2')
            ->missing('paths')            // adiadas: não vêm no 1º pedido
            ->missing('decision_trees')
            ->loadDeferredProps(function (AssertableInertia $r) use (&$props) {
                $props = $r->toArray()['props'];
            });
    });
    // A primeira pintura não carrega nada de trilha/árvore (nem da 99).
    expect($response->getContent())->not->toContain('TRILHA BIZ99 OCULTA');

    expect($props)->toBeArray('as props adiadas não chegaram no 2º pedido');
    $trilhas = collect($props['paths']);
    $arvores = collect($props['decision_trees']);

    // Controle positivo: o dado da própria empresa chega, com passo e nó.
    expect($trilhas->pluck('slug')->all())->toBe(['trilha-biz98']);
    expect($trilhas->first()['steps'])->toHaveCount(1);
    expect($trilhas->first()['steps'][0]['node']['slug'])->toBe('passo-biz98');
    expect($arvores->pluck('slug')->all())->toBe(['arvore-biz98']);
    expect(collect($arvores->first()['steps'])->pluck('question')->all())->toBe(['Pergunta 1', 'Pergunta 2']);

    // Tier 0: nada da empresa 99; rascunho não aparece.
    $json = json_encode($props);
    expect(str_contains($json, 'TRILHA BIZ99 OCULTA'))->toBeFalse();
    expect(str_contains($json, 'ARVORE BIZ99 OCULTA'))->toBeFalse();
    expect(str_contains($json, 'trilha-biz98-rascunho'))->toBeFalse();
});

// ── UC-KBV2-16 — a lista alcança o acervo inteiro (US-KB-008) ───────────────────
// O teto antigo era 2000: em 2026-12-29 a empresa tinha 2.782 documentos e os mais antigos não
// apareciam na lista, na busca nem nas contagens. O nó mais antigo é o que o teto cortava.
it('UC-KBV2-16 · V9: acima de 2000 nós, o mais antigo também chega, e nada da empresa 99', function () use ($permKb) {
    kbCreateBusinessRow(99);
    kbActAsUser(bizId: 98, userId: 9801, permissions: $permKb);

    $no = fn (int $biz, string $slug, $quando) => [
        'business_id' => $biz, 'type' => 'adr', 'slug' => $slug, 'title' => $slug,
        'is_editable' => false, 'status' => 'ok', 'created_at' => $quando, 'updated_at' => $quando,
    ];
    $linhas = [$no(98, 'o-mais-antigo-98', now()->subYear()), $no(99, 'oculto-99', now())];
    for ($i = 1; $i <= 2004; $i++) {
        $linhas[] = $no(98, "doc-98-{$i}", now());
    }
    foreach (array_chunk($linhas, 500) as $bloco) {
        DB::table('kb_nodes')->insert($bloco);
    }

    $slugs = null;
    $total = null;
    $this->get('/kb')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$slugs, &$total) {
        $nodes = $p->toArray()['props']['nodes'];
        $slugs = array_column($nodes['data'], 'slug');
        $total = $nodes['total'];
    });

    expect($slugs)->toHaveCount(2005);
    expect($total)->toBe(2005);
    expect(in_array('o-mais-antigo-98', $slugs, true))->toBeTrue();
    expect(in_array('oculto-99', $slugs, true))->toBeFalse();
});
