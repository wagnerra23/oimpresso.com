<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\KB\Entities\KbCategory;
use Modules\KB\Entities\KbDecisionTree;
use Modules\KB\Entities\KbDecisionTreeStep;
use Modules\KB\Entities\KbNodeVersion;
use Modules\KB\Entities\KbPath;
use Modules\KB\Entities\KbPathStep;
use Modules\KB\Entities\KbSubcategory;

/**
 * Isolamento entre empresas nas 8 tabelas do KB que não tinham teste (auditoria 2026-12-22).
 *
 * Par canônico 98 × 99 (ADR 0358 — tenant fictício 98; nunca biz=4). Cada tabela é provada
 * nas DUAS direções: sessão 98 só enxerga a linha de 98, sessão 99 só enxerga a de 99, e
 * nenhuma das duas acha a linha da outra pelo id. O controle positivo (a linha da própria
 * empresa aparece) é o que impede o teste de passar por vácuo — se o seed falhar, a
 * contagem esperada (1) reprova.
 *
 * kb_health_history não tem Model: o isolamento dela é do comando `kb:health-check
 * --snapshot`, provado aqui pelos dois lados (snapshot de 98 não grava 99 e vice-versa).
 *
 * @see Modules/KB/Entities/Concerns/BelongsToBusinessTrait.php
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md
 */

const KB_ISO_USER = [98 => 9801, 99 => 9901];

beforeEach(function () {
    kbBootstrapSchema();
    kbCreateBusinessRow(98);
    kbCreateBusinessRow(99);
});

afterEach(function () {
    kbTeardownSchema();
});

/**
 * Semeia UMA linha por tabela para a empresa, por DB::table (sem scope nem auto-fill).
 *
 * @return array<string,int> id da linha por tabela
 */
function kbIsoSeed(int $biz): array
{
    $now = now();
    $ids = [];

    $ids['kb_categories'] = (int) DB::table('kb_categories')->insertGetId([
        'business_id' => $biz, 'slug' => "cat-{$biz}", 'label' => "Categoria {$biz}",
        'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $ids['kb_subcategories'] = (int) DB::table('kb_subcategories')->insertGetId([
        'business_id' => $biz, 'category_id' => $ids['kb_categories'], 'slug' => "sub-{$biz}",
        'label' => "Sub {$biz}", 'created_at' => $now, 'updated_at' => $now,
    ]);
    $nodeId = (int) DB::table('kb_nodes')->insertGetId([
        'business_id' => $biz, 'type' => 'article', 'slug' => "no-{$biz}", 'title' => "Nó {$biz}",
        'is_editable' => true, 'body_blocks' => json_encode([['kind' => 'para', 'text' => "x{$biz}"]]),
        'status' => 'ok', 'created_at' => $now, 'updated_at' => $now,
    ]);
    $ids['kb_paths'] = (int) DB::table('kb_paths')->insertGetId([
        'business_id' => $biz, 'slug' => "trilha-{$biz}", 'title' => "Trilha {$biz}",
        'status' => 'published', 'created_at' => $now, 'updated_at' => $now,
    ]);
    $ids['kb_path_steps'] = (int) DB::table('kb_path_steps')->insertGetId([
        'business_id' => $biz, 'path_id' => $ids['kb_paths'], 'node_id' => $nodeId,
        'position' => 1, 'step_type' => 'leitura', 'created_at' => $now, 'updated_at' => $now,
    ]);
    $ids['kb_decision_trees'] = (int) DB::table('kb_decision_trees')->insertGetId([
        'business_id' => $biz, 'slug' => "arvore-{$biz}", 'title' => "Árvore {$biz}",
        'status' => 'published', 'created_at' => $now, 'updated_at' => $now,
    ]);
    $ids['kb_decision_tree_steps'] = (int) DB::table('kb_decision_tree_steps')->insertGetId([
        'business_id' => $biz, 'tree_id' => $ids['kb_decision_trees'], 'position' => 1,
        'question' => "Liga? ({$biz})", 'created_at' => $now, 'updated_at' => $now,
    ]);
    $ids['kb_node_versions'] = (int) DB::table('kb_node_versions')->insertGetId([
        'business_id' => $biz, 'node_id' => $nodeId, 'version_at' => $now,
        'snapshot' => json_encode(['title' => "Nó {$biz}"]),
    ]);

    return $ids;
}

dataset('tabelas_kb_sem_teste', [
    'kb_categories'          => [KbCategory::class, 'kb_categories'],
    'kb_subcategories'       => [KbSubcategory::class, 'kb_subcategories'],
    'kb_paths'               => [KbPath::class, 'kb_paths'],
    'kb_path_steps'          => [KbPathStep::class, 'kb_path_steps'],
    'kb_decision_trees'      => [KbDecisionTree::class, 'kb_decision_trees'],
    'kb_decision_tree_steps' => [KbDecisionTreeStep::class, 'kb_decision_tree_steps'],
    'kb_node_versions'       => [KbNodeVersion::class, 'kb_node_versions'],
]);

dataset('direcao', [
    '98 → 99' => [98, 99],
    '99 → 98' => [99, 98],
]);

it('isolamento Tier 0: sessão de uma empresa não enxerga a linha da outra', function (string $model, string $tabela, int $minha, int $outra) {
    $ids = [98 => kbIsoSeed(98), 99 => kbIsoSeed(99)];

    // Pré-condição anti-vácuo: as duas linhas existem de fato no banco.
    expect(DB::table($tabela)->whereIn('id', [$ids[98][$tabela], $ids[99][$tabela]])->count())->toBe(2);

    kbActAsUser(bizId: $minha, userId: KB_ISO_USER[$minha]);

    $visiveis = $model::query()->pluck('business_id')->map(fn ($b) => (int) $b)->unique()->values()->all();
    expect($visiveis)->toBe([$minha]);                                   // só a própria empresa
    expect($model::query()->whereKey($ids[$minha][$tabela])->exists())->toBeTrue(); // controle positivo
    expect($model::query()->find($ids[$outra][$tabela]))->toBeNull();    // a da outra, nem pelo id
})->with('tabelas_kb_sem_teste')->with('direcao');

it('isolamento Tier 0: kb_health_history — snapshot de uma empresa não grava nem altera a outra', function (int $minha, int $outra) {
    kbIsoSeed(98);
    kbIsoSeed(99);
    // Exit code não é o contrato aqui (o check pode dar warn/fail pelo corpus pequeno);
    // o contrato é ONDE o snapshot grava.
    \Illuminate\Support\Facades\Artisan::call('kb:health-check', ['--business-id' => $outra, '--snapshot' => true, '--json' => true]);
    $antes = DB::table('kb_health_history')->where('business_id', $outra)->first();
    expect($antes)->not->toBeNull(); // controle positivo: o comando grava, e grava na empresa pedida

    \Illuminate\Support\Facades\Artisan::call('kb:health-check', ['--business-id' => $minha, '--snapshot' => true, '--json' => true]);

    expect(DB::table('kb_health_history')->where('business_id', $minha)->count())->toBe(1);
    expect(DB::table('kb_health_history')->where('business_id', $outra)->count())->toBe(1);
    $depois = DB::table('kb_health_history')->where('business_id', $outra)->first();
    expect($depois->id)->toBe($antes->id)
        ->and((string) $depois->checks)->toBe((string) $antes->checks);
})->with('direcao');
