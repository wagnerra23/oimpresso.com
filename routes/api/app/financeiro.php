<?php

use Illuminate\Support\Facades\Route;

// Carregado dentro do grupo auth:api + prefixo app + nome app. de routes/api.php.
// Um arquivo por área do app, para cada PR tocar só o seu (contrato: memory/requisitos/AppMobile/).

Route::get('/financeiro', [\App\Http\Controllers\Api\App\FinanceiroController::class, 'index'])->name('financeiro.index');

// Visão do dia (aba Hoje do app): só leitura.
Route::get('/financeiro/hoje', \Modules\Financeiro\Http\Controllers\Api\FinanceiroHojeController::class)->name('financeiro.hoje');

// Comprovantes do lançamento = os anexos do título na web. O conteúdo abre pela URL assinada (10 min), sem token,
// porque um <img> não manda o token; a assinatura cobre o business do anexo.
Route::controller(\Modules\Financeiro\Http\Controllers\Api\FinanceiroAnexosController::class)->group(function () {
    Route::get('/financeiro/lancamentos/{id}/anexos', 'index')->whereNumber('id')->name('financeiro.anexos.index');
    Route::post('/financeiro/lancamentos/{id}/anexos', 'store')->whereNumber('id')->middleware('throttle:30,1')->name('financeiro.anexos.store');
    Route::get('/financeiro/anexos/{anexo}/conteudo', 'conteudo')->whereNumber('anexo')
        ->withoutMiddleware('auth:api')->middleware(['signed', 'throttle:60,1'])->name('financeiro.anexos.conteudo');
});

// Aba Recorrências (chave RECORRENCIAS do app): contratos e contas fixas; interromper para só a geração futura.
Route::get('/financeiro/recorrencias', [\App\Http\Controllers\Api\App\FinanceiroRecorrenciasController::class, 'index'])->name('financeiro.recorrencias');
Route::post('/financeiro/recorrencias/{id}/interromper', [\App\Http\Controllers\Api\App\FinanceiroRecorrenciasController::class, 'interromper'])
    ->whereNumber('id')->name('financeiro.recorrencias.interromper');

// + Novo lançamento (chave NOVO_LANCAMENTO do app). Regra mestre: mexe em valor — ver o controller.
Route::post('/financeiro/lancamentos', [\App\Http\Controllers\Api\App\FinanceiroLancamentosController::class, 'store'])->name('financeiro.lancamentos.store');

// Detalhe e ações do lançamento (chave LANCAMENTO_ACOES do app). Regra mestre: baixa e retorno mexem em valor.
Route::controller(\Modules\Financeiro\Http\Controllers\Api\FinanceiroLancamentoAcoesController::class)
    ->prefix('/financeiro/lancamentos/{id}')->whereNumber('id')->name('financeiro.lancamentos.')
    ->group(function () {
        Route::get('/', 'show')->name('show');
        Route::patch('/', 'alterar')->name('alterar');
        Route::post('/baixar', 'baixar')->name('baixar');
        Route::post('/estornar', 'estornar')->name('estornar');
        Route::post('/excluir', 'excluir')->name('excluir');
        Route::post('/reativar', 'reativar')->name('reativar');
        Route::post('/pedir-aprovacao', 'pedirAprovacao')->name('pedir-aprovacao');
        Route::get('/recibo', 'recibo')->name('recibo');
    });
