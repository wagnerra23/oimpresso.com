<?php

use Illuminate\Support\Facades\Route;
use Modules\Clinica\Http\Controllers\CadastroProfissionalController;
use Modules\Clinica\Http\Controllers\ClinicaController;
use Modules\Clinica\Http\Controllers\ConsultasController;
use Modules\Clinica\Http\Controllers\EquipeController;
use Modules\Clinica\Http\Controllers\InstallController;
use Modules\Clinica\Http\Controllers\PacientesController;
use Modules\Clinica\Http\Controllers\PlanosController;
use Modules\Clinica\Http\Controllers\PlataformaController;
use Modules\Clinica\Http\Middleware\ClinicaLiberada;

// Install 1-clique (ADR 0024). Fora do gate do pacote: instalar vem antes de qualquer clínica.
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('clinica')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Cadastro PÚBLICO do profissional (PR C4 · C4-02/12): "Sou profissional" do vivafibro.com.br e o link
 * do convite do paciente. Sem login; throttle contra robô. A clínica nasce no plano Grátis.
 */
Route::middleware(['web', 'setData', 'guest'])->group(function () {
    Route::get('cadastro/profissional', [CadastroProfissionalController::class, 'create'])->name('clinica.cadastro');
    Route::get('convite/profissional/{token}', [CadastroProfissionalController::class, 'convite'])
        ->where('token', '[A-Za-z0-9]{1,64}')->middleware('throttle:30,1')->name('clinica.convite');
    Route::post('cadastro/profissional', [CadastroProfissionalController::class, 'store'])
        ->middleware('throttle:5,10')->name('clinica.cadastro.store');
});

/*
 * Telas da clínica: pacote `clinica_module` + `clinica.acesso`; cada ação confere a permissão do nível.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', ClinicaLiberada::class])
    ->prefix('clinica')
    ->name('clinica.')
    ->group(function () {
        Route::get('/', [ClinicaController::class, 'hoje'])->name('hoje');
        // PR U2: lista de pacientes com busca, agenda da recepção e rascunho do atendimento.
        Route::get('pacientes', [PacientesController::class, 'index'])->name('pacientes');
        Route::get('consultas', [ConsultasController::class, 'index'])->name('consultas');
        Route::post('consultas', [ConsultasController::class, 'store'])->name('consultas.store');
        Route::post('consultas/{id}/cancelar', [ConsultasController::class, 'cancelar'])->whereNumber('id')->name('consultas.cancelar');
        Route::post('consultas/{id}/desfazer', [ConsultasController::class, 'desfazer'])->whereNumber('id')->name('consultas.desfazer');
        Route::put('pacientes/{contactId}/rascunho', [ClinicaController::class, 'salvarRascunho'])->whereNumber('contactId')->name('rascunho');
        Route::get('pacientes/{contactId}', [ClinicaController::class, 'paciente'])->whereNumber('contactId')->name('paciente');
        Route::post('pacientes/{contactId}/atendimentos', [ClinicaController::class, 'registrar'])->whereNumber('contactId')->name('atendimentos.store');
        Route::post('atendimentos/{id}/aceitar', [ClinicaController::class, 'aceitar'])->whereNumber('id')->name('atendimentos.aceitar');

        Route::get('equipe', [EquipeController::class, 'index'])->name('equipe');
        Route::post('equipe', [EquipeController::class, 'store'])->name('equipe.store');
        Route::patch('equipe/{userId}/nivel', [EquipeController::class, 'nivel'])->whereNumber('userId')->name('equipe.nivel');

        // Recursos do plano de gestão: "em breve", com lista de interesse (C4-07). Sem preço.
        Route::get('{recurso}', [PlanosController::class, 'emBreve'])->where('recurso', 'agenda|lembretes|financeiro|nfse')->name('em-breve');
        Route::post('interesse', [PlanosController::class, 'interesse'])->name('interesse');
    });

// Painel da plataforma (C4-13): só números; só o administrador do sistema.
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])
    ->get('clinica-plataforma/indicacoes', [PlataformaController::class, 'indicacoes'])
    ->name('clinica.plataforma.indicacoes');