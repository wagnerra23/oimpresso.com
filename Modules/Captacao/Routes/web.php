<?php

use Illuminate\Support\Facades\Route;
use Modules\Captacao\Http\Controllers\FontesController;
use Modules\Captacao\Http\Controllers\InstallController;
use Modules\Captacao\Http\Controllers\ProjetosController;
use Modules\Captacao\Http\Middleware\CaptacaoLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote. As telas entram nas ondas 2 a 4 da ADR 0452.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('captacao')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0452). Todas atrás do pacote + `captacao.access` (CaptacaoLiberado).
 * Cada onda escreve só no seu bloco, para sessões paralelas não colidirem.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', CaptacaoLiberado::class])
    ->prefix('captacao')
    ->name('captacao.')
    ->group(function () {
        // ── onda 2 · fontes e projetos (US-CAPT-002) ──
        Route::get('fontes', [FontesController::class, 'index'])->name('fontes');
        Route::post('fontes', [FontesController::class, 'store'])->name('fontes.store');
        Route::put('fontes/{id}', [FontesController::class, 'update'])->whereNumber('id')->name('fontes.update');
        Route::get('projetos', [ProjetosController::class, 'index'])->name('projetos');
        Route::post('projetos', [ProjetosController::class, 'store'])->name('projetos.store');
        Route::get('projetos/contatos', [ProjetosController::class, 'contatos'])->name('projetos.contatos');
        Route::put('projetos/{id}', [ProjetosController::class, 'update'])->whereNumber('id')->name('projetos.update');
        Route::post('projetos/{id}/situacao', [ProjetosController::class, 'situacao'])->whereNumber('id')->name('projetos.situacao');

        // ── onda 3 · aportes ──

        // ── onda 4 · comprovantes e prestação de contas ──
    });
