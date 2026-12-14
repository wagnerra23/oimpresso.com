<?php

use Illuminate\Support\Facades\Route;
use Modules\NucleoPaciente\Http\Controllers\App\AppDoPacienteController;
use Modules\NucleoPaciente\Http\Controllers\App\HojeDoAppController;
use Modules\NucleoPaciente\Http\Controllers\App\SaudeDoAppController;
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
// O /.well-known/assetlinks.json do app da Play (com.oimpresso.fisio) é servido pelo Ponto
// (AppLinksController, `pontowr2.app_links.outros_android`): um arquivo só por domínio, com todos os apps.
// Uma 2ª rota aqui sobrescrevia a do Ponto e tirava o app de ponto do arquivo (2026-12-06).

// Entrada do app VivaFibro da Play: sem token, sem banco. Volta ao último link do aparelho ou pede o link.
Route::middleware(['web', 'throttle:60,1'])
    ->get('paciente', [AppDoPacienteController::class, 'entrada'])
    ->name('nucleopaciente.app.entrada');

Route::middleware(['web', 'throttle:60,1'])
    ->prefix('paciente/{token}')
    ->name('nucleopaciente.app.')
    ->where(['token' => '[A-Za-z0-9_\-\.]{1,512}'])
    ->group(function () {
        Route::get('/', [AppDoPacienteController::class, 'show'])->name('show');
        // App instalável com a marca do endereço (VivaFibro no vivafibro.com.br). Público, antes do PIN.
        Route::get('manifest.webmanifest', [AppDoPacienteController::class, 'manifest'])->name('manifest');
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
        // Telas de saúde do app (US-ASSOC-040 a 043 · ADR 0488 D2): mesmos portões do início (link, PIN e
        // teleatendimento), tudo da PRÓPRIA pessoa. A barra do app liga estas rotas (onda A).
        Route::prefix('saude')->name('saude.')->group(function () {
            Route::get('exercicios', [SaudeDoAppController::class, 'exercicios'])->name('exercicios');
            Route::get('documentos', [SaudeDoAppController::class, 'documentos'])->name('documentos');
            Route::post('documentos', [SaudeDoAppController::class, 'guardarDocumento'])->name('documentos.store');
            Route::get('documentos/{documento}/arquivo', [SaudeDoAppController::class, 'arquivo'])->whereNumber('documento')->name('documentos.arquivo');
            Route::post('documentos/{documento}/exame', [SaudeDoAppController::class, 'digitarExame'])->whereNumber('documento')->name('documentos.exame');
            Route::post('remedios', [SaudeDoAppController::class, 'incluirRemedio'])->name('remedios.store');
            Route::post('remedios/receita/{documento}/leitura', [SaudeDoAppController::class, 'lerReceita'])->whereNumber('documento')->name('remedios.receita.leitura');
            Route::post('remedios/receita/{documento}', [SaudeDoAppController::class, 'conferirReceita'])->whereNumber('documento')->name('remedios.receita.store');
            Route::get('relatorio', [SaudeDoAppController::class, 'relatorio'])->name('relatorio');
            Route::get('relatorio.pdf', [SaudeDoAppController::class, 'relatorioPdf'])->name('relatorio.pdf');
            Route::get('linha', [SaudeDoAppController::class, 'linha'])->name('linha');
        });
    });
