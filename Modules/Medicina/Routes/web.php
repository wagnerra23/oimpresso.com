<?php

use Illuminate\Support\Facades\Route;
use Modules\Medicina\Http\Controllers\AlergiasMedicamentosController;
use Modules\Medicina\Http\Controllers\DocumentosController;
use Modules\Medicina\Http\Controllers\EscoresController;
use Modules\Medicina\Http\Controllers\InstallController;
use Modules\Medicina\Http\Controllers\MedicinaController;
use Modules\Medicina\Http\Controllers\MedicosController;
use Modules\Medicina\Http\Controllers\ProntuarioController;
use Modules\Medicina\Http\Controllers\PublicacaoController;
use Modules\Medicina\Http\Controllers\ReceitaController;
use Modules\Medicina\Http\Controllers\VerificacaoController;
use Modules\Medicina\Http\Middleware\MedicinaLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('medicina')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0461). Todas atrás dos pacotes + `medicina.access` (MedicinaLiberado);
 * o alcance por plano vem do LinhaCuidado e a leitura/escrita do prontuário de MedicinaAcesso.
 * Cada US escreve só no seu bloco, para sessões paralelas não colidirem.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', MedicinaLiberado::class])
    ->prefix('medicina')
    ->name('medicina.')
    ->group(function () {
        // ── US-MED-001/005 · pacientes no alcance e perfis de médico (CRM) ──
        Route::get('/', [MedicinaController::class, 'index'])->name('index');
        Route::post('medicos', [MedicosController::class, 'store'])->name('medicos.store');
        Route::post('medicos/{id}/desativar', [MedicosController::class, 'desativar'])->whereNumber('id')->name('medicos.desativar');

        // ── US-MED-001/005 · prontuário SOAP com CID-10 ──
        Route::get('planos/{id}', [ProntuarioController::class, 'show'])->whereNumber('id')->name('prontuario');
        Route::post('planos/{id}/registros', [ProntuarioController::class, 'registrar'])->whereNumber('id')->name('registros.store');
        Route::post('planos/{id}/registros/{registro}/adendo', [ProntuarioController::class, 'adendo'])->whereNumber(['id', 'registro'])->name('registros.adendo');

        // ── US-MED-001 · alergias e medicamentos em uso ──
        Route::post('planos/{id}/alergias', [AlergiasMedicamentosController::class, 'alergia'])->whereNumber('id')->name('alergias.store');
        Route::put('planos/{id}/alergias/{alergia}', [AlergiasMedicamentosController::class, 'situacaoAlergia'])->whereNumber(['id', 'alergia'])->name('alergias.update');
        Route::post('planos/{id}/medicamentos', [AlergiasMedicamentosController::class, 'medicamento'])->whereNumber('id')->name('medicamentos.store');
        Route::put('planos/{id}/medicamentos/{medicamento}', [AlergiasMedicamentosController::class, 'situacaoMedicamento'])->whereNumber(['id', 'medicamento'])->name('medicamentos.update');

        // ── US-MED-003 · escores calculados (PHQ-9, GAD-7, ISI) ──
        Route::post('planos/{id}/escores', [EscoresController::class, 'store'])->whereNumber('id')->name('escores.store');

        // ── US-MED-014 · publicar no plano da equipe o que o médico liberar ──
        Route::post('planos/{id}/publicacoes', [PublicacaoController::class, 'store'])->whereNumber('id')->name('publicacoes.store');

        // ── US-MED-002 · receita pela Memed (404 enquanto medicina.memed.habilitado for falso ou sem adaptador) ──
        Route::post('planos/{id}/receitas/iniciar', [ReceitaController::class, 'iniciar'])->whereNumber('id')->name('receitas.iniciar');
        Route::post('planos/{id}/receitas', [ReceitaController::class, 'concluir'])->whereNumber('id')->name('receitas.store');

        // ── US-MED-004/006/007 · laudo, exames, encaminhamento e atestado (assinados pelo serviço único da linha) ──
        Route::post('planos/{id}/documentos/laudo', [DocumentosController::class, 'laudo'])->whereNumber('id')->name('documentos.laudo');
        Route::post('planos/{id}/documentos/exames', [DocumentosController::class, 'exames'])->whereNumber('id')->name('documentos.exames');
        Route::post('planos/{id}/documentos/encaminhamento', [DocumentosController::class, 'encaminhamento'])->whereNumber('id')->name('documentos.encaminhamento');
        Route::post('planos/{id}/documentos/atestado', [DocumentosController::class, 'atestado'])->whereNumber('id')->name('documentos.atestado');
    });

/*
 * US-MED-007 · verificação pública do documento pelo código do QR. Sem login e sem pacote: quem lê
 * o QR não é usuário do sistema. Só metadados (tipo, data, CRM, assinatura); limite por IP.
 */
Route::middleware(['web', 'throttle:30,1'])
    ->get('medicina/verificar/{codigo}', [VerificacaoController::class, 'show'])
    ->where('codigo', '[a-z0-9]{32}')
    ->name('medicina.verificar');
