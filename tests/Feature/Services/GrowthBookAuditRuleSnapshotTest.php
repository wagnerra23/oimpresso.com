<?php

declare(strict_types=1);

/**
 * O audit de flag guarda SÓ a regra alterada, não a lista inteira de regras.
 *
 * Incidente 2026-12-22: `feature_flag_audits` guardava todas as regras do
 * environment antes e depois de cada mudança. Com uma regra `biz-{N}` por
 * empresa, ligar uma flag empresa por empresa gravou 3.140 linhas de ~31 KB
 * (98 MB num mês) no banco da Hostinger, que tem cota de 2 GB.
 *
 * ── POR QUE ARQUIVO SEPARADO ─────────────────────────────────────────────────
 * O vizinho `GrowthBookAdminServiceTest` usa `RefreshDatabase`: no MySQL
 * persistente do CT 100 isso recriaria o banco de staging, e por isso ele não
 * roda em lane nenhuma do CI. Aqui é `DatabaseTransactions`, e a tabela nasce
 * se faltar (sqlite `:memory:` da lane do CI) — mesmo idioma do
 * `Modules/Forja/Tests/Feature/CcSecretSweepTest`.
 */

use App\Models\FeatureFlagAudit;
use App\Services\GrowthBookAdminService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

uses(DatabaseTransactions::class);

beforeEach(function () {
    putenv('GROWTHBOOK_ADMIN_API_TOKEN=secret_admin_test_xxx');
    putenv('GROWTHBOOK_ADMIN_API_HOST=https://growthbook.test.local/api/v1');

    if (! Schema::hasTable('feature_flag_audits')) {
        Schema::create('feature_flag_audits', function ($t) {
            $t->bigIncrements('id');
            $t->timestamp('created_at')->nullable();
            $t->unsignedInteger('actor_id')->nullable();
            $t->string('actor_label', 80);
            $t->string('flag_key', 100);
            $t->string('action', 40);
            $t->string('environment', 50)->nullable();
            $t->json('payload_before')->nullable();
            $t->json('payload_after')->nullable();
            $t->text('diff_summary')->nullable();
        });
    }
});

afterEach(function () {
    putenv('GROWTHBOOK_ADMIN_API_TOKEN=');
    putenv('GROWTHBOOK_ADMIN_API_HOST=');
});

/** Feature com $n regras de empresas fictícias (biz-5001…) e, opcional, a regra alvo no topo. */
function featureComRegrasFicticias(int $n, ?array $alvo = null): array
{
    $rules = [];
    for ($i = 1; $i <= $n; $i++) {
        $rules[] = [
            'id' => 'biz-'.(5000 + $i),
            'type' => 'force',
            'description' => 'regra de outra empresa (ficticia)',
            'condition' => json_encode(['business_id' => 5000 + $i]),
            'enabled' => true,
            'value' => 'true',
        ];
    }
    if ($alvo !== null) {
        array_unshift($rules, $alvo);
    }

    return [
        'feature' => [
            'id' => 'useV2SellsCreate',
            'environments' => ['production' => ['enabled' => true, 'rules' => $rules]],
        ],
    ];
}

it('ruleSnapshot devolve a regra pedida e a contagem; null quando ela nao existe', function () {
    $rules = featureComRegrasFicticias(3)['feature']['environments']['production']['rules'];

    expect(GrowthBookAdminService::ruleSnapshot($rules, 'biz-5002'))
        ->toBe(['rule' => $rules[1], 'rules_count' => 3]);
    expect(GrowthBookAdminService::ruleSnapshot($rules, 'biz-98'))
        ->toBe(['rule' => null, 'rules_count' => 3]);
    expect(GrowthBookAdminService::ruleSnapshot([], 'biz-98'))
        ->toBe(['rule' => null, 'rules_count' => 0]);
});

it('setBizRule audita SO a regra alterada, nao a lista inteira de regras', function () {
    Http::fake([
        'growthbook.test.local/api/v1/features/useV2SellsCreate' => Http::sequence()
            ->push(featureComRegrasFicticias(60), 200)
            ->push(featureComRegrasFicticias(60), 200),
    ]);

    // ADR 0358: tenant fictício 98.
    (new GrowthBookAdminService())->setBizRule('useV2SellsCreate', 98, true);

    $audit = FeatureFlagAudit::query()->latest('id')->first();

    expect($audit->action)->toBe('rule_upsert');
    expect($audit->payload_before)->toBe(['rule' => null, 'rules_count' => 60]);
    expect($audit->payload_after['rules_count'])->toBe(61);
    expect($audit->payload_after['rule']['id'])->toBe('biz-98');
    expect($audit->payload_after['rule']['value'])->toBe('true');

    // A lista inteira de 61 regras passa de 10 KB; a regra sozinha fica abaixo de 1 KB.
    $bytes = strlen((string) json_encode($audit->payload_before)) + strlen((string) json_encode($audit->payload_after));
    expect($bytes)->toBeLessThan(1024);
});

it('removeBizRule audita a regra removida antes e null depois', function () {
    $alvo = ['id' => 'biz-98', 'type' => 'force', 'value' => 'true', 'enabled' => true];

    Http::fake([
        'growthbook.test.local/api/v1/features/useV2SellsCreate' => Http::sequence()
            ->push(featureComRegrasFicticias(60, $alvo), 200)
            ->push(featureComRegrasFicticias(60), 200),
    ]);

    (new GrowthBookAdminService())->removeBizRule('useV2SellsCreate', 98);

    $audit = FeatureFlagAudit::query()->latest('id')->first();

    expect($audit->action)->toBe('rule_remove');
    expect($audit->payload_before)->toBe(['rule' => $alvo, 'rules_count' => 61]);
    expect($audit->payload_after)->toBe(['rule' => null, 'rules_count' => 60]);
});
