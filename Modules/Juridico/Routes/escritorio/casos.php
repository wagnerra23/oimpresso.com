<?php

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\EscritorioController;

/*
 * Lote J2 · onda dos casos (US-JURIDICO-013/014). Incluído pelo RouteServiceProvider dentro do grupo do modo
 * escritório (middlewares + JuridicoLiberado:escritorio + prefixo juridico/escritorio + nome juridico.escritorio.).
 */
Route::get('/', [EscritorioController::class, 'index'])->name('casos.index');
Route::get('casos/{id}', [EscritorioController::class, 'show'])->whereNumber('id')->name('casos.show');
Route::post('casos', [EscritorioController::class, 'store'])->name('casos.store');
