<?php

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\EscritorioController;
use Modules\Juridico\Http\Controllers\EscritorioEncerramentoController;

/*
 * Lote J2 · onda dos casos (US-JURIDICO-013/014). Incluído pelo RouteServiceProvider dentro do grupo do modo
 * escritório (middlewares + JuridicoLiberado:escritorio + prefixo juridico/escritorio + nome juridico.escritorio.).
 */
Route::get('/', [EscritorioController::class, 'index'])->name('casos.index');
Route::get('casos/{id}', [EscritorioController::class, 'show'])->whereNumber('id')->name('casos.show');
Route::post('casos', [EscritorioController::class, 'store'])->name('casos.store');
// US-JURIDICO-021: encerrar (situação + resultado) e exportar o caso completo. Nada é apagado (decisão [W] 2026-12-08).
Route::post('casos/{id}/encerrar', [EscritorioEncerramentoController::class, 'encerrar'])->whereNumber('id')->name('casos.encerrar');
Route::get('casos/{id}/exportar', [EscritorioEncerramentoController::class, 'exportar'])->whereNumber('id')->name('casos.exportar');
