<?php

use Illuminate\Support\Facades\Route;
use Modules\NucleoPaciente\Http\Controllers\ConviteController;
use Modules\NucleoPaciente\Http\Controllers\InstallController;
use Modules\NucleoPaciente\Http\Controllers\RecebimentoController;

// Install 1-clique (ADR 0024). Rotas de uso nascem com a primeira tela (US-NP-002, portal do paciente).
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('nucleo-paciente')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);

        // US-NP-004: o destino gera e revoga o convite (JSON; a tela é da US-NP-005).
        Route::post('convites', [ConviteController::class, 'store'])->name('nucleopaciente.convites.store');
        Route::post('convites/{convite}/revogar', [ConviteController::class, 'revogar'])->whereNumber('convite')->name('nucleopaciente.convites.revogar');

        // US-NP-008: caixa de entrada do destino — aceitar (vinculando a paciente local) ou recusar.
        Route::get('recebimentos', [RecebimentoController::class, 'index'])->name('nucleopaciente.recebimentos.index');
        Route::get('recebimentos/pacientes', [RecebimentoController::class, 'pacientes'])->name('nucleopaciente.recebimentos.pacientes');
        Route::post('recebimentos/{recebimento}/aceitar', [RecebimentoController::class, 'aceitar'])->whereNumber('recebimento')->name('nucleopaciente.recebimentos.aceitar');
        Route::post('recebimentos/{recebimento}/recusar', [RecebimentoController::class, 'recusar'])->whereNumber('recebimento')->name('nucleopaciente.recebimentos.recusar');
    });
