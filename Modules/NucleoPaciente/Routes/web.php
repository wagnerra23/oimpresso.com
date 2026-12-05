<?php

use Illuminate\Support\Facades\Route;
use Modules\NucleoPaciente\Http\Controllers\App\AppDoPacienteController;
use Modules\NucleoPaciente\Http\Controllers\App\HojeDoAppController;
use Modules\NucleoPaciente\Http\Controllers\ConviteController;
use Modules\NucleoPaciente\Http\Controllers\InstallController;
use Modules\NucleoPaciente\Http\Controllers\PacientesController;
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

/*
 * Lista "Pacientes" da SAÚDE (ADR 0466 item 5): cadastro único, alcance pelo contrato
 * AlcanceDosPacientes (LinhaCuidado). Fora do alcance ou sem o contrato, 404 no controller.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->get('pacientes', [PacientesController::class, 'index'])
    ->name('nucleopaciente.pacientes');

/*
 * App do paciente (ADR 0485 D4, etapa 2 · US-NP-015): PÚBLICO, sem auth nem SetSessionData. O paciente
 * não é usuário do sistema; o business viaja ASSINADO no token e cada leitura filtra por ele
 * (AcessoDoPortal). Throttle por IP contra força bruta, além da trava de 5 PINs errados no token.
 */
Route::middleware(['web', 'throttle:60,1'])
    ->prefix('paciente/{token}')
    ->name('nucleopaciente.app.')
    ->where(['token' => '[A-Za-z0-9_\-\.]{1,512}'])
    ->group(function () {
        Route::get('/', [AppDoPacienteController::class, 'show'])->name('show');
        Route::post('pin', [AppDoPacienteController::class, 'pin'])->name('pin');
        Route::post('consentimentos', [AppDoPacienteController::class, 'consentir'])->name('consentimentos.store');
        Route::delete('consentimentos/{purpose}', [AppDoPacienteController::class, 'revogar'])
            ->where('purpose', '[a-z_]{1,40}')->name('consentimentos.destroy');

        // Hoje (US-ASSOC-039 · US-ASSOC-047 · US-NP-018 passo d): diário do dia, crise, lembretes e as
        // autorizações dos outros donos. Mesmos portões do início (link, PIN e teleatendimento).
        Route::post('diario', [HojeDoAppController::class, 'dor'])->name('diario.dor');
        Route::post('diario/respostas', [HojeDoAppController::class, 'responder'])->name('diario.respostas');
        Route::post('diario/crise', [HojeDoAppController::class, 'crise'])->name('diario.crise');
        Route::put('lembretes/{tipo}', [HojeDoAppController::class, 'lembrete'])
            ->where('tipo', '[a-z]{1,20}')->name('lembretes.update');
        Route::put('autorizacoes/{origem}/{finalidade}', [HojeDoAppController::class, 'autorizacao'])
            ->where(['origem' => '[a-z_]{1,30}', 'finalidade' => '[a-z_]{1,40}'])->name('autorizacoes.update');
    });
