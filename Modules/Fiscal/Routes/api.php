<?php

use App\Http\Middleware\ModuloDoPlano;
use App\Http\Middleware\SomenteLeituraSemAssinatura;
use Illuminate\Support\Facades\Route;
use Modules\Fiscal\Http\Controllers\Api\NotasController;

/*
|--------------------------------------------------------------------------
| API Routes — Fiscal (cockpit unificado)
|--------------------------------------------------------------------------
| Notas para outro sistema (UC-FNFE-134), com o token OAuth de um usuário da empresa. Desligada por
| empresa (função `api_notas`): sem ela, 404. A emissão é a mesma da tela, com as mesmas recusas.
*/

Route::middleware(['auth:api', 'throttle:60,1', SomenteLeituraSemAssinatura::class.':plano', ModuloDoPlano::class])->prefix('fiscal')->name('api.fiscal.')->group(function () {
    Route::get('notas', [NotasController::class, 'index'])->middleware('loja.permitida')->name('notas.index');
    Route::get('notas/{nota}', [NotasController::class, 'show'])->whereNumber('nota')->middleware('loja.permitida:nfe_emissoes')->name('notas.show');
    Route::get('notas/{nota}/xml', [NotasController::class, 'xml'])->whereNumber('nota')->middleware('loja.permitida:nfe_emissoes')->name('notas.xml');
    Route::post('vendas/{venda}/nota', [NotasController::class, 'emitir'])->whereNumber('venda')->middleware(['throttle:20,1', 'loja.permitida:transactions'])->name('vendas.nota');
});
