<?php

use Illuminate\Support\Facades\Route;
use Modules\DiagnosticoFibro\Http\Controllers\InstallController;
use Modules\DiagnosticoFibro\Http\Controllers\PainelController;
use Modules\DiagnosticoFibro\Http\Middleware\DfibLiberado;

// Install 1-clique (ADR 0024): fora do gate, instalar vem antes de qualquer empresa ter o pacote.
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('diagnostico-fibro')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

// Rotas de uso: atrás do pacote + modo efetivo + `dfib.access` (DfibLiberado).
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', DfibLiberado::class])
    ->prefix('diagnostico-fibro')
    ->name('dfib.')
    ->group(function () {
        Route::get('/', [PainelController::class, 'index'])->name('inicio');
    });
