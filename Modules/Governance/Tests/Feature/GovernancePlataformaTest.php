<?php

declare(strict_types=1);

use App\Providers\AuthServiceProvider;
use Illuminate\Support\Facades\Route;

uses(Tests\TestCase::class);

/**
 * O Governance é só da plataforma (ADR 0508, decisão [W] 2026-12-22).
 *
 * Toda permission `governance.*` exigida por rota do módulo tem de estar em
 * `AuthServiceProvider::permissoesDePlataforma()`; fora da lista, o papel
 * `Admin#{business_id}` a herda e o dono de uma empresa vê dado de todas. Pergunta ao
 * registry de rotas, sem banco (lane sqlite). A recusa por HTTP está em
 * GovernanceTenantIsolationTest.
 */
it('toda governance.* exigida por rota do módulo é permissão de plataforma', function () {
    $exigidas = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with((string) $r->getName(), 'governance.'))
        ->flatMap(fn ($r) => $r->gatherMiddleware())
        ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'can:governance.'))
        ->map(fn (string $m) => explode(',', substr($m, 4))[0])
        ->unique()->sort()->values()->all();

    // Controle positivo: sem rota lida, a diferença daria vazio por ausência de dado.
    expect($exigidas)->toBe(['governance.audit.view', 'governance.dashboard.view', 'governance.policies.edit']);
    expect(array_values(array_diff($exigidas, AuthServiceProvider::permissoesDePlataforma())))->toBe([]);
});
