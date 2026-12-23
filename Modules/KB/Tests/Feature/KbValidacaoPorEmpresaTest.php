<?php

declare(strict_types=1);

/**
 * Validação dos pedidos do KB escopada pela empresa (Tier 0 — ADR 0093) + slug.
 *
 * Auditoria KB 2026-12-22, eixo 5 (P10 e P16):
 *   - `exists:` cru aceitava id de OUTRA empresa (categoria, subcategoria, nó de passo de
 *     trilha, nó de correção da árvore de decisão, versão). Agora id da 99 é recusado na 98.
 *   - slug sem unique por empresa nem formato: repetido dava 500 na unique do banco, e slug
 *     com `/` ou espaço ficava inalcançável pelas rotas. Agora os dois são 422.
 *
 * Tenant 98 (ADR 0358), adversário 99. Nunca biz=4. Cada caso negativo tem um controle
 * positivo no próprio tenant, para o 422 não ser o validador recusando tudo.
 */

beforeEach(function () {
    kbBootstrapSchema();
    kbCreateBusinessRow(98);
    kbCreateBusinessRow(99);
    kbActAsUser(bizId: 98, userId: 9801, permissions: ['jana.mcp.memory.manage', 'kb.view']);
});

afterEach(function () {
    kbTeardownSchema();
});

function kbValNode(int $bizId, string $slug): int
{
    return (int) \DB::table('kb_nodes')->insertGetId([
        'business_id' => $bizId, 'type' => 'article', 'slug' => $slug,
        'title' => "Nó {$slug}", 'is_editable' => true,
        'body_blocks' => json_encode([['kind' => 'para', 'text' => 'x']]),
        'status' => 'ok', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function kbValCategoria(int $bizId, string $slug): int
{
    return (int) \DB::table('kb_categories')->insertGetId([
        'business_id' => $bizId, 'slug' => $slug, 'label' => "Categoria {$slug}",
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('recusa categoria de outra empresa ao criar nó, e aceita a própria', function () {
    $cat99 = kbValCategoria(99, 'cat-alheia');
    $cat98 = kbValCategoria(98, 'cat-propria');

    $this->postJson('/kb/nodes', ['title' => 'Com categoria alheia', 'category_id' => $cat99])
        ->assertStatus(422)->assertJsonValidationErrors('category_id');
    expect(\DB::table('kb_nodes')->where('category_id', $cat99)->count())->toBe(0);

    $this->postJson('/kb/nodes', ['title' => 'Com categoria própria', 'category_id' => $cat98])
        ->assertCreated();
});

it('recusa categoria de outra empresa ao editar nó', function () {
    kbValNode(98, 'editavel');
    $cat99 = kbValCategoria(99, 'cat-alheia');

    $this->putJson('/kb/nodes/editavel', ['category_id' => $cat99])
        ->assertStatus(422)->assertJsonValidationErrors('category_id');
});

it('recusa nó de outra empresa num passo de trilha, e aceita o próprio', function () {
    $no99 = kbValNode(99, 'no-alheio');
    $no98 = kbValNode(98, 'no-proprio');

    $this->postJson('/kb/paths', ['title' => 'Trilha alheia', 'steps' => [['node_id' => $no99]]])
        ->assertStatus(422)->assertJsonValidationErrors('steps.0.node_id');
    expect(\DB::table('kb_path_steps')->where('node_id', $no99)->count())->toBe(0);

    $this->postJson('/kb/paths', ['title' => 'Trilha própria', 'steps' => [['node_id' => $no98]]])
        ->assertCreated();
});

it('recusa nó de correção de outra empresa na árvore de decisão, e aceita o próprio', function () {
    $no99 = kbValNode(99, 'fix-alheio');
    $no98 = kbValNode(98, 'fix-proprio');

    $this->postJson('/kb/decision-trees', [
        'title' => 'Árvore alheia',
        'steps' => [['question' => 'Liga?', 'yes_fix_node_id' => $no99, 'no_fix_node_id' => $no99]],
    ])->assertStatus(422)->assertJsonValidationErrors(['steps.0.yes_fix_node_id', 'steps.0.no_fix_node_id']);

    $this->postJson('/kb/decision-trees', [
        'title' => 'Árvore própria',
        'steps' => [['question' => 'Liga?', 'yes_fix' => 'Siga o manual.', 'yes_fix_node_id' => $no98, 'no_fix' => 'Ligue na tomada.']],
    ])->assertCreated();
});

it('recusa versão de outra empresa ao restaurar versão', function () {
    kbValNode(98, 'com-versao');
    $no99 = kbValNode(99, 'versao-alheia');
    $versao99 = (int) \DB::table('kb_node_versions')->insertGetId([
        'business_id' => 99, 'node_id' => $no99, 'version_at' => now(),
        'snapshot' => json_encode(['title' => 'alheio']),
    ]);

    $this->postJson('/kb/nodes/com-versao/restore-version', ['version_id' => $versao99])
        ->assertStatus(422)->assertJsonValidationErrors('version_id');
});

it('slug repetido na mesma empresa dá 422, não 500; o mesmo slug em outra empresa não conta', function () {
    kbValNode(99, 'manual-plotter');

    $this->postJson('/kb/nodes', ['title' => 'Manual do plotter', 'slug' => 'manual-plotter'])
        ->assertCreated();

    $this->postJson('/kb/nodes', ['title' => 'Outro', 'slug' => 'manual-plotter'])
        ->assertStatus(422)->assertJsonValidationErrors('slug');
    expect(\DB::table('kb_nodes')->where('business_id', 98)->where('slug', 'manual-plotter')->count())->toBe(1);
});

it('título repetido sem slug dá 422 (o slug derivado também é único por empresa)', function () {
    $this->postJson('/kb/paths', ['title' => 'Rotina do balcão'])->assertCreated();
    $this->postJson('/kb/paths', ['title' => 'Rotina do balcão'])
        ->assertStatus(422)->assertJsonValidationErrors('slug');

    $this->postJson('/kb/decision-trees', ['title' => 'Plotter não liga', 'steps' => [['question' => 'Liga?', 'yes_fix' => 'Pronto.', 'no_fix' => 'Ligue na tomada.']]])
        ->assertCreated();
    $this->postJson('/kb/decision-trees', ['title' => 'Plotter não liga', 'steps' => [['question' => 'Liga?', 'yes_fix' => 'Pronto.', 'no_fix' => 'Ligue na tomada.']]])
        ->assertStatus(422)->assertJsonValidationErrors('slug');
});

it('slug fora do formato das rotas dá 422', function (string $slug) {
    $this->postJson('/kb/nodes', ['title' => 'Formato', 'slug' => $slug])
        ->assertStatus(422)->assertJsonValidationErrors('slug');
})->with(['com barra' => 'a/b', 'com espaço' => 'a b', 'com ponto' => 'a.b']);
