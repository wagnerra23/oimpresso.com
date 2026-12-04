<?php

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\AppAutorizarController;
use Modules\Juridico\Http\Controllers\AutorizacoesController;
use Modules\Juridico\Http\Controllers\CasosController;
use Modules\Juridico\Http\Controllers\CnisController;
use Modules\Juridico\Http\Controllers\DocumentosController;
use Modules\Juridico\Http\Controllers\InstallController;
use Modules\Juridico\Http\Controllers\PrazosController;
use Modules\Juridico\Http\Controllers\RelatorioController;
use Modules\Juridico\Http\Middleware\JuridicoLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('juridico')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

$base = ['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'];

/*
 * Caixa de casos do ADVOGADO (US-JURIDICO-001/003/004/005). Pacote + `juridico.access`; cada caso só abre com
 * a autorização do associado ativa e para o advogado escolhido (JuridicoAcesso::casoOuFalha → 404).
 */
Route::middleware([...$base, JuridicoLiberado::class.':advogado'])
    ->prefix('juridico')
    ->name('juridico.')
    ->group(function () {
        Route::get('/', [CasosController::class, 'index'])->name('index');
        Route::post('perfil', [CasosController::class, 'perfil'])->name('perfil');
        Route::get('casos/{id}', [CasosController::class, 'show'])->whereNumber('id')->name('casos.show');
        Route::post('casos/{id}/situacao', [CasosController::class, 'situacao'])->whereNumber('id')->name('casos.situacao');
        Route::get('casos/{id}/dossie/documentos/{doc}', [CasosController::class, 'documentoDoDossie'])->whereNumber(['id', 'doc'])->name('casos.dossie.documento');

        Route::post('casos/{id}/cnis', [CnisController::class, 'importar'])->whereNumber('id')->name('casos.cnis');
        Route::get('casos/{id}/exportar/{destino}', [CnisController::class, 'exportar'])->whereNumber('id')->whereIn('destino', ['calculo_juridico', 'previdenciarista'])->name('casos.exportar');

        Route::post('casos/{id}/documentos', [DocumentosController::class, 'gerar'])->whereNumber('id')->name('casos.documentos.store');
        Route::get('casos/{id}/documentos/{doc}/texto', [DocumentosController::class, 'texto'])->whereNumber(['id', 'doc'])->name('casos.documentos.texto');
        Route::post('casos/{id}/documentos/{doc}/assinaturas', [DocumentosController::class, 'assinar'])->whereNumber(['id', 'doc'])->name('casos.documentos.assinar');

        Route::post('casos/{id}/prazos', [PrazosController::class, 'store'])->whereNumber('id')->name('casos.prazos.store');
        Route::post('casos/{id}/prazos/{prazo}/cumprir', [PrazosController::class, 'cumprir'])->whereNumber(['id', 'prazo'])->name('casos.prazos.cumprir');
    });

/*
 * Registro da escolha do ASSOCIADO (US-JURIDICO-002). Pacote + `juridico.autorizar` + plano no alcance do
 * LinhaCuidado. Quem registra não abre o caso.
 */
Route::middleware([...$base, JuridicoLiberado::class.':autorizar'])
    ->prefix('juridico/autorizacoes')
    ->name('juridico.autorizacoes.')
    ->group(function () {
        Route::get('/', [AutorizacoesController::class, 'index'])->name('index');
        Route::post('/', [AutorizacoesController::class, 'store'])->name('store');
        Route::post('{id}/revogar', [AutorizacoesController::class, 'revogar'])->whereNumber('id')->name('revogar');
        // US-JURIDICO-007: o associado pediu (ou cancelou) o aviso de prazo pelo WhatsApp.
        Route::patch('{id}/avisos', [AutorizacoesController::class, 'avisos'])->whereNumber('id')->name('avisos');
    });

/*
 * Relatório dos casos para a associação (US-JURIDICO-008). Pacote + `juridico.relatorio`; só contagens, nunca um caso.
 */
Route::middleware([...$base, JuridicoLiberado::class.':relatorio'])
    ->prefix('juridico/relatorio')
    ->name('juridico.')
    ->group(function () {
        Route::get('/', [RelatorioController::class, 'index'])->name('relatorio');
        Route::get('csv', [RelatorioController::class, 'csv'])->name('relatorio.csv');
    });

/*
 * O associado autoriza e revoga o advogado no app do paciente (US-JURIDICO-011): pública, como a tela da TO no app
 * (/terapia-ocupacional/p/{token}). Sem auth e sem SetSessionData; o business vem assinado no token e os portões
 * (PIN, consentimento, pacotes, plano do associado) são os do AppDoAssociado. Throttle por IP como o do app.
 */
Route::middleware(['web', 'throttle:60,1'])
    ->prefix('juridico/p/{token}')
    ->name('juridico.app.')
    ->where(['token' => '[A-Za-z0-9_\-\.]{1,512}'])
    ->group(function () {
        Route::get('/', [AppAutorizarController::class, 'show'])->name('show');
        Route::post('autorizacoes', [AppAutorizarController::class, 'store'])->name('autorizacoes.store');
        Route::post('autorizacoes/{id}/revogar', [AppAutorizarController::class, 'revogar'])->whereNumber('id')->name('autorizacoes.revogar');
    });
