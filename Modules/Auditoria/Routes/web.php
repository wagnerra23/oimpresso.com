<?php

use Modules\Auditoria\Http\Controllers\AuditoriaController;
use Modules\Auditoria\Http\Controllers\InstallController;
use Modules\Auditoria\Http\Middleware\AuditoriaLiberado;

/**
 * Rotas /auditoria — UI Inertia rica de governanca + undo (per ADR 0127).
 *
 * Stack canonica UltimatePOS: ['web','SetSessionData','auth','language',
 * 'timezone','AdminSidebarMenu','CheckUserLogin'] (ver memory/proibicoes.md).
 *
 * Permissoes Spatie:
 *   - auditoria.view             : ler /auditoria
 *   - auditoria.revert.own       : reverter ação propria <=24h
 *   - auditoria.revert.any       : reverter qualquer acao <=30d (admin)
 *   - auditoria.revert.unlimited : reverter sem limite (superadmin)
 *
 * Per ADR 0127 §princípio 5.
 */
Route::middleware([
    'web',
    'SetSessionData',
    'auth',
    'language',
    'timezone',
    'AdminSidebarMenu',
    'CheckUserLogin',
])->prefix('auditoria')->name('auditoria.')->group(function () {

    // Leitura: `auditoria.view` (superadmin passa). Pacote fora da regra: ver AuditoriaLiberado.
    Route::get('/', [AuditoriaController::class, 'index'])
        ->middleware(AuditoriaLiberado::class)
        ->name('index');
    Route::get('/{activityId}', [AuditoriaController::class, 'show'])
        ->middleware(AuditoriaLiberado::class)
        ->where('activityId', '[0-9]+')
        ->name('show');

    // Planilha da trilha: mesma permissão da leitura, com motivo obrigatório.
    Route::post('/exportar', [AuditoriaController::class, 'exportar'])
        ->middleware([AuditoriaLiberado::class, 'throttle:10,1'])
        ->name('exportar');

    // POST de revert exige razao >= 10 chars (validation no Controller)
    Route::post('/{activityId}/revert', [AuditoriaController::class, 'revert'])
        ->where('activityId', '[0-9]+')
        ->name('revert');
});

/*
 * Redirect 301 da rota legacy /reports/activity-log -> /auditoria
 * Mantem querystring (filtros). Per ADR 0127 §F3.
 */
Route::get('/reports/activity-log', function () {
    $filtros = request()->query();
    // Nomes antigos do período no relatório que virou esta tela.
    foreach (['start_date' => 'period_start', 'end_date' => 'period_end'] as $antigo => $novo) {
        if (isset($filtros[$antigo]) && ! isset($filtros[$novo])) {
            $filtros[$novo] = $filtros[$antigo];
        }
    }

    return redirect('/auditoria'.($filtros ? '?'.http_build_query($filtros) : ''), 301);
});

// Rotas Install 1-click (ADR 0024) — sem elas o botao "Install" da tela
// /manage-modules fica sem action.
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('auditoria')
    ->group(function () {
        Route::post('install',           [InstallController::class, 'install']);
        Route::get('install',           [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update',    [InstallController::class, 'update']);
    });
