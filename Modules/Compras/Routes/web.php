<?php

use Illuminate\Support\Facades\Route;
use Modules\Compras\Http\Controllers\AlcadaDaCompraController;
use Modules\Compras\Http\Controllers\CompraPelaNotaController;
use Modules\Compras\Http\Controllers\ComprasController;
use Modules\Compras\Http\Controllers\ConferenciaController;
use Modules\Compras\Http\Controllers\CotacaoPublicaController;
use Modules\Compras\Http\Controllers\CotacoesController;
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
        // US-COM-036: cotação entre fornecedores. Permissão, filial e chave da empresa no controller.
        Route::prefix('cotacoes')->name('cotacoes.')->controller(CotacoesController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/{cotacao}/responder', 'responder')->whereNumber('cotacao')->name('responder');
            Route::post('/{cotacao}/link', 'link')->whereNumber('cotacao')->name('link');
            Route::post('/{cotacao}/fechar', 'fechar')->whereNumber('cotacao')->middleware('um.por.vez:suprimentos')->name('fechar');
            Route::post('/{cotacao}/cancelar', 'cancelar')->whereNumber('cotacao')->name('cancelar');
        });
        // Tela da US-COM-034: conferência da mercadoria. Permissão, filial e chave da empresa no controller.
        Route::get('/{compra}/conferencia', [ConferenciaController::class, 'show'])->whereNumber('compra')->name('conferencia.show');
        Route::post('/{compra}/conferencia', [ConferenciaController::class, 'store'])->whereNumber('compra')->middleware('envio.unico')->name('conferencia.store');
        // US-COM-003: a nota do fornecedor preenche a Nova compra. Permissão e chave da empresa no controller.
        Route::get('/notas', [CompraPelaNotaController::class, 'index'])->name('notas.index');
        Route::post('/notas', [CompraPelaNotaController::class, 'store'])->name('notas.store');
        Route::get('/notas/{nota}', [CompraPelaNotaController::class, 'show'])->whereNumber('nota')->name('notas.show');
        Route::post('/notas/{nota}/ligar', [CompraPelaNotaController::class, 'ligar'])->whereNumber('nota')->name('notas.ligar');
        Route::post('/notas/{nota}/fornecedor', [CompraPelaNotaController::class, 'fornecedor'])->whereNumber('nota')->name('notas.fornecedor');
        Route::post('/notas/{nota}/produto', [CompraPelaNotaController::class, 'produto'])->whereNumber('nota')->name('notas.produto');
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
// US-ESTOQUE-012: o fornecedor responde a cotação sem login. Quem abre é a senha do endereço (sha256 no banco, prazo e
// cotação aberta conferidos no serviço); limite por IP contra tentativa em massa.
Route::middleware(['web', 'throttle:30,1'])->controller(CotacaoPublicaController::class)->group(function () {
    Route::get('/cotacao/{senha}', 'abrir')->where('senha', '[a-f0-9]{64}')->name('cotacao.responder');
    Route::post('/cotacao/{senha}', 'responder')->where('senha', '[a-f0-9]{64}');
});
