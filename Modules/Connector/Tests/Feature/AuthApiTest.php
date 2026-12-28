<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

uses(Tests\TestCase::class);

/**
 * Smoke do pipeline de autenticação Passport (auth:api) do Modules/Connector.
 *
 * O Connector expõe API REST extensa pra clientes externos (Delphi WR Comercial,
 * SaaS Woo, etc) — toda rota está sob middleware `['log.delphi', 'auth:api', 'timezone']`
 * conforme [Modules/Connector/Routes/api.php](../../Routes/api.php).
 *
 * Este teste NÃO valida geração de token real (Passport personal access client
 * pode não estar provisionado em CI). Apenas garante:
 *   1. Endpoints rejeitam acesso sem Bearer → 401
 *   2. Endpoints rejeitam Bearer inválido → 401
 *   3. Pipeline auth:api está ANTES do controller (não há 200 anônimo)
 *
 * Para testes de token real, ver [DelphiOImpressoContractTest](../../../../tests/Feature/Connector/DelphiOImpressoContractTest.php).
 *
 * @see memory/decisions/0021-...-connector-delphi-restaurado.md (se existir — ADR 0021)
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md (Tier 0 — token sempre carrega business_id)
 */

beforeEach(function () {
    // Guard SQLite: Passport + UltimatePOS schema requerem MySQL/MariaDB real.
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: Passport + UltimatePOS Connector requerem schema MySQL (ADR 0101)');
    }
});

it('endpoints Connector API rejeitam acesso sem Bearer (401)', function () {
    // Smoke nos endpoints REST principais do Connector — todos protegidos por
    // auth:api. Sem Bearer = 401 Unauthenticated.
    $endpoints = [
        ['GET',  '/connector/api/contactapi'],
        ['GET',  '/connector/api/product'],
        ['GET',  '/connector/api/sell'],
        ['GET',  '/connector/api/business-location'],
        ['GET',  '/connector/api/taxonomy'],
        ['GET',  '/connector/api/business-details'],
    ];

    // ->json() e nao ->call(): o call() do Laravel IGNORA os withHeaders() — o Accept nao
    // chegava, o expectsJson() dava false e o Authenticate redirecionava pro login (302).
    // Medido no CI 2026-10-01; a producao com Accept: application/json ja devolvia 401.
    foreach ($endpoints as [$method, $url]) {
        $r = $this->json($method, $url);
        expect($r->getStatusCode())->toBe(401, "{$method} {$url} sem token");
    }
});

it('endpoints Connector API rejeitam Bearer token inválido (401)', function () {
    $endpoints = [
        ['GET',  '/connector/api/contactapi'],
        ['GET',  '/connector/api/product'],
        ['GET',  '/connector/api/sell'],
    ];

    foreach ($endpoints as [$method, $url]) {
        $r = $this->withHeaders([
            'Authorization' => 'Bearer token-invalido-falso-' . uniqid(),
        ])->json($method, $url);

        // Passport rejeita token mal-formado/expirado/inexistente → 401
        expect($r->getStatusCode())->toBe(401, "Endpoint {$method} {$url} aceitou token inválido — fail-secure quebrado!");
    }
});

it('endpoints CRM também exigem auth:api', function () {
    // Sub-grupo com middleware próprio mas mesmo stack auth:api.
    $endpoints = [
        ['GET',  '/connector/api/crm/follow-ups'],
        ['GET',  '/connector/api/crm/leads'],
        ['GET',  '/connector/api/crm/follow-up-resources'],
        ['POST', '/connector/api/crm/call-logs'],
    ];

    foreach ($endpoints as [$method, $url]) {
        $r = $this->json($method, $url);
        expect($r->getStatusCode())->toBe(401, "{$method} {$url} sem token");
    }
});

it('as rotas de field-force saíram: 404 com e sem Bearer', function (string $metodo, string $url) {
    // O módulo FieldForce nunca existiu neste repositório; as rotas só respondiam 403.
    $this->json($metodo, $url)->assertStatus(404);
    $this->withHeaders(['Authorization' => 'Bearer qualquer'])->json($metodo, $url)->assertStatus(404);
})->with([
    'listar' => ['GET', '/connector/api/field-force'],
    'criar' => ['POST', '/connector/api/field-force/create'],
    'mudar status' => ['POST', '/connector/api/field-force/update-visit-status/1'],
]);

it('rotas Connector estão registradas com middleware auth:api', function () {
    // Audita o registro de rotas — protege contra alguém remover auth:api do grupo.
    $routes = Route::getRoutes();
    $connectorRoutes = collect($routes)->filter(function ($r) {
        // 'connector/api/' com a barra: a tela web GET /connector/api (painel, sessao)
        // casava o prefixo sem barra e nao e rota da API.
        return str_starts_with($r->uri(), 'connector/api/');
    });

    expect($connectorRoutes->count())->toBeGreaterThan(10, 'Esperado >10 rotas registradas em connector/api/*');

    // Toda rota Connector API DEVE incluir auth:api no middleware
    $semAuth = $connectorRoutes->filter(function ($r) {
        return ! in_array('auth:api', $r->gatherMiddleware(), true);
    });

    expect($semAuth->count())->toBe(0, 'Rotas Connector sem auth:api: ' . $semAuth->pluck('uri')->implode(', '));
});

it('middleware log.delphi aplicado ANTES de auth:api (captura 401 também)', function () {
    // Guard de ordem — log.delphi precisa rodar antes pra logar tentativas
    // não-autenticadas. Se inverter, perdemos visibilidade de auth failures
    // (Delphi mandando token expirado, ataques de força bruta, etc).
    $routesFile = file_get_contents(base_path('Modules/Connector/Routes/api.php'));
    expect($routesFile)->toContain("'log.delphi', 'auth:api'");
});
