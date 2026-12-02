<?php

use Illuminate\Support\Facades\Route;
use Modules\TerapiaOcupacional\Http\Controllers\InstallController;
use Modules\TerapiaOcupacional\Http\Controllers\ProntuarioController;
use Modules\TerapiaOcupacional\Http\Middleware\TerapiaOcupacionalLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('terapia-ocupacional')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0461 · lote 8). Todas atrás do pacote + `terapiaocupacional.access`
 * (TerapiaOcupacionalLiberado); o sigilo (só a TO da equipe do plano) é aplicado em cada consulta por
 * TerapiaOcupacionalAcesso.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', TerapiaOcupacionalLiberado::class])
    ->prefix('terapia-ocupacional')
    ->name('terapiaocupacional.')
    ->group(function () {
        // ── US-TO-001/002/003 · pacientes, prontuário, instrumentos e seção funcional do laudo ──
        Route::get('/', [ProntuarioController::class, 'index'])->name('index');
        Route::get('planos/{id}', [ProntuarioController::class, 'show'])->whereNumber('id')->name('prontuario');
        Route::post('planos/{id}/registros', [ProntuarioController::class, 'registrar'])->whereNumber('id')->name('registros.store');
        Route::post('planos/{id}/instrumentos', [ProntuarioController::class, 'aplicar'])->whereNumber('id')->name('instrumentos.store');

        // ── US-TO-004 · diário de pacing no app do paciente (próximo PR) ──

        // ── US-TO-005 · termo de telessaúde da Res. COFFITO 619/2025 (próximo PR) ──
    });