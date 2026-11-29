<?php

use Illuminate\Support\Facades\Route;
use Modules\NucleoPaciente\Http\Controllers\InstallController;

// Install 1-clique (ADR 0024). Rotas de uso nascem com a primeira tela (US-NP-002, portal do paciente).
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('nucleo-paciente')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });
