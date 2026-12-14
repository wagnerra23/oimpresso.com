<?php

declare(strict_types=1);

/**
 * F4 QA — Inertia path purchase/edit (MWART Wave2 B5).
 *
 * ── Rastreabilidade (casos-gate G-2 · ADR 0264) ────────────────────────────
 * Contrato: resources/js/Pages/Purchase/Edit.casos.md
 *   @covers-uc UC-PUREDT-01  dual path — SPA recebe React, Blade legacy preservado
 *   @covers-uc UC-PUREDT-06  formulario pre-populado com a compra, tipado (sem any leak)
 *   @covers-uc UC-PUREDT-07  Tier 0 — a Page nao hardcoda business_id
 *
 * ⚠️ NATUREZA DA COBERTURA — ESTRUTURAL: 15 asserts de casamento de texto no fonte,
 * ZERO requests HTTP. Classe LC-11 (presence-gate).
 *
 * PONTEIRO CONSERTADO EM 2026-09-05: as consts de RUNBOOK e visual-comparison apontavam
 * pra `memory/requisitos/Inventory/`, de onde os dois arquivos SAÍRAM quando o material de
 * Compra foi consolidado em `memory/requisitos/Compras/_telas/`. O diretório `Inventory/`
 * continua existindo (tem BRIEFING.md e SPEC.md), o que deixou o ponteiro plausível o
 * bastante pra atravessar revisão — e o vermelho nunca apareceu porque, até esta data,
 * arquivo nenhum de `tests/Feature/Purchase/` rodava em lane. Medido no CT 100 antes do
 * conserto: `1 failed, 10 passed (18 assertions)`; depois: `11 passed (19 assertions)`.
 */

const EDIT_INERTIA_PATH = 'resources/js/Pages/Purchase/Edit.tsx';
const PURCHASE_EDIT_CHARTER_PATH = 'resources/js/Pages/Purchase/Edit.charter.md';
const PURCHASE_EDIT_CONTROLLER_PATH = 'app/Http/Controllers/PurchaseController.php';
const EDIT_RUNBOOK_PATH = 'memory/requisitos/Compras/_telas/RUNBOOK-purchase-edit.md';
const EDIT_VISUAL_PATH = 'memory/requisitos/Compras/_telas/purchase-edit-visual-comparison.md';

function readEditInertia(): string
{
    return file_get_contents(base_path(EDIT_INERTIA_PATH));
}

function readEditControllerInertia(): string
{
    return file_get_contents(base_path(PURCHASE_EDIT_CONTROLLER_PATH));
}

it('Page Edit.tsx existe', function () {
    expect(file_exists(base_path(EDIT_INERTIA_PATH)))->toBeTrue();
});

it('Charter Edit.charter.md existe (ADR 0149)', function () {
    expect(file_exists(base_path(PURCHASE_EDIT_CHARTER_PATH)))->toBeTrue();
    $content = file_get_contents(base_path(PURCHASE_EDIT_CHARTER_PATH));
    expect($content)->toContain('mwart_pattern_reuse:');
});

it('RUNBOOK + visual-comparison existem', function () {
    expect(file_exists(base_path(EDIT_RUNBOOK_PATH)))->toBeTrue();
    expect(file_exists(base_path(EDIT_VISUAL_PATH)))->toBeTrue();
});

it('Page importa AppShellV2 + PageHeader (canon V2)', function () {
    $source = readEditInertia();
    expect($source)->toContain('@/Layouts/AppShellV2');
    // Migrado ao canon ao ser tocado (ADR 0409 · catraca do PageHeader), igual ao Create.
    expect($source)->toContain("from '@/Components/PageHeader'");
    expect($source)->not->toContain('@/Components/shared/PageHeader');
    expect($source)->toMatch('/PurchaseEdit\\.layout\\s*=/');
});

it('Page declara interface PurchaseEditPageProps + PurchaseEditPayload', function () {
    $source = readEditInertia();
    expect($source)->toContain('interface PurchaseEditPageProps');
    expect($source)->toContain('interface PurchaseEditPayload');
});

it('UC-PUREDT-06 · Page pré-popula useForm com purchase prop', function () {
    $source = readEditInertia();
    expect($source)->toContain('purchase.ref_no');
    expect($source)->toContain('purchase.purchase_lines');
    expect($source)->toContain("_method: 'PUT'");
});

it('Page submete POST /purchases/{id} (method spoofing PUT)', function () {
    $source = readEditInertia();
    expect($source)->toContain('form.post(`/purchases/${purchase.id}`');
});

it('UC-PUREDT-01 · Controller edit() tem dual path (Inertia atrás de ?v=2 OU header)', function () {
    $source = readEditControllerInertia();
    expect($source)->toContain('private function editInertia');
    expect($source)->toContain("Inertia::render('Purchase/Edit'");
});

it('Controller editInertia PRESERVA business_id Tier 0 + tipa int', function () {
    $source = readEditControllerInertia();
    expect($source)->toMatch('/editInertia\\(\\s*int \\$business_id/');
});

it('UC-PUREDT-06 · Controller editInertia serializa purchase_lines com tipos seguros (sem any leak)', function () {
    $source = readEditControllerInertia();
    expect($source)->toContain("'purchase_lines' => \$purchaseLines");
});

it('UC-PUREDT-07 · Page NÃO tem business_id hardcoded', function () {
    $source = readEditInertia();
    expect($source)->not->toMatch('/business_id\\s*=\\s*[0-9]+/');
});
