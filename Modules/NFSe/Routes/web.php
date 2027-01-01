<?php

use App\Http\Middleware\FiltroDeUmValorSo;
use Illuminate\Support\Facades\Route;
use Modules\NFSe\Http\Controllers\InstallController;
use Modules\NFSe\Http\Controllers\NfseController;
use Modules\NFSe\Http\Controllers\NfseConfiguracaoController;

/*
|--------------------------------------------------------------------------
| Web Routes — NFSe
|--------------------------------------------------------------------------
| Stack middlewares UltimatePOS (CLAUDE.md §5)
*/

// Rotas de instalação (acessadas via /manage-modules → Install).
// Pattern: memory/claude/feedback_pattern_install_modulos.md
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('nfse')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

// Rotas operacionais
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', FiltroDeUmValorSo::class])
    ->prefix('nfse')
    ->name('nfse.')
    ->group(function () {
        // US-NFSE-008: listagem de NFSes emitidas
        Route::get('/', [NfseController::class, 'index'])->name('index');

        // US-NFSE-009: formulário de emissão
        Route::get('/emitir', [NfseController::class, 'create'])->name('create');
        Route::post('/emitir', [NfseController::class, 'store'])->name('store');

        // TRAVA-SEGUNDA CU-4: emissão NFS-e a partir da venda (JSON) — botão da tela de venda.
        Route::post('transactions/{tx}/emitir', [NfseController::class, 'emitirParaTransaction'])
            ->whereNumber('tx')
            ->name('transactions.emitir');

        // Ambiente + prestador por empresa — tela em /fiscal/config?tab=ambiente.
        Route::post('/configuracao', [NfseConfiguracaoController::class, 'update'])->name('configuracao.update');
        // US-NFSE-024: classificação do serviço padrão no leiaute RTC (cTribNac, NBS, IBS/CBS).
        Route::post('/configuracao/classificacao', [NfseConfiguracaoController::class, 'classificacao'])
            ->name('configuracao.classificacao');

        // Serviços da lista nacional, pelo nome (UC-FCFG-38). Antes de /{nfse}, que pegaria o caminho.
        Route::get('/servicos', [NfseConfiguracaoController::class, 'servicos'])->middleware('throttle:120,1')->name('servicos');

        // US-NFSE-006: detalhe + cancelar + PDF
        Route::get('/{nfse}', [NfseController::class, 'show'])->name('show');
        Route::post('/{nfse}/cancelar', [NfseController::class, 'cancelar'])->name('cancelar');
        // Função `substituir_nfse` por empresa; desligada responde 404.
        Route::post('/{nfse}/substituir', [NfseController::class, 'substituir'])->middleware('throttle:10,1')->name('substituir');
        Route::get('/{nfse}/pdf', [NfseController::class, 'pdf'])->name('pdf');
        // XML da NFS-e autorizada, baixado da linha em /fiscal/nfse (decisão 2026-12-02).
        Route::get('/{nfse}/xml', [NfseController::class, 'xml'])->name('xml');
    });
