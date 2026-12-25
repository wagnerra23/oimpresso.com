<?php

use Illuminate\Support\Facades\Route;
use Modules\Nutricao\Http\Controllers\AlimentosController;
use Modules\Nutricao\Http\Controllers\InstallController;
use Modules\Nutricao\Http\Controllers\PlanoAlimentarController;
use Modules\Nutricao\Http\Controllers\ProntuarioController;
use Modules\Nutricao\Http\Controllers\TelenutricaoController;
use Modules\Nutricao\Http\Middleware\NutricaoLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('nutricao')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0461 · lote 4). Todas atrás do pacote + `nutricao.access` (NutricaoLiberado);
 * o sigilo (só o nutricionista da equipe do plano) é aplicado em cada consulta por NutricaoAcesso.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', NutricaoLiberado::class])
    ->prefix('nutricao')
    ->name('nutricao.')
    ->group(function () {
        // ── US-NUT-001/002/005 · pacientes, prontuário e antropometria ──
        Route::get('/', [ProntuarioController::class, 'index'])->name('index');
        Route::get('planos/{id}', [ProntuarioController::class, 'show'])->whereNumber('id')->name('prontuario');
        Route::post('planos/{id}/registros', [ProntuarioController::class, 'registrar'])->whereNumber('id')->name('registros.store');
        Route::post('planos/{id}/antropometria', [ProntuarioController::class, 'medir'])->whereNumber('id')->name('antropometria.store');

        // ── US-NUT-003 · recordatório 24h e plano alimentar por porções (sem TACO até os termos) ──
        Route::post('planos/{id}/recordatorios', [PlanoAlimentarController::class, 'recordatorio'])->whereNumber('id')->name('recordatorios.store');
        Route::post('planos/{id}/planos-alimentares', [PlanoAlimentarController::class, 'prescrever'])->whereNumber('id')->name('planos-alimentares.store');

        // Tabela de alimentos da própria clínica e o cálculo do plano.
        Route::get('alimentos', [AlimentosController::class, 'index'])->name('alimentos');
        Route::post('alimentos', [AlimentosController::class, 'importar'])->name('alimentos.importar');
        Route::get('planos/{id}/calculo', [AlimentosController::class, 'doPlano'])->whereNumber('id')->name('calculo');

        // ── US-NUT-004 · diário no app do paciente cruzado com a dor (próximo PR) ──

        // ── US-NUT-006 · termo de telenutrição e suplementos (assinatura pela rota única /assinaturas) ──
        Route::post('planos/{id}/telenutricao/termo', [TelenutricaoController::class, 'termo'])->whereNumber('id')->name('telenutricao.termo');
        Route::post('planos/{id}/suplementos', [TelenutricaoController::class, 'prescrever'])->whereNumber('id')->name('suplementos.store');
    });