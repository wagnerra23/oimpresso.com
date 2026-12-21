<?php

declare(strict_types=1);

use Modules\Fiscal\Http\Controllers\DataController as FiscalDataController;
use Modules\NfeBrasil\Http\Controllers\DataController as NfeBrasilDataController;

uses(Tests\TestCase::class);

/**
 * Onda ESTABILIZAR 2026-05-25 — Wagner apontou "fiscal manifestação certificado
 * tem telas competindo". Consolidação:
 *
 *   - Modules/Fiscal/DataController.modifyAdminMenu — publica 3 entries
 *     (Notas · Manifestação · Certificado) todas em /fiscal/*
 *
 *   - Modules/NfeBrasil/DataController.modifyAdminMenu — NÃO publica entries
 *     fiscais (eram 3: Notas/Manifestação/Certificado). Vira motor headless.
 *
 * Atualizado 2026-05-26 (Wagner): entry "Fiscal" (cockpit dashboard order 93)
 * REMOVIDA — duplicava visualmente com "Notas Fiscais" logo abaixo. Rota
 * /fiscal continua ativa (FiscalCockpitController) — acesso URL direta.
 *
 * Tests via análise source (NÃO via boot completo do Menu facade — requer
 * AdminSidebarMenu middleware + ModuleUtil + auth user, complexo demais pra
 * unit test puro). Asserts declarativos no código que sobrevivem a refactor
 * desde que o intent permaneça.
 */

// [W] 2026-12-21: "Fiscal vira uma entrada só com abas". A entrada é "Fiscal" → /fiscal e as
// sub-telas vão como abas (ghosts). O que cada pessoa vê é medido no MenuPermissaoTest, que monta o
// menu de verdade; aqui fica só a forma do código.
it('Fiscal/DataController publica UMA entrada "Fiscal" → /fiscal, com as sub-telas como abas', function () {
    $src = file_get_contents(
        (new ReflectionClass(FiscalDataController::class))->getFileName(),
    );

    expect($src)->toMatch('/\$menu->url\(\s*url\([\'"]\/fiscal[\'"]\)\s*,\s*[\'"]Fiscal[\'"]/')
        ->and($src)->toContain('\'ghosts\' => $abas')
        // Uma chamada só de $menu->url: nada de item solto.
        ->and(substr_count($src, '$menu->url('))->toBe(1);
});

it('as abas do Fiscal apontam para /fiscal/* (e a Tributação do NfeBrasil)', function () {
    $src = file_get_contents(
        (new ReflectionClass(FiscalDataController::class))->getFileName(),
    );

    foreach (["'/fiscal/nfe'", "'/fiscal/nfse'", "'/fiscal/eventos'", "'/fiscal/dfe'", "'/fiscal/config'", "'/nfe-brasil/tributacao'", "'/fiscal/sped'", "'/fiscal/das'"] as $href) {
        expect($src)->toContain("'href' => {$href}");
    }
});

it('NfeBrasil/DataController NÃO publica mais entry url(/fiscal/nfe) — movido pra Fiscal', function () {
    $src = file_get_contents(
        (new ReflectionClass(NfeBrasilDataController::class))->getFileName(),
    );

    // A string url('/fiscal/nfe') só pode existir em comentário explicativo, não
    // em chamada de Menu::modify. Detectamos chamada efetiva via padrão Menu->url
    expect($src)->not->toMatch('/\$menu->url\(\s*url\([\'"]\/fiscal\/nfe[\'"]\)/');
});

it('NfeBrasil/DataController NÃO publica entry url(/nfe-brasil/manifestacao) no sidebar', function () {
    $src = file_get_contents(
        (new ReflectionClass(NfeBrasilDataController::class))->getFileName(),
    );

    expect($src)->not->toMatch('/\$menu->url\(\s*url\([\'"]\/nfe-brasil\/manifestacao[\'"]\)/');
});

it('NfeBrasil/DataController NÃO publica entry url(/nfe-brasil/configuracao/certificado) no sidebar', function () {
    $src = file_get_contents(
        (new ReflectionClass(NfeBrasilDataController::class))->getFileName(),
    );

    expect($src)->not->toMatch('/\$menu->url\(\s*url\([\'"]\/nfe-brasil\/configuracao\/certificado[\'"]\)/');
});

it('NfeBrasil/DataController.modifyAdminMenu existe (motor headless) mas SEM Menu::modify', function () {
    expect(method_exists(NfeBrasilDataController::class, 'modifyAdminMenu'))->toBeTrue();

    $src = file_get_contents(
        (new ReflectionClass(NfeBrasilDataController::class))->getFileName(),
    );

    // O método pode ainda existir pro contrato AdminSidebarMenu, mas não chama
    // Menu::modify(). Esse é o estado canon pós-consolidação 2026-05-25.
    expect($src)->not->toContain('Menu::modify(');
});

it('Fiscal/DataController.modifyAdminMenu chama Menu::modify (publica entries)', function () {
    $src = file_get_contents(
        (new ReflectionClass(FiscalDataController::class))->getFileName(),
    );

    expect($src)->toContain('Menu::modify(');
});

it('Fiscal/DataController publica fiscal.sped.export entry permission (mesmo que feature flag bloqueie download)', function () {
    $controller = new FiscalDataController;
    $perms = collect($controller->user_permissions())->pluck('value');

    expect($perms)->toContain('fiscal.sped.export')
        ->and($perms)->toContain('fiscal.access')
        ->and($perms)->toContain('fiscal.nfe.view')
        ->and($perms)->toContain('fiscal.nfe.acoes')
        ->and($perms)->toContain('fiscal.nfse.view')
        ->and($perms)->toContain('fiscal.dfe.manage')
        ->and($perms)->toContain('fiscal.config.edit');
});
