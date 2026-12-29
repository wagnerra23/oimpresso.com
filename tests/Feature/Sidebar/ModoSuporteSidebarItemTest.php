<?php

declare(strict_types=1);

// Tests\TestCase já é aplicado globalmente em tests/Pest.php. NÃO redeclarar (Pest 4 lança TestCaseAlreadyInUse).

/**
 * Modo Suporte (ADR 0305/0309) — item de sidebar no grupo PLATAFORMA ([W] 2026-11-04; era SISTEMA).
 *
 * A tela React `/suporte/empresas` era acessível só por URL (sem nav). Este
 * item single-link no core AdminSidebarMenu publica o destino no sidebar,
 * gated por SupportAccessService::isSupportAgent — cliente NUNCA vê.
 *
 * Suporte NÃO é módulo nWidart → sem DataController → o item nasce no core
 * (recomendação do handoff 2026-06-24). Contrato source-level (mesmo estilo
 * dos demais testes de Sidebar, sem boot de DB — render real roda no CT100).
 *
 * Refs:
 *   - memory/decisions/0305-modo-suporte-cross-tenant-exceto-operador.md
 *   - memory/decisions/0309-* (operadora biz=1 = time de suporte)
 *   - app/Http/Middleware/AdminSidebarMenu.php · app/Services/LegacyMenuAdapter.php
 */

const ROOT_MS = __DIR__ . '/../../..';

describe('Modo Suporte — item de sidebar gated (grupo PLATAFORMA)', function () {
    it('[W] 2026-12-21: o item Suporte saiu da sidebar (a tela segue pela rota e pelo hub Plataforma)', function () {
        $src = file_get_contents(ROOT_MS . '/app/Http/Middleware/AdminSidebarMenu.php');

        // Nenhum item de menu aponta para o Modo Suporte.
        expect($src)->not->toContain("route('suporte.empresas')");
        expect($src)->not->toContain("__('Suporte')");
    });

    it('item Suporte NÃO usa hardcode de business_id (isolamento via service — Tier 0)', function () {
        $src = file_get_contents(ROOT_MS . '/app/Http/Middleware/AdminSidebarMenu.php');
        // O gate é o service; nunca `=== 1` chumbado pra operadora
        expect($src)->not->toMatch('/business_id\s*[!=]==\s*1\s*\).*suporte/is');
    });

    it('LegacyMenuAdapter marca /suporte como rota Inertia (navegação SPA, sem full reload)', function () {
        $src = file_get_contents(ROOT_MS . '/app/Services/LegacyMenuAdapter.php');
        expect($src)->toContain("'/suporte',");
    });

    it('rota nomeada suporte.empresas existe em routes/web.php', function () {
        $src = file_get_contents(ROOT_MS . '/routes/web.php');
        expect($src)->toContain("->name('suporte.empresas')");
    });
});
