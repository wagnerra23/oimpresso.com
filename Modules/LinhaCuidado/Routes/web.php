<?php

use Illuminate\Support\Facades\Route;
use Modules\LinhaCuidado\Http\Controllers\DossieController;
use Modules\LinhaCuidado\Http\Controllers\EquipeController;
use Modules\LinhaCuidado\Http\Controllers\InstallController;
use Modules\LinhaCuidado\Http\Controllers\MetasController;
use Modules\LinhaCuidado\Http\Controllers\PlanosController;
use Modules\LinhaCuidado\Http\Middleware\LinhaCuidadoLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('linhacuidado')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0461). Todas atrás do pacote + `linhacuidado.access` (LinhaCuidadoLiberado);
 * o alcance por plano (carteira × equipe) é aplicado em cada consulta por LinhaCuidadoAcesso.
 * Cada US escreve só no seu bloco, para sessões paralelas não colidirem.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', LinhaCuidadoLiberado::class])
    ->prefix('linha-cuidado')
    ->name('linha-cuidado.')
    ->group(function () {
        // ── US-LC-001/004 · planos ──
        Route::get('/', [PlanosController::class, 'index'])->name('index');
        Route::post('/', [PlanosController::class, 'store'])->name('store');
        Route::get('planos/{id}', [PlanosController::class, 'show'])->whereNumber('id')->name('plano');
        Route::put('planos/{id}', [PlanosController::class, 'update'])->whereNumber('id')->name('plano.update');

        // ── US-LC-002 · equipe por papel de conselho e coordenador ──
        Route::post('planos/{id}/equipe', [EquipeController::class, 'store'])->whereNumber('id')->name('equipe.store');
        Route::post('planos/{id}/equipe/{membro}/saida', [EquipeController::class, 'saida'])->whereNumber(['id', 'membro'])->name('equipe.saida');
        Route::post('planos/{id}/equipe/{membro}/coordenador', [EquipeController::class, 'coordenador'])->whereNumber(['id', 'membro'])->name('equipe.coordenador');

        // ── US-LC-004 · metas ──
        Route::post('planos/{id}/metas', [MetasController::class, 'store'])->whereNumber('id')->name('metas.store');
        Route::put('planos/{id}/metas/{meta}', [MetasController::class, 'update'])->whereNumber(['id', 'meta'])->name('metas.update');

        // ── Lote N3 (ADR 0466) · Dossiê do paciente ──
        Route::get('pacientes/{id}', [DossieController::class, 'show'])->whereNumber('id')->name('paciente.dossie');

        // ── US-LC-003 · instrumentos comuns (próximo PR) ──

        // ── US-LC-005 · painel de evolução (próximo PR) ──
    });
