<?php

use Illuminate\Support\Facades\Route;
use Modules\Direitos\Http\Controllers\DocumentosController;
use Modules\Direitos\Http\Controllers\DossieController;
use Modules\Direitos\Http\Controllers\GuiaController;
use Modules\Direitos\Http\Controllers\InstallController;
use Modules\Direitos\Http\Controllers\PedidosController;
use Modules\Direitos\Http\Controllers\SimuladorController;
use Modules\Direitos\Http\Middleware\DireitosLiberado;
use Modules\Direitos\Http\Middleware\MenuParaQuemEntrou;

/*
 * Prefixo `meus-direitos`: o `/direitos` é do site da Uniafibro (routes/web.php, domínio uniafibro.com.br).
 *
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('meus-direitos')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * GRATUITO e PÚBLICO (US-DIREITOS-001/002): guia + checklist. Sem login, sem pacote, sem dado pessoal
 * guardado. Throttle por IP.
 */
Route::middleware(['web', 'throttle:60,1'])
    ->prefix('meus-direitos')
    ->name('direitos.')
    ->group(function () {
        // Quem entrou no sistema abre dentro dele, com o menu.
        Route::get('guia', [GuiaController::class, 'show'])->middleware(MenuParaQuemEntrou::class)->name('guia');
    });

/*
 * PREMIUM (US-DIREITOS-003..007): atrás do pacote `direitos_module` (+ o do LinhaCuidado) e de
 * `direitos.access` (DireitosLiberado). O alcance do plano é o do LinhaCuidado (DireitosAcesso).
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', DireitosLiberado::class])
    ->prefix('meus-direitos')
    ->name('direitos.')
    ->group(function () {
        // ── US-DIREITOS-003 · dossiê ──
        Route::get('/', [DossieController::class, 'index'])->name('index');
        Route::get('planos/{id}', [DossieController::class, 'show'])->whereNumber('id')->name('dossie');

        // ── US-DIREITOS-009 · exportar o dossiê com a autorização do paciente no app ──
        Route::get('planos/{id}/exportar', [DossieController::class, 'exportar'])->whereNumber('id')->name('dossie.exportar');

        // ── US-DIREITOS-004 · gerador de documentos ──
        Route::get('planos/{id}/documentos/{modelo}', [DocumentosController::class, 'create'])->whereNumber('id')->where('modelo', '[a-z_]{1,40}')->name('documentos.create');
        Route::post('planos/{id}/documentos/{modelo}', [DocumentosController::class, 'store'])->whereNumber('id')->where('modelo', '[a-z_]{1,40}')->name('documentos.store');
        Route::get('documentos/{id}', [DocumentosController::class, 'show'])->whereNumber('id')->name('documentos.show');
        Route::get('documentos/{id}/pdf', [DocumentosController::class, 'pdf'])->whereNumber('id')->name('documentos.pdf');

        // ── US-DIREITOS-005 · simulador LC 142 (só tempo) ──
        Route::get('simulador', [SimuladorController::class, 'show'])->name('simulador');
        Route::post('simulador', [SimuladorController::class, 'calcular'])->name('simulador.calcular');

        // ── US-DIREITOS-006/007 · pedidos, prazos e avisos pelo WhatsApp ──
        Route::post('planos/{id}/pedidos', [PedidosController::class, 'store'])->whereNumber('id')->name('pedidos.store');
        Route::post('pedidos/{id}/situacao', [PedidosController::class, 'situacao'])->whereNumber('id')->name('pedidos.situacao');
    });
