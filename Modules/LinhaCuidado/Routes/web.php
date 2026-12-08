<?php

use Illuminate\Support\Facades\Route;
use Modules\LinhaCuidado\Http\Controllers\AssinaturasController;
use Modules\LinhaCuidado\Http\Controllers\DossieController;
use Modules\LinhaCuidado\Http\Controllers\EmpresasDoProfissionalController;
use Modules\LinhaCuidado\Http\Controllers\EquipeController;
use Modules\LinhaCuidado\Http\Controllers\EvolucoesController;
use Modules\LinhaCuidado\Http\Controllers\InstallController;
use Modules\LinhaCuidado\Http\Controllers\MetasController;
use Modules\LinhaCuidado\Http\Controllers\MuralController;
use Modules\LinhaCuidado\Http\Controllers\PlanosController;
use Modules\LinhaCuidado\Http\Controllers\ProfissionaisController;
use Modules\LinhaCuidado\Http\Controllers\RespostasController;
use Modules\LinhaCuidado\Http\Controllers\TrilhaController;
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

        // ── US-LC-016/017 · profissionais: convite de outra associação e registro de conselho (ADR 0472) ──
        Route::get('profissionais', [ProfissionaisController::class, 'index'])->name('profissionais');
        Route::post('profissionais/vinculos', [ProfissionaisController::class, 'convidar'])->name('profissionais.vinculos.store');
        Route::post('profissionais/vinculos/{id}/remocao', [ProfissionaisController::class, 'remover'])->whereNumber('id')->name('profissionais.vinculos.remover');
        Route::post('profissionais/registros', [ProfissionaisController::class, 'registrar'])->name('profissionais.registros.store');
        Route::post('profissionais/registros/{id}/conferencia', [ProfissionaisController::class, 'conferir'])->whereNumber('id')->name('profissionais.registros.conferir');
        // ── US-LC-003 · instrumentos comuns nos marcos ──
        Route::post('planos/{id}/respostas', [RespostasController::class, 'store'])->whereNumber('id')->name('respostas.store');

        // ── US-LC-006 · consentimento e evolução publicada ──
        Route::post('planos/{id}/consentimento', [EvolucoesController::class, 'consentir'])->whereNumber('id')->name('consentimento.store');
        Route::post('planos/{id}/consentimento/revogacao', [EvolucoesController::class, 'revogar'])->whereNumber('id')->name('consentimento.revogar');
        Route::post('planos/{id}/evolucoes', [EvolucoesController::class, 'store'])->whereNumber('id')->name('evolucoes.store');

        // ── US-LC-007 · mural de discussão de caso ──
        Route::post('planos/{id}/mural', [MuralController::class, 'store'])->whereNumber('id')->name('mural.store');

        // ── US-LC-009 · trilha educativa de dor ──
        Route::post('planos/{id}/trilha', [TrilhaController::class, 'store'])->whereNumber('id')->name('trilha.store');
    });

/*
 * Profissional em várias associações e assinatura de documento clínico (ADR 0472 · US-LC-016/018).
 * Fora do gate do pacote: o seletor vale para o login de qualquer empresa, e o alcance da assinatura
 * é decidido pelo módulo dono do documento (Nutricao, Medicina, ServicoSocial).
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'CheckUserLogin'])
    ->group(function () {
        Route::get('profissional/empresas', [EmpresasDoProfissionalController::class, 'index'])->name('profissional.empresas');
        Route::post('profissional/empresas/{business}/entrar', [EmpresasDoProfissionalController::class, 'entrar'])->whereNumber('business')->name('profissional.empresas.entrar');

        Route::get('assinaturas/{alvo}/{id}/documento', [AssinaturasController::class, 'documento'])->where('alvo', '[a-z]+-[a-z]+')->whereNumber('id')->name('assinaturas.documento');
        Route::get('assinaturas/{alvo}/{id}', [AssinaturasController::class, 'situacao'])->where('alvo', '[a-z]+-[a-z]+')->whereNumber('id')->name('assinaturas.situacao');
        Route::post('assinaturas/{alvo}/{id}', [AssinaturasController::class, 'assinar'])->where('alvo', '[a-z]+-[a-z]+')->whereNumber('id')->name('assinaturas.assinar');
    });
