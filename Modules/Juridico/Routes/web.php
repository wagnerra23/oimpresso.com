<?php

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\AutorizacoesController;
use Modules\Juridico\Http\Controllers\CalculoController;
use Modules\Juridico\Http\Controllers\CasosController;
use Modules\Juridico\Http\Controllers\CnisController;
use Modules\Juridico\Http\Controllers\DocumentosController;
use Modules\Juridico\Http\Controllers\InstallController;
use Modules\Juridico\Http\Controllers\PortalAssociadoController;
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
        // US-JURIDICO-009 · cálculo previdenciário próprio (flag juridico.calculo.ligado; desligada por padrão).
        Route::get('casos/{id}/calculo', [CalculoController::class, 'show'])->whereNumber('id')->name('casos.calculo');

        Route::post('casos/{id}/documentos', [DocumentosController::class, 'gerar'])->whereNumber('id')->name('casos.documentos.store');
        Route::get('casos/{id}/documentos/{doc}/texto', [DocumentosController::class, 'texto'])->whereNumber(['id', 'doc'])->name('casos.documentos.texto');
        Route::post('casos/{id}/documentos/{doc}/assinaturas', [DocumentosController::class, 'assinar'])->whereNumber(['id', 'doc'])->name('casos.documentos.assinar');

        Route::post('casos/{id}/prazos', [PrazosController::class, 'store'])->whereNumber('id')->name('casos.prazos.store');
        Route::post('casos/{id}/prazos/{prazo}/cumprir', [PrazosController::class, 'cumprir'])->whereNumber(['id', 'prazo'])->name('casos.prazos.cumprir');
        Route::post('casos/{id}/prazos/{prazo}/cancelar', [PrazosController::class, 'cancelar'])->whereNumber(['id', 'prazo'])->name('casos.prazos.cancelar');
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
    });

/*
 * Relatório para a associação (US-JURIDICO-008): só contagens. Mesmo portão das autorizações (a equipe da
 * associação), nunca o do advogado.
 */
Route::middleware([...$base, JuridicoLiberado::class.':autorizar'])
    ->prefix('juridico/relatorio')
    ->name('juridico.relatorio.')
    ->group(function () {
        Route::get('/', [RelatorioController::class, 'index'])->name('index');
    });

/*
 * Links do escritório (US-JURIDICO-030), sem login: o cliente acompanha, a pessoa conta o caso, o correspondente
 * entrega. Token de 48 letras, guardado só o resumo dele; função desligada ou link vencido responde 404.
 */
Route::middleware(['web', 'throttle:30,1'])->prefix('j')->name('juridico.link.')->where(['token' => '[A-Za-z0-9]{48}'])->group(function () {
    Route::get('caso/{token}', [\Modules\Juridico\Http\Controllers\PortasDoEscritorioController::class, 'cliente'])->name('cliente');
    Route::get('cadastro/{token}', [\Modules\Juridico\Http\Controllers\PortasDoEscritorioController::class, 'cadastro'])->name('cadastro');
    Route::post('cadastro/{token}', [\Modules\Juridico\Http\Controllers\PortasDoEscritorioController::class, 'enviarCadastro'])->middleware('throttle:6,1')->name('cadastro.enviar');
    Route::get('diligencia/{token}', [\Modules\Juridico\Http\Controllers\PortasDoEscritorioController::class, 'diligencia'])->name('diligencia');
    Route::post('diligencia/{token}', [\Modules\Juridico\Http\Controllers\PortasDoEscritorioController::class, 'entregar'])->middleware('throttle:6,1')->name('diligencia.enviar');
});

/*
 * "Meu advogado" no app do paciente (US-JURIDICO-011 e US-JURIDICO-007): pública, como as outras telas do app
 * (/fisio/p/{token}). Sem auth e sem SetSessionData; o business vem assinado no token e os portões (PIN, pacotes,
 * plano aberto) são os do PortalDoAssociado. Throttle por IP como o do app.
 */
Route::middleware(['web', 'throttle:60,1'])
    ->prefix('juridico/p/{token}')
    ->name('juridico.portal.')
    ->where(['token' => '[A-Za-z0-9_\-\.]{1,512}'])
    ->group(function () {
        Route::get('/', [PortalAssociadoController::class, 'show'])->name('show');
        Route::post('autorizacoes', [PortalAssociadoController::class, 'autorizar'])->name('autorizar');
        Route::post('autorizacoes/{id}/revogar', [PortalAssociadoController::class, 'revogar'])->whereNumber('id')->name('revogar');
        Route::post('autorizacoes/{id}/aviso', [PortalAssociadoController::class, 'aviso'])->whereNumber('id')->name('aviso');
    });
