<?php

use Illuminate\Support\Facades\Route;
use Modules\ServicoSocial\Http\Controllers\CasoController;
use Modules\ServicoSocial\Http\Controllers\InstallController;
use Modules\ServicoSocial\Http\Controllers\LaudosController;
use Modules\ServicoSocial\Http\Controllers\PerfisController;
use Modules\ServicoSocial\Http\Middleware\ServicoSocialLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('servicosocial')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0461). Todas atrás do pacote + `servicosocial.access` (ServicoSocialLiberado);
 * o alcance do plano é o do LinhaCuidado e o sigilo é conferido em cada serviço.
 * Cada US escreve só no seu bloco, para sessões paralelas não colidirem.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', ServicoSocialLiberado::class])
    ->prefix('servico-social')
    ->name('servico-social.')
    ->group(function () {
        // ── US-SS-003 · laudo biopsicossocial conjunto em seções ──
        Route::get('/', [LaudosController::class, 'index'])->name('index');
        Route::post('laudos', [LaudosController::class, 'store'])->name('laudos.store');
        Route::get('laudos/{id}', [LaudosController::class, 'show'])->whereNumber('id')->name('laudo');
        Route::put('laudos/{id}/secoes/{secao}', [LaudosController::class, 'salvarSecao'])->whereNumber(['id', 'secao'])->name('secoes.update');
        Route::post('laudos/{id}/secoes/{secao}/assinatura', [LaudosController::class, 'assinarSecao'])->whereNumber(['id', 'secao'])->name('secoes.assinar');
        Route::put('laudos/{id}/conclusao', [LaudosController::class, 'salvarConclusao'])->whereNumber('id')->name('conclusao.update');
        Route::post('laudos/{id}/conclusao/assinatura', [LaudosController::class, 'assinarConclusao'])->whereNumber('id')->name('conclusao.assinar');

        // ── US-SS-001 · perfil CRESS, compartimento sigiloso e transferência no desligamento ──
        Route::post('perfis', [PerfisController::class, 'store'])->name('perfis.store');
        Route::post('perfis/{id}/desligamento', [PerfisController::class, 'desligar'])->whereNumber('id')->name('perfis.desligar');
        Route::get('casos/{plano}', [CasoController::class, 'show'])->whereNumber('plano')->name('caso');
        Route::post('casos/{plano}/sigiloso', [CasoController::class, 'sigiloso'])->whereNumber('plano')->name('sigiloso.store');

        // ── US-SS-002 · estudo social e parecer social ──
        Route::post('casos/{plano}/documentos', [CasoController::class, 'criarDocumento'])->whereNumber('plano')->name('documentos.store');
        Route::put('documentos/{id}', [CasoController::class, 'atualizarDocumento'])->whereNumber('id')->name('documentos.update');
        Route::post('documentos/{id}/assinatura', [CasoController::class, 'assinarDocumento'])->whereNumber('id')->name('documentos.assinar');

        // ── E1-04 · rascunho da Jana na seção (ADR 0478): gerar, usar, revisei e descartar ──
        Route::post('laudos/{id}/secoes/{secao}/jana', [\Modules\ServicoSocial\Http\Controllers\RascunhoJanaController::class, 'gerar'])->whereNumber(['id', 'secao'])->name('jana.gerar');
        Route::post('laudos/{id}/secoes/{secao}/jana/{rascunho}/usar', [\Modules\ServicoSocial\Http\Controllers\RascunhoJanaController::class, 'usar'])->whereNumber(['id', 'secao', 'rascunho'])->name('jana.usar');
        Route::post('laudos/{id}/secoes/{secao}/jana/{rascunho}/revisei', [\Modules\ServicoSocial\Http\Controllers\RascunhoJanaController::class, 'revisei'])->whereNumber(['id', 'secao', 'rascunho'])->name('jana.revisei');
        Route::post('laudos/{id}/secoes/{secao}/jana/{rascunho}/descartar', [\Modules\ServicoSocial\Http\Controllers\RascunhoJanaController::class, 'descartar'])->whereNumber(['id', 'secao', 'rascunho'])->name('jana.descartar');

        // ── US-SS-004 · checklist de direitos com encaminhamentos à rede ──
        Route::post('casos/{plano}/encaminhamentos', [CasoController::class, 'encaminhar'])->whereNumber('plano')->name('encaminhamentos.store');
        Route::post('encaminhamentos/{id}/situacao', [CasoController::class, 'atualizarEncaminhamento'])->whereNumber('id')->name('encaminhamentos.situacao');

        // ── US-SS-005 · ficha socioeconômica compatível com o CadÚnico (digitada da folha resumo) ──
        Route::post('casos/{plano}/ficha', [CasoController::class, 'registrarFicha'])->whereNumber('plano')->name('ficha.store');
    });
