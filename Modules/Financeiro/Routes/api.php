<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
    |--------------------------------------------------------------------------
    | API Routes
    |--------------------------------------------------------------------------
    |
    | Here is where you can register API routes for your application. These
    | routes are loaded by the RouteServiceProvider within a group which
    | is assigned the "api" middleware group. Enjoy building your API!
    |
*/

// US-FIN-102 — outro sistema cria e consulta cobrança com a chave da própria empresa. Sem a função ligada, ou com a chave
// revogada, 401. A empresa vem da chave, nunca do pedido.
Route::middleware([\Modules\Financeiro\Http\Middleware\ChaveDaEmpresa::class, 'throttle:60,1'])->prefix('financeiro/v1')->name('api.financeiro.v1.')->group(function () {
    Route::post('cobrancas', [\Modules\Financeiro\Http\Controllers\Api\CobrancaPorIntegracaoController::class, 'store'])->name('cobrancas.store');
    Route::get('cobrancas/{numero}', [\Modules\Financeiro\Http\Controllers\Api\CobrancaPorIntegracaoController::class, 'show'])->where('numero', '[A-Za-z0-9-]{1,20}')->name('cobrancas.show');
});

Route::middleware(['auth:sanctum'])->prefix('v1')->name('api.')->group(function () {
    Route::get('financeiro', fn (Request $request) => $request->user())->name('financeiro');
});
