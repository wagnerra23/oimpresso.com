<?php

use Illuminate\Support\Facades\Route;
use Modules\DiagnosticoFibro\Http\Controllers\ConfirmacaoController;
use Modules\DiagnosticoFibro\Http\Controllers\FichaTecnicaController;
use Modules\DiagnosticoFibro\Http\Controllers\InstallController;
use Modules\DiagnosticoFibro\Http\Controllers\MedicoController;
use Modules\DiagnosticoFibro\Http\Controllers\PainelController;
use Modules\DiagnosticoFibro\Http\Middleware\DfibLiberado;
use Modules\DiagnosticoFibro\Http\Middleware\DfibMedico;

// Install 1-clique (ADR 0024): fora do gate, instalar vem antes de qualquer empresa ter o pacote.
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('diagnostico-fibro')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        // Tecnovigilância global (D8): só superadmin, fora do DfibLiberado (não é uso por empresa).
        Route::get('tecnovigilancia/discordancias', [ConfirmacaoController::class, 'discordancias'])->name('dfib.discordancias');
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

// Atrás do pacote + modo efetivo + `dfib.access` (DfibLiberado).
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', DfibLiberado::class])
    ->prefix('diagnostico-fibro')
    ->name('dfib.')
    ->group(function () {
        // US-DFIB-005: a clínica declara o CRM do médico (permissão dfib.credenciar, não exige CRM).
        Route::post('medicos', [MedicoController::class, 'store'])->name('medicos.store');
        // US-DFIB-016: ficha técnica em PDF para o comitê de IA (CFM 2.454); só o administrador da empresa.
        Route::get('ficha-tecnica', [FichaTecnicaController::class, 'download'])->name('ficha_tecnica');
        // Uso: só médico com CRM ativo na empresa da sessão (DfibMedico, US-DFIB-005).
        Route::middleware(DfibMedico::class)->group(function () {
            Route::get('/', [PainelController::class, 'index'])->name('inicio');
            Route::post('avaliacoes', [ConfirmacaoController::class, 'store'])->name('avaliacoes.store');
            Route::get('avaliacoes/{avaliacao}/confirmacao', [ConfirmacaoController::class, 'show'])->whereNumber('avaliacao')->name('confirmacao');
            Route::post('avaliacoes/{avaliacao}/conferir', [ConfirmacaoController::class, 'conferir'])->whereNumber('avaliacao')->name('conferir');
            Route::post('avaliacoes/{avaliacao}/registro', [ConfirmacaoController::class, 'registrar'])->whereNumber('avaliacao')->name('registrar');
            // US-DFIB-012: assinatura do médico; só depois dela algo sai para o prontuário.
            Route::post('avaliacoes/{avaliacao}/assinatura', [ConfirmacaoController::class, 'assinar'])->whereNumber('avaliacao')->name('assinar');
            Route::post('avaliacoes/{avaliacao}/encerrar', [ConfirmacaoController::class, 'encerrar'])->whereNumber('avaliacao')->name('encerrar');
        });
    });
