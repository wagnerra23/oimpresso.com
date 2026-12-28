<?php

use Illuminate\Support\Facades\Route;
use Modules\Captacao\Http\Controllers\AportesController;
use Modules\Captacao\Http\Controllers\EmendasController;
use Modules\Captacao\Http\Controllers\FontesController;
use Modules\Captacao\Http\Controllers\GestaoDoProjetoController;
use Modules\Captacao\Http\Controllers\InstallController;
use Modules\Captacao\Http\Controllers\PrestacaoController;
use Modules\Captacao\Http\Controllers\ProjetosController;
use Modules\Captacao\Http\Middleware\CaptacaoLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote. As telas entram nas ondas 2 a 4 da ADR 0452.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('captacao')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0452). Todas atrás do pacote + `captacao.access` (CaptacaoLiberado).
 * Cada onda escreve só no seu bloco, para sessões paralelas não colidirem.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', CaptacaoLiberado::class])
    ->prefix('captacao')
    ->name('captacao.')
    ->group(function () {
        // ── onda 2 · fontes e projetos (US-CAPT-002) ──
        Route::get('fontes', [FontesController::class, 'index'])->name('fontes');
        Route::post('fontes', [FontesController::class, 'store'])->name('fontes.store');
        Route::put('fontes/{id}', [FontesController::class, 'update'])->whereNumber('id')->name('fontes.update');
        Route::get('projetos', [ProjetosController::class, 'index'])->name('projetos');
        Route::post('projetos', [ProjetosController::class, 'store'])->name('projetos.store');
        Route::get('projetos/contatos', [ProjetosController::class, 'contatos'])->name('projetos.contatos');
        Route::put('projetos/{id}', [ProjetosController::class, 'update'])->whereNumber('id')->name('projetos.update');
        Route::post('projetos/{id}/situacao', [ProjetosController::class, 'situacao'])->whereNumber('id')->name('projetos.situacao');

        // ── gestão do projeto: página, cronograma e exigências do edital (ADR 0470) ──
        Route::get('projetos/{id}', [GestaoDoProjetoController::class, 'show'])->whereNumber('id')->name('projetos.show');
        Route::post('projetos/{id}/etapas', [GestaoDoProjetoController::class, 'etapaStore'])->whereNumber('id')->name('projetos.etapas.store');
        Route::post('projetos/{id}/etapas/ordem', [GestaoDoProjetoController::class, 'etapaOrdem'])->whereNumber('id')->name('projetos.etapas.ordem');
        Route::put('projetos/{id}/etapas/{etapa}', [GestaoDoProjetoController::class, 'etapaUpdate'])->whereNumber(['id', 'etapa'])->name('projetos.etapas.update');
        Route::post('projetos/{id}/etapas/{etapa}/concluir', [GestaoDoProjetoController::class, 'etapaConcluir'])->whereNumber(['id', 'etapa'])->name('projetos.etapas.concluir');
        Route::post('projetos/{id}/exigencias', [GestaoDoProjetoController::class, 'exigenciaStore'])->whereNumber('id')->name('projetos.exigencias.store');
        Route::put('projetos/{id}/exigencias/{exigencia}', [GestaoDoProjetoController::class, 'exigenciaUpdate'])->whereNumber(['id', 'exigencia'])->name('projetos.exigencias.update');
        Route::post('projetos/{id}/exigencias/{exigencia}/atender', [GestaoDoProjetoController::class, 'exigenciaAtender'])->whereNumber(['id', 'exigencia'])->name('projetos.exigencias.atender');
        Route::post('projetos/{id}/exigencias/{exigencia}/documento', [GestaoDoProjetoController::class, 'exigenciaDocumento'])->whereNumber(['id', 'exigencia'])->name('projetos.exigencias.documento.store');
        Route::get('projetos/{id}/exigencias/{exigencia}/documento', [GestaoDoProjetoController::class, 'exigenciaArquivo'])->whereNumber(['id', 'exigencia'])->name('projetos.exigencias.documento');
        Route::post('projetos/{id}/exigencias/{exigencia}/art39', [GestaoDoProjetoController::class, 'exigenciaArt39'])->whereNumber(['id', 'exigencia'])->name('projetos.exigencias.art39');
        Route::get('projetos/{id}/declaracao-art39.pdf', [GestaoDoProjetoController::class, 'declaracaoArt39'])->whereNumber('id')->name('projetos.art39');

        // ── onda 3 · aportes (US-CAPT-003) ──
        Route::get('aportes', [AportesController::class, 'index'])->name('aportes');
        Route::post('aportes', [AportesController::class, 'store'])->name('aportes.store');
        Route::post('aportes/{id}/remover', [AportesController::class, 'remover'])->whereNumber('id')->name('aportes.remover');

        // ── emendas parlamentares até o pagamento (US-CAPT-006) ──
        Route::get('emendas', [EmendasController::class, 'index'])->name('emendas');
        Route::post('emendas', [EmendasController::class, 'store'])->name('emendas.store');
        Route::put('emendas/{id}', [EmendasController::class, 'update'])->whereNumber('id')->name('emendas.update');
        Route::post('emendas/{id}/situacao', [EmendasController::class, 'situacao'])->whereNumber('id')->name('emendas.situacao');
        Route::post('emendas/{id}/pendencias', [EmendasController::class, 'pendencia'])->whereNumber('id')->name('emendas.pendencias.store');
        Route::post('emendas/{id}/pendencias/{pendencia}/resolver', [EmendasController::class, 'resolver'])->whereNumber(['id', 'pendencia'])->name('emendas.pendencias.resolver');

        // ── onda 4 · comprovantes e prestação de contas (US-CAPT-004) ──
        Route::get('prestacao', [PrestacaoController::class, 'index'])->name('prestacao');
        Route::post('prestacao/projetos/{id}/plano', [PrestacaoController::class, 'planoStore'])->whereNumber('id')->name('prestacao.plano.store');
        Route::post('prestacao/plano/{item}/resultado', [PrestacaoController::class, 'planoResultado'])->whereNumber('item')->name('prestacao.plano.resultado');
        Route::post('prestacao/plano/{item}/remover', [PrestacaoController::class, 'planoRemover'])->whereNumber('item')->name('prestacao.plano.remover');
        Route::post('prestacao/projetos/{id}/despesas', [PrestacaoController::class, 'despesaStore'])->whereNumber('id')->name('prestacao.despesas.store');
        Route::post('prestacao/despesas/{despesa}/remover', [PrestacaoController::class, 'despesaRemover'])->whereNumber('despesa')->name('prestacao.despesas.remover');
        Route::get('prestacao/despesas/{despesa}/comprovante', [PrestacaoController::class, 'despesaComprovante'])->whereNumber('despesa')->name('prestacao.despesas.comprovante');
        Route::post('prestacao/projetos/{id}/entregue', [PrestacaoController::class, 'entregue'])->whereNumber('id')->name('prestacao.entregue');
        Route::post('prestacao/projetos/{id}/reabrir', [PrestacaoController::class, 'reabrir'])->whereNumber('id')->name('prestacao.reabrir');
        Route::get('prestacao/projetos/{id}/relatorio-objeto.pdf', [PrestacaoController::class, 'relatorioObjeto'])->whereNumber('id')->name('prestacao.relatorio.objeto');
        Route::get('prestacao/projetos/{id}/relatorio-financeiro.pdf', [PrestacaoController::class, 'relatorioFinanceiro'])->whereNumber('id')->name('prestacao.relatorio.financeiro');
    });

/*
 * ── E1-08 · modo "pago pelo edital" (ADR 0478) ──
 * A associação orça o plano de tecnologia como rubrica do plano de trabalho do projeto. Mesmo portão
 * das telas; incluir exige `captacao.editar`. O valor sai só da tabela aprovada (nunca do corpo).
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', CaptacaoLiberado::class])
    ->prefix('captacao')
    ->name('captacao.')
    ->group(function () {
        Route::get('projetos/{id}/rubrica-tecnologia', [\Modules\Captacao\Http\Controllers\RubricaTecnologiaController::class, 'previa'])->whereNumber('id')->name('projetos.rubrica.previa');
        Route::post('projetos/{id}/rubrica-tecnologia', [\Modules\Captacao\Http\Controllers\RubricaTecnologiaController::class, 'incluir'])->whereNumber('id')->name('projetos.rubrica.incluir');
        Route::get('projetos/{id}/proposta-tecnologia.pdf', [\Modules\Captacao\Http\Controllers\RubricaTecnologiaController::class, 'proposta'])->whereNumber('id')->name('projetos.rubrica.proposta');
    });

/*
 * ── Catálogo comum de editais · tela da PLATAFORMA (ADR 0504 onda 3) ──
 * Só superadmin: páginas oficiais que o robô lê e a fila de editais para publicar ou recusar.
 * Fica fora do CaptacaoLiberado porque não é dado de uma empresa (tabelas globais, contrato da
 * ADR 0093). `can:superadmin` não passa pelo bypass do Admin#{biz}: o dono do negócio toma 403.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'can:superadmin'])
    ->prefix('captacao')
    ->name('captacao.')
    ->group(function () {
        Route::get('editais', [\Modules\Captacao\Http\Controllers\CatalogoDeEditaisController::class, 'index'])->name('editais');
        Route::post('editais', [\Modules\Captacao\Http\Controllers\CatalogoDeEditaisController::class, 'store'])->name('editais.store');
        Route::put('editais/{id}', [\Modules\Captacao\Http\Controllers\CatalogoDeEditaisController::class, 'update'])->whereNumber('id')->name('editais.update');
        Route::post('editais/paginas', [\Modules\Captacao\Http\Controllers\CatalogoDeEditaisController::class, 'paginaStore'])->name('editais.paginas.store');
        Route::put('editais/paginas/{id}', [\Modules\Captacao\Http\Controllers\CatalogoDeEditaisController::class, 'paginaUpdate'])->whereNumber('id')->name('editais.paginas.update');
    });

/* ── gestão da captação (US-CAPT-020): resultado, editais, impacto, rateio, remanejamento, frequência e rascunho ── */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', CaptacaoLiberado::class])
    ->prefix('captacao/gestao')
    ->name('captacao.gestao.')
    ->group(function () {
        $c = \Modules\Captacao\Http\Controllers\GestaoCaptacaoController::class;
        Route::get('/', [$c, 'painel'])->name('painel');
        Route::get('projetos/{id}', [$c, 'projeto'])->whereNumber('id')->name('projeto');
        Route::get('funcoes', [$c, 'funcoes'])->name('funcoes');
        Route::post('funcoes/{funcao}', [$c, 'funcao'])->where('funcao', '[a-z_]+')->name('funcoes.definir');
        Route::get('contatos.json', [$c, 'contatosJson'])->name('contatos');
        Route::post('projetos/{id}/{acao}', [$c, 'gravar'])->whereNumber('id')->whereIn('acao', ['conta', 'remanejar', 'frequencia', 'rascunho'])->name('gravar');
        Route::post('remanejamentos/{id}/{decisao}', [$c, 'decidir'])->whereNumber('id')->whereIn('decisao', ['aprovar', 'recusar'])->name('decidir');
        Route::post('rateios', [$c, 'rateio'])->name('rateio');
    });
