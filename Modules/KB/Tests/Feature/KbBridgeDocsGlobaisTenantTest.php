<?php

declare(strict_types=1);

use Modules\KB\Jobs\KbBridgeFromMcpJob;

/**
 * Ponte mcp_memory_documents → kb_nodes: documento GLOBAL só entra na plataforma.
 *
 * Auditoria KB 2026-12-22, lote 0 (PR 0.1). Antes, o filtro do job era
 * `business_id = job OR business_id IS NULL`, e o nó global nascia no business do
 * job. Como o agendador roda a ponte para [1, 4], o canon interno da plataforma
 * (ADR, session, spec, runbook) virava kb_nodes da empresa cliente, legível em /kb
 * e mandado à IA. Regra agora: global só na empresa de `kb.bridge.platform_business_id`;
 * as demais recebem só documentos com o próprio business_id.
 *
 * Par fictício 98×99 (ADR 0358), sem escrever em biz=1: o controle positivo aponta
 * a plataforma para a 98 pela config. Asserts escopados aos ids criados aqui porque
 * `mcp_memory_documents` não é limpa pelo teardown (ver CrossTenantIsolationTest).
 */

beforeEach(function () {
    kbBootstrapSchema();
    kbCreateBusinessRow(98);
    kbCreateBusinessRow(99);
    config(['kb.bridge.platform_business_id' => 1]);
});

afterEach(function () {
    kbTeardownSchema();
});

function kbRodarPonte(int $bizId): void
{
    app()->call([new KbBridgeFromMcpJob($bizId, true), 'handle']);
}

it('documento global NAO entra no KB de empresa cliente (98 e 99)', function () {
    $globalId = kbCreateMcpDoc(1, 'adr', [
        'business_id' => null,
        'slug'        => 'kb-l0-global-interno',
        'title'       => 'ADR interna da plataforma',
    ]);

    kbRodarPonte(98);
    kbRodarPonte(99);

    expect(\DB::table('kb_nodes')->where('source_doc_id', $globalId)->count())->toBe(0);
});

it('documento da 98 vai para a 98 e nao para a 99', function () {
    $doc98 = kbCreateMcpDoc(98, 'runbook', ['slug' => 'kb-l0-runbook-98', 'title' => 'Runbook 98']);

    kbRodarPonte(98);
    kbRodarPonte(99);

    expect(\DB::table('kb_nodes')->where('source_doc_id', $doc98)->where('business_id', 98)->count())->toBe(1)
        ->and(\DB::table('kb_nodes')->where('source_doc_id', $doc98)->where('business_id', 99)->count())->toBe(0)
        ->and(\DB::table('kb_nodes')->where('source_doc_id', $doc98)->count())->toBe(1);
});

it('controle positivo: a empresa da plataforma (pela config) recebe o global; a outra nao', function () {
    config(['kb.bridge.platform_business_id' => 98]);

    $globalId = kbCreateMcpDoc(1, 'adr', [
        'business_id' => null,
        'slug'        => 'kb-l0-global-config',
        'title'       => 'ADR global com plataforma trocada',
    ]);

    kbRodarPonte(99);
    expect(\DB::table('kb_nodes')->where('source_doc_id', $globalId)->count())->toBe(0);

    kbRodarPonte(98);
    expect(\DB::table('kb_nodes')->where('source_doc_id', $globalId)->where('business_id', 98)->count())->toBe(1);
});
