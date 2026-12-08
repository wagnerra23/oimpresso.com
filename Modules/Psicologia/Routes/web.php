<?php

use Illuminate\Support\Facades\Route;
use Modules\Psicologia\Http\Controllers\AutorizacoesController;
use Modules\Psicologia\Http\Controllers\EscalasController;
use Modules\Psicologia\Http\Controllers\DocumentosController;
use Modules\Psicologia\Http\Controllers\EvolucoesController;
use Modules\Psicologia\Http\Controllers\ExportacaoController;
use Modules\Psicologia\Http\Controllers\InstallController;
use Modules\Psicologia\Http\Controllers\PacienteController;
use Modules\Psicologia\Http\Controllers\PainelController;
use Modules\Psicologia\Http\Controllers\RegistrosController;
use Modules\Psicologia\Http\Middleware\PsicologiaLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('psicologia')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0461). Todas atrás do pacote + `psicologia.access` (PsicologiaLiberado);
 * o registro privado é filtrado em cada consulta por PsicologiaAcesso::registrosVisiveis.
 * Cada US escreve só no seu bloco, para sessões paralelas não colidirem.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', PsicologiaLiberado::class])
    ->prefix('psicologia')
    ->name('psicologia.')
    ->group(function () {
        // ── US-PSI-001 · perfil CRP e pacientes ──
        Route::get('/', [PainelController::class, 'index'])->name('index');
        Route::post('perfil', [PainelController::class, 'perfil'])->name('perfil');

        // ── US-PSI-001/003 · prontuário do paciente: registro privado, autorização e exportação ──
        Route::get('planos/{id}', [PacienteController::class, 'show'])->whereNumber('id')->name('paciente');
        Route::post('planos/{id}/registros', [RegistrosController::class, 'store'])->whereNumber('id')->name('registros.store');
        Route::post('planos/{id}/autorizacoes', [AutorizacoesController::class, 'store'])->whereNumber('id')->name('autorizacoes.store');
        Route::post('autorizacoes/{id}/revogar', [AutorizacoesController::class, 'revogar'])->whereNumber('id')->name('autorizacoes.revogar');
        Route::get('planos/{id}/exportar', [ExportacaoController::class, 'exportar'])->whereNumber('id')->name('exportar');

        // ── US-PSI-002 · evolução para a equipe ──
        Route::post('planos/{id}/evolucoes', [EvolucoesController::class, 'store'])->whereNumber('id')->name('evolucoes.store');

        // ── US-PSI-004 · escalas ──
        Route::post('planos/{id}/escalas', [EscalasController::class, 'store'])->whereNumber('id')->name('escalas.store');

        // ── US-PSI-005 · documentos da Res. CFP 06/2019 (assinatura pela rota única /assinaturas) ──
        Route::post('planos/{id}/documentos', [DocumentosController::class, 'store'])->whereNumber('id')->name('documentos.store');
    });