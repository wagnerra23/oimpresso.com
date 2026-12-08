<?php

use Illuminate\Support\Facades\Route;
use Modules\EducacaoFisica\Http\Controllers\AcompanhamentoController;
use Modules\EducacaoFisica\Http\Controllers\BateriasController;
use Modules\EducacaoFisica\Http\Controllers\InstallController;
use Modules\EducacaoFisica\Http\Controllers\TurmasController;
use Modules\EducacaoFisica\Http\Middleware\EducacaoFisicaLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('educacaofisica')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0461 · lote 7). Todas atrás do pacote + `educacaofisica.access`
 * (EducacaoFisicaLiberado); quem é da equipe é aplicado em cada consulta por EducacaoFisicaAcesso.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', EducacaoFisicaLiberado::class])
    ->prefix('educacao-fisica')
    ->name('educacaofisica.')
    ->group(function () {
        // ── US-EF-001/002/003 · pacientes, passagem da fisio, plano assinado e ajuste de dose ──
        Route::get('/', [AcompanhamentoController::class, 'index'])->name('index');
        Route::get('planos/{id}', [AcompanhamentoController::class, 'show'])->whereNumber('id')->name('acompanhamento');
        Route::post('planos/{id}/passagens', [AcompanhamentoController::class, 'receber'])->whereNumber('id')->name('passagens.store');
        Route::get('planos/{id}/passagens/{passagem}/encaminhamento', [AcompanhamentoController::class, 'encaminhamento'])
            ->whereNumber('id')->whereNumber('passagem')->name('passagens.encaminhamento');
        Route::post('planos/{id}/prescricoes', [AcompanhamentoController::class, 'prescrever'])->whereNumber('id')->name('prescricoes.store');
        Route::post('planos/{id}/ajustes', [AcompanhamentoController::class, 'ajustar'])->whereNumber('id')->name('ajustes.store');

        // ── US-EF-004 · bateria de testes (TC6, sentar-levantar 30 s, TUG) com reavaliação ──
        Route::post('planos/{id}/baterias', [BateriasController::class, 'store'])->whereNumber('id')->name('baterias.store');

        // ── US-EF-005 · turmas, check-in por QR Code e lista de espera ──
        Route::post('turmas', [TurmasController::class, 'criar'])->name('turmas.store');
        Route::get('turmas/{turma}/qr', [TurmasController::class, 'qr'])->whereNumber('turma')->name('turmas.qr');
        Route::post('planos/{id}/matriculas', [TurmasController::class, 'matricular'])->whereNumber('id')->name('matriculas.store');
        Route::post('planos/{id}/matriculas/{matricula}/sair', [TurmasController::class, 'sair'])->whereNumber('id')->whereNumber('matricula')->name('matriculas.sair');
    });

/*
 * Check-in da aula pelo app do paciente (US-EF-005): rota pública, sem auth, protegida pela
 * assinatura da URL do QR (vence no fim da aula) e pelo token + PIN do portal do Fisio.
 */
Route::middleware(['web', 'signed', 'throttle:30,1'])
    ->post('educacao-fisica/aulas/{turma}/{aula}/checkin', [TurmasController::class, 'checkin'])
    ->whereNumber('turma')->where('aula', '\d{4}-\d{2}-\d{2}')->name('educacaofisica.aulas.checkin');
