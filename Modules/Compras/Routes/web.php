<?php

use Illuminate\Support\Facades\Route;
use Modules\Compras\Http\Controllers\AlcadaDaCompraController;
use Modules\Compras\Http\Controllers\ComprasController;
use Modules\Compras\Http\Controllers\EntradaXmlController;
use Modules\Compras\Http\Controllers\InstallController;
use Modules\Compras\Http\Controllers\PrecoDaCompraController;
use Modules\Compras\Http\Controllers\PropostasPrecoController;
use Modules\Compras\Http\Controllers\InsumoMetodoCustoController;
use Modules\Compras\Http\Controllers\QualidadeController;
use Modules\Compras\Http\Middleware\ComprasLiberado;

/*
|--------------------------------------------------------------------------
| Web Routes — Compras
|--------------------------------------------------------------------------
|
| Nasceu na Wave 1 (US-COM-001) só com Index + Install. Em 2026-11-06 o grupo
| operacional tinha cockpit, detalhe, propostas de preço e método de custo; o
| CRUD da compra mora em /purchases (convergência C1), e o importar DF-e não existe.
|
| Middleware canônico UltimatePOS: ['web','auth','SetSessionData','language',
| 'timezone','AdminSidebarMenu','CheckUserLogin'] — NÃO usar 'tenant' fantasma
| (LICOES_F3_FINANCEIRO_REJEITADO).
*/

// Install routes — acessadas via /manage-modules link "Install".
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('compras')
    ->group(function () {
        Route::post('install', [InstallController::class, 'index']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

// Rotas operacionais.
// Throttle 60/min anti-DOS (audit sênior 2026-05-25 Gap #3) — pattern Laravel
// docs + Modules/Fiscal/Routes precedente. Cobre user spam F5 + filter rage
// + screen-scraping. Threshold conservador (Larissa biz=4 raramente bate 60
// requests/min num cockpit; bot spamming bate fácil).
// ComprasLiberado: pacote `compras_module` da empresa em TODA rota do grupo (o menu já
// conferia; a URL não). Index e detalhe pedem também `compras.view`; as ações de preço e de
// método de custo seguem com as permissões próprias, conferidas no controller.
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'throttle:60,1', ComprasLiberado::class])
    ->prefix('compras')
    ->name('compras.')
    ->group(function () {
        Route::get('/', [ComprasController::class, 'index'])
            ->middleware(ComprasLiberado::class.':compras.view')
            ->name('index');
        Route::get('/{id}/detalhe', [ComprasController::class, 'show'])
            ->where('id', '[0-9]+')
            ->middleware(ComprasLiberado::class.':compras.view')
            ->name('show');
        // Onda E parte 3: o que o gerente aponta no cockpit (estoque mínimo e pedidos atrasados).
        Route::get('/cartoes-do-gerente', [ComprasController::class, 'cartoesDoGerente'])
            ->middleware(ComprasLiberado::class.':compras.view')
            ->name('cartoes-do-gerente');
        // US-COM-028 · UC-FLX-17: fila de preços propostos pelo recebimento (detalhe da compra).
        Route::post('/propostas-preco/{id}/aprovar', [PropostasPrecoController::class, 'aprovar'])
            ->where('id', '[0-9]+')->name('propostas-preco.aprovar');
        Route::post('/propostas-preco/{id}/recusar', [PropostasPrecoController::class, 'recusar'])
            ->where('id', '[0-9]+')->name('propostas-preco.recusar');
        // US-COM-024 · UC-FLX-38: método de custo do insumo, gravado da gaveta de
        // /manufacturing/insumos. Vale quando a empresa escolheu `por_insumo` em Fluxos → Compra.
        Route::put('/insumos/{variation}/metodo-custo', [InsumoMetodoCustoController::class, 'update'])
            ->whereNumber('variation')
            ->name('insumos.metodo-custo');
    });

// Telas da loja (UC-VLOJ-300 em diante). Quem libera é a chave da empresa (RegrasDaLoja), conferida no controller:
// desligada, 404. Não pedem o pacote `compras_module`, como o /purchases de onde a compra é lançada.
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'throttle:120,1'])
    ->prefix('loja')
    ->name('loja.')
    ->group(function () {
        // Entrada pelo XML da nota (chave `entrada_xml`).
        Route::get('/entrada-xml', [EntradaXmlController::class, 'index'])->name('entrada-xml');
        Route::post('/entrada-xml', [EntradaXmlController::class, 'enviar']);
        Route::post('/entrada-xml/{nota}/compra', [EntradaXmlController::class, 'gerar'])->whereNumber('nota');
        // Preço de venda sugerido no detalhe da compra (chave `markup_na_compra`).
        Route::post('/preco-da-compra/{compra}/sugerir', [PrecoDaCompraController::class, 'sugerir'])->whereNumber('compra');
        Route::post('/preco-da-compra/{compra}/aceitar', [PrecoDaCompraController::class, 'aceitar'])->whereNumber('compra');
        Route::post('/preco-da-compra/propostas/{proposta}/recusar', [PrecoDaCompraController::class, 'recusar'])->whereNumber('proposta');
        // Limites da alçada do pedido de compra e a fila de aprovação (chave `alcada_na_compra`).
        Route::get('/alcada-da-compra', [AlcadaDaCompraController::class, 'index'])->name('alcada-da-compra');
        Route::post('/alcada-da-compra', [AlcadaDaCompraController::class, 'definir']);
        Route::post('/alcada-da-compra/{pedido}', [AlcadaDaCompraController::class, 'decidir'])->whereNumber('pedido');
        // Qualidade no recebimento, por amostra (chave `qualidade_no_recebimento`).
        Route::get('/qualidade', [QualidadeController::class, 'index'])->name('qualidade');
        Route::post('/qualidade/{compra}', [QualidadeController::class, 'registrar'])->whereNumber('compra');
    });
